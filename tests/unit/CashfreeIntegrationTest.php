<?php

use App\Controllers\Webhooks\CashfreeWebhookController;
use App\Libraries\CashfreeService;
use App\Libraries\CatalogService;
use App\Models\OrderModel;
use App\Models\PaymentTransactionModel;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Cashfree as CashfreeConfig;
use Config\Services;

/**
 * Automated unit & integration tests for Cashfree configuration,
 * order creation, payment verification, webhooks, and retries.
 *
 * @method void assertFalse(mixed $condition, string $message = '')
 * @method void assertTrue(mixed $condition, string $message = '')
 * @method void assertSame(mixed $expected, mixed $actual, string $message = '')
 * @method void assertNotSame(mixed $expected, mixed $actual, string $message = '')
 * @method void assertNotNull(mixed $actual, string $message = '')
 * @method void assertIsArray(mixed $actual, string $message = '')
 * @method void assertIsObject(mixed $actual, string $message = '')
 * @method void assertCount(int $expectedCount, \Countable|iterable $haystack, string $message = '')
 * @method void assertLessThanOrEqual(mixed $expected, mixed $actual, string $message = '')
 * @method void assertFileExists(string $filename, string $message = '')
 * @method void assertContains(mixed $needle, iterable $haystack, string $message = '')
 * @method void assertNotContains(mixed $needle, iterable $haystack, string $message = '')
 * @method void assertMatchesRegularExpression(string $pattern, string $string, string $message = '')
 * @method void assertStringStartsWith(string $prefix, string $string, string $message = '')
 * @method void assertStringContainsString(string $needle, string $haystack, string $message = '')
 * @method void assertStringNotContainsString(string $needle, string $haystack, string $message = '')
 * @method void expectException(string $exception)
 * @method void expectExceptionMessage(string $message)
 * @method never fail(string $message = '')
 *
 * @internal
 */
final class CashfreeIntegrationTest extends CIUnitTestCase
{
    private static bool $schemaInitialized = false;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::initSchema();
    }

    private static function initSchema(): void
    {
        if (self::$schemaInitialized) {
            return;
        }
        $db = \Config\Database::connect('tests');
        if (!$db->tableExists('orders')) {
            foreach ([
                APPPATH . 'Database/Migrations/2026_01_01_000001_CreateStoreTables.php' => \App\Database\Migrations\CreateStoreTables::class,
                APPPATH . 'Database/Migrations/2026_01_02_000001_AddGstColumns.php' => \App\Database\Migrations\AddGstColumns::class,
                APPPATH . 'Database/Migrations/2026_01_03_000001_CreateCustomerAndWishlistTables.php' => \App\Database\Migrations\CreateCustomerAndWishlistTables::class,
                APPPATH . 'Database/Migrations/2026_01_09_000001_CreateSavedCartsTable.php' => \App\Database\Migrations\CreateSavedCartsTable::class,
                APPPATH . 'Database/Migrations/2026_01_10_000001_AddGstDetailsToOrders.php' => \App\Database\Migrations\AddGstDetailsToOrders::class,
                APPPATH . 'Database/Migrations/2026_01_12_000001_CreatePaymentTransactions.php' => \App\Database\Migrations\CreatePaymentTransactions::class,
                APPPATH . 'Database/Migrations/2026_01_13_000001_CreatePaymentWebhookEvents.php' => \App\Database\Migrations\CreatePaymentWebhookEvents::class,
                APPPATH . 'Database/Migrations/2026_01_14_000001_AddPaymentPerformanceIndexes.php' => \App\Database\Migrations\AddPaymentPerformanceIndexes::class,
            ] as $file => $cls) {
                require_once $file;
                (new $cls())->up();
            }
            $db->table('products')->insert([
                'handle' => 'test-tee', 'title' => 'Test Tee', 'price' => 549.00,
                'status' => 'active', 'free_delivery' => 1, 'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        CatalogService::ensureBootstrapped();
        self::$schemaInitialized = true;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setEnv('sandbox', 'TEST_APP_ID', 'TEST_SECRET_KEY', '2025-01-01', 'true');
        $db = \Config\Database::connect('tests');
        $db->table('payment_webhook_events')->truncate();
        $db->table('payment_transactions')->truncate();
        $db->table('order_items')->truncate();
        $db->table('orders')->truncate();
    }

    private function setEnv(string $env, string $appId, string $secret, string $apiVer = '2025-01-01', string $enabled = 'true'): void
    {
        $_ENV['CASHFREE_ENV'] = $env;
        $_ENV['CASHFREE_APP_ID'] = $appId;
        $_ENV['CASHFREE_SECRET_KEY'] = $secret;
        $_ENV['CASHFREE_API_VERSION'] = $apiVer;
        $_ENV['CASHFREE_ENABLED'] = $enabled;
        putenv('CASHFREE_ENV=' . $env);
        putenv('CASHFREE_APP_ID=' . $appId);
        putenv('CASHFREE_SECRET_KEY=' . $secret);
        putenv('CASHFREE_API_VERSION=' . $apiVer);
        putenv('CASHFREE_ENABLED=' . $enabled);
    }

    /**
     * @return array<string, mixed>
     */
    private function seedOrder(string $total = '1098.00', string $paymentStatus = 'pending', string $orderStatus = 'pending'): array
    {
        $orderModel = new OrderModel();
        $id = (int)$orderModel->insert([
            'customer_id'      => 10,
            'order_number'     => 'OC-2026/27-' . random_int(1000, 9999),
            'customer_name'    => 'Test Buyer',
            'customer_email'   => 'buyer@example.com',
            'customer_phone'   => '9876543210',
            'shipping_address' => '221B Baker Street',
            'shipping_city'    => 'Pune',
            'shipping_state'   => 'Maharashtra',
            'shipping_pincode' => '411001',
            'payment_method'   => 'cashfree',
            'payment_status'   => $paymentStatus,
            'order_status'     => $orderStatus,
            'subtotal'         => $total,
            'tax_amount'       => '0.00',
            'shipping_cost'    => '0.00',
            'total'            => $total,
            'created_at'       => date('Y-m-d H:i:s'),
            'updated_at'       => date('Y-m-d H:i:s'),
        ], true);
        return $this->findOrderRow($orderModel, $id);
    }

    /**
     * @return array<string, mixed>
     */
    private function findOrderRow(OrderModel $orderModel, int $orderId): array
    {
        $row = $orderModel->find($orderId);
        $this->assertIsArray($row);
        if (!is_array($row)) {
            $this->fail('Expected order array row for order ID ' . $orderId);
        }

        return $row;
    }

    /**
     * @return list<string>
     */
    private function listSqliteIndexes(\CodeIgniter\Database\BaseConnection $db, string $table): array
    {
        $query = $db->query("PRAGMA index_list('{$table}')");
        if (!is_object($query) || !method_exists($query, 'getResultArray')) {
            return [];
        }
        $rows = $query->getResultArray();
        return array_map(static fn(array $r): string => (string)($r['name'] ?? ''), $rows);
    }

    private function makeMockService(
        ?array $orderPayload = null,
        array $paymentsPayload = [],
        array $refundsPayload = [],
        ?array $createResponse = null,
        ?\Throwable $createException = null,
        ?\Throwable $fetchException = null
    ): CashfreeService {
        return new class($orderPayload, $paymentsPayload, $refundsPayload, $createResponse, $createException, $fetchException) extends CashfreeService {
            private ?array $orderPayload;
            private array $paymentsPayload;
            private array $refundsPayload;
            private ?array $createResponse;
            private ?\Throwable $createException;
            private ?\Throwable $fetchException;

            public function __construct(?array $o, array $p, array $r, ?array $cr, ?\Throwable $ce, ?\Throwable $fe = null)
            {
                parent::__construct(new CashfreeConfig());
                $this->orderPayload = $o;
                $this->paymentsPayload = $p;
                $this->refundsPayload = $r;
                $this->createResponse = $cr;
                $this->createException = $ce;
                $this->fetchException = $fe;
            }

            public function buildClient(): object
            {
                $resp = $this->createResponse;
                $ex = $this->createException;
                $real = parent::buildClient();
                return new class($real, $resp, $ex) {
                    private object $real;
                    private ?array $resp;
                    private ?\Throwable $ex;

                    public function __construct(object $real, ?array $resp, ?\Throwable $ex)
                    {
                        $this->real = $real;
                        $this->resp = $resp;
                        $this->ex = $ex;
                    }

                    public function PGCreateOrder($req)
                    {
                        if ($this->ex !== null) {
                            throw $this->ex;
                        }
                        $payload = $this->resp ?? [
                            'order_id'           => $req->getOrderId(),
                            'cf_order_id'        => 'cf_ord_' . random_int(100, 999),
                            'order_status'       => 'ACTIVE',
                            'payment_session_id' => 'session_mock_' . bin2hex(random_bytes(8)),
                        ];
                        $obj = json_decode((string)json_encode($payload));
                        $serializer = '\\Cashfree\\ObjectSerializer';
                        return [$serializer::deserialize($obj, '\\Cashfree\\Model\\OrderEntity', []), 200, []];
                    }

                    public function PGVerifyWebhookSignature($sig, $rawBody, $ts)
                    {
                        $verifyFn = [$this->real, 'PGVerifyWebhookSignature'];
                        return $verifyFn($sig, $rawBody, $ts);
                    }
                };
            }

            public function fetchOrder(string $gatewayOrderId): ?object
            {
                if ($this->fetchException !== null) {
                    throw $this->fetchException;
                }
                if ($this->orderPayload === null) {
                    return null;
                }
                $obj = json_decode((string)json_encode($this->orderPayload));
                $serializer = '\\Cashfree\\ObjectSerializer';
                return $serializer::deserialize($obj, '\\Cashfree\\Model\\OrderEntity', []);
            }

            public function fetchPayments(string $gatewayOrderId): array
            {
                $obj = json_decode((string)json_encode($this->paymentsPayload));
                $serializer = '\\Cashfree\\ObjectSerializer';
                return $serializer::deserialize($obj, '\\Cashfree\\Model\\PaymentEntity[]', []) ?: [];
            }

            public function fetchRefunds(string $gatewayOrderId): array
            {
                $obj = json_decode((string)json_encode($this->refundsPayload));
                $serializer = '\\Cashfree\\ObjectSerializer';
                return $serializer::deserialize($obj, '\\Cashfree\\Model\\RefundEntity[]', []) ?: [];
            }
        };
    }

    // ---- 1. CONFIGURATION TESTS ----

    public function testSandboxConfiguration(): void
    {
        $this->setEnv('sandbox', 'TEST_APP', 'TEST_SEC', '2025-01-01');
        $cfg = new CashfreeConfig();
        $svc = new CashfreeService($cfg);

        $this->assertFalse($svc->isProduction());
        $this->assertSame('sandbox', $svc->getJsMode());
        $this->assertSame(CashfreeConfig::SANDBOX_BASE_URL, $svc->getBaseUrl());
        $this->assertSame([], $cfg->validateMissing());
        $this->assertTrue($svc->isConfigured());
    }

    public function testProductionConfigurationSelection(): void
    {
        $this->setEnv('production', 'LIVE_APP', 'LIVE_SEC', '2025-01-01');
        $cfg = new CashfreeConfig();
        $svc = new CashfreeService($cfg);

        $this->assertTrue($svc->isProduction());
        $this->assertSame('production', $svc->getJsMode());
        $this->assertSame(CashfreeConfig::PRODUCTION_BASE_URL, $svc->getBaseUrl());
        $this->assertTrue($svc->isConfigured());
    }

    public function testMissingClientIdValidation(): void
    {
        $this->setEnv('sandbox', '', 'TEST_SEC', '2025-01-01', 'true');
        $cfg = new CashfreeConfig();
        $svc = new CashfreeService($cfg);

        $this->assertContains('CASHFREE_APP_ID', $cfg->validateMissing());
        $this->assertFalse($svc->isConfigured());
    }

    public function testMissingSecretKeyValidation(): void
    {
        $this->setEnv('sandbox', 'TEST_APP', '', '2025-01-01', 'true');
        $cfg = new CashfreeConfig();
        $svc = new CashfreeService($cfg);

        $this->assertContains('CASHFREE_SECRET_KEY', $cfg->validateMissing());
        $this->assertFalse($svc->isConfigured());
    }

    public function testInvalidApiVersionConfiguration(): void
    {
        $this->setEnv('sandbox', 'TEST_APP', 'TEST_SEC', 'bad-version', 'true');
        $cfg = new CashfreeConfig();
        $svc = new CashfreeService($cfg);

        $this->assertContains('CASHFREE_API_VERSION', $cfg->validateMissing());
        $this->assertContains('CASHFREE_API_VERSION', $svc->validateConfiguration());
        $this->assertFalse($svc->isConfigured());
    }

    public function testCredentialsLoadedOnlyFromEnvAndNotDatabase(): void
    {
        $settings = new \App\Models\SettingModel();
        $settings->setSetting('cashfree_enabled', '1');
        $settings->setSetting('cashfree_app_id', 'DB_FAKE_APP');
        $settings->setSetting('cashfree_secret_key', 'DB_FAKE_SECRET');

        // Empty .env credentials must NOT fall back to DB rows
        $this->setEnv('sandbox', '', '', '2025-01-01', 'true');
        $svc = new CashfreeService(new CashfreeConfig());
        $this->assertFalse($svc->isConfigured());
        $this->assertContains('CASHFREE_APP_ID', $svc->validateConfiguration());
        $this->assertContains('CASHFREE_SECRET_KEY', $svc->validateConfiguration());
    }

    // ---- 2. ORDER CREATION TESTS ----

    public function testCreateValidGatewayOrder(): void
    {
        $order = $this->seedOrder('1299.00');
        $svc = $this->makeMockService();
        $res = $svc->createGatewayOrder($order);

        $this->assertFalse($res['already_paid']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{3,45}$/', $res['gateway_order_id']);
        $this->assertStringStartsWith('session_mock_', $res['payment_session_id']);

        $tx = (new PaymentTransactionModel())->findByGatewayOrderId($res['gateway_order_id']);
        $this->assertIsArray($tx);
        if (!is_array($tx)) {
            $this->fail('Expected payment transaction row.');
        }
        $this->assertSame('pending', $tx['status']);
        $this->assertSame('1299.00', number_format((float)$tx['amount'], 2, '.', ''));
        $this->assertSame('INR', $tx['currency']);
    }

    public function testCreateGatewayOrderRejectsInvalidAmount(): void
    {
        $order = $this->seedOrder('0.00');
        $svc = $this->makeMockService();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('at least');
        $svc->createGatewayOrder($order);
    }

    public function testCreateGatewayOrderHandlesApiFailureAndPreservesLocalOrder(): void
    {
        $order = $this->seedOrder('1098.00');
        $svc = $this->makeMockService(
            null,
            [],
            [],
            null,
            new \RuntimeException('[500] Cashfree timeout using TEST_SECRET_KEY', 500)
        );

        try {
            $svc->createGatewayOrder($order);
            $this->fail('Expected RuntimeException on gateway failure.');
        } catch (\RuntimeException $ex) {
            $this->assertStringNotContainsString('TEST_SECRET_KEY', $ex->getMessage());
        }

        $orderModel = new OrderModel();
        $freshOrder = $this->findOrderRow($orderModel, (int)$order['id']);
        $this->assertSame('pending', $freshOrder['payment_status']);

        $tx = (new PaymentTransactionModel())->getLatestByOrderId((int)$order['id']);
        $this->assertIsArray($tx);
        if (!is_array($tx)) {
            $this->fail('Expected failed payment transaction row.');
        }
        $this->assertSame('failed', $tx['status']);
        $this->assertStringNotContainsString('TEST_SECRET_KEY', (string)$tx['failure_reason']);
    }

    public function testCreateGatewayOrderHandlesDatabaseFailureGracefully(): void
    {
        $order = $this->seedOrder('1098.00');
        $db = \Config\Database::connect('tests');
        $svc = $this->makeMockService();

        // Simulate missing table causing DB failure during transaction persistence
        $db->query('ALTER TABLE db_payment_transactions RENAME TO db_payment_transactions_tmp');
        try {
            $svc->createGatewayOrder($order);
            $this->fail('Expected RuntimeException on database error.');
        } catch (\RuntimeException $ex) {
            $this->assertStringContainsString('Database error', $ex->getMessage());
        } finally {
            $db->query('ALTER TABLE db_payment_transactions_tmp RENAME TO db_payment_transactions');
        }
    }

    // ---- 3. PAYMENT VERIFICATION TESTS ----

    public function testVerifySuccessfulPaymentKeepsFulfilmentIndependent(): void
    {
        $order = $this->seedOrder('1098.00');
        $gwId = 'GW_OK_1';
        (new PaymentTransactionModel())->insert([
            'order_id' => $order['id'], 'gateway' => 'cashfree', 'gateway_order_id' => $gwId,
            'amount' => '1098.00', 'currency' => 'INR', 'status' => 'pending',
        ]);

        $svc = $this->makeMockService(
            ['order_id' => $gwId, 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'PAID'],
            [['cf_payment_id' => 'cfp_ok', 'payment_status' => 'SUCCESS', 'payment_group' => 'upi']]
        );
        $sync = $svc->verifyAndSyncOrder($order, $gwId);

        $this->assertTrue($sync['paid']);
        $this->assertTrue($sync['newly_paid']);
        $orderModel = new OrderModel();
        $fresh = $this->findOrderRow($orderModel, (int)$order['id']);
        $this->assertSame('paid', $fresh['payment_status']);
        $this->assertSame('pending', $fresh['order_status']); // Must stay independent
    }

    public function testVerifyFailedAndPendingAndRefundStatuses(): void
    {
        $order = $this->seedOrder('1098.00');
        $orderModel = new OrderModel();
        $txModel = new PaymentTransactionModel();

        $txModel->insert(['order_id' => $order['id'], 'gateway' => 'cashfree', 'gateway_order_id' => 'GW_FAIL', 'amount' => '1098.00', 'currency' => 'INR', 'status' => 'pending']);
        $failSync = $this->makeMockService(
            ['order_id' => 'GW_FAIL', 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'ACTIVE'],
            [['cf_payment_id' => 'cfp_f', 'payment_status' => 'FAILED', 'payment_message' => 'Declined']]
        )->verifyAndSyncOrder($order, 'GW_FAIL');
        $this->assertTrue($failSync['failed']);
        $this->assertSame('failed', $this->findOrderRow($orderModel, (int)$order['id'])['payment_status']);

        $txModel->insert(['order_id' => $order['id'], 'gateway' => 'cashfree', 'gateway_order_id' => 'GW_PEND', 'amount' => '1098.00', 'currency' => 'INR', 'status' => 'pending']);
        $pendSync = $this->makeMockService(
            ['order_id' => 'GW_PEND', 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'ACTIVE'],
            [['cf_payment_id' => 'cfp_p', 'payment_status' => 'PENDING']]
        )->verifyAndSyncOrder($this->findOrderRow($orderModel, (int)$order['id']), 'GW_PEND');
        $this->assertTrue($pendSync['pending']);
        $this->assertSame('pending', $this->findOrderRow($orderModel, (int)$order['id'])['payment_status']);

        // Refund sync keeps order_status unchanged
        $txModel->insert(['order_id' => $order['id'], 'gateway' => 'cashfree', 'gateway_order_id' => 'GW_REF', 'amount' => '1098.00', 'currency' => 'INR', 'status' => 'pending']);
        $partRef = $this->makeMockService(
            ['order_id' => 'GW_REF', 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'PAID'],
            [['cf_payment_id' => 'cfp_r', 'payment_status' => 'SUCCESS']],
            [['cf_refund_id' => 'rf1', 'refund_amount' => 400.0, 'refund_status' => 'SUCCESS']]
        )->verifyAndSyncOrder($this->findOrderRow($orderModel, (int)$order['id']), 'GW_REF');
        $this->assertSame('partially_refunded', $partRef['payment_status']);
        $this->assertSame('pending', $this->findOrderRow($orderModel, (int)$order['id'])['order_status']);
    }

    public function testVerifyRejectsAmountAndOrderIdMismatch(): void
    {
        $order = $this->seedOrder('1098.00');
        $txModel = new PaymentTransactionModel();

        $txModel->insert(['order_id' => $order['id'], 'gateway' => 'cashfree', 'gateway_order_id' => 'GW_AMT', 'amount' => '1098.00', 'currency' => 'INR', 'status' => 'pending']);
        $amtSync = $this->makeMockService(
            ['order_id' => 'GW_AMT', 'order_amount' => 500.0, 'order_currency' => 'INR', 'order_status' => 'PAID'],
            [['cf_payment_id' => 'cfp_a', 'payment_status' => 'SUCCESS']]
        )->verifyAndSyncOrder($order, 'GW_AMT');
        $this->assertFalse($amtSync['paid']);
        $amtTx = $txModel->findByGatewayOrderId('GW_AMT');
        $this->assertIsArray($amtTx);
        $this->assertSame('AMOUNT_MISMATCH', is_array($amtTx) ? $amtTx['response_code'] : null);

        $txModel->insert(['order_id' => $order['id'], 'gateway' => 'cashfree', 'gateway_order_id' => 'GW_ID', 'amount' => '1098.00', 'currency' => 'INR', 'status' => 'pending']);
        $idSync = $this->makeMockService(
            ['order_id' => 'DIFFERENT_GW_ID', 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'PAID'],
            [['cf_payment_id' => 'cfp_i', 'payment_status' => 'SUCCESS']]
        )->verifyAndSyncOrder($order, 'GW_ID');
        $this->assertFalse($idSync['paid']);
        $idTx = $txModel->findByGatewayOrderId('GW_ID');
        $this->assertIsArray($idTx);
        $this->assertSame('ORDER_ID_MISMATCH', is_array($idTx) ? $idTx['response_code'] : null);
    }

    public function testVerifyUnknownLocalOrder(): void
    {
        $sync = $this->makeMockService()->verifyAndSyncOrder(['id' => 999999, 'total' => '100.00']);
        $this->assertFalse($sync['ok']);
        $this->assertTrue($sync['failed']);
    }

    // ---- 4. WEBHOOK TESTS ----

    /**
     * @return array{0: string, 1: string}
     */
    private function signWebhook(string $body, ?string $ts = null): array
    {
        $timestamp = $ts ?? (string)time();
        return [base64_encode(hash_hmac('sha256', $timestamp . $body, 'TEST_SECRET_KEY', true)), $timestamp];
    }

    public function testWebhookValidInvalidMissingDuplicateOutOfOrderAndUnknown(): void
    {
        $order = $this->seedOrder('1098.00');
        $orderModel = new OrderModel();
        $txModel = new PaymentTransactionModel();
        $gwOld = 'WH_OLD_1';
        $gwNew = 'WH_NEW_2';
        $txModel->insert(['order_id' => $order['id'], 'gateway' => 'cashfree', 'gateway_order_id' => $gwOld, 'amount' => '1098.00', 'currency' => 'INR', 'status' => 'pending']);
        $txModel->insert(['order_id' => $order['id'], 'gateway' => 'cashfree', 'gateway_order_id' => $gwNew, 'amount' => '1098.00', 'currency' => 'INR', 'status' => 'pending']);

        // Missing headers -> 400
        $ctrlMissing = new CashfreeWebhookController($this->makeMockService());
        $ctrlMissing->initController(Services::request(), Services::response(), Services::logger());
        $this->assertSame(400, $ctrlMissing->processRawWebhook('{}', '', '')->getStatusCode());

        // Invalid signature -> 401
        $this->assertSame(401, $ctrlMissing->processRawWebhook('{"type":"TEST"}', 'INVALID', '1700000100')->getStatusCode());

        // Valid signature -> marks paid (200)
        $bodyOk = (string)json_encode(['type' => 'PAYMENT_SUCCESS_WEBHOOK', 'event_time' => '2026-12-12T01:00:00Z', 'data' => ['order' => ['order_id' => $gwNew], 'payment' => ['cf_payment_id' => 'cfp_w1']]]);
        [$sigOk, $tsOk] = $this->signWebhook($bodyOk);
        $ctrlOk = new CashfreeWebhookController($this->makeMockService(
            ['order_id' => $gwNew, 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'PAID'],
            [['cf_payment_id' => 'cfp_w1', 'payment_status' => 'SUCCESS', 'payment_group' => 'upi']]
        ));
        $ctrlOk->initController(Services::request(), Services::response(), Services::logger());
        $resOk = $ctrlOk->processRawWebhook($bodyOk, $sigOk, $tsOk);
        $this->assertSame(200, $resOk->getStatusCode());
        $this->assertSame('paid', $this->findOrderRow($orderModel, (int)$order['id'])['payment_status']);

        // Duplicate event -> 200 deduplicated
        $resDup = $ctrlOk->processRawWebhook($bodyOk, $sigOk, $tsOk);
        $this->assertSame(200, $resDup->getStatusCode());
        $dupJson = json_decode((string)$resDup->getBody(), true);
        $this->assertTrue(is_array($dupJson) && !empty($dupJson['deduplicated']));

        // Out-of-order late dropped attempt -> stays paid
        $bodyStale = (string)json_encode(['type' => 'PAYMENT_USER_DROPPED_WEBHOOK', 'event_time' => '2026-12-12T01:05:00Z', 'data' => ['order' => ['order_id' => $gwOld]]]);
        [$sigStale, $tsStale] = $this->signWebhook($bodyStale);
        $ctrlStale = new CashfreeWebhookController($this->makeMockService(
            ['order_id' => $gwOld, 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'ACTIVE'],
            [['cf_payment_id' => 'cfp_w0', 'payment_status' => 'USER_DROPPED']]
        ));
        $ctrlStale->initController(Services::request(), Services::response(), Services::logger());
        $this->assertSame(200, $ctrlStale->processRawWebhook($bodyStale, $sigStale, $tsStale)->getStatusCode());
        $this->assertSame('paid', $this->findOrderRow($orderModel, (int)$order['id'])['payment_status']);

        // Unknown transaction -> 200 ignored
        $bodyUnk = (string)json_encode(['type' => 'PAYMENT_SUCCESS_WEBHOOK', 'event_time' => '2026-12-12T01:06:00Z', 'data' => ['order' => ['order_id' => 'UNKNOWN_TX_999']]]);
        [$sigUnk, $tsUnk] = $this->signWebhook($bodyUnk);
        $resUnk = $ctrlOk->processRawWebhook($bodyUnk, $sigUnk, $tsUnk);
        $this->assertSame(200, $resUnk->getStatusCode());
        $unkJson = json_decode((string)$resUnk->getBody(), true);
        $this->assertTrue(is_array($unkJson) && !empty($unkJson['ignored']));
    }

    public function testWebhookReplayTimestampValidationConcurrentLockAndFailureRetry(): void
    {
        $order = $this->seedOrder('1098.00');
        $orderModel = new OrderModel();
        $txModel = new PaymentTransactionModel();
        $eventModel = new \App\Models\PaymentWebhookEventModel();
        $gwId = 'WH_SEC_1';
        $txModel->insert([
            'order_id' => $order['id'], 'gateway' => 'cashfree', 'gateway_order_id' => $gwId,
            'amount' => '1098.00', 'currency' => 'INR', 'status' => 'pending',
        ]);

        // 1. Stale webhook timestamp (valid signature, expired timestamp) -> 401 rejected
        $eventTime = '2026-12-12T02:05:00Z';
        $body = (string)json_encode([
            'type'       => 'PAYMENT_SUCCESS_WEBHOOK',
            'event_time' => $eventTime,
            'data'       => ['order' => ['order_id' => $gwId], 'payment' => ['cf_payment_id' => 'cfp_replay_1']],
        ]);
        [$staleSig, $staleTs] = $this->signWebhook($body, (string)(time() - 900));
        $ctrlValidMock = new CashfreeWebhookController($this->makeMockService(
            ['order_id' => $gwId, 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'PAID'],
            [['cf_payment_id' => 'cfp_replay_1', 'payment_status' => 'SUCCESS', 'payment_group' => 'upi']]
        ));
        $ctrlValidMock->initController(Services::request(), Services::response(), Services::logger());
        $this->assertSame(401, $ctrlValidMock->processRawWebhook($body, $staleSig, $staleTs)->getStatusCode());
        $this->assertSame('pending', $this->findOrderRow($orderModel, (int)$order['id'])['payment_status']);

        // Future timestamp outside tolerance -> 401 rejected
        [$futureSig, $futureTs] = $this->signWebhook($body, (string)(time() + 900));
        $this->assertSame(401, $ctrlValidMock->processRawWebhook($body, $futureSig, $futureTs)->getStatusCode());

        // 2. Processing failure releases claim so Cashfree retry can succeed cleanly
        [$freshSig, $freshTs] = $this->signWebhook($body);
        $ctrlFail = new CashfreeWebhookController($this->makeMockService(
            null,
            [],
            [],
            null,
            null,
            new \RuntimeException('Temporary Cashfree timeout')
        ));
        $ctrlFail->initController(Services::request(), Services::response(), Services::logger());
        $failRes = $ctrlFail->processRawWebhook($body, $freshSig, $freshTs);
        $this->assertSame(500, $failRes->getStatusCode());
        $this->assertSame('pending', $this->findOrderRow($orderModel, (int)$order['id'])['payment_status']);

        $eventKey = hash('sha256', implode('|', ['PAYMENT_SUCCESS_WEBHOOK', $gwId, 'cfp_replay_1', '', '', $eventTime]));
        $this->assertFalse($eventModel->hasProcessed($eventKey));

        // 3. Simulate concurrent in-flight duplicate ('processing' claim already held)
        $this->assertSame('claimed', $eventModel->claimProcessing($eventKey, 'PAYMENT_SUCCESS_WEBHOOK', $gwId));
        $dupConcurrentRes = $ctrlValidMock->processRawWebhook($body, $freshSig, $freshTs);
        $this->assertSame(200, $dupConcurrentRes->getStatusCode());
        $dupJson = json_decode((string)$dupConcurrentRes->getBody(), true);
        $this->assertTrue(is_array($dupJson) && !empty($dupJson['deduplicated']) && !empty($dupJson['in_progress']));
        $this->assertSame('pending', $this->findOrderRow($orderModel, (int)$order['id'])['payment_status']);

        // Release simulated concurrent lock, then execute Cashfree retry -> 200 PAID
        $eventModel->releaseClaim($eventKey);
        $retryRes = $ctrlValidMock->processRawWebhook($body, $freshSig, $freshTs);
        $this->assertSame(200, $retryRes->getStatusCode());
        $this->assertTrue($eventModel->hasProcessed($eventKey));
        $this->assertSame('paid', $this->findOrderRow($orderModel, (int)$order['id'])['payment_status']);
    }

    // ---- 5. RETRY & CONCURRENCY TESTS ----

    public function testRetryFailedAndExpiredSessionsAndPreventAlreadyPaidAndConcurrency(): void
    {
        $order = $this->seedOrder('1098.00');
        $orderModel = new OrderModel();
        $txModel = new PaymentTransactionModel();

        // Attempt 1 failed
        $txModel->insert(['order_id' => $order['id'], 'gateway' => 'cashfree', 'gateway_order_id' => 'TRY_1', 'payment_session_id' => 'session_old_1', 'amount' => '1098.00', 'currency' => 'INR', 'status' => 'failed']);

        // Retry creates attempt #2 on the SAME local order
        $svc = $this->makeMockService();
        $attempt2 = $svc->createGatewayOrder($this->findOrderRow($orderModel, (int)$order['id']), true);
        $this->assertSame(2, $txModel->where('order_id', $order['id'])->countAllResults());
        $this->assertSame(1, $orderModel->where('id', $order['id'])->countAllResults());

        // Expired pending session is NOT reused
        $expiredSvc = $this->makeMockService([
            'order_id'           => $attempt2['gateway_order_id'],
            'order_amount'       => 1098.0,
            'order_currency'     => 'INR',
            'order_status'       => 'EXPIRED',
            'payment_session_id' => $attempt2['payment_session_id'],
        ]);
        $attempt3 = $expiredSvc->createGatewayOrder($this->findOrderRow($orderModel, (int)$order['id']), false);
        $this->assertNotSame($attempt2['gateway_order_id'], $attempt3['gateway_order_id']);
        $this->assertNotSame($attempt2['payment_session_id'], $attempt3['payment_session_id']);

        // Concurrent PAID detection on retry prevents duplicate attempt
        $concurrentPaidSvc = $this->makeMockService(
            ['order_id' => $attempt3['gateway_order_id'], 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'PAID', 'payment_session_id' => $attempt3['payment_session_id']],
            [['cf_payment_id' => 'cfp_conc', 'payment_status' => 'SUCCESS']]
        );
        $retryBlocked = $concurrentPaidSvc->createGatewayOrder($this->findOrderRow($orderModel, (int)$order['id']), true);
        $this->assertTrue($retryBlocked['already_paid']);
        $this->assertSame('paid', $this->findOrderRow($orderModel, (int)$order['id'])['payment_status']);

        // Simultaneous verification calls on stale pending order snapshot only emit newly_paid once
        $o2 = $this->seedOrder('1098.00');
        $txModel->insert(['order_id' => $o2['id'], 'gateway' => 'cashfree', 'gateway_order_id' => 'CONC_GW', 'amount' => '1098.00', 'currency' => 'INR', 'status' => 'pending']);
        $concSvc = $this->makeMockService(
            ['order_id' => 'CONC_GW', 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'PAID'],
            [['cf_payment_id' => 'cfp_c1', 'payment_status' => 'SUCCESS']]
        );
        $s1 = $concSvc->verifyAndSyncOrder($o2, 'CONC_GW');
        $s2 = $concSvc->verifyAndSyncOrder($o2, 'CONC_GW');
        $this->assertTrue($s1['newly_paid']);
        $this->assertFalse($s2['newly_paid']);
    }

    // ---- 6. SHARED HOSTING PERFORMANCE & TIMEOUT TESTS ----

    public function testHttpTimeoutSettingsAndPerformanceIndexes(): void
    {
        $cfg = new CashfreeConfig();
        $svc = new CashfreeService($cfg);
        $timeouts = $svc->getHttpTimeoutSettings();
        $this->assertSame(15.0, $timeouts['timeout']);
        $this->assertSame(5.0, $timeouts['connect_timeout']);

        $httpClient = $svc->buildHttpClient();
        $this->assertNotNull($httpClient);
        $this->assertTrue(is_object($httpClient) && method_exists($httpClient, 'getConfig'));
        if (is_object($httpClient) && method_exists($httpClient, 'getConfig')) {
            $this->assertSame(15.0, (float)call_user_func([$httpClient, 'getConfig'], 'timeout'));
            $this->assertSame(5.0, (float)call_user_func([$httpClient, 'getConfig'], 'connect_timeout'));
        }

        // Verify clamped env timeouts
        $_ENV['CASHFREE_HTTP_TIMEOUT'] = '999';
        $_ENV['CASHFREE_CONNECT_TIMEOUT'] = '0.5';
        $clampedCfg = new CashfreeConfig();
        $this->assertSame(45.0, $clampedCfg->httpTimeout);
        $this->assertSame(2.0, $clampedCfg->httpConnectTimeout);
        unset($_ENV['CASHFREE_HTTP_TIMEOUT'], $_ENV['CASHFREE_CONNECT_TIMEOUT']);

        // Verify indexed query paths and reversible down()/up() migration
        $db = \Config\Database::connect('tests');
        $orderIdx = $this->listSqliteIndexes($db, 'db_orders');
        $txIdx = $this->listSqliteIndexes($db, 'db_payment_transactions');
        $this->assertContains('idx_orders_customer_id', $orderIdx);
        $this->assertContains('idx_orders_payment_status', $orderIdx);
        $this->assertContains('idx_orders_created_at', $orderIdx);
        $this->assertContains('idx_pt_order_status', $txIdx);

        $mig = new \App\Database\Migrations\AddPaymentPerformanceIndexes();
        $mig->down();
        $orderIdxAfterDown = $this->listSqliteIndexes($db, 'db_orders');
        $this->assertNotContains('idx_orders_payment_status', $orderIdxAfterDown);
        $mig->up();
        $orderIdxAfterUp = $this->listSqliteIndexes($db, 'db_orders');
        $this->assertContains('idx_orders_payment_status', $orderIdxAfterUp);
    }

    // ---- 7. CASHFREE WEBHOOK 2026-01-01 REFUND & MILLISECOND TIMESTAMP TESTS ----

    public function testWebhook20260101MillisecondTimestampAndRefundEventsAndDeduplication(): void
    {
        $orderModel = new OrderModel();
        $txModel = new PaymentTransactionModel();
        $order = $this->seedOrder('1098.00', 'paid', 'pending');
        $gwId = 'GW_REF_2026_1';
        $txModel->insert([
            'order_id'           => $order['id'],
            'gateway'            => 'cashfree',
            'gateway_order_id'   => $gwId,
            'gateway_payment_id' => '789727431',
            'amount'             => '1098.00',
            'currency'           => 'INR',
            'status'             => 'paid',
        ]);

        // Outbound API version stays independently configurable while 2026-01-01 webhooks are handled
        $this->setEnv('sandbox', 'TEST_APP_ID', 'TEST_SECRET_KEY', '2025-01-01', 'true');
        $svcCfgCheck = new CashfreeService(new CashfreeConfig());
        $this->assertSame('2025-01-01', $svcCfgCheck->getConfig()->apiVersion);

        // 13-digit millisecond timestamp checks (stale rejected with 401, fresh accepted)
        $partPayload = [
            'data' => [
                'refund' => [
                    'cf_refund_id'    => 11325632,
                    'cf_payment_id'   => 789727431,
                    'refund_id'       => 'refund_part_1',
                    'order_id'        => $gwId,
                    'refund_amount'   => 400.00,
                    'refund_currency' => 'INR',
                    'refund_status'   => 'SUCCESS',
                ],
            ],
            'event_time' => '2026-12-12T02:20:00+05:30',
            'type'       => 'REFUND_STATUS_WEBHOOK',
        ];
        $partBody = (string)json_encode($partPayload);
        $staleMsTs = (string)((time() - 900) * 1000);
        [$staleMsSig] = $this->signWebhook($partBody, $staleMsTs);

        $ctrlPartial = new CashfreeWebhookController($this->makeMockService(
            ['order_id' => $gwId, 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'PAID'],
            [['cf_payment_id' => '789727431', 'payment_status' => 'SUCCESS', 'payment_group' => 'upi']],
            [['cf_refund_id' => '11325632', 'refund_amount' => 400.0, 'refund_status' => 'SUCCESS']]
        ));
        $ctrlPartial->initController(Services::request(), Services::response(), Services::logger());
        $this->assertSame(401, $ctrlPartial->processRawWebhook($partBody, $staleMsSig, $staleMsTs, 'idem_ref_1')->getStatusCode());
        $this->assertSame('paid', $this->findOrderRow($orderModel, (int)$order['id'])['payment_status']);

        // Partial refund webhook (2026-01-01 data.refund structure + 13-digit ms timestamp) -> partially_refunded
        $freshMsTs = (string)(time() * 1000);
        [$freshMsSig] = $this->signWebhook($partBody, $freshMsTs);
        $partRes = $ctrlPartial->processRawWebhook($partBody, $freshMsSig, $freshMsTs, 'idem_ref_1');
        $this->assertSame(200, $partRes->getStatusCode());
        $afterPart = $this->findOrderRow($orderModel, (int)$order['id']);
        $this->assertSame('partially_refunded', $afterPart['payment_status']);
        $this->assertSame('pending', $afterPart['order_status']);

        // Duplicate refund notification with same x-idempotency-key -> 200 deduplicated
        $dupPartRes = $ctrlPartial->processRawWebhook($partBody, $freshMsSig, $freshMsTs, 'idem_ref_1');
        $this->assertSame(200, $dupPartRes->getStatusCode());
        $dupPartJson = json_decode((string)$dupPartRes->getBody(), true);
        $this->assertTrue(is_array($dupPartJson) && !empty($dupPartJson['deduplicated']));

        // Second refund notification for the SAME order (remaining 698.00) must NOT be deduplicated -> refunded
        $secondPayload = $partPayload;
        $secondPayload['data']['refund']['cf_refund_id'] = 11325999;
        $secondPayload['data']['refund']['refund_id'] = 'refund_part_2';
        $secondPayload['data']['refund']['refund_amount'] = 698.00;
        $secondPayload['event_time'] = '2026-12-12T02:25:00+05:30';
        $secondBody = (string)json_encode($secondPayload);
        [$secondSig, $secondTs] = $this->signWebhook($secondBody, (string)(time() * 1000));

        $ctrlFull = new CashfreeWebhookController($this->makeMockService(
            ['order_id' => $gwId, 'order_amount' => 1098.0, 'order_currency' => 'INR', 'order_status' => 'PAID'],
            [['cf_payment_id' => '789727431', 'payment_status' => 'SUCCESS', 'payment_group' => 'upi']],
            [
                ['cf_refund_id' => '11325632', 'refund_amount' => 400.0, 'refund_status' => 'SUCCESS'],
                ['cf_refund_id' => '11325999', 'refund_amount' => 698.0, 'refund_status' => 'SUCCESS'],
            ]
        ));
        $ctrlFull->initController(Services::request(), Services::response(), Services::logger());
        $secondRes = $ctrlFull->processRawWebhook($secondBody, $secondSig, $secondTs, 'idem_ref_2');
        $this->assertSame(200, $secondRes->getStatusCode());
        $secondJson = json_decode((string)$secondRes->getBody(), true);
        $this->assertTrue(is_array($secondJson) && empty($secondJson['deduplicated']));
        $afterFull = $this->findOrderRow($orderModel, (int)$order['id']);
        $this->assertSame('refunded', $afterFull['payment_status']);
        $this->assertSame('pending', $afterFull['order_status']);

        // Single-shot full refund webhook on a separate paid order
        $fullOrder = $this->seedOrder('550.00', 'paid', 'pending');
        $gwFull = 'GW_REF_FULL_2';
        $txModel->insert([
            'order_id'           => $fullOrder['id'],
            'gateway'            => 'cashfree',
            'gateway_order_id'   => $gwFull,
            'gateway_payment_id' => '99112233',
            'amount'             => '550.00',
            'currency'           => 'INR',
            'status'             => 'paid',
        ]);
        $fullPayload = [
            'data' => [
                'refund' => [
                    'cf_refund_id'    => 22334455,
                    'cf_payment_id'   => 99112233,
                    'refund_id'       => 'refund_full_1',
                    'order_id'        => $gwFull,
                    'refund_amount'   => 550.00,
                    'refund_currency' => 'INR',
                    'refund_status'   => 'SUCCESS',
                ],
            ],
            'event_time' => '2026-12-12T02:26:00+05:30',
            'type'       => 'REFUND_STATUS_WEBHOOK',
        ];
        $fullBody = (string)json_encode($fullPayload);
        [$fullSig, $fullTs] = $this->signWebhook($fullBody, (string)(time() * 1000));
        $ctrlSingleFull = new CashfreeWebhookController($this->makeMockService(
            ['order_id' => $gwFull, 'order_amount' => 550.0, 'order_currency' => 'INR', 'order_status' => 'PAID'],
            [['cf_payment_id' => '99112233', 'payment_status' => 'SUCCESS', 'payment_group' => 'card']],
            [['cf_refund_id' => '22334455', 'refund_amount' => 550.0, 'refund_status' => 'SUCCESS']]
        ));
        $ctrlSingleFull->initController(Services::request(), Services::response(), Services::logger());
        $this->assertSame(200, $ctrlSingleFull->processRawWebhook($fullBody, $fullSig, $fullTs, 'idem_ref_full')->getStatusCode());
        $this->assertSame('refunded', $this->findOrderRow($orderModel, (int)$fullOrder['id'])['payment_status']);
        $this->assertSame('pending', $this->findOrderRow($orderModel, (int)$fullOrder['id'])['order_status']);
    }

    // ---- 8. REAL CASHFREE SDK 6.0.8 + GUZZLE MOCKHANDLER REGRESSION TESTS ----

    /**
     * Build a real CashfreeService (real buildClient() -> \Cashfree\Cashfree) wired to a
     * Guzzle MockHandler transport so all 5 SDK methods execute their true PHP type-hints.
     *
     * @param list<object> $queuedResponses
     * @param array<int, array<string, mixed>> $historyContainer
     */
    private function makeRealSdkWithMockHandler(array $queuedResponses, array &$historyContainer): CashfreeService
    {
        $mockCls = '\\GuzzleHttp\\Handler\\MockHandler';
        $stackCls = '\\GuzzleHttp\\HandlerStack';
        $mwCls = '\\GuzzleHttp\\Middleware';
        $clientCls = '\\GuzzleHttp\\Client';

        $mock = new $mockCls($queuedResponses);
        $stack = $stackCls::create($mock);
        $stack->push($mwCls::history($historyContainer));

        $cfg = new CashfreeConfig();
        $mockHttp = new $clientCls([
            'handler'         => $stack,
            'timeout'         => $cfg->httpTimeout,
            'connect_timeout' => $cfg->httpConnectTimeout,
        ]);

        return new class($cfg, $mockHttp) extends CashfreeService {
            private object $mockHttp;

            public function __construct(CashfreeConfig $cfg, object $mockHttp)
            {
                parent::__construct($cfg);
                $this->mockHttp = $mockHttp;
            }

            public function buildHttpClient(): ?object
            {
                return $this->ensureSdkHttpClientAlias() ? $this->mockHttp : null;
            }
        };
    }

    public function testRealSdkAllFiveMethodsWorkWithAliasAndMockHandler(): void
    {
        $this->setEnv('sandbox', 'TEST_APP_ID', 'TEST_SECRET_KEY', '2026-01-01', 'true');
        $order = $this->seedOrder('3328.00');
        $respCls = '\\GuzzleHttp\\Psr7\\Response';
        $gwOrderId = 'OC-2026-27-1004_mock01';

        $history = [];
        $svc = $this->makeRealSdkWithMockHandler([
            // 1. PGCreateOrder
            new $respCls(200, ['Content-Type' => 'application/json'], (string)json_encode([
                'cf_order_id'        => 'cf_ord_real_1',
                'order_id'           => $gwOrderId,
                'order_amount'       => 3328.0,
                'order_currency'     => 'INR',
                'order_status'       => 'ACTIVE',
                'payment_session_id' => 'session_real_sdk_0123456789',
            ])),
            // 2. PGFetchOrder
            new $respCls(200, ['Content-Type' => 'application/json'], (string)json_encode([
                'cf_order_id'    => 'cf_ord_real_1',
                'order_id'       => $gwOrderId,
                'order_amount'   => 3328.0,
                'order_currency' => 'INR',
                'order_status'   => 'PAID',
            ])),
            // 3. PGOrderFetchPayment
            new $respCls(200, ['Content-Type' => 'application/json'], (string)json_encode([
                'cf_payment_id'  => '5544332211',
                'order_id'       => $gwOrderId,
                'payment_status' => 'SUCCESS',
                'payment_amount' => 3328.0,
                'payment_group'  => 'upi',
            ])),
            // 4. PGOrderFetchPayments
            new $respCls(200, ['Content-Type' => 'application/json'], (string)json_encode([[
                'cf_payment_id'  => '5544332211',
                'order_id'       => $gwOrderId,
                'payment_status' => 'SUCCESS',
                'payment_amount' => 3328.0,
                'payment_group'  => 'upi',
            ]])),
            // 5. PGOrderFetchRefunds
            new $respCls(200, ['Content-Type' => 'application/json'], (string)json_encode([[
                'cf_refund_id'    => '99887766',
                'cf_payment_id'   => '5544332211',
                'order_id'        => $gwOrderId,
                'refund_id'       => 'ref_real_1',
                'refund_amount'   => 3328.0,
                'refund_currency' => 'INR',
                'refund_status'   => 'SUCCESS',
            ]])),
        ], $history);

        // Verify alias registered safely and timeout-configured Guzzle client satisfies Cashfree\GuzzleHttp\Client
        $httpClient = $svc->buildHttpClient();
        $this->assertNotNull($httpClient);
        $this->assertTrue(class_exists('Cashfree\\GuzzleHttp\\Client', false));
        $this->assertTrue(is_a($httpClient, 'Cashfree\\GuzzleHttp\\Client'));

        // Execute all 5 real Cashfree\Cashfree SDK methods (no anonymous PGCreateOrder stub)
        $created = $svc->createGatewayOrder($order);
        $this->assertFalse($created['already_paid']);
        $this->assertStringStartsWith('session_real_sdk_', $created['payment_session_id']);

        $fetchedOrder = $svc->fetchOrder($gwOrderId);
        $this->assertIsObject($fetchedOrder);
        if (is_object($fetchedOrder) && method_exists($fetchedOrder, 'getOrderStatus')) {
            $this->assertSame('PAID', $fetchedOrder->getOrderStatus());
        }

        $fetchedPayment = $svc->fetchPayment($gwOrderId, '5544332211');
        $this->assertIsObject($fetchedPayment);
        if (is_object($fetchedPayment) && method_exists($fetchedPayment, 'getPaymentStatus')) {
            $this->assertSame('SUCCESS', $fetchedPayment->getPaymentStatus());
        }

        $fetchedPayments = $svc->fetchPayments($gwOrderId);
        $this->assertCount(1, $fetchedPayments);

        $fetchedRefunds = $svc->fetchRefunds($gwOrderId);
        $this->assertCount(1, $fetchedRefunds);

        // Confirm all 5 requests reached the Guzzle MockHandler transport cleanly with sandbox host + timeouts + headers
        $this->assertCount(5, $history);
        foreach ($history as $tx) {
            /** @var \Psr\Http\Message\RequestInterface $req */
            $req = $tx['request'];
            $this->assertSame('sandbox.cashfree.com', $req->getUri()->getHost());
            $this->assertSame('phpsdk-6.0.8', $req->getHeaderLine('x-sdk-platform'));
            $this->assertSame('2026-01-01', $req->getHeaderLine('x-api-version'));
            $this->assertSame(15.0, (float)($tx['options']['timeout'] ?? 0));
            $this->assertSame(5.0, (float)($tx['options']['connect_timeout'] ?? 0));
        }
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('/pg/orders', $history[0]['request']->getUri()->getPath());
    }

    public function testRealSdkApiAuthAndValidationErrorsDistinguishableFromTypeErrorAndLogSanitized(): void
    {
        $this->setEnv('sandbox', 'TEST_APP_ID', 'TEST_SECRET_KEY', '2026-01-01', 'true');
        $respCls = '\\GuzzleHttp\\Psr7\\Response';
        $txModel = new PaymentTransactionModel();

        // 1. Distinguish PHP \TypeError vs HTTP 401 AuthenticationError vs HTTP 400 ValidationError
        $history = [];
        $svc = $this->makeRealSdkWithMockHandler([
            new $respCls(401, ['Content-Type' => 'application/json'], (string)json_encode([
                'type'    => 'authentication_error',
                'code'    => 'authentication_failed',
                'message' => 'Authentication failed for TEST_SECRET_KEY TEST_APP_ID x-client-secret=SECRET_HEADER_99 customer_email=buyer@example.com session_tok_1234567890',
            ])),
            new $respCls(400, ['Content-Type' => 'application/json'], (string)json_encode([
                'type'    => 'invalid_request_error',
                'code'    => 'order_meta.return_url.invalid',
                'message' => 'order_meta.return_url must be a valid https URL with extra padding ' . str_repeat('X', 220),
            ])),
        ], $history);

        $typeErrInfo = $svc->classifyError(new \TypeError('Cashfree\Cashfree::PGCreateOrder(): Argument #4'));
        $this->assertSame('sdk_type_error', $typeErrInfo['category']);
        $this->assertSame('SDK_TYPE_ERROR', $typeErrInfo['code']);

        // Simulate real 401 from PGCreateOrder
        $order1 = $this->seedOrder('1098.00');
        try {
            $svc->createGatewayOrder($order1);
            $this->fail('Expected RuntimeException on simulated 401.');
        } catch (\RuntimeException $ex) {
            $prev = $ex->getPrevious();
            $this->assertNotNull($prev);
            if ($prev instanceof \Throwable) {
                $authErrInfo = $svc->classifyError($prev);
                $this->assertSame('gateway_api_error', $authErrInfo['category']);
                $this->assertSame('HTTP_401', $authErrInfo['code']);
                $this->assertNotSame($typeErrInfo['code'], $authErrInfo['code']);

                $detail = $svc->formatSafeErrorDetail($prev);
                $this->assertLessThanOrEqual(160, strlen($detail));
                $this->assertStringNotContainsString('TEST_SECRET_KEY', $detail);
                $this->assertStringNotContainsString('TEST_APP_ID', $detail);
                $this->assertStringNotContainsString('SECRET_HEADER_99', $detail);
                $this->assertStringNotContainsString('buyer@example.com', $detail);
                $this->assertStringNotContainsString('session_tok_1234567890', $detail);
            }
        }
        $tx401 = $txModel->getLatestByOrderId((int)$order1['id']);
        $this->assertIsArray($tx401);
        $this->assertSame('HTTP_401', is_array($tx401) ? $tx401['response_code'] : null);

        // Simulate real 400 validation error from PGCreateOrder
        $order2 = $this->seedOrder('1098.00');
        try {
            $svc->createGatewayOrder($order2);
            $this->fail('Expected RuntimeException on simulated 400.');
        } catch (\RuntimeException) {
        }
        $tx400 = $txModel->getLatestByOrderId((int)$order2['id']);
        $this->assertIsArray($tx400);
        $this->assertSame('HTTP_400', is_array($tx400) ? $tx400['response_code'] : null);
        $this->assertLessThanOrEqual(160, strlen((string)(is_array($tx400) ? $tx400['failure_reason'] : '')));

        // Confirm logPaymentEvent writes sanitized, bounded error_detail to log file
        $svc->logPaymentEvent('error', [
            'order_id'         => (int)$order1['id'],
            'event_type'       => 'real_sdk_audit_check',
            'api_status_code'  => 401,
            'error_category'   => 'gateway_api_error',
            'error_detail'     => 'Auth failed TEST_SECRET_KEY TEST_APP_ID Bearer tok_xyz123 buyer@example.com ' . str_repeat('Z', 200),
        ]);
        $logFile = WRITEPATH . 'logs/log-' . date('Y-m-d') . '.log';
        $this->assertFileExists($logFile);
        $logTail = substr((string)file_get_contents($logFile), -2000);
        $this->assertStringContainsString('real_sdk_audit_check', $logTail);
        $this->assertStringContainsString('error_detail', $logTail);
        $this->assertStringNotContainsString('TEST_SECRET_KEY', $logTail);
        $this->assertStringNotContainsString('TEST_APP_ID', $logTail);
        $this->assertStringNotContainsString('tok_xyz123', $logTail);
        $this->assertStringNotContainsString('buyer@example.com', $logTail);
    }
}
