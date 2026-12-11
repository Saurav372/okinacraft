<?php

use App\Libraries\CartService;
use App\Libraries\CatalogService;
use App\Models\CustomerModel;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\SettingModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * End-to-end checkout, authorization, and regression tests for existing features.
 *
 * @method void assertIsArray(mixed $actual, string $message = '')
 * @method void assertTrue(mixed $condition, string $message = '')
 * @method void assertSame(mixed $expected, mixed $actual, string $message = '')
 * @method void assertEquals(mixed $expected, mixed $actual, string $message = '')
 * @method void assertCount(int $expectedCount, \Countable|iterable $haystack, string $message = '')
 * @method void assertEmpty(mixed $actual, string $message = '')
 * @method void assertNotEmpty(mixed $actual, string $message = '')
 * @method void assertNull(mixed $actual, string $message = '')
 * @method void assertStringContainsString(string $needle, string $haystack, string $message = '')
 * @method void assertStringNotContainsString(string $needle, string $haystack, string $message = '')
 * @method never fail(string $message = '')
 *
 * @internal
 */
final class CheckoutAndRegressionTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private static bool $schemaReady = false;
    private static int $productId = 0;
    private static int $variantId = 0;
    private static int $customerId = 0;
    private static int $otherCustomerId = 0;
    private static int $adminId = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::bootstrapTestDb();
    }

    private static function bootstrapTestDb(): void
    {
        if (self::$schemaReady) {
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
        }

        $existingProd = $db->table('products')->where('handle', 'polo-200-test')->get()->getRowArray();
        if (!$existingProd) {
            $db->table('products')->insert([
                'handle' => 'polo-200-test', 'title' => 'Customized Polo T-shirt 200 GSM',
                'price' => 550.00, 'status' => 'active', 'free_delivery' => 1, 'created_at' => date('Y-m-d H:i:s'),
            ]);
            self::$productId = (int)$db->insertID();
            $db->table('product_variants')->insert([
                'product_id' => self::$productId, 'title' => 'Black / M',
                'option1' => 'Black', 'option2' => 'M', 'price' => 550.00, 'available' => 1, 'position' => 1,
            ]);
            self::$variantId = (int)$db->insertID();
        } else {
            self::$productId = (int)$existingProd['id'];
            $vRow = $db->table('product_variants')->where('product_id', self::$productId)->get()->getRowArray();
            self::$variantId = $vRow ? (int)$vRow['id'] : 0;
        }

        CatalogService::ensureBootstrapped();

        $custModel = new CustomerModel();
        $buyer1 = $custModel->where('email', 'buyer1@example.com')->first();
        if (is_array($buyer1)) {
            self::$customerId = (int)$buyer1['id'];
        } else {
            self::$customerId = (int)$custModel->insert([
                'name' => 'Buyer One', 'email' => 'buyer1@example.com', 'phone' => '9876543210',
                'status' => 'active', 'created_at' => date('Y-m-d H:i:s'),
            ], true);
        }

        $otherBuyer = $custModel->where('email', 'other@example.com')->first();
        if (is_array($otherBuyer)) {
            self::$otherCustomerId = (int)$otherBuyer['id'];
        } else {
            self::$otherCustomerId = (int)$custModel->insert([
                'name' => 'Other Buyer', 'email' => 'other@example.com', 'phone' => '9123456789',
                'status' => 'active', 'created_at' => date('Y-m-d H:i:s'),
            ], true);
        }

        $existingAdmin = $db->table('admins')->where('email', 'admin@okinacraft.test')->get()->getRowArray();
        if (is_array($existingAdmin)) {
            self::$adminId = (int)$existingAdmin['id'];
        } else {
            $db->table('admins')->insert([
                'name' => 'Admin Test', 'email' => 'admin@okinacraft.test',
                'password_hash' => password_hash('AdminPass123!', PASSWORD_BCRYPT),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            self::$adminId = (int)$db->insertID();
        }

        self::$schemaReady = true;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $db = \Config\Database::connect('tests');
        $db->table('payment_webhook_events')->truncate();
        $db->table('payment_transactions')->truncate();
        $db->table('order_items')->truncate();
        $db->table('orders')->truncate();
        $db->table('saved_carts')->truncate();
        $db->table('settings')->truncate();

        $settings = new SettingModel();
        $settings->setSetting('cod_enabled', '1');
        $settings->setSetting('cashfree_enabled', '1');

        $_ENV['CASHFREE_ENV'] = 'sandbox';
        $_ENV['CASHFREE_APP_ID'] = 'TEST_APP_ID';
        $_ENV['CASHFREE_SECRET_KEY'] = 'TEST_SECRET_KEY';
        $_ENV['CASHFREE_API_VERSION'] = '2025-01-01';
        $_ENV['CASHFREE_ENABLED'] = 'true';

        $session = Services::session();
        $session->set('_cs_cart', []);
        $session->remove('_oc_cart_token');
        unset($_COOKIE['oc_cart_token']);
        $session->remove('_retrying_order_id');
        $session->remove('_active_checkout_sig');
        $session->remove('_recent_orders');
        $session->remove('_customer_id');
        $session->remove('_admin_id');
    }

    private function addSampleCartItem(): void
    {
        Services::session()->set('_customer_id', self::$customerId);
        $cart = new CartService();
        $cart->clear();
        $cart->add(self::$productId, self::$variantId > 0 ? self::$variantId : null, 2, '', 'Sizes: 1 × S, 1 × M');
    }

    /**
     * @return array<string, mixed>
     */
    private function findOrderRow(OrderModel $orderModel, int $orderId): array
    {
        $row = $orderModel->find($orderId);
        $this->assertIsArray($row);
        if (!is_array($row)) {
            $this->fail('Expected order row array for order ID ' . $orderId);
        }

        return $row;
    }

    /**
     * Attach active CI4 CSRF token field to simulated form POST payloads.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function withCsrf(array $params = []): array
    {
        $params[csrf_token()] = csrf_hash();
        return $params;
    }

    public function testEmptyCartRedirectsToCart(): void
    {
        $res = $this->withSession(['_customer_id' => self::$customerId, '_cs_cart' => []])
            ->post('/checkout', $this->withCsrf([
                'name' => 'Buyer One', 'email' => 'buyer1@example.com', 'phone' => '9876543210',
                'address' => '123 Road', 'city' => 'Pune', 'state' => 'Maharashtra', 'pincode' => '411001',
                'payment_method' => 'cod',
            ]));
        $res->assertRedirectTo('/cart');
    }

    public function testCartSummaryIgnoresTamperedTotalsAndInvalidCustomerInputRejected(): void
    {
        $this->addSampleCartItem();

        $res = $this->withSession(['_customer_id' => self::$customerId, '_cs_cart' => Services::session()->get('_cs_cart')])
            ->post('/checkout', $this->withCsrf([
                'name'           => 'Buyer One',
                'email'          => 'not-an-email',
                'phone'          => '123',
                'address'        => '123 Road',
                'city'           => 'Pune',
                'state'          => 'Maharashtra',
                'pincode'        => '411',
                'gst_number'     => 'BADGST',
                'payment_method' => 'cashfree',
                'total'          => '1.00', // Tampered frontend total must be ignored
            ]));
        $res->assertRedirectTo('/checkout');
        $this->assertSame(0, (new OrderModel())->countAllResults());
    }

    public function testCodCheckoutPreservedAndClearsCartAndRendersOrderSuccess(): void
    {
        $this->addSampleCartItem();

        $res = $this->withSession(['_customer_id' => self::$customerId, '_cs_cart' => Services::session()->get('_cs_cart')])
            ->post('/checkout', $this->withCsrf([
                'name'           => 'Buyer One',
                'email'          => 'buyer1@example.com',
                'phone'          => '9876543210',
                'address'        => '123 Main St',
                'landmark'       => 'Near Park',
                'city'           => 'Pune',
                'state'          => 'Maharashtra',
                'pincode'        => '411001',
                'payment_method' => 'cod',
                'total'          => '1.00', // Tampered frontend value ignored
            ]));

        /** @var array<string, mixed>|null $order */
        $order = (new OrderModel())->first();
        $this->assertIsArray($order);
        if (!is_array($order)) {
            $this->fail('Expected COD order to be created.');
        }
        $this->assertSame('cod', $order['payment_method']);
        $this->assertSame('pending', $order['payment_status']);
        $this->assertEquals(1100.00, (float)$order['total']); // Server price 550 * 2 = 1100
        $this->assertCount(1, (new OrderItemModel())->where('order_id', (int)$order['id'])->findAll());
        $this->assertEmpty(Services::session()->get('_cs_cart'));
        $res->assertRedirectTo('/order/' . urlencode((string)$order['order_number']));

        // Order success page works with recent session
        $successRes = $this->withSession(['_customer_id' => self::$customerId, '_recent_orders' => [$order['order_number']]])
            ->get('/order/' . (int)$order['id']);
        $successRes->assertOK();
        $successRes->assertSee((string)$order['order_number']);
    }

    public function testCashfreeCheckoutCommitsOrderAndKeepsCartForRedirect(): void
    {
        $this->addSampleCartItem();

        $res = $this->withSession(['_customer_id' => self::$customerId, '_cs_cart' => Services::session()->get('_cs_cart')])
            ->post('/checkout', $this->withCsrf([
                'name'           => 'Buyer One',
                'email'          => 'buyer1@example.com',
                'phone'          => '9876543210',
                'address'        => '123 Main St',
                'city'           => 'Pune',
                'state'          => 'Maharashtra',
                'pincode'        => '411001',
                'payment_method' => 'cashfree',
                'total'          => '5.00', // Tampered value ignored
            ]));

        /** @var array<string, mixed>|null $order */
        $order = (new OrderModel())->first();
        $this->assertIsArray($order);
        if (!is_array($order)) {
            $this->fail('Expected Cashfree order to be created.');
        }
        $this->assertSame('cashfree', $order['payment_method']);
        $this->assertSame('pending', $order['payment_status']);
        $this->assertEquals(1100.00, (float)$order['total']);
        $this->assertNotEmpty(Services::session()->get('_cs_cart')); // Deferred clearing until Cashfree PAID
        $res->assertRedirectTo('/payment/cashfree/pay/' . (int)$order['id']);
    }

    public function testUnauthorizedCustomerCannotRetryOrViewOthersPayment(): void
    {
        $orderModel = new OrderModel();
        $oid = (int)$orderModel->insert([
            'customer_id' => self::$customerId, 'order_number' => 'OC-2026/27-8888',
            'customer_name' => 'Buyer One', 'customer_email' => 'buyer1@example.com', 'customer_phone' => '9876543210',
            'shipping_address' => '123 St', 'shipping_city' => 'Pune', 'shipping_state' => 'MH', 'shipping_pincode' => '411001',
            'payment_method' => 'cashfree', 'payment_status' => 'failed', 'order_status' => 'pending',
            'subtotal' => '1100.00', 'tax_amount' => '0.00', 'shipping_cost' => '0.00', 'total' => '1100.00',
            'created_at' => date('Y-m-d H:i:s'),
        ], true);

        // Unauthorized other customer cannot call POST /account/orders/{id}/checkout
        $retryRes = $this->withSession(['_customer_id' => self::$otherCustomerId])
            ->post('/account/orders/' . $oid . '/checkout', $this->withCsrf());
        $retryRes->assertRedirectTo('/account');

        // Unauthorized other customer cannot open /payment/cashfree/pay/{id}
        $payRes = $this->withSession(['_customer_id' => self::$otherCustomerId])
            ->get('/payment/cashfree/pay/' . $oid);
        $payRes->assertRedirectTo('/account/login');
    }

    public function testCustomerHistoryCancelAndGuestTrackingRegression(): void
    {
        $orderModel = new OrderModel();
        $oid = (int)$orderModel->insert([
            'customer_id' => self::$customerId, 'order_number' => 'OC-2026/27-7777',
            'customer_name' => 'Buyer One', 'customer_email' => 'buyer1@example.com', 'customer_phone' => '9876543210',
            'shipping_address' => '123 St', 'shipping_city' => 'Pune', 'shipping_state' => 'MH', 'shipping_pincode' => '411001',
            'payment_method' => 'cod', 'payment_status' => 'pending', 'order_status' => 'pending',
            'subtotal' => '550.00', 'tax_amount' => '0.00', 'shipping_cost' => '0.00', 'total' => '550.00',
            'created_at' => date('Y-m-d H:i:s'),
        ], true);

        // Customer portal order history
        $acctRes = $this->withSession(['_customer_id' => self::$customerId])->get('/account');
        $acctRes->assertOK();
        $acctRes->assertSee('OC-2026/27-7777');

        // Guest order tracking
        $trackRes = $this->post('/account/track', $this->withCsrf([
            'order_number' => 'OC-2026/27-7777',
            'contact'      => 'buyer1@example.com',
        ]));
        $trackRes->assertOK();
        $trackRes->assertSee('OC-2026/27-7777');

        // Order cancellation
        $cancelRes = $this->withSession(['_customer_id' => self::$customerId])
            ->post('/account/orders/' . $oid . '/cancel', $this->withCsrf());
        $cancelRes->assertRedirectTo('/account');
        $cancelledRow = $this->findOrderRow($orderModel, $oid);
        $this->assertSame('cancelled', $cancelledRow['order_status']);
    }

    public function testAdminOrderManagementAndControlledPaymentGovernance(): void
    {
        $orderModel = new OrderModel();
        $cfOid = (int)$orderModel->insert([
            'customer_id' => self::$customerId, 'order_number' => 'OC-2026/27-9001',
            'customer_name' => 'Buyer One', 'customer_email' => 'buyer1@example.com', 'customer_phone' => '9876543210',
            'shipping_address' => '123 St', 'shipping_city' => 'Pune', 'shipping_state' => 'MH', 'shipping_pincode' => '411001',
            'payment_method' => 'cashfree', 'payment_status' => 'pending', 'order_status' => 'pending',
            'subtotal' => '1100.00', 'tax_amount' => '0.00', 'shipping_cost' => '0.00', 'total' => '1100.00',
            'created_at' => date('Y-m-d H:i:s'),
        ], true);
        $codOid = (int)$orderModel->insert([
            'customer_id' => self::$customerId, 'order_number' => 'OC-2026/27-9002',
            'customer_name' => 'Buyer One', 'customer_email' => 'buyer1@example.com', 'customer_phone' => '9876543210',
            'shipping_address' => '123 St', 'shipping_city' => 'Pune', 'shipping_state' => 'MH', 'shipping_pincode' => '411001',
            'payment_method' => 'cod', 'payment_status' => 'pending', 'order_status' => 'pending',
            'subtotal' => '550.00', 'tax_amount' => '0.00', 'shipping_cost' => '0.00', 'total' => '550.00',
            'created_at' => date('Y-m-d H:i:s'),
        ], true);

        // Admin orders & detail render with Payment Information card & zero session/secret exposure
        $listRes = $this->withSession(['_admin_id' => self::$adminId])->get('/admin/orders');
        $listRes->assertOK();
        $listRes->assertSee('OC-2026/27-9001');

        $detailRes = $this->withSession(['_admin_id' => self::$adminId])->get('/admin/orders/' . $cfOid);
        $detailRes->assertOK();
        $detailRes->assertSee('Payment Information');
        $detailRes->assertDontSee('TEST_SECRET_KEY');

        // General fulfilment update must NOT flip payment_status to paid
        $this->withSession(['_admin_id' => self::$adminId])
            ->post('/admin/orders/' . $cfOid, $this->withCsrf([
                'order_status'    => 'confirmed',
                'payment_status'  => 'paid',
                'tracking_number' => 'AWB-12345',
            ]))->assertRedirectTo('/admin/orders/' . $cfOid);
        $cfAfter = $this->findOrderRow($orderModel, $cfOid);
        $this->assertSame('confirmed', $cfAfter['order_status']);
        $this->assertSame('pending', $cfAfter['payment_status']);

        // Cashfree orders cannot be reconciled manually
        $this->withSession(['_admin_id' => self::$adminId])
            ->post('/admin/orders/' . $cfOid . '/payment-reconcile', $this->withCsrf([
                'reconcile_status'    => 'paid',
                'reconcile_reference' => 'UTR999999',
                'reconcile_reason'    => 'Attempting override',
            ]))->assertRedirectTo('/admin/orders/' . $cfOid);
        $cfReconcileAfter = $this->findOrderRow($orderModel, $cfOid);
        $this->assertSame('pending', $cfReconcileAfter['payment_status']);

        // COD manual reconciliation requires ref + reason and writes audit row
        $this->withSession(['_admin_id' => self::$adminId])
            ->post('/admin/orders/' . $codOid . '/payment-reconcile', $this->withCsrf([
                'reconcile_status'    => 'paid',
                'reconcile_reference' => 'CASH-RCPT-881',
                'reconcile_reason'    => 'Cash collected by courier and settled',
            ]))->assertRedirectTo('/admin/orders/' . $codOid);
        $codAfter = $this->findOrderRow($orderModel, $codOid);
        $this->assertSame('paid', $codAfter['payment_status']);
    }

    public function testCredentialsNeverExposedInAdminOrFrontendAndAdminErrorSanitized(): void
    {
        // Seed legacy DB credentials to verify they are neither loaded, displayed, nor retained
        $settingModel = new SettingModel();
        $settingModel->setSetting('cashfree_app_id', 'DB_LEAK_APP_ID');
        $settingModel->setSetting('cashfree_secret_key', 'DB_LEAK_SECRET_KEY');

        // 1. Admin Settings view must never expose DB or .env credentials
        $settingsRes = $this->withSession(['_admin_id' => self::$adminId])->get('/admin/settings');
        $settingsRes->assertOK();
        $settingsRes->assertSee('Configured in server .env');
        $settingsRes->assertDontSee('TEST_APP_ID');
        $settingsRes->assertDontSee('TEST_SECRET_KEY');
        $settingsRes->assertDontSee('DB_LEAK_APP_ID');
        $settingsRes->assertDontSee('DB_LEAK_SECRET_KEY');

        // 2. Saving Cashfree settings must reject/ignore posted credentials and purge legacy DB credentials
        $saveRes = $this->withSession(['_admin_id' => self::$adminId])
            ->post('/admin/settings', $this->withCsrf([
                'section'             => 'cashfree',
                'cashfree_enabled'    => '1',
                'cashfree_app_id'     => 'POSTED_APP_ID',
                'cashfree_secret_key' => 'POSTED_SECRET_KEY',
            ]));
        $saveRes->assertRedirectTo('/admin/settings');
        $this->assertNull($settingModel->find('cashfree_app_id'));
        $this->assertNull($settingModel->find('cashfree_secret_key'));

        // 3. Frontend checkout view must never expose gateway credentials
        $this->addSampleCartItem();
        $checkoutRes = $this->withSession(['_customer_id' => self::$customerId, '_cs_cart' => Services::session()->get('_cs_cart')])
            ->get('/checkout');
        $checkoutRes->assertOK();
        $checkoutRes->assertDontSee('TEST_APP_ID');
        $checkoutRes->assertDontSee('TEST_SECRET_KEY');

        // 4. Admin Cashfree sync failure shows generic message (never raw exception / SQL table names)
        $orderModel = new OrderModel();
        $cfOid = (int)$orderModel->insert([
            'customer_id' => self::$customerId, 'order_number' => 'OC-2026/27-9099',
            'customer_name' => 'Buyer One', 'customer_email' => 'buyer1@example.com', 'customer_phone' => '9876543210',
            'shipping_address' => '123 St', 'shipping_city' => 'Pune', 'shipping_state' => 'MH', 'shipping_pincode' => '411001',
            'payment_method' => 'cashfree', 'payment_status' => 'pending', 'order_status' => 'pending',
            'subtotal' => '1100.00', 'tax_amount' => '0.00', 'shipping_cost' => '0.00', 'total' => '1100.00',
            'created_at' => date('Y-m-d H:i:s'),
        ], true);

        $db = \Config\Database::connect('tests');
        $db->query('ALTER TABLE db_payment_transactions RENAME TO db_payment_transactions_tmp');
        try {
            $syncRes = $this->withSession(['_admin_id' => self::$adminId])
                ->post('/admin/orders/' . $cfOid . '/cashfree-sync', $this->withCsrf());
            $syncRes->assertRedirectTo('/admin/orders/' . $cfOid);
            $flashErr = (string)Services::session()->getFlashdata('error');
            $this->assertStringContainsString('logged server-side', $flashErr);
            $this->assertStringNotContainsString('db_payment_transactions', $flashErr);
            $this->assertStringNotContainsString('TEST_SECRET_KEY', $flashErr);
        } finally {
            $db->query('ALTER TABLE db_payment_transactions_tmp RENAME TO db_payment_transactions');
        }
    }

    public function testCsrfProtectsNormalPostRoutesAndExcludesCashfreeWebhooks(): void
    {
        // 1. Normal storefront, account, cart API, and admin POST routes must reject missing CSRF tokens
        $this->addSampleCartItem();
        foreach ([
            ['/checkout', ['_customer_id' => self::$customerId, '_cs_cart' => Services::session()->get('_cs_cart')], ['name' => 'Test']],
            ['/api/cart/update', ['_cs_cart' => Services::session()->get('_cs_cart')], ['key' => 'x', 'quantity' => 1]],
            ['/account/orders/1/checkout', ['_customer_id' => self::$customerId], []],
            ['/admin/orders/1', ['_admin_id' => self::$adminId], ['order_status' => 'confirmed']],
        ] as [$uri, $sess, $payload]) {
            $blocked = false;
            try {
                $this->withSession($sess)->post($uri, $payload);
            } catch (\CodeIgniter\Security\Exceptions\SecurityException) {
                $blocked = true;
            }
            $this->assertTrue($blocked, 'Expected SecurityException (CSRF protection) on POST ' . $uri);
        }

        // 2. Cart API update succeeds when valid CSRF token is included
        $this->addSampleCartItem();
        $cartItems = Services::session()->get('_cs_cart');
        $cartKey = is_array($cartItems) ? (string)array_key_first($cartItems) : '';
        $cartApiRes = $this->withSession(['_customer_id' => self::$customerId, '_cs_cart' => $cartItems])
            ->post('/api/cart/update', $this->withCsrf(['key' => $cartKey, 'quantity' => 3]));
        $cartApiRes->assertOK();

        // 3. Cashfree webhook routes bypass CSRF cleanly (controller handles signature/header checks instead)
        $whPrimary = $this->post('/webhooks/cashfree');
        $whPrimary->assertStatus(400);

        $whAlias = $this->withHeaders([
            'x-webhook-signature' => 'invalid_sig',
            'x-webhook-timestamp' => (string)time(),
        ])->withBody('{"type":"TEST"}')->post('/payment/cashfree/webhook');
        $whAlias->assertStatus(401);
    }
}
