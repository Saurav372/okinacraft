<?php

namespace App\Controllers;

use App\Libraries\CartService;
use App\Libraries\CashfreeService;
use App\Libraries\CatalogService;
use App\Libraries\CustomerAuthService;
use App\Models\OrderModel;
use App\Models\PaymentTransactionModel;

class PaymentController extends BaseController
{
    private CashfreeService $cashfree;

    public function __construct()
    {
        CatalogService::ensureBootstrapped();
        $this->cashfree = new CashfreeService();
    }

    private function canAccessOrder(array $order): bool
    {
        $recent = session()->get('_recent_orders') ?? [];
        if (in_array((string)$order['order_number'], $recent, true)) {
            return true;
        }

        $auth = new CustomerAuthService();
        $customer = $auth->customer();
        if ($customer) {
            if ((int)($order['customer_id'] ?? 0) === (int)$customer['id']) {
                return true;
            }
            if (strtolower((string)$order['customer_email']) === strtolower((string)$customer['email'])) {
                return true;
            }
        }

        return (new \App\Libraries\AuthService())->check();
    }

    /**
     * Initiate Cashfree Hosted Redirect Checkout for an unpaid order.
     */
    public function pay(int $orderId)
    {
        $orderModel = new OrderModel();
        $order = $orderModel->find($orderId);
        if (!$order) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if (!$this->canAccessOrder($order)) {
            session()->setFlashdata('error', 'Please sign in to complete payment for this order.');
            return redirect()->to('/account/login');
        }

        if (in_array((string)($order['payment_status'] ?? ''), ['paid', 'partially_refunded', 'refunded'], true)) {
            $recent = session()->get('_recent_orders') ?? [];
            if (!in_array($order['order_number'], $recent, true)) {
                $recent[] = $order['order_number'];
                session()->set('_recent_orders', $recent);
            }
            return redirect()->to('/order/' . (int)$order['id']);
        }

        if (($order['order_status'] ?? '') === 'cancelled' || (float)($order['total'] ?? 0) < 1.0) {
            session()->setFlashdata('error', 'This order is not eligible for online payment.');
            return redirect()->to('/account');
        }

        if (!$this->cashfree->isConfigured()) {
            return view('store/cashfree_status', [
                'pageTitle' => 'Payment Unavailable – ' . store_setting('store_name', 'Okina Craft'),
                'activeNav' => '',
                'order'     => $order,
                'status'    => 'error',
                'message'   => 'Cashfree online payment is not configured yet. Please verify gateway credentials in Admin Settings or .env.',
            ]);
        }

        $forceNew = $this->request->getGet('retry') === '1';

        try {
            $sessionData = $this->cashfree->createGatewayOrder($order, $forceNew);
            $recent = session()->get('_recent_orders') ?? [];
            if (!in_array($order['order_number'], $recent, true)) {
                $recent[] = $order['order_number'];
                session()->set('_recent_orders', $recent);
            }

            if (!empty($sessionData['already_paid'])) {
                $this->cashfree->verifyAndSyncOrder($orderModel->find($orderId) ?: $order);
                (new CartService())->clear();
                return redirect()->to('/order/' . (int)$order['id']);
            }

            return view('store/cashfree_redirect', [
                'pageTitle'        => 'Redirecting to Cashfree Payment – ' . store_setting('store_name', 'Okina Craft'),
                'activeNav'        => '',
                'order'            => $order,
                'paymentSessionId' => $sessionData['payment_session_id'],
                'jsMode'           => $this->cashfree->getJsMode(),
            ]);
        } catch (\Throwable $e) {
            $errInfo = $this->cashfree->classifyError($e);
            $this->cashfree->logPaymentEvent('error', [
                'order_id'        => (int)$order['id'],
                'event_type'      => 'payment_page_init',
                'payment_status'  => (string)($order['payment_status'] ?? 'pending'),
                'api_status_code' => $errInfo['http_code'],
                'error_category'  => $errInfo['category'],
                'error_detail'    => $this->cashfree->formatSafeErrorDetail($e),
            ]);
            return view('store/cashfree_status', [
                'pageTitle' => 'Payment Initiation Failed – ' . store_setting('store_name', 'Okina Craft'),
                'activeNav' => '',
                'order'     => $order,
                'status'    => 'error',
                'message'   => $errInfo['category'] === 'network_timeout'
                    ? 'The payment gateway took too long to respond. Your order is saved — please click Retry Payment Now.'
                    : 'Could not connect to Cashfree payment gateway right now. You can retry payment or return to checkout.',
            ]);
        }
    }

    /**
     * Cashfree browser return_url callback. Always verifies payment status server-to-server.
     */
    public function returnCallback()
    {
        $gatewayOrderId = trim((string)$this->request->getGet('order_id'));
        if ($gatewayOrderId === '') {
            session()->setFlashdata('error', 'Missing payment reference returned by gateway.');
            return redirect()->to('/checkout');
        }

        $txModel = new PaymentTransactionModel();
        $tx = $txModel->findByGatewayOrderId($gatewayOrderId);
        if (!$tx) {
            session()->setFlashdata('error', 'Order could not be matched for this payment reference.');
            return redirect()->to('/checkout');
        }

        $orderModel = new OrderModel();
        $order = $orderModel->find((int)$tx['order_id']);
        if (!$order) {
            session()->setFlashdata('error', 'Order not found for this payment reference.');
            return redirect()->to('/checkout');
        }

        if (!$this->canAccessOrder($order)) {
            session()->setFlashdata('error', 'Please sign in to view payment status for Order #' . $order['order_number'] . '.');
            return redirect()->to('/account/login?redirect=' . rawurlencode('/payment/cashfree/return?order_id=' . $gatewayOrderId));
        }

        $recent = session()->get('_recent_orders') ?? [];
        if (!in_array($order['order_number'], $recent, true)) {
            $recent[] = $order['order_number'];
            session()->set('_recent_orders', $recent);
        }

        try {
            $sync = $this->cashfree->verifyAndSyncOrder($order, $gatewayOrderId);
        } catch (\Throwable $e) {
            log_message('error', 'Cashfree return verification error for ' . $gatewayOrderId . ': ' . $e->getMessage());
            return view('store/cashfree_status', [
                'pageTitle'      => 'Payment Verification Pending – ' . store_setting('store_name', 'Okina Craft'),
                'activeNav'      => '',
                'order'          => $order,
                'gatewayOrderId' => $gatewayOrderId,
                'status'         => 'pending',
                'message'        => 'We could not immediately verify your payment status with Cashfree. Click Re-check Payment Status or contact support with Order #' . $order['order_number'] . '.',
            ]);
        }

        $freshOrder = $orderModel->find((int)$order['id']) ?: $order;

        if (!empty($sync['paid'])) {
            (new CartService())->clear();
            session()->remove('_retrying_order_id');
            session()->remove('_active_checkout_sig');
            if (!empty($sync['newly_paid'])) {
                $this->cashfree->sendPaidConfirmationEmail($freshOrder, $sync['gateway_payment_id'] ?? null);
            }
            return redirect()->to('/order/' . (int)$freshOrder['id']);
        }

        return view('store/cashfree_status', [
            'pageTitle'      => !empty($sync['pending']) ? 'Payment Pending – ' . store_setting('store_name', 'Okina Craft') : 'Payment Not Completed – ' . store_setting('store_name', 'Okina Craft'),
            'activeNav'      => '',
            'order'          => $freshOrder,
            'gatewayOrderId' => $gatewayOrderId,
            'status'         => !empty($sync['failed']) ? 'failed' : (!empty($sync['pending']) ? 'pending' : 'cancelled'),
            'message'        => $sync['message'] ?? 'Your payment was not completed. Your order has been saved and you can retry payment anytime.',
        ]);
    }
}
