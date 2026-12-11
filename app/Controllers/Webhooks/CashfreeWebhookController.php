<?php

namespace App\Controllers\Webhooks;

use App\Controllers\BaseController;
use App\Libraries\CashfreeService;
use App\Models\OrderModel;
use App\Models\PaymentTransactionModel;
use App\Models\PaymentWebhookEventModel;

class CashfreeWebhookController extends BaseController
{
    private CashfreeService $cashfree;

    public function __construct(?CashfreeService $cashfree = null)
    {
        $this->cashfree = $cashfree ?? new CashfreeService();
    }

    /**
     * Handle Cashfree Server-to-Server Webhook Notifications (POST /webhooks/cashfree).
     */
    public function handle()
    {
        $rawBody = (string)file_get_contents('php://input');
        if ($rawBody === '') {
            $rawBody = (string)$this->request->getBody();
        }

        $signature      = trim((string)$this->request->getHeaderLine('x-webhook-signature'));
        $timestamp      = trim((string)$this->request->getHeaderLine('x-webhook-timestamp'));
        $idempotencyKey = trim((string)$this->request->getHeaderLine('x-idempotency-key'));

        return $this->processRawWebhook($rawBody, $signature, $timestamp, $idempotencyKey);
    }

    /**
     * Core webhook processor (usable directly by HTTP handler and tests).
     */
    public function processRawWebhook(string $rawBody, string $signature, string $timestamp, string $idempotencyKey = '')
    {
        if ($rawBody === '' || $signature === '' || $timestamp === '') {
            return $this->response->setStatusCode(400)->setJSON([
                'ok'    => false,
                'error' => 'Missing webhook signature headers or body.',
            ]);
        }

        if (!$this->cashfree->isConfigured()) {
            return $this->response->setStatusCode(503)->setJSON([
                'ok'    => false,
                'error' => 'Gateway not configured.',
            ]);
        }

        try {
            $this->cashfree->verifyWebhookSignature($signature, $rawBody, $timestamp);
        } catch (\Throwable $e) {
            $this->cashfree->logPaymentEvent('warning', [
                'event_type'      => 'webhook_signature',
                'payment_status'  => null,
                'api_status_code' => 401,
                'error_category'  => 'signature_invalid',
            ]);
            return $this->response->setStatusCode(401)->setJSON([
                'ok'    => false,
                'error' => 'Invalid signature.',
            ]);
        }

        if (!$this->cashfree->isWebhookTimestampFresh($timestamp)) {
            $this->cashfree->logPaymentEvent('warning', [
                'event_type'      => 'webhook_timestamp',
                'payment_status'  => null,
                'api_status_code' => 401,
                'error_category'  => 'timestamp_invalid',
            ]);
            return $this->response->setStatusCode(401)->setJSON([
                'ok'    => false,
                'error' => 'Expired or invalid webhook timestamp.',
            ]);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            $this->cashfree->logPaymentEvent('warning', [
                'event_type'      => 'webhook_parse',
                'api_status_code' => 400,
                'error_category'  => 'invalid_response',
            ]);
            return $this->response->setStatusCode(400)->setJSON([
                'ok'    => false,
                'error' => 'Invalid JSON payload.',
            ]);
        }

        $eventType = strtoupper(trim((string)($payload['type'] ?? 'UNKNOWN')));
        $eventTime = trim((string)($payload['event_time'] ?? ''));

        $dataNode    = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $orderNode   = is_array($dataNode['order'] ?? null) ? $dataNode['order'] : [];
        $paymentNode = is_array($dataNode['payment'] ?? null) ? $dataNode['payment'] : [];
        $refundNode  = is_array($dataNode['refund'] ?? null) ? $dataNode['refund'] : [];

        $gatewayOrderId = trim((string)($orderNode['order_id'] ?? $paymentNode['order_id'] ?? $refundNode['order_id'] ?? ''));
        $cfPaymentId    = trim((string)($paymentNode['cf_payment_id'] ?? $refundNode['cf_payment_id'] ?? ''));
        $cfRefundId     = trim((string)($refundNode['cf_refund_id'] ?? $refundNode['refund_id'] ?? ''));
        $refundStatus   = strtoupper(trim((string)($refundNode['refund_status'] ?? '')));
        $headerKey      = trim($idempotencyKey);

        // Deterministic deduplication key covering payment & 2026-01-01 refund events + x-idempotency-key
        $eventKey = hash('sha256', implode('|', [
            $eventType,
            $gatewayOrderId,
            $cfPaymentId,
            $cfRefundId,
            $refundStatus,
            $headerKey !== '' ? $headerKey : ($eventTime !== '' ? $eventTime : hash('sha256', $rawBody)),
        ]));

        $eventModel = new PaymentWebhookEventModel();
        $claim = $eventModel->claimProcessing($eventKey, $eventType, $gatewayOrderId);
        if ($claim !== 'claimed') {
            $this->cashfree->logPaymentEvent('info', [
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => $eventType,
                'api_status_code'  => 200,
                'error_category'   => 'duplicate_request',
            ]);
            return $this->response->setStatusCode(200)->setJSON([
                'ok'           => true,
                'deduplicated' => true,
                'in_progress'  => ($claim === 'duplicate_in_progress'),
            ]);
        }

        if ($gatewayOrderId === '') {
            $eventModel->markCompleted($eventKey, 'ignored_no_order_id');
            return $this->response->setStatusCode(200)->setJSON(['ok' => true, 'ignored' => true]);
        }

        $txModel = new PaymentTransactionModel();
        $tx = $txModel->findByGatewayOrderId($gatewayOrderId);
        if (!$tx) {
            $this->cashfree->logPaymentEvent('warning', [
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => $eventType,
                'api_status_code'  => 200,
                'error_category'   => 'unknown_gateway_order',
            ]);
            $eventModel->markCompleted($eventKey, 'ignored_unknown_tx');
            return $this->response->setStatusCode(200)->setJSON(['ok' => true, 'ignored' => true]);
        }

        $orderModel = new OrderModel();
        $order = $orderModel->find((int)$tx['order_id']);
        if (!$order) {
            $this->cashfree->logPaymentEvent('warning', [
                'order_id'         => (int)$tx['order_id'],
                'tx_id'            => (int)$tx['id'],
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => $eventType,
                'api_status_code'  => 200,
                'error_category'   => 'database_error',
            ]);
            $eventModel->markCompleted($eventKey, 'ignored_missing_order');
            return $this->response->setStatusCode(200)->setJSON(['ok' => true, 'ignored' => true]);
        }

        try {
            $sync = $this->cashfree->verifyAndSyncOrder($order, $gatewayOrderId);
            $eventModel->markCompleted($eventKey, 'processed');

            if (!empty($sync['paid']) && !empty($sync['newly_paid'])) {
                $fresh = $orderModel->find((int)$order['id']) ?: $order;
                $this->cashfree->sendPaidConfirmationEmail($fresh, $sync['gateway_payment_id'] ?? null);
            }

            $this->cashfree->logPaymentEvent('info', [
                'order_id'         => (int)$order['id'],
                'tx_id'            => (int)$tx['id'],
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => $eventType,
                'payment_status'   => $sync['payment_status'] ?? ($sync['status'] ?? null),
                'api_status_code'  => 200,
                'error_category'   => 'none',
            ]);

            return $this->response->setStatusCode(200)->setJSON([
                'ok'     => true,
                'status' => $sync['status'] ?? 'OK',
            ]);
        } catch (\Throwable $e) {
            $eventModel->releaseClaim($eventKey);
            $errInfo = $this->cashfree->classifyError($e);
            $this->cashfree->logPaymentEvent('error', [
                'order_id'         => (int)$order['id'],
                'tx_id'            => (int)$tx['id'],
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => $eventType,
                'payment_status'   => (string)($order['payment_status'] ?? 'pending'),
                'api_status_code'  => $errInfo['http_code'],
                'error_category'   => $errInfo['category'],
                'error_detail'     => $this->cashfree->formatSafeErrorDetail($e),
            ]);
            return $this->response->setStatusCode(500)->setJSON([
                'ok'    => false,
                'error' => 'Webhook processing failed.',
            ]);
        }
    }
}
