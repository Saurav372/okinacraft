<?php

namespace App\Libraries;

use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\PaymentTransactionModel;
use Config\Cashfree as CashfreeConfig;

class CashfreeService
{
    private const SDK_CLIENT_CLASS      = '\\Cashfree\\Cashfree';
    private const SDK_CUSTOMER_CLASS    = '\\Cashfree\\Model\\CustomerDetails';
    private const SDK_META_CLASS        = '\\Cashfree\\Model\\OrderMeta';
    private const SDK_REQUEST_CLASS     = '\\Cashfree\\Model\\CreateOrderRequest';
    private const GUZZLE_CLIENT_CLASS   = 'GuzzleHttp\\Client';
    private const SDK_HTTP_CLIENT_ALIAS = 'Cashfree\\GuzzleHttp\\Client';

    private CashfreeConfig $config;
    private bool $enabled;
    private string $environment;
    private string $appId;
    private string $secretKey;
    private string $apiVersion;
    private ?object $httpClient = null;

    public function __construct(?CashfreeConfig $config = null)
    {
        $this->config = $config ?? config(CashfreeConfig::class);

        // API credentials and gateway environment are sourced exclusively from server .env config.
        $this->appId = $this->config->appId;
        $this->secretKey = $this->config->secretKey;
        $this->apiVersion = $this->config->apiVersion ?: '2025-01-01';
        $this->environment = $this->config->isProduction() ? 'production' : 'sandbox';

        $dbEnabled = store_setting('cashfree_enabled', '');
        if ($dbEnabled !== '') {
            $this->enabled = ($dbEnabled === '1');
        } elseif ($this->config->enabled !== null) {
            $this->enabled = $this->config->enabled;
        } else {
            $this->enabled = ($this->appId !== '' && $this->secretKey !== '');
        }
    }

    public function getConfig(): CashfreeConfig
    {
        return $this->config;
    }

    public function isSdkAvailable(): bool
    {
        return class_exists(self::SDK_CLIENT_CLASS);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Return missing configuration items (key names only; never secrets).
     *
     * @return list<string>
     */
    public function validateConfiguration(): array
    {
        $issues = [];
        if (!$this->isSdkAvailable()) {
            $issues[] = 'cashfree/cashfree-pg SDK';
        }
        if ($this->appId === '') {
            $issues[] = 'CASHFREE_APP_ID';
        }
        if ($this->secretKey === '') {
            $issues[] = 'CASHFREE_SECRET_KEY';
        }
        if ($this->apiVersion === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->apiVersion)) {
            $issues[] = 'CASHFREE_API_VERSION';
        }
        return $issues;
    }

    public function isConfigured(): bool
    {
        return $this->enabled && empty($this->validateConfiguration());
    }

    public function isProduction(): bool
    {
        return $this->environment === 'production';
    }

    public function getEnvironment(): string
    {
        return $this->environment;
    }

    public function getBaseUrl(): string
    {
        return $this->isProduction()
            ? CashfreeConfig::PRODUCTION_BASE_URL
            : CashfreeConfig::SANDBOX_BASE_URL;
    }

    public function getJsMode(): string
    {
        return $this->isProduction() ? 'production' : 'sandbox';
    }

    public function getWebhookToleranceSeconds(): int
    {
        return $this->config->webhookToleranceSeconds;
    }

    /**
     * Exact decimal-to-integer paise converter (avoids float precision drift).
     */
    public function toPaise(string|int|float $amount): int
    {
        $clean = str_replace([',', ' '], '', trim((string)$amount));
        if ($clean === '' || !preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $clean, $m)) {
            return 0;
        }
        $sign = $m[1] === '-' ? -1 : 1;
        $rupees = (int)$m[2];
        $frac = str_pad(substr($m[3] ?? '00', 0, 2), 2, '0', STR_PAD_RIGHT);
        return $sign * ($rupees * 100 + (int)$frac);
    }

    public function paiseToDecimalString(int $paise): string
    {
        $abs = abs($paise);
        $sign = $paise < 0 ? '-' : '';
        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    /**
     * Initialize official Cashfree PG PHP SDK client (v6.0.8).
     * $XEnableErrorAnalytics is set to false because SDK 6.0.8 references
     * an undefined $env variable inside Sentry setup when enabled.
     */
    public function buildClient(): object
    {
        $missing = $this->validateConfiguration();
        if (!empty($missing)) {
            throw new \RuntimeException('Cashfree configuration incomplete: missing ' . implode(', ', $missing));
        }

        $clientClass = self::SDK_CLIENT_CLASS;
        $client = new $clientClass(
            $this->isProduction() ? 1 : 0,
            $this->appId,
            $this->secretKey,
            '',
            '',
            '',
            false
        );

        if (property_exists($client, 'XApiVersion') && $this->apiVersion !== '') {
            $client->XApiVersion = $this->apiVersion;
        }

        $this->ensureSdkHttpClientAlias();

        return $client;
    }

    /**
     * Workaround for cashfree/cashfree-pg 6.0.8 unqualified GuzzleHttp\Client type-hint
     * inside namespace Cashfree (resolves to Cashfree\GuzzleHttp\Client).
     */
    public function ensureSdkHttpClientAlias(): bool
    {
        if (class_exists(self::SDK_HTTP_CLIENT_ALIAS, false)) {
            return true;
        }
        $guzzleClass = self::GUZZLE_CLIENT_CLASS;
        if (!class_exists($guzzleClass)) {
            return false;
        }
        try {
            $ok = @class_alias($guzzleClass, self::SDK_HTTP_CLIENT_ALIAS);
            if (!$ok && !class_exists(self::SDK_HTTP_CLIENT_ALIAS, false)) {
                log_message('warning', 'Cashfree SDK HTTP client alias registration returned false.');
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            log_message('warning', 'Cashfree SDK HTTP client alias error: ' . $this->formatSafeErrorDetail($e));
            return false;
        }
    }

    /**
     * Shared bounded-timeout HTTP client for Cashfree API calls (prevents hung workers on shared hosting).
     */
    public function buildHttpClient(): ?object
    {
        if (!$this->ensureSdkHttpClientAlias()) {
            return null;
        }
        if ($this->httpClient !== null) {
            return $this->httpClient;
        }
        $guzzleClass = self::GUZZLE_CLIENT_CLASS;
        if (!class_exists($guzzleClass)) {
            return null;
        }
        $this->httpClient = new $guzzleClass([
            'timeout'         => $this->config->httpTimeout,
            'connect_timeout' => $this->config->httpConnectTimeout,
        ]);
        return $this->httpClient;
    }

    /**
     * @return array{timeout: float, connect_timeout: float}
     */
    public function getHttpTimeoutSettings(): array
    {
        return [
            'timeout'         => $this->config->httpTimeout,
            'connect_timeout' => $this->config->httpConnectTimeout,
        ];
    }

    /**
     * Cashfree order_id allows [A-Za-z0-9_-] only, length 3..45.
     * Converts e.g. "OC-2026/27-1003" to "OC-2026-27-1003_a1b2c3".
     */
    public function generateGatewayOrderId(string $orderNumber): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]+/', '-', trim($orderNumber)) ?? 'OC';
        $clean = trim($clean, '-_');
        if (strlen($clean) < 3) {
            $clean = 'OC_' . str_pad($clean, 3, '0', STR_PAD_LEFT);
        }
        $suffix = '_' . substr(bin2hex(random_bytes(3)), 0, 6);
        $maxBase = 45 - strlen($suffix);
        return substr($clean, 0, $maxBase) . $suffix;
    }

    /**
     * Normalize Cashfree order, payment attempt, and refund statuses into local payment_status:
     * pending | paid | failed | cancelled | refunded | partially_refunded
     */
    public function normalizeStatus(
        string $cfOrderStatus,
        ?string $attemptStatus = null,
        int $refundedPaise = 0,
        int $orderPaise = 0
    ): string {
        $orderSt = strtoupper(trim($cfOrderStatus));
        $attSt = strtoupper(trim((string)$attemptStatus));

        if ($orderSt === 'PAID' || $attSt === 'SUCCESS') {
            if ($refundedPaise > 0 && $orderPaise > 0) {
                return $refundedPaise >= $orderPaise ? 'refunded' : 'partially_refunded';
            }
            return 'paid';
        }
        if (in_array($attSt, ['PENDING', 'INCOMPLETE', 'FLAGGED', 'NOT_ATTEMPTED'], true)) {
            return 'pending';
        }
        if (
            in_array($attSt, ['USER_DROPPED', 'CANCELLED'], true)
            || in_array($orderSt, ['TERMINATED', 'CANCELLED'], true)
        ) {
            return 'cancelled';
        }
        if (
            in_array($attSt, ['FAILED', 'VOID'], true)
            || in_array($orderSt, ['EXPIRED', 'FAILED'], true)
        ) {
            return 'failed';
        }
        return 'pending';
    }

    public function fetchOrder(string $gatewayOrderId): ?object
    {
        $client = $this->buildClient();
        [$entity] = $client->PGFetchOrder($gatewayOrderId, null, null, $this->buildHttpClient());
        return (is_object($entity) && method_exists($entity, 'getOrderStatus')) ? $entity : null;
    }

    /**
     * @return list<object>
     */
    public function fetchPayments(string $gatewayOrderId): array
    {
        $client = $this->buildClient();
        [$payments] = $client->PGOrderFetchPayments($gatewayOrderId, null, null, $this->buildHttpClient());
        return is_array($payments) ? array_values($payments) : [];
    }

    /**
     * @return list<object>
     */
    public function fetchRefunds(string $gatewayOrderId): array
    {
        $client = $this->buildClient();
        [$refunds] = $client->PGOrderFetchRefunds($gatewayOrderId, null, null, $this->buildHttpClient());
        return is_array($refunds) ? array_values($refunds) : [];
    }

    public function fetchPayment(string $gatewayOrderId, string $cfPaymentId): ?object
    {
        $client = $this->buildClient();
        [$payment] = $client->PGOrderFetchPayment($gatewayOrderId, $cfPaymentId, null, null, $this->buildHttpClient());
        return (is_object($payment) && method_exists($payment, 'getPaymentStatus')) ? $payment : null;
    }

    /**
     * Create (or reuse an active) Cashfree PG order attempt stored in payment_transactions.
     * Never creates a duplicate local order during retries.
     */
    public function createGatewayOrder(array $order, bool $forceNew = false): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Cashfree payment gateway is not enabled or configured.');
        }

        // Validate order eligibility and original order amount
        $rawTotalPaise = $this->toPaise((string)$order['total']);
        if ($rawTotalPaise < 100) {
            throw new \RuntimeException('Order total must be at least ₹1.00 for Cashfree payment.');
        }
        if (in_array((string)($order['order_status'] ?? ''), ['cancelled', 'delivered'], true)) {
            throw new \RuntimeException('This order is not eligible for payment.');
        }

        $orderId = (int)$order['id'];
        $orderPaise = $rawTotalPaise;
        $txModel = new PaymentTransactionModel();
        $orderModel = new OrderModel();

        // Check if this order already has a settled transaction (paid / partially_refunded / refunded)
        try {
            $settledTx = $txModel->getLatestSettledByOrderId($orderId);
        } catch (\Throwable $dbEx) {
            $this->logPaymentEvent('error', [
                'order_id'       => $orderId,
                'event_type'     => 'order_create_db_error',
                'payment_status' => (string)($order['payment_status'] ?? 'pending'),
                'error_category' => 'database_error',
                'error_detail'   => $this->formatSafeErrorDetail($dbEx),
            ]);
            throw new \RuntimeException('Database error while checking payment status.', 0, $dbEx);
        }
        if (in_array((string)($order['payment_status'] ?? ''), ['paid', 'partially_refunded', 'refunded'], true) || $settledTx !== null) {
            return [
                'already_paid'       => true,
                'gateway_order_id'   => (string)($settledTx['gateway_order_id'] ?? ''),
                'payment_session_id' => (string)($settledTx['payment_session_id'] ?? ''),
            ];
        }

        // Concurrency & session hygiene: check latest pending attempt with Cashfree even when forcing retry
        $latestTx = $txModel->getLatestByOrderId($orderId);
        if ($latestTx && ($latestTx['status'] ?? '') === 'pending' && !empty($latestTx['gateway_order_id'])) {
            try {
                $existing = $this->fetchOrder((string)$latestTx['gateway_order_id']);
                if ($existing !== null) {
                    $status = strtoupper((string)$existing->getOrderStatus());
                    $existingPaise = $this->toPaise((string)$existing->getOrderAmount());
                    $expiryStr = method_exists($existing, 'getOrderExpiryTime') ? (string)$existing->getOrderExpiryTime() : '';
                    $isNotExpired = ($expiryStr === '' || strtotime($expiryStr) === false || strtotime($expiryStr) > (time() + 60));

                    if ($status === 'PAID') {
                        // Concurrently paid in another tab/webhook — sync instead of opening a second Cashfree attempt
                        $this->verifyAndSyncOrder($order, (string)$latestTx['gateway_order_id']);
                        return [
                            'already_paid'       => true,
                            'gateway_order_id'   => (string)$latestTx['gateway_order_id'],
                            'payment_session_id' => (string)$existing->getPaymentSessionId(),
                        ];
                    }
                    if (!$forceNew && $status === 'ACTIVE' && $isNotExpired && $existingPaise === $orderPaise && $existing->getPaymentSessionId()) {
                        return [
                            'already_paid'       => false,
                            'gateway_order_id'   => (string)$latestTx['gateway_order_id'],
                            'payment_session_id' => (string)$existing->getPaymentSessionId(),
                        ];
                    }
                    // If expired/invalid/terminal on Cashfree, mark old pending transaction before creating a new attempt
                    if ($status !== 'ACTIVE' || !$isNotExpired) {
                        $txModel->recordOrUpdateByGatewayOrder((string)$latestTx['gateway_order_id'], [
                            'order_id'       => $orderId,
                            'gateway'        => 'cashfree',
                            'status'         => in_array($status, ['TERMINATED', 'CANCELLED'], true) ? 'cancelled' : 'failed',
                            'response_code'  => $isNotExpired ? $status : 'EXPIRED',
                            'failure_reason' => 'Previous payment session expired or closed.',
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                log_message('info', 'Cashfree existing session check skipped: ' . $this->safeErrorMessage($e));
            }
        }

        $client = $this->buildClient();
        $gatewayOrderId = $this->generateGatewayOrderId((string)$order['order_number']);
        $decimalAmount = $this->paiseToDecimalString($orderPaise);

        $digits = preg_replace('/\D+/', '', (string)($order['customer_phone'] ?? ''));
        $phone = strlen($digits) >= 10 ? substr($digits, -10) : '9999999999';

        $customerId = !empty($order['customer_id'])
            ? 'cust_' . (int)$order['customer_id']
            : 'guest_' . substr(md5(strtolower((string)$order['customer_email'])), 0, 12);

        $customerName = trim(preg_replace('/\s+/', ' ', (string)($order['customer_name'] ?? 'Customer')));
        if (strlen($customerName) < 2) {
            $customerName = 'Okina Craft Customer';
        }

        $customerClass = self::SDK_CUSTOMER_CLASS;
        $metaClass     = self::SDK_META_CLASS;
        $requestClass  = self::SDK_REQUEST_CLASS;

        $customerDetails = new $customerClass();
        $customerDetails->setCustomerId($customerId);
        $customerDetails->setCustomerPhone($phone);
        $customerDetails->setCustomerEmail((string)$order['customer_email']);
        $customerDetails->setCustomerName(substr($customerName, 0, 100));

        $orderMeta = new $metaClass();
        $returnUrl = $this->buildHttpsCallbackUrl('/payment/cashfree/return') . '?order_id={order_id}';
        $orderMeta->setReturnUrl($returnUrl);

        $webhookUrl = $this->buildHttpsCallbackUrl('/webhooks/cashfree');
        if (str_starts_with($webhookUrl, 'https://')) {
            $orderMeta->setNotifyUrl($webhookUrl);
        }

        $request = new $requestClass();
        $request->setOrderId($gatewayOrderId);
        $request->setOrderAmount((float)$decimalAmount);
        $request->setOrderCurrency('INR');
        $request->setCustomerDetails($customerDetails);
        $request->setOrderMeta($orderMeta);
        $request->setOrderNote('Order #' . (string)$order['order_number']);

        try {
            [$orderEntity] = $client->PGCreateOrder($request, null, null, $this->buildHttpClient());
        } catch (\Throwable $e) {
            $errInfo = $this->classifyError($e);
            $safeDetail = $this->formatSafeErrorDetail($e);
            $txId = null;
            try {
                $txId = $txModel->recordOrUpdateByGatewayOrder($gatewayOrderId, [
                    'order_id'       => $orderId,
                    'gateway'        => 'cashfree',
                    'amount'         => $decimalAmount,
                    'currency'       => 'INR',
                    'status'         => 'failed',
                    'response_code'  => $errInfo['code'],
                    'failure_reason' => $safeDetail !== '' ? $safeDetail : 'Gateway order creation failed',
                ]);
            } catch (\Throwable $dbEx) {
                $this->logPaymentEvent('error', [
                    'order_id'         => $orderId,
                    'gateway_order_id' => $gatewayOrderId,
                    'event_type'       => 'create_order',
                    'payment_status'   => 'failed',
                    'api_status_code'  => $errInfo['http_code'],
                    'error_category'   => 'database_error',
                    'error_detail'     => $this->formatSafeErrorDetail($dbEx),
                ]);
            }
            $this->logPaymentEvent('error', [
                'order_id'         => $orderId,
                'tx_id'            => $txId,
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => 'create_order',
                'payment_status'   => 'failed',
                'api_status_code'  => $errInfo['http_code'],
                'error_category'   => $errInfo['category'],
                'error_detail'     => $safeDetail,
            ]);
            throw new \RuntimeException(
                $errInfo['category'] === 'network_timeout'
                    ? 'Payment gateway connection timed out. Please retry.'
                    : 'Payment gateway could not initiate your order. Please retry.',
                0,
                $e
            );
        }

        if (!is_object($orderEntity) || !method_exists($orderEntity, 'getPaymentSessionId') || !$orderEntity->getPaymentSessionId()) {
            $txId = null;
            try {
                $txId = $txModel->recordOrUpdateByGatewayOrder($gatewayOrderId, [
                    'order_id'       => $orderId,
                    'gateway'        => 'cashfree',
                    'amount'         => $decimalAmount,
                    'currency'       => 'INR',
                    'status'         => 'failed',
                    'response_code'  => 'INVALID_RESPONSE',
                    'failure_reason' => 'Gateway did not return payment_session_id.',
                ]);
            } catch (\Throwable) {
            }
            $this->logPaymentEvent('error', [
                'order_id'         => $orderId,
                'tx_id'            => $txId,
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => 'create_order',
                'payment_status'   => 'failed',
                'api_status_code'  => 502,
                'error_category'   => 'invalid_response',
                'error_detail'     => 'Gateway did not return payment_session_id.',
            ]);
            throw new \RuntimeException('Gateway returned an invalid checkout response. Please retry.');
        }

        $sessionId = (string)$orderEntity->getPaymentSessionId();
        $cfStatus = strtoupper((string)($orderEntity->getOrderStatus() ?: 'ACTIVE'));

        try {
            $txId = $txModel->recordOrUpdateByGatewayOrder($gatewayOrderId, [
                'order_id'           => $orderId,
                'gateway'            => 'cashfree',
                'payment_session_id' => $sessionId,
                'amount'             => $decimalAmount,
                'currency'           => 'INR',
                'status'             => 'pending',
                'response_code'      => $cfStatus,
            ]);

            $orderModel->update($orderId, [
                'payment_method' => 'cashfree',
                'payment_status' => 'pending',
                'updated_at'     => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $dbEx) {
            $this->logPaymentEvent('error', [
                'order_id'         => $orderId,
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => 'create_order',
                'payment_status'   => 'pending',
                'api_status_code'  => 200,
                'error_category'   => 'database_error',
                'error_detail'     => $this->formatSafeErrorDetail($dbEx),
            ]);
            throw new \RuntimeException('Database error while saving payment attempt.', 0, $dbEx);
        }

        $this->logPaymentEvent('info', [
            'order_id'         => $orderId,
            'tx_id'            => $txId,
            'gateway_order_id' => $gatewayOrderId,
            'event_type'       => 'create_order',
            'payment_status'   => 'pending',
            'api_status_code'  => 200,
            'error_category'   => 'none',
        ]);

        return [
            'already_paid'       => false,
            'gateway_order_id'   => $gatewayOrderId,
            'payment_session_id' => $sessionId,
        ];
    }

    /**
     * Authoritative server-side verification via Cashfree PGFetchOrder + PGOrderFetchPayments.
     */
    public function verifyAndSyncOrder(array $order, ?string $specificGatewayOrderId = null): array
    {
        $orderId = (int)$order['id'];
        $txModel = new PaymentTransactionModel();
        $orderModel = new OrderModel();

        $targetTx = $specificGatewayOrderId
            ? $txModel->findByGatewayOrderId($specificGatewayOrderId)
            : $txModel->getLatestByOrderId($orderId);

        $gatewayOrderId = trim((string)($specificGatewayOrderId ?: ($targetTx['gateway_order_id'] ?? '')));
        if ($gatewayOrderId === '') {
            return [
                'ok'      => false,
                'paid'    => false,
                'pending' => false,
                'failed'  => true,
                'message' => 'Missing gateway reference for this order.',
            ];
        }

        try {
            $cfOrder = $this->fetchOrder($gatewayOrderId);
        } catch (\Throwable $e) {
            $errInfo = $this->classifyError($e);
            $this->logPaymentEvent('error', [
                'order_id'         => $orderId,
                'tx_id'            => $targetTx ? (int)$targetTx['id'] : null,
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => 'verify_sync',
                'payment_status'   => (string)($order['payment_status'] ?? 'pending'),
                'api_status_code'  => $errInfo['http_code'],
                'error_category'   => $errInfo['category'],
                'error_detail'     => $this->formatSafeErrorDetail($e),
            ]);
            throw $e;
        }
        if ($cfOrder === null) {
            $this->logPaymentEvent('warning', [
                'order_id'         => $orderId,
                'tx_id'            => $targetTx ? (int)$targetTx['id'] : null,
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => 'verify_sync',
                'payment_status'   => (string)($order['payment_status'] ?? 'pending'),
                'api_status_code'  => 502,
                'error_category'   => 'invalid_response',
            ]);
            return [
                'ok'      => false,
                'paid'    => false,
                'pending' => false,
                'failed'  => true,
                'message' => 'Unable to fetch order status from Cashfree.',
            ];
        }

        $cfOrderIdReturned = trim((string)(method_exists($cfOrder, 'getOrderId') ? $cfOrder->getOrderId() : $gatewayOrderId));
        $cfStatus = strtoupper((string)$cfOrder->getOrderStatus());
        $cfCurrency = strtoupper(trim((string)(method_exists($cfOrder, 'getOrderCurrency') ? $cfOrder->getOrderCurrency() : 'INR')));
        $expectedCurrency = strtoupper(trim((string)($targetTx['currency'] ?? 'INR')));
        $cfAmountStr = (string)$cfOrder->getOrderAmount();
        $cfPaise = $this->toPaise($cfAmountStr);
        $orderPaise = $this->toPaise((string)$order['total']);

        $payments = [];
        try {
            $payments = $this->fetchPayments($gatewayOrderId);
        } catch (\Throwable $e) {
            log_message('warning', 'Cashfree PGOrderFetchPayments warning: ' . $this->safeErrorMessage($e));
        }

        $successPaymentId = '';
        $latestPaymentId = '';
        $paymentGroup = '';
        $responseCode = $cfStatus;
        $failureReason = '';
        $attemptStatus = null;

        foreach ($payments as $p) {
            if (!is_object($p) || !method_exists($p, 'getPaymentStatus')) {
                continue;
            }
            $pStatus = strtoupper((string)$p->getPaymentStatus());
            if ($pStatus === 'SUCCESS') {
                $successPaymentId = (string)$p->getCfPaymentId();
                $paymentGroup = method_exists($p, 'getPaymentGroup') ? (string)$p->getPaymentGroup() : '';
                $responseCode = 'SUCCESS';
                $attemptStatus = 'SUCCESS';
                $failureReason = '';
                break;
            }
            if ($latestPaymentId === '' && method_exists($p, 'getCfPaymentId')) {
                $latestPaymentId = (string)$p->getCfPaymentId();
            }
            if ($paymentGroup === '' && method_exists($p, 'getPaymentGroup')) {
                $paymentGroup = (string)$p->getPaymentGroup();
            }

            $errDetails = method_exists($p, 'getErrorDetails') ? $p->getErrorDetails() : null;
            $errDesc = is_object($errDetails) && method_exists($errDetails, 'getErrorDescription')
                ? (string)$errDetails->getErrorDescription()
                : '';
            $errCode = is_object($errDetails) && method_exists($errDetails, 'getErrorCode')
                ? (string)$errDetails->getErrorCode()
                : '';

            if (in_array($pStatus, ['PENDING', 'INCOMPLETE', 'FLAGGED', 'NOT_ATTEMPTED'], true)) {
                $attemptStatus = $pStatus;
                $responseCode = $errCode !== '' ? $errCode : $pStatus;
                if ($failureReason === '') {
                    $failureReason = (string)($p->getPaymentMessage() ?: 'Payment is awaiting bank/UPI confirmation.');
                }
            } elseif (in_array($pStatus, ['FAILED', 'USER_DROPPED', 'CANCELLED', 'VOID'], true)) {
                if ($attemptStatus === null) {
                    $attemptStatus = $pStatus;
                    $responseCode = $errCode !== '' ? $errCode : $pStatus;
                }
                if ($failureReason === '') {
                    $failureReason = substr(trim($errDesc ?: (string)($p->getPaymentMessage() ?: $pStatus)), 0, 250);
                }
            }
        }

        $refundedPaise = 0;
        if ($cfStatus === 'PAID') {
            try {
                foreach ($this->fetchRefunds($gatewayOrderId) as $r) {
                    if (is_object($r) && method_exists($r, 'getRefundStatus') && strtoupper((string)$r->getRefundStatus()) === 'SUCCESS') {
                        $refundedPaise += $this->toPaise((string)$r->getRefundAmount());
                    }
                }
            } catch (\Throwable $e) {
                log_message('warning', 'Cashfree PGOrderFetchRefunds warning: ' . $this->safeErrorMessage($e));
            }
        }

        $settledAttempt = $txModel->getLatestSettledByOrderId($orderId);
        $wasSettled = in_array((string)($order['payment_status'] ?? ''), ['paid', 'partially_refunded', 'refunded'], true)
            || ($settledAttempt !== null);
        $orderIdMatches = ($cfOrderIdReturned === $gatewayOrderId);
        $currencyMatches = ($cfCurrency === $expectedCurrency && $cfCurrency === 'INR');
        $amountMatches = ($cfPaise === $orderPaise);
        $normalized = $this->normalizeStatus($cfStatus, $attemptStatus, $refundedPaise, $cfPaise);
        $resolvedPaymentId = $successPaymentId !== '' ? $successPaymentId : $latestPaymentId;

        if (in_array($normalized, ['paid', 'partially_refunded', 'refunded'], true) && $cfStatus === 'PAID' && $orderIdMatches && $currencyMatches && $amountMatches) {
            $txId = $txModel->recordOrUpdateByGatewayOrder($gatewayOrderId, [
                'order_id'           => $orderId,
                'gateway'            => 'cashfree',
                'gateway_payment_id' => $resolvedPaymentId !== '' ? $resolvedPaymentId : null,
                'amount'             => $this->paiseToDecimalString($cfPaise),
                'currency'           => 'INR',
                'status'             => $normalized,
                'payment_method'     => $paymentGroup !== '' ? strtolower($paymentGroup) : null,
                'response_code'      => strtoupper($normalized),
                'failure_reason'     => null,
            ]);

            // Atomic compare-and-swap prevents concurrent return/webhook requests from triggering paid transitions twice
            $db = \Config\Database::connect();
            $newlyPaid = false;
            if ($normalized === 'paid') {
                $db->table('orders')
                    ->where('id', $orderId)
                    ->whereNotIn('payment_status', ['paid', 'partially_refunded', 'refunded'])
                    ->update([
                        'payment_method' => 'cashfree',
                        'payment_status' => 'paid',
                        'updated_at'     => date('Y-m-d H:i:s'),
                    ]);
                $newlyPaid = ($db->affectedRows() === 1);
            } else {
                // Refund transition ('partially_refunded' or 'refunded') keeps fulfilment untouched
                $orderModel->update($orderId, [
                    'payment_method' => 'cashfree',
                    'payment_status' => $normalized,
                    'updated_at'     => date('Y-m-d H:i:s'),
                ]);
            }

            $this->logPaymentEvent('info', [
                'order_id'         => $orderId,
                'tx_id'            => $txId,
                'gateway_order_id' => $gatewayOrderId,
                'event_type'       => 'verify_sync',
                'payment_status'   => $normalized,
                'api_status_code'  => 200,
                'error_category'   => ($normalized === 'paid' && !$newlyPaid) ? 'duplicate_request' : 'none',
            ]);

            return [
                'ok'                 => true,
                'paid'               => true,
                'newly_paid'         => $newlyPaid,
                'pending'            => false,
                'failed'             => false,
                'cancelled'          => false,
                'gateway_order_id'   => $gatewayOrderId,
                'gateway_payment_id' => $resolvedPaymentId,
                'payment_status'     => $normalized,
                'status'             => strtoupper($normalized),
                'message'            => $normalized === 'paid' ? 'Payment verified.' : 'Refund status synced (' . $normalized . ').',
            ];
        }

        $isCancelled = ($normalized === 'cancelled');
        $isTerminalFail = ($normalized === 'failed');
        $isPending = !$isTerminalFail && !$isCancelled;
        $txStatus = $isCancelled ? 'cancelled' : ($isTerminalFail ? 'failed' : 'pending');

        if (!$orderIdMatches && $cfStatus === 'PAID') {
            $txStatus = 'failed';
            $isTerminalFail = true;
            $isCancelled = false;
            $responseCode = 'ORDER_ID_MISMATCH';
            $failureReason = 'Verified gateway order ID did not match transaction reference.';
        } elseif (!$currencyMatches && $cfStatus === 'PAID') {
            $txStatus = 'failed';
            $isTerminalFail = true;
            $isCancelled = false;
            $responseCode = 'CURRENCY_MISMATCH';
            $failureReason = 'Verified gateway currency did not match INR.';
        } elseif (!$amountMatches && $cfStatus === 'PAID') {
            $txStatus = 'failed';
            $isTerminalFail = true;
            $isCancelled = false;
            $responseCode = 'AMOUNT_MISMATCH';
            $failureReason = 'Verified gateway amount did not match order total.';
        } elseif ($failureReason === '' && ($isTerminalFail || $isCancelled)) {
            $failureReason = $isCancelled ? 'Payment was cancelled by customer.' : ($cfStatus === 'EXPIRED' ? 'Payment session expired.' : 'Payment was not completed.');
        }

        $txId = $txModel->recordOrUpdateByGatewayOrder($gatewayOrderId, [
            'order_id'           => $orderId,
            'gateway'            => 'cashfree',
            'gateway_payment_id' => $resolvedPaymentId !== '' ? $resolvedPaymentId : null,
            'amount'             => $this->paiseToDecimalString($cfPaise > 0 ? $cfPaise : $orderPaise),
            'currency'           => 'INR',
            'status'             => $txStatus,
            'payment_method'     => $paymentGroup !== '' ? strtolower($paymentGroup) : null,
            'response_code'      => substr($responseCode, 0, 64),
            'failure_reason'     => $failureReason !== '' ? $this->sanitizeSensitiveText($failureReason) : null,
        ]);

        $errCategory = 'none';
        if ($responseCode === 'AMOUNT_MISMATCH') $errCategory = 'amount_mismatch';
        elseif ($responseCode === 'CURRENCY_MISMATCH') $errCategory = 'currency_mismatch';
        elseif ($responseCode === 'ORDER_ID_MISMATCH') $errCategory = 'invalid_response';
        elseif ($isTerminalFail) $errCategory = 'gateway_payment_failed';

        $this->logPaymentEvent('info', [
            'order_id'         => $orderId,
            'tx_id'            => $txId,
            'gateway_order_id' => $gatewayOrderId,
            'event_type'       => 'verify_sync',
            'payment_status'   => $wasSettled ? (string)($order['payment_status'] ?? 'paid') : $txStatus,
            'api_status_code'  => 200,
            'error_category'   => $wasSettled ? 'duplicate_request' : $errCategory,
        ]);

        if ($wasSettled) {
            // A settled attempt already paid/refunded this order — never downgrade orders.payment_status
            return [
                'ok'                 => true,
                'paid'               => true,
                'newly_paid'         => false,
                'pending'            => false,
                'failed'             => false,
                'cancelled'          => false,
                'gateway_order_id'   => $settledAttempt['gateway_order_id'] ?? $gatewayOrderId,
                'gateway_payment_id' => $settledAttempt['gateway_payment_id'] ?? '',
                'payment_status'     => (string)($order['payment_status'] ?: ($settledAttempt['status'] ?? 'paid')),
                'status'             => strtoupper((string)($order['payment_status'] ?: 'PAID')),
                'message'            => 'Order payment is already settled.',
            ];
        }

        // Only update orders.payment_status based on the latest attempt for this order
        $latestTx = $txModel->getLatestByOrderId($orderId);
        $effectiveOrderPayStatus = $latestTx ? (string)$latestTx['status'] : $txStatus;

        $orderModel->update($orderId, [
            'payment_status' => $effectiveOrderPayStatus,
            'updated_at'     => date('Y-m-d H:i:s'),
        ]);

        return [
            'ok'               => true,
            'paid'             => false,
            'pending'          => $isPending,
            'failed'           => $isTerminalFail,
            'cancelled'        => $isCancelled,
            'gateway_order_id' => $gatewayOrderId,
            'payment_status'   => $effectiveOrderPayStatus,
            'status'           => $cfStatus,
            'message'          => $failureReason !== '' ? $failureReason : 'Payment was not completed.',
        ];
    }

    /**
     * Validate webhook timestamp freshness against configurable tolerance (seconds).
     * Supports Unix seconds (10 digits) and milliseconds (13 digits).
     */
    public function isWebhookTimestampFresh(string $timestamp, ?int $now = null): bool
    {
        $ts = trim($timestamp);
        if ($ts === '' || !ctype_digit($ts)) {
            return false;
        }
        $rawVal = (int)$ts;
        $tsSeconds = strlen($ts) >= 13 ? intdiv($rawVal, 1000) : $rawVal;
        if ($tsSeconds <= 0) {
            return false;
        }
        $refNow = $now ?? time();
        return abs($refNow - $tsSeconds) <= $this->getWebhookToleranceSeconds();
    }

    /**
     * Verify Cashfree webhook HMAC-SHA256 signature using SDK helper.
     */
    public function verifyWebhookSignature(string $signature, string $rawBody, string $timestamp): object
    {
        $client = $this->buildClient();
        return $client->PGVerifyWebhookSignature($signature, $rawBody, $timestamp);
    }

    public function sendPaidConfirmationEmail(array $order, ?string $transactionId = null): void
    {
        if (empty($order['customer_email'])) {
            return;
        }
        try {
            $storeName = store_setting('store_name', 'Okina Craft');
            if ($transactionId === null) {
                $paidTx = (new PaymentTransactionModel())->getLatestPaidByOrderId((int)$order['id']);
                $transactionId = $paidTx['gateway_payment_id'] ?? null;
            }
            $items = (new OrderItemModel())->where('order_id', (int)$order['id'])->findAll();
            $lines = [
                "Hi {$order['customer_name']},",
                "",
                "Thank you! We have received your online payment for Order #{$order['order_number']}.",
                "Amount Paid: " . money_clean_inr((float)$order['total']),
                !empty($transactionId) ? "Transaction ID: {$transactionId}" : "",
                "",
                "Items:",
            ];
            foreach ($items as $it) {
                $lines[] = "- {$it['product_title']} (Qty: {$it['quantity']}) - " . money_clean_inr((float)$it['line_total']);
            }
            $lines[] = "";
            $lines[] = "Track your order anytime at: " . base_url('/account');
            $lines[] = "Regards,\n{$storeName}";

            send_store_email(
                (string)$order['customer_email'],
                "Payment Confirmed — Order #{$order['order_number']} | {$storeName}",
                implode("\n", array_filter($lines, static fn($l) => $l !== null))
            );
        } catch (\Throwable $e) {
            log_message('error', 'Order paid confirmation email failed: ' . $e->getMessage());
        }
    }

    private function buildHttpsCallbackUrl(string $path): string
    {
        $url = base_url($path);
        $isLocal = str_contains($url, 'localhost') || str_contains($url, '127.0.0.1');
        if (!$isLocal && str_starts_with($url, 'http://')) {
            return 'https://' . substr($url, 7);
        }
        return $url;
    }

    /**
     * Structured, sanitized payment log entry without sensitive tokens, secrets, headers, or PAN/CVV/OTP.
     */
    public function logPaymentEvent(string $level, array $fields): void
    {
        $record = [
            'order_id'         => $fields['order_id'] ?? null,
            'tx_id'            => $fields['tx_id'] ?? null,
            'gateway_order_id' => $fields['gateway_order_id'] ?? null,
            'event_type'       => (string)($fields['event_type'] ?? 'payment_event'),
            'payment_status'   => $fields['payment_status'] ?? null,
            'api_status_code'  => $fields['api_status_code'] ?? null,
            'error_category'   => (string)($fields['error_category'] ?? 'none'),
            'timestamp'        => gmdate('c'),
        ];
        if (!empty($fields['error_detail'])) {
            $cleanDetail = trim((string)preg_replace('/\s+/', ' ', $this->sanitizeSensitiveText((string)$fields['error_detail'])));
            if ($cleanDetail !== '') {
                $record['error_detail'] = substr($cleanDetail, 0, 160);
            }
        }

        $safeJson = $this->sanitizeSensitiveText((string)json_encode($record, JSON_UNESCAPED_SLASHES));
        log_message($level, 'PAYMENT_AUDIT ' . $safeJson);
    }

    public function formatSafeErrorDetail(\Throwable $e): string
    {
        $raw = trim((string)$e->getMessage());
        if ($raw === '') {
            return substr(get_class($e), 0, 160);
        }

        // Summarize API JSON error payload if present rather than dumping complete raw responses
        $summary = $raw;
        $jsonStart = strpos($raw, '{');
        if ($jsonStart !== false) {
            $prefix = trim((string)preg_replace('/\s+/', ' ', substr($raw, 0, $jsonStart)));
            $decoded = json_decode(substr($raw, $jsonStart), true);
            if (is_array($decoded) && (!empty($decoded['message']) || !empty($decoded['code']) || !empty($decoded['type']))) {
                $parts = array_filter([
                    !empty($decoded['type']) ? (string)$decoded['type'] : '',
                    !empty($decoded['code']) ? (string)$decoded['code'] : '',
                    !empty($decoded['message']) ? (string)$decoded['message'] : '',
                ]);
                $summary = ($prefix !== '' ? $prefix . ' ' : '') . implode(': ', $parts);
            } else {
                $summary = $prefix !== '' ? $prefix : $raw;
            }
        }

        $clean = trim((string)preg_replace('/\s+/', ' ', $this->sanitizeSensitiveText($summary)));
        return substr($clean, 0, 160);
    }

    public function sanitizeSensitiveText(string $text): string
    {
        if ($this->secretKey !== '') {
            $text = str_replace($this->secretKey, '[REDACTED_SECRET]', $text);
        }
        if ($this->appId !== '') {
            $text = str_replace($this->appId, '[REDACTED_APP_ID]', $text);
        }
        $patterns = [
            '/\bsession_[A-Za-z0-9_-]{8,}\b/' => '[REDACTED_SESSION]',
            '/\b(customer_phone|customer_name|customer_email|customer_id|payment_session_id|x-client-secret|x-client-id|x-webhook-signature|authorization)\b(["\']?\s*[:=]\s*["\']?)([^"\',}\s\]]+)/i' => '$1$2[REDACTED]',
            '/\bBearer\s+[A-Za-z0-9._-]+\b/i' => 'Bearer [REDACTED]',
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i' => '[EMAIL_REDACTED]',
            '/\b(?:\d[ -]?){10,19}\b/' => '[REDACTED_NUM]',
            '/\b(cvv|cvc|otp)\s*[:=]\s*\d{3,8}\b/i' => '$1=[REDACTED]',
        ];
        foreach ($patterns as $regex => $replacement) {
            $text = preg_replace($regex, $replacement, $text) ?? $text;
        }
        return $text;
    }

    /**
     * @return array{category:string, http_code:int, code:string}
     */
    public function classifyError(\Throwable $e): array
    {
        if ($e instanceof \TypeError || $e instanceof \Error) {
            return ['category' => 'sdk_type_error', 'http_code' => 500, 'code' => 'SDK_TYPE_ERROR'];
        }

        $msg = strtolower($e->getMessage());
        $code = (int)$e->getCode();

        if ($code >= 400 && $code < 500) {
            return ['category' => 'gateway_api_error', 'http_code' => $code, 'code' => 'HTTP_' . $code];
        }
        if (
            str_contains($msg, 'timed out')
            || str_contains($msg, 'timeout')
            || str_contains($msg, 'curl error 28')
            || str_contains($msg, 'could not resolve')
            || str_contains($msg, 'connect')
        ) {
            return ['category' => 'network_timeout', 'http_code' => $code > 0 ? $code : 504, 'code' => 'NETWORK_TIMEOUT'];
        }
        if (str_contains($msg, 'sql') || str_contains($msg, 'database') || str_contains($msg, 'no such table') || str_contains($msg, 'unable to prepare')) {
            return ['category' => 'database_error', 'http_code' => 500, 'code' => 'DB_ERROR'];
        }
        if ($code >= 500 && $code < 600) {
            return ['category' => 'gateway_api_error', 'http_code' => $code, 'code' => 'HTTP_' . $code];
        }
        return ['category' => 'gateway_api_error', 'http_code' => 502, 'code' => 'GATEWAY_ERROR'];
    }

    private function safeErrorMessage(\Throwable $e): string
    {
        return $this->sanitizeSensitiveText($e->getMessage());
    }
}
