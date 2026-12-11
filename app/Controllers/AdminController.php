<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\CatalogService;
use App\Models\ContactMessageModel;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\PolicyModel;
use App\Models\SettingModel;
use Config\Database;

class AdminController extends BaseController
{
    protected AuthService $auth;
    protected CatalogService $catalog;

    public function __construct()
    {
        $this->auth = new AuthService();
        $this->catalog = new CatalogService();
    }

    public function loginForm()
    {
        if ($this->auth->check()) {
            return redirect()->to('/admin');
        }
        return view('admin/login', ['pageTitle' => 'Admin Sign In – Okina Craft']);
    }

    public function loginPost()
    {
        $email = trim((string)$this->request->getPost('email'));
        $password = (string)$this->request->getPost('password');

        $res = $this->auth->attempt($email, $password);
        if (!$res['ok']) {
            session()->setFlashdata('error', $res['error']);
            return redirect()->to('/admin/login');
        }

        session()->setFlashdata('success', 'Welcome back, ' . $res['admin']['name'] . '!');
        return redirect()->to('/admin');
    }

    public function logout()
    {
        $this->auth->logout();
        session()->setFlashdata('info', 'You have been signed out.');
        return redirect()->to('/admin/login');
    }

    public function dashboard()
    {
        $admin = $this->auth->admin();
        $db = Database::connect();

        $stats = [
            'total_orders'    => $db->table('orders')->countAllResults(),
            'pending_orders'  => $db->table('orders')->whereIn('order_status', ['pending', 'confirmed', 'printing'])->countAllResults(),
            'revenue'         => (float)($db->table('orders')->selectSum('total')->where('order_status !=', 'cancelled')->get()->getRowArray()['total'] ?? 0),
            'total_products'  => $db->table('products')->countAllResults(),
            'sold_out'        => $db->table('products')->where('available', 0)->countAllResults(),
            'unread_messages' => $db->table('contact_messages')->where('status', 'unread')->countAllResults(),
        ];

        $recentOrders = $db->table('orders')->orderBy('id', 'DESC')->limit(8)->get()->getResultArray();

        return view('admin/dashboard', [
            'pageTitle'    => 'Dashboard – Admin',
            'adminNav'     => 'dashboard',
            'admin'        => $admin,
            'stats'        => $stats,
            'recentOrders' => $recentOrders,
        ]);
    }

    public function products()
    {
        $admin = $this->auth->admin();
        $q = trim((string)$this->request->getGet('q'));
        $products = $this->catalog->getAllProducts('featured', null, null, null, true);

        if ($q !== '') {
            $ql = mb_strtolower($q);
            $products = array_values(array_filter($products, fn($p) =>
                str_contains(mb_strtolower($p['title']), $ql)
                || str_contains(mb_strtolower($p['product_type']), $ql)
                || str_contains(mb_strtolower($p['handle']), $ql)
            ));
        }

        return view('admin/products', [
            'pageTitle' => 'Products – Admin',
            'adminNav'  => 'products',
            'admin'     => $admin,
            'products'  => $products,
            'q'         => $q,
        ]);
    }

    public function productForm(?int $id = null)
    {
        $admin = $this->auth->admin();
        $product = $id ? $this->catalog->getProductById($id) : null;
        if ($id && !$product) {
            session()->setFlashdata('error', 'Product not found.');
            return redirect()->to('/admin/products');
        }

        return view('admin/product_form', [
            'pageTitle'   => ($product ? 'Edit Product' : 'Add Product') . ' – Admin',
            'adminNav'    => 'products',
            'admin'       => $admin,
            'product'     => $product,
            'collections' => $this->catalog->getAllCollections(),
        ]);
    }

    public function productSave(?int $id = null)
    {
        $request = $this->request;
        $opt1Name = trim((string)$request->getPost('option1_name')) ?: trim((string)$request->getPost('option_name')) ?: 'Color';
        $opt2Name = trim((string)$request->getPost('option2_name')) ?: 'Size';

        $vOpt1s   = $request->getPost('variant_opt1') ?? [];
        $vOpt2s   = $request->getPost('variant_opt2') ?? [];
        $vTitles  = $request->getPost('variant_title') ?? [];
        $vPrices  = $request->getPost('variant_price') ?? [];
        $vSkus    = $request->getPost('variant_sku') ?? [];
        $vQtys    = $request->getPost('variant_qty') ?? [];
        $vAvails  = $request->getPost('variant_available') ?? [];

        $variants = [];
        $opt1Vals = [];
        $opt2Vals = [];
        $basePrice = (float)($request->getPost('price') ?: 0);

        $rowCount = max(count($vOpt1s), count($vTitles));
        if ($rowCount > 0) {
            for ($idx = 0; $idx < $rowCount; $idx++) {
                $o1 = isset($vOpt1s[$idx]) ? trim((string)$vOpt1s[$idx]) : (isset($vTitles[$idx]) ? trim((string)$vTitles[$idx]) : '');
                $o2 = isset($vOpt2s[$idx]) ? trim((string)$vOpt2s[$idx]) : '';
                if ($o1 === '' && $o2 === '') continue;

                $title = ($o1 !== '' && $o2 !== '') ? "{$o1} / {$o2}" : ($o1 !== '' ? $o1 : $o2);
                $vp = isset($vPrices[$idx]) && $vPrices[$idx] !== '' ? (float)$vPrices[$idx] : $basePrice;

                $variants[] = [
                    'title'         => $title,
                    'option1'       => $o1 !== '' ? $o1 : null,
                    'option2'       => $o2 !== '' ? $o2 : null,
                    'price'         => $vp,
                    'sku'           => trim((string)($vSkus[$idx] ?? '')),
                    'inventory_qty' => max(0, (int)($vQtys[$idx] ?? 50)),
                    'available'     => !empty($vAvails[$idx]) ? 1 : 0,
                ];

                if ($o1 !== '' && $o1 !== 'Default Title') $opt1Vals[] = $o1;
                if ($o2 !== '') $opt2Vals[] = $o2;
            }
        }

        $options = [];
        if (!empty($opt1Vals)) {
            $options[] = [
                'name'     => $opt1Name,
                'position' => 1,
                'values'   => array_values(array_unique($opt1Vals)),
            ];
        }
        if (!empty($opt2Vals)) {
            $options[] = [
                'name'     => $opt2Name,
                'position' => 2,
                'values'   => array_values(array_unique($opt2Vals)),
            ];
        }

        $images = [];
        $existingImgs = $request->getPost('existing_images') ?? [];
        $existingImgVariants = $request->getPost('existing_image_variants') ?? [];
        if (is_array($existingImgs)) {
            foreach ($existingImgs as $imgIdx => $src) {
                $src = trim((string)$src);
                if ($src !== '') {
                    $vVal = isset($existingImgVariants[$imgIdx]) ? trim((string)$existingImgVariants[$imgIdx]) : '';
                    $images[] = [
                        'src'           => $src,
                        'alt'           => (string)$request->getPost('title'),
                        'variant_value' => $vVal !== '' ? $vVal : null,
                    ];
                }
            }
        }

        $files = $request->getFileMultiple('new_images');
        if ($files) {
            foreach ($files as $f) {
                if ($f && $f->isValid() && !$f->hasMoved()) {
                    $up = handle_ci4_image_upload($f, 'products');
                    if ($up['ok']) {
                        $images[] = [
                            'src'           => $up['path'],
                            'alt'           => (string)$request->getPost('title'),
                            'variant_value' => null,
                        ];
                    }
                }
            }
        }

        $collectionIds = array_map('intval', (array)($request->getPost('collection_ids') ?? []));

        // Bulk / Tiered Pricing
        $enableBulk = !empty($request->getPost('enable_bulk_pricing')) ? 1 : 0;
        $tierMinQtys = $request->getPost('tier_min_qty') ?? [];
        $tierMaxQtys = $request->getPost('tier_max_qty') ?? [];
        $tierPrices  = $request->getPost('tier_unit_price') ?? [];
        $tierDiscounts = $request->getPost('tier_discount_percent') ?? [];

        $bulkTiers = [];
        if ($enableBulk && is_array($tierMinQtys) && count($tierMinQtys) > 0) {
            foreach ($tierMinQtys as $tIdx => $minQ) {
                $minQ = (int)$minQ;
                if ($minQ <= 0) continue;
                $rawMax = isset($tierMaxQtys[$tIdx]) ? trim((string)$tierMaxQtys[$tIdx]) : '';
                $maxQ = ($rawMax !== '' && $rawMax !== '+' && is_numeric($rawMax)) ? (int)$rawMax : null;
                $uPrice = isset($tierPrices[$tIdx]) && $tierPrices[$tIdx] !== '' ? (float)$tierPrices[$tIdx] : $basePrice;
                $disc = isset($tierDiscounts[$tIdx]) && $tierDiscounts[$tIdx] !== '' ? (float)$tierDiscounts[$tIdx] : 0.0;
                if ($disc <= 0 && $basePrice > 0 && $uPrice < $basePrice) {
                    $disc = round((($basePrice - $uPrice) / $basePrice) * 100, 1);
                }
                $bulkTiers[] = [
                    'min_qty'          => $minQ,
                    'max_qty'          => $maxQ,
                    'unit_price'       => $uPrice,
                    'discount_percent' => $disc,
                ];
            }
            usort($bulkTiers, fn($a, $b) => $a['min_qty'] <=> $b['min_qty']);
        }

        $rawGst = $request->getPost('gst_rate');
        $gstRate = ($rawGst !== null && $rawGst !== '') ? max(0, min(100, (float)$rawGst)) : 5.00;
        $hsnCode = trim((string)$request->getPost('hsn_code')) ?: '6109';

        try {
            $savedId = $this->catalog->saveProduct($id, [
                'title'               => $request->getPost('title'),
                'handle'              => $request->getPost('handle'),
                'body_html'           => $request->getPost('body_html'),
                'vendor'              => $request->getPost('vendor') ?: 'Okina Craft',
                'product_type'        => $request->getPost('product_type'),
                'tags'                => $request->getPost('tags'),
                'price'               => $basePrice,
                'compare_at_price'    => $request->getPost('compare_at_price'),
                'gst_rate'            => $gstRate,
                'hsn_code'            => $hsnCode,
                'available'           => !empty($request->getPost('available')) ? 1 : 0,
                'allow_custom_upload' => !empty($request->getPost('allow_custom_upload')) ? 1 : 0,
                'free_delivery'       => !empty($request->getPost('free_delivery')) ? 1 : 0,
                'enable_bulk_pricing' => $enableBulk,
                'bulk_tiers_json'     => !empty($bulkTiers) ? $bulkTiers : null,
                'status'              => in_array($request->getPost('status'), ['active', 'draft'], true) ? $request->getPost('status') : 'active',
                'options'             => $options,
            ], $variants, $images, $collectionIds);

            session()->setFlashdata('success', $id ? 'Product updated successfully.' : 'Product created successfully.');
            return redirect()->to('/admin/products/' . $savedId . '/edit');
        } catch (\Throwable $e) {
            log_message('error', 'productSave error: ' . $e->getMessage());
            session()->setFlashdata('error', 'Could not save product: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }
    }

    public function productDelete(int $id)
    {
        $this->catalog->deleteProduct($id);
        session()->setFlashdata('success', 'Product deleted.');
        return redirect()->to('/admin/products');
    }

    public function productUploadImage()
    {
        $file = $this->request->getFile('image');
        $up = handle_ci4_image_upload($file, 'products');
        if (!$up['ok']) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'        => false,
                'error'     => $up['error'] ?? 'Upload failed.',
                'csrf_name' => csrf_token(),
                'csrf_hash' => csrf_hash(),
            ]);
        }

        return $this->response->setJSON([
            'ok'        => true,
            'path'      => $up['path'],
            'url'       => base_url($up['path']),
            'csrf_name' => csrf_token(),
            'csrf_hash' => csrf_hash(),
        ]);
    }

    public function collections()
    {
        $admin = $this->auth->admin();
        return view('admin/collections', [
            'pageTitle'   => 'Collections – Admin',
            'adminNav'    => 'collections',
            'admin'       => $admin,
            'collections' => $this->catalog->getAllCollections(),
        ]);
    }

    public function collectionSave()
    {
        $db = Database::connect();
        $action = (string)$this->request->getPost('action') ?: 'create';

        if ($action === 'delete') {
            $cid = (int)$this->request->getPost('id');
            if ($cid > 0) {
                $db->table('collections')->where('id', $cid)->delete();
                session()->setFlashdata('success', 'Collection removed.');
            }
            return redirect()->to('/admin/collections');
        }

        $cid = (int)$this->request->getPost('id');
        $title = trim((string)$this->request->getPost('title'));
        $handle = trim((string)$this->request->getPost('handle')) ?: slugify($title);
        $shape = in_array($this->request->getPost('card_shape'), ['standard', 'arch', 'blob'], true) ? $this->request->getPost('card_shape') : 'standard';
        $cols = in_array((int)$this->request->getPost('desktop_cols'), [2, 3, 4], true) ? (int)$this->request->getPost('desktop_cols') : 4;
        $showHome = !empty($this->request->getPost('show_on_home')) ? 1 : 0;
        $homeOrder = (int)($this->request->getPost('home_order') ?: 99);

        if ($title === '') {
            session()->setFlashdata('error', 'Collection title is required.');
            return redirect()->to('/admin/collections');
        }

        $colData = [
            'title'        => $title,
            'handle'       => $handle,
            'card_shape'   => $shape,
            'desktop_cols' => $cols,
            'show_on_home' => $showHome,
            'home_order'   => $homeOrder,
        ];

        if ($cid > 0) {
            $db->table('collections')->where('id', $cid)->update($colData);
            session()->setFlashdata('success', 'Collection updated.');
        } else {
            $colData['created_at'] = date('Y-m-d H:i:s');
            $db->table('collections')->insert($colData);
            session()->setFlashdata('success', 'Collection created.');
        }

        return redirect()->to('/admin/collections');
    }

    public function orders()
    {
        $admin = $this->auth->admin();
        $status = (string)$this->request->getGet('status') ?: 'all';
        $db = Database::connect();

        $builder = $db->table('orders')->orderBy('id', 'DESC');
        if ($status !== 'all') {
            $builder->where('order_status', $status);
        }
        $orders = $builder->get()->getResultArray();

        $txByOrder = [];
        if (!empty($orders) && $db->tableExists('payment_transactions')) {
            $orderIds = array_map(static fn($o) => (int)$o['id'], $orders);
            $txRows = $db->table('payment_transactions')
                ->select('order_id, gateway, gateway_order_id, gateway_payment_id, status, created_at')
                ->whereIn('order_id', $orderIds)
                ->orderBy('id', 'DESC')
                ->get()
                ->getResultArray();
            foreach ($txRows as $tx) {
                $oid = (int)$tx['order_id'];
                if (!isset($txByOrder[$oid])) {
                    $txByOrder[$oid] = [
                        'attempts'           => 0,
                        'gateway'            => $tx['gateway'] ?? '',
                        'gateway_order_id'   => $tx['gateway_order_id'] ?? '',
                        'gateway_payment_id' => $tx['gateway_payment_id'] ?? '',
                    ];
                }
                $txByOrder[$oid]['attempts']++;
                if ($txByOrder[$oid]['gateway_payment_id'] === '' && !empty($tx['gateway_payment_id'])) {
                    $txByOrder[$oid]['gateway_payment_id'] = (string)$tx['gateway_payment_id'];
                }
            }
        }

        return view('admin/orders', [
            'pageTitle' => 'Orders – Admin',
            'adminNav'  => 'orders',
            'admin'     => $admin,
            'orders'    => $orders,
            'txByOrder' => $txByOrder,
            'status'    => $status,
        ]);
    }

    public function orderDetail(int $id)
    {
        $admin = $this->auth->admin();
        $orderModel = new OrderModel();
        $order = $orderModel->find($id);
        if (!$order) {
            session()->setFlashdata('error', 'Order not found.');
            return redirect()->to('/admin/orders');
        }

        $itemModel = new OrderItemModel();
        $order['items'] = $itemModel->where('order_id', $id)->findAll();

        $transactions = [];
        try {
            $transactions = (new \App\Models\PaymentTransactionModel())->getByOrderId($id);
        } catch (\Throwable) {
        }

        return view('admin/order_detail', [
            'pageTitle'    => 'Order ' . $order['order_number'] . ' – Admin',
            'adminNav'     => 'orders',
            'admin'        => $admin,
            'order'        => $order,
            'transactions' => $transactions,
        ]);
    }

    public function orderUpdate(int $id)
    {
        $allowedOrder = ['pending', 'confirmed', 'printing', 'shipped', 'delivered', 'cancelled'];
        $os = in_array($this->request->getPost('order_status'), $allowedOrder, true) ? $this->request->getPost('order_status') : 'pending';
        $tracking = trim((string)$this->request->getPost('tracking_number'));

        // Keep payment_status independent and protected from casual manual flips
        $orderModel = new OrderModel();
        $orderModel->update($id, [
            'order_status'    => $os,
            'tracking_number' => $tracking,
            'updated_at'      => date('Y-m-d H:i:s'),
        ]);

        session()->setFlashdata('success', 'Fulfilment status & tracking updated.');
        return redirect()->to('/admin/orders/' . $id);
    }

    /**
     * Controlled, audited payment status reconciliation for manual/offline orders (e.g. COD / direct UPI).
     * Online Cashfree orders must be verified strictly through Cashfree APIs / webhooks.
     */
    public function orderPaymentReconcile(int $id)
    {
        $admin = $this->auth->admin();
        $orderModel = new OrderModel();
        $order = $orderModel->find($id);
        if (!$order) {
            session()->setFlashdata('error', 'Order not found.');
            return redirect()->to('/admin/orders');
        }

        if (($order['payment_method'] ?? '') === 'cashfree') {
            session()->setFlashdata('error', 'Cashfree payments must be verified via Sync Status from Cashfree, never marked paid manually.');
            return redirect()->to('/admin/orders/' . $id);
        }

        $allowedPay = ['pending', 'awaiting_verification', 'paid', 'failed', 'cancelled', 'partially_refunded', 'refunded'];
        $newStatus = trim((string)$this->request->getPost('reconcile_status'));
        $reference = trim((string)$this->request->getPost('reconcile_reference'));
        $reason = trim((string)$this->request->getPost('reconcile_reason'));

        if (!in_array($newStatus, $allowedPay, true)) {
            session()->setFlashdata('error', 'Invalid payment status selected.');
            return redirect()->to('/admin/orders/' . $id);
        }
        if (strlen($reference) < 4 || strlen($reason) < 8) {
            session()->setFlashdata('error', 'Manual payment reconciliation requires both a valid UTR/Receipt Reference (min 4 chars) and an Audit Reason (min 8 chars).');
            return redirect()->to('/admin/orders/' . $id);
        }

        $now = date('Y-m-d H:i:s');
        $adminActor = (string)($admin['email'] ?? 'admin');
        $txModel = new \App\Models\PaymentTransactionModel();
        $txModel->insert([
            'order_id'           => $id,
            'gateway'            => 'manual_' . ($order['payment_method'] ?: 'offline'),
            'gateway_order_id'   => 'MANUAL-' . $id . '-' . time(),
            'gateway_payment_id' => substr($reference, 0, 64),
            'amount'             => number_format((float)$order['total'], 2, '.', ''),
            'currency'           => 'INR',
            'status'             => $newStatus,
            'payment_method'     => (string)($order['payment_method'] ?: 'offline'),
            'response_code'      => 'ADMIN_AUDIT',
            'failure_reason'     => substr("Audit ({$adminActor}): {$reason}", 0, 250),
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);

        $orderModel->update($id, [
            'payment_status' => $newStatus,
            'updated_at'     => $now,
        ]);

        log_message('info', "Admin manual payment reconciliation: order={$order['order_number']}, admin={$adminActor}, status={$newStatus}, ref={$reference}");
        session()->setFlashdata('success', 'Audited payment reconciliation saved (' . strtoupper(str_replace('_', ' ', $newStatus)) . ').');
        return redirect()->to('/admin/orders/' . $id);
    }

    public function orderDelete(int $id)
    {
        $orderModel = new OrderModel();
        $order = $orderModel->find($id);
        if (!$order) {
            session()->setFlashdata('error', 'Order not found.');
            return redirect()->to('/admin/orders');
        }

        $db = Database::connect();
        $db->transStart();
        $db->table('order_items')->where('order_id', $id)->delete();
        $db->table('orders')->where('id', $id)->delete();
        $db->transComplete();

        if (!$db->transStatus()) {
            session()->setFlashdata('error', 'Could not delete order.');
            return redirect()->to('/admin/orders/' . $id);
        }

        session()->setFlashdata('success', 'Order ' . $order['order_number'] . ' deleted.');

        $status = (string)$this->request->getPost('return_status');
        $allowedStatuses = ['pending', 'confirmed', 'printing', 'shipped', 'delivered', 'cancelled'];
        if (in_array($status, $allowedStatuses, true)) {
            return redirect()->to('/admin/orders?status=' . $status);
        }

        return redirect()->to('/admin/orders');
    }

    public function messages()
    {
        $admin = $this->auth->admin();
        $msgModel = new ContactMessageModel();
        $messages = $msgModel->orderBy('id', 'DESC')->findAll();

        return view('admin/messages', [
            'pageTitle' => 'Messages – Admin',
            'adminNav'  => 'messages',
            'admin'     => $admin,
            'messages'  => $messages,
        ]);
    }

    public function messageAction()
    {
        $id = (int)$this->request->getPost('id');
        $action = (string)$this->request->getPost('action') ?: 'read';
        $model = new ContactMessageModel();

        if ($id > 0) {
            if ($action === 'delete') {
                $model->delete($id);
                session()->setFlashdata('success', 'Message deleted.');
            } else {
                $model->update($id, ['status' => 'read']);
                session()->setFlashdata('success', 'Marked as read.');
            }
        }
        return redirect()->to('/admin/messages');
    }

    public function orderCashfreeSync(int $id)
    {
        $orderModel = new OrderModel();
        $order = $orderModel->find($id);
        if (!$order) {
            session()->setFlashdata('error', 'Order not found.');
            return redirect()->to('/admin/orders');
        }

        $cf = new \App\Libraries\CashfreeService();
        try {
            $sync = $cf->verifyAndSyncOrder($order);
            if (!empty($sync['paid'])) {
                $ref = (string)(($sync['gateway_payment_id'] ?? '') ?: ($sync['gateway_order_id'] ?? ''));
                session()->setFlashdata('success', 'Cashfree payment verified as PAID' . ($ref !== '' ? ' (' . $ref . ')' : '') . '.');
            } else {
                session()->setFlashdata('info', 'Cashfree status synced: ' . ($sync['status'] ?? 'PENDING') . ' — ' . ($sync['message'] ?? ''));
            }
        } catch (\Throwable $e) {
            $errInfo = $cf->classifyError($e);
            $cf->logPaymentEvent('error', [
                'order_id'        => $id,
                'event_type'      => 'admin_manual_sync',
                'payment_status'  => (string)($order['payment_status'] ?? 'pending'),
                'api_status_code' => $errInfo['http_code'],
                'error_category'  => $errInfo['category'],
                'error_detail'    => $cf->formatSafeErrorDetail($e),
            ]);
            log_message('error', 'Admin Cashfree sync failed [order_id=' . $id . ']: ' . $cf->sanitizeSensitiveText($e->getMessage()));
            session()->setFlashdata('error', 'Cashfree payment sync failed. Technical details have been logged server-side.');
        }

        return redirect()->to('/admin/orders/' . $id);
    }

    public function settings()
    {
        $admin = $this->auth->admin();
        $settingModel = new SettingModel();
        $policyModel = new PolicyModel();
        $cf = new \App\Libraries\CashfreeService();
        $settingsMap = $settingModel->getAllAsMap();
        // Never expose legacy or stored gateway credential values to views.
        unset($settingsMap['cashfree_app_id'], $settingsMap['cashfree_secret_key']);

        return view('admin/settings', [
            'pageTitle'             => 'Settings – Admin',
            'adminNav'              => 'settings',
            'admin'                 => $admin,
            'settings'              => $settingsMap,
            'policies'              => $policyModel->orderBy('slug', 'ASC')->findAll(),
            'cashfreeSdkInstalled'  => $cf->isSdkAvailable(),
            'cashfreeEnvMode'       => $cf->getEnvironment(),
            'cashfreeMissingEnv'    => $cf->validateConfiguration(),
            'cashfreeEnvConfigured' => $cf->isConfigured(),
            'cashfreeWebhookUrl'    => base_url('/webhooks/cashfree'),
        ]);
    }

    public function settingsSave()
    {
        $admin = $this->auth->admin();
        $section = (string)$this->request->getPost('section') ?: 'general';
        $settingModel = new SettingModel();

        if ($section === 'password') {
            $newPass = (string)$this->request->getPost('new_password');
            $confirm = (string)$this->request->getPost('confirm_password');
            if (strlen($newPass) < 8) {
                session()->setFlashdata('error', 'New password must be at least 8 characters.');
                return redirect()->to('/admin/settings');
            }
            if ($newPass !== $confirm) {
                session()->setFlashdata('error', 'Passwords do not match.');
                return redirect()->to('/admin/settings');
            }
            $this->auth->updatePassword((int)$admin['id'], $newPass);
            session()->setFlashdata('success', 'Admin password updated successfully.');
            return redirect()->to('/admin/settings');
        }

        if ($section === 'policy') {
            $slug = trim((string)$this->request->getPost('policy_slug'));
            $title = trim((string)$this->request->getPost('policy_title'));
            $body = (string)$this->request->getPost('policy_body');
            if ($slug !== '' && $title !== '') {
                $policyModel = new PolicyModel();
                $policyModel->save([
                    'slug'       => $slug,
                    'title'      => $title,
                    'body_html'  => $body,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                session()->setFlashdata('success', 'Policy "' . $title . '" saved.');
            }
            return redirect()->to('/admin/settings');
        }

        if ($section === 'cashfree') {
            $cfEnabled = $this->request->getPost('cashfree_enabled') === '1' ? '1' : '0';
            $settingModel->setSetting('cashfree_enabled', $cfEnabled);

            // Credentials belong strictly in server .env; remove any legacy DB entries if present.
            $settingModel->whereIn('setting_key', ['cashfree_app_id', 'cashfree_secret_key'])->delete();

            session()->setFlashdata('success', 'Cashfree checkout toggle updated. API credentials remain managed strictly via server .env.');
            return redirect()->to('/admin/settings');
        }

        if ($section === 'smtp') {
            $smtpFields = [
                'smtp_host'   => trim((string)$this->request->getPost('smtp_host')),
                'smtp_port'   => trim((string)$this->request->getPost('smtp_port') ?: '465'),
                'smtp_user'   => trim((string)$this->request->getPost('smtp_user')),
                'smtp_pass'   => trim((string)$this->request->getPost('smtp_pass')),
                'smtp_crypto' => trim((string)$this->request->getPost('smtp_crypto') ?: 'ssl'),
            ];
            foreach ($smtpFields as $k => $v) {
                $settingModel->setSetting($k, $v);
            }
            session()->setFlashdata('success', 'cPanel SMTP settings updated successfully.');
            return redirect()->to('/admin/settings');
        }

        if ($section === 'smtp_test') {
            $testTo = trim((string)$this->request->getPost('test_email')) ?: ($admin['email'] ?? 'support@okinacraft.com');
            $storeName = store_setting('store_name', 'Okina Craft');
            $res = send_store_email(
                $testTo,
                "{$storeName} cPanel SMTP Test Successful",
                "Hello!\n\nThis is a confirmation that your cPanel SMTP server is working correctly on {$storeName}.\nSent at: " . date('Y-m-d H:i:s')
            );
            if ($res['ok']) {
                session()->setFlashdata('success', "Test email sent successfully to {$testTo} via cPanel SMTP!");
            } else {
                session()->setFlashdata('error', "SMTP sending failed: " . ($res['error'] ?? 'Check credentials'));
            }
            return redirect()->to('/admin/settings');
        }

        $fields = [
            'store_name'              => trim((string)$this->request->getPost('store_name') ?: 'Okina Craft'),
            'store_email'             => trim((string)$this->request->getPost('store_email') ?: 'okinacraft@gmail.com'),
            'whatsapp_number'         => preg_replace('/\D+/', '', (string)$this->request->getPost('whatsapp_number') ?: '7827747556'),
            'instagram_handle'        => trim((string)$this->request->getPost('instagram_handle') ?: 'okina_craft', '@ '),
            'business_address'        => trim((string)$this->request->getPost('business_address') ?: 'Ground Floor, Property No. 3, Khasra No. 31/2, Street No. 10, Surender Colony, Jharoda Majra Part-2, New Delhi, North Delhi, Delhi - 110084, India.'),
            'business_hours'          => trim((string)$this->request->getPost('business_hours') ?: 'Monday–Saturday, 10:00 AM–7:00 PM'),
            'shipping_flat_rate'      => (string)max(0, (float)$this->request->getPost('shipping_flat_rate') ?: 60),
            'free_shipping_threshold' => (string)max(0, (float)$this->request->getPost('free_shipping_threshold') ?: 999),
            'upi_id'                  => trim((string)$this->request->getPost('upi_id')),
            'cod_enabled'             => $this->request->getPost('cod_enabled') === '1' ? '1' : '0',
            'google_client_id'        => trim((string)$this->request->getPost('google_client_id')),
            'video_heading'           => trim((string)$this->request->getPost('video_heading') ?: 'How to Buy from Okina Craft'),
        ];

        foreach ($fields as $k => $v) {
            $settingModel->setSetting($k, $v);
        }

        session()->setFlashdata('success', 'Store settings updated.');
        return redirect()->to('/admin/settings');
    }
}
