<?php

namespace App\Libraries;

use Config\Database;

class CartService
{
    private const SESSION_KEY = '_cs_cart';
    private const TOKEN_SESSION_KEY = '_oc_cart_token';
    private const TOKEN_COOKIE = 'oc_cart_token';
    private static bool $tableReady = false;

    private function session()
    {
        return \Config\Services::session();
    }

    private function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (isset($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] === 'on');
    }

    private function ensureTable(): void
    {
        if (self::$tableReady) {
            return;
        }
        CatalogService::ensureBootstrapped();
        try {
            $db = Database::connect();
            if (!$db->tableExists('saved_carts')) {
                $forge = \Config\Database::forge();
                $forge->addField([
                    'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                    'cart_token'  => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                    'customer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                    'items_json'  => ['type' => 'TEXT', 'null' => true],
                    'updated_at'  => ['type' => 'DATETIME', 'null' => true],
                ]);
                $forge->addKey('id', true);
                $forge->addKey('cart_token');
                $forge->addKey('customer_id');
                $forge->createTable('saved_carts', true);
            }
            self::$tableReady = true;
        } catch (\Throwable $e) {
            log_message('error', 'Cart table ensure error: ' . $e->getMessage());
        }
    }

    private function getCustomerId(): ?int
    {
        $id = (int)$this->session()->get('_customer_id');
        return $id > 0 ? $id : null;
    }

    private function setTokenCookie(string $token, int $ttlSeconds): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        setcookie(self::TOKEN_COOKIE, $token, [
            'expires'  => $ttlSeconds > 0 ? (time() + $ttlSeconds) : (time() - 3600),
            'path'     => '/',
            'secure'   => $this->isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function getCartToken(bool $create = false): ?string
    {
        $sessToken = (string)$this->session()->get(self::TOKEN_SESSION_KEY);
        if (preg_match('/\A[a-f0-9]{32,64}\z/', $sessToken) === 1) {
            return $sessToken;
        }

        $cookieToken = (string)($_COOKIE[self::TOKEN_COOKIE] ?? '');
        if (preg_match('/\A[a-f0-9]{32,64}\z/', $cookieToken) === 1) {
            $this->session()->set(self::TOKEN_SESSION_KEY, $cookieToken);
            return $cookieToken;
        }

        if (!$create) {
            return null;
        }

        $token = bin2hex(random_bytes(24));
        $_COOKIE[self::TOKEN_COOKIE] = $token;
        $this->session()->set(self::TOKEN_SESSION_KEY, $token);
        $this->setTokenCookie($token, 86400 * 30);
        return $token;
    }

    private function decodeItems(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        $clean = [];
        foreach ($decoded as $k => $row) {
            if (!is_array($row) || empty($row['product_id'])) {
                continue;
            }
            $itemKey = (string)($row['key'] ?? $k);
            $clean[$itemKey] = [
                'key'                => $itemKey,
                'product_id'         => (int)$row['product_id'],
                'variant_id'         => (int)($row['variant_id'] ?? 0),
                'quantity'           => max(1, min(10000, (int)($row['quantity'] ?? 1))),
                'custom_design_path' => (string)($row['custom_design_path'] ?? ''),
                'custom_note'        => (string)($row['custom_note'] ?? ''),
                'variant_image'      => (string)($row['variant_image'] ?? ''),
            ];
        }
        return $clean;
    }

    private function loadFromDbByCustomer(int $customerId): array
    {
        $this->ensureTable();
        try {
            $row = Database::connect()->table('saved_carts')
                ->where('customer_id', $customerId)
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();
            return $this->decodeItems($row['items_json'] ?? null);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function loadFromDbByToken(string $token, bool $guestOnly = false): array
    {
        $this->ensureTable();
        try {
            $builder = Database::connect()->table('saved_carts')->where('cart_token', $token);
            if ($guestOnly) {
                $builder->where('customer_id IS NULL');
            }
            $row = $builder->orderBy('id', 'DESC')->get()->getRowArray();
            return $this->decodeItems($row['items_json'] ?? null);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function persistToDb(array $items, ?int $customerId, ?string $token): void
    {
        $this->ensureTable();
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');
        $json = json_encode($items);

        try {
            if ($customerId !== null) {
                $existing = $db->table('saved_carts')->where('customer_id', $customerId)->orderBy('id', 'DESC')->get()->getRowArray();
                if ($existing) {
                    $db->table('saved_carts')->where('id', (int)$existing['id'])->update([
                        'cart_token' => $token ?: $existing['cart_token'],
                        'items_json' => $json,
                        'updated_at' => $now,
                    ]);
                } elseif (!empty($items)) {
                    $db->table('saved_carts')->insert([
                        'cart_token'  => $token,
                        'customer_id' => $customerId,
                        'items_json'  => $json,
                        'updated_at'  => $now,
                    ]);
                }

                if ($token !== null) {
                    $db->table('saved_carts')->where('cart_token', $token)->where('customer_id IS NULL')->delete();
                }
                return;
            }

            if ($token !== null) {
                $existing = $db->table('saved_carts')->where('cart_token', $token)->where('customer_id IS NULL')->orderBy('id', 'DESC')->get()->getRowArray();
                if ($existing) {
                    $db->table('saved_carts')->where('id', (int)$existing['id'])->update([
                        'items_json' => $json,
                        'updated_at' => $now,
                    ]);
                } elseif (!empty($items)) {
                    $db->table('saved_carts')->insert([
                        'cart_token'  => $token,
                        'customer_id' => null,
                        'items_json'  => $json,
                        'updated_at'  => $now,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'Cart persist error: ' . $e->getMessage());
        }
    }

    private function saveItems(array $items): void
    {
        $this->session()->set(self::SESSION_KEY, $items);
        $customerId = $this->getCustomerId();
        $token = $this->getCartToken(!empty($items));
        $this->persistToDb($items, $customerId, $token);
    }

    public function rawItems(): array
    {
        $sessionItems = $this->session()->get(self::SESSION_KEY);
        if (is_array($sessionItems) && !empty($sessionItems)) {
            return $sessionItems;
        }

        // Recover cart from persistent DB store if PHP session was newly created/rotated
        $recovered = [];
        $customerId = $this->getCustomerId();
        if ($customerId !== null) {
            $recovered = $this->loadFromDbByCustomer($customerId);
        }

        $token = $this->getCartToken(false);
        if (empty($recovered) && $token !== null) {
            $recovered = $this->loadFromDbByToken($token, $customerId === null);
        }

        if (!empty($recovered)) {
            $this->session()->set(self::SESSION_KEY, $recovered);
            return $recovered;
        }

        return is_array($sessionItems) ? $sessionItems : [];
    }

    /**
     * Merge guest cart items (session + token cookie) into logged-in customer's saved cart.
     */
    public function syncOnLogin(int $customerId): void
    {
        if ($customerId <= 0) {
            return;
        }

        $guestSessionItems = $this->session()->get(self::SESSION_KEY);
        $guestItems = (is_array($guestSessionItems) && !empty($guestSessionItems)) ? $guestSessionItems : [];

        $token = $this->getCartToken(false);
        if (empty($guestItems) && $token !== null) {
            $guestItems = $this->loadFromDbByToken($token, true);
        }

        $customerDbItems = $this->loadFromDbByCustomer($customerId);
        $merged = $customerDbItems;

        foreach ($guestItems as $key => $item) {
            $itemKey = (string)($item['key'] ?? $key);
            if (isset($merged[$itemKey])) {
                $merged[$itemKey]['quantity'] = min(10000, (int)$merged[$itemKey]['quantity'] + (int)($item['quantity'] ?? 1));
                if (!empty($item['variant_image'])) {
                    $merged[$itemKey]['variant_image'] = $item['variant_image'];
                }
            } else {
                $merged[$itemKey] = $item;
            }
        }

        $token = $this->getCartToken(!empty($merged));
        $this->session()->set(self::SESSION_KEY, $merged);
        $this->persistToDb($merged, $customerId, $token);
    }

    /**
     * Clear browser-side cart state on logout without deleting saved DB cart for that customer.
     */
    public function clearLocalStateForLogout(): void
    {
        $this->session()->remove(self::SESSION_KEY);
        $this->session()->remove(self::TOKEN_SESSION_KEY);
        unset($_COOKIE[self::TOKEN_COOKIE]);
        $this->setTokenCookie('', 0);
    }

    public function count(): int
    {
        $total = 0;
        foreach ($this->rawItems() as $item) {
            $total += max(0, (int)($item['quantity'] ?? 0));
        }
        return $total;
    }

    public function add(
        int $productId,
        ?int $variantId = null,
        int $quantity = 1,
        string $customDesignPath = '',
        string $customNote = '',
        string $variantImage = ''
    ): array {
        $catalog = new CatalogService();
        $product = $catalog->getProductById($productId);
        if (!$product || $product['status'] !== 'active') {
            return ['ok' => false, 'error' => 'Product not found.'];
        }
        if (!(int)$product['available']) {
            return ['ok' => false, 'error' => 'This product is currently sold out.'];
        }

        $variant = null;
        if ($variantId) {
            foreach ($product['variants'] as $v) {
                if ((int)$v['id'] === $variantId) {
                    $variant = $v;
                    break;
                }
            }
        }
        if (!$variant && !empty($product['variants'])) {
            foreach ($product['variants'] as $v) {
                if ((int)$v['available']) {
                    $variant = $v;
                    break;
                }
            }
            $variant = $variant ?? $product['variants'][0];
        }

        if ($variant && !(int)$variant['available']) {
            return ['ok' => false, 'error' => 'Selected variant is sold out.'];
        }

        $qty = max(1, min(10000, $quantity));
        $vid = $variant ? (int)$variant['id'] : 0;
        $key = md5($productId . '|' . $vid . '|' . $customDesignPath . '|' . trim($customNote));

        $items = $this->rawItems();
        if (isset($items[$key])) {
            $items[$key]['quantity'] = min(10000, (int)$items[$key]['quantity'] + $qty);
            if (!empty($variantImage)) {
                $items[$key]['variant_image'] = $variantImage;
            }
        } else {
            $items[$key] = [
                'key'                => $key,
                'product_id'         => $productId,
                'variant_id'         => $vid,
                'quantity'           => $qty,
                'custom_design_path' => $customDesignPath,
                'custom_note'        => trim($customNote),
                'variant_image'      => $variantImage,
            ];
        }
        $this->saveItems($items);

        $summary = $this->summary();
        $addedItem = null;
        foreach ($summary['items'] as $it) {
            if ($it['key'] === $key) {
                $addedItem = $it;
                break;
            }
        }

        return [
            'ok'   => true,
            'item' => $addedItem,
            'cart' => $summary,
        ];
    }

    public function updateQuantity(string $key, int $quantity): array
    {
        $items = $this->rawItems();
        if (!isset($items[$key])) {
            return ['ok' => false, 'error' => 'Item not found in cart.'];
        }
        if ($quantity <= 0) {
            unset($items[$key]);
        } else {
            $items[$key]['quantity'] = min(10000, $quantity);
        }
        $this->saveItems($items);
        return ['ok' => true, 'cart' => $this->summary()];
    }

    public function remove(string $key): array
    {
        $items = $this->rawItems();
        unset($items[$key]);
        $this->saveItems($items);
        return ['ok' => true, 'cart' => $this->summary()];
    }

    public function clear(): void
    {
        $this->saveItems([]);
    }

    public function summary(): array
    {
        $catalog = new CatalogService();
        $raw = $this->rawItems();
        $hydrated = [];
        $subtotal = 0.0;
        $taxTotal = 0.0;
        $count = 0;
        $allFreeDelivery = true;

        foreach ($raw as $key => $row) {
            $product = $catalog->getProductById((int)$row['product_id']);
            if (!$product) {
                continue;
            }
            $variant = null;
            foreach ($product['variants'] as $v) {
                if ((int)$v['id'] === (int)$row['variant_id']) {
                    $variant = $v;
                    break;
                }
            }
            if (!$variant && !empty($product['variants'])) {
                $variant = $product['variants'][0];
            }

            $baseUnitPrice = $variant ? (float)$variant['price'] : (float)$product['price'];
            $qty = max(1, (int)$row['quantity']);
            $unitPrice = $baseUnitPrice;
            $tierDiscountPercent = 0.0;
            $appliedTier = null;

            // Check Bulk Tier Pricing (pick best matching tier if ranges overlap)
            if (!empty($product['enable_bulk_pricing']) && !empty($product['bulk_tiers'])) {
                $bestMinQ = -1;
                foreach ($product['bulk_tiers'] as $tier) {
                    $minQ = (int)($tier['min_qty'] ?? 1);
                    $maxQ = isset($tier['max_qty']) && $tier['max_qty'] !== null ? (int)$tier['max_qty'] : PHP_INT_MAX;
                    if ($qty >= $minQ && $qty <= $maxQ) {
                        $tPrice = (float)($tier['unit_price'] ?? $baseUnitPrice);
                        if ($appliedTier === null || $tPrice < $unitPrice || ($tPrice === $unitPrice && $minQ > $bestMinQ)) {
                            $unitPrice = $tPrice;
                            $tierDiscountPercent = (float)($tier['discount_percent'] ?? 0.0);
                            $appliedTier = $tier;
                            $bestMinQ = $minQ;
                        }
                    }
                }
            }

            $lineTotal = (float)round($unitPrice * $qty);
            $subtotal += $lineTotal;
            $count += $qty;

            $gstRate = isset($product['gst_rate']) && $product['gst_rate'] !== null && $product['gst_rate'] !== '' ? (float)$product['gst_rate'] : 5.00;
            $hsnCode = !empty($product['hsn_code']) ? (string)$product['hsn_code'] : '6109';
            // Prices are GST-inclusive; extract included GST portion without adding to total.
            $lineTax = $gstRate > 0 ? round($lineTotal * ($gstRate / (100 + $gstRate)), 2) : 0.0;
            $taxTotal += $lineTax;

            if (!(int)$product['free_delivery']) {
                $allFreeDelivery = false;
            }

            $variantTitle = $variant ? (string)$variant['title'] : '';
            if ($variantTitle === 'Default Title') {
                $variantTitle = '';
            }

            $colorLabel = trim((string)($variant['option1'] ?? ''));
            if ($colorLabel === '' && $variantTitle !== '') {
                $parts = explode('/', $variantTitle, 2);
                $colorLabel = trim($parts[0]);
            }

            $rawCompare = (float)($variant['compare_at_price'] ?? ($product['compare_at_price'] ?? 0));
            $compareUnitPrice = max($baseUnitPrice, $rawCompare);
            $compareLineTotal = (float)round($compareUnitPrice * $qty);

            $customNote = trim((string)($row['custom_note'] ?? ''));
            $sizeBreakdown = [];
            $userNote = $customNote;
            if ($customNote !== '') {
                $noteSegments = array_map('trim', explode('|', $customNote));
                $remainingNotes = [];
                foreach ($noteSegments as $seg) {
                    if ($seg === '') {
                        continue;
                    }
                    if (stripos($seg, 'Sizes:') === 0) {
                        $sizesBody = trim(substr($seg, 6));
                        foreach (explode(',', $sizesBody) as $sizeToken) {
                            $sizeToken = trim($sizeToken);
                            if (preg_match('/^(\d+)\s*[×x*]\s*(.+)$/u', $sizeToken, $m)) {
                                $sizeBreakdown[] = [
                                    'label' => $this->formatSizeLabelWithChest($m[2]),
                                    'qty'   => (int)$m[1],
                                ];
                            } elseif (preg_match('/^(.+?)\s*:\s*(\d+)$/u', $sizeToken, $m)) {
                                $sizeBreakdown[] = [
                                    'label' => $this->formatSizeLabelWithChest($m[1]),
                                    'qty'   => (int)$m[2],
                                ];
                            }
                        }
                    } elseif (stripos($seg, 'Note:') === 0) {
                        $trimmedNote = trim(substr($seg, 5));
                        if ($trimmedNote !== '') {
                            $remainingNotes[] = $trimmedNote;
                        }
                    } else {
                        $remainingNotes[] = $seg;
                    }
                }
                $userNote = implode(' | ', $remainingNotes);
            }

            $savings = max(0.0, (float)round($baseUnitPrice * $qty) - $lineTotal);

            $hydrated[] = [
                'key'                   => $key,
                'product_id'            => (int)$product['id'],
                'variant_id'            => $variant ? (int)$variant['id'] : null,
                'handle'                => $product['handle'],
                'title'                 => $product['title'],
                'variant_title'         => $variantTitle,
                'color_label'           => $colorLabel,
                'image'                 => $this->resolveVariantImage($product, $variant, (string)($row['variant_image'] ?? '')),
                'base_unit_price'       => $baseUnitPrice,
                'compare_unit_price'    => $compareUnitPrice,
                'compare_line_total'    => $compareLineTotal,
                'unit_price'            => $unitPrice,
                'tier_discount_percent' => $tierDiscountPercent,
                'is_bulk_discounted'    => ($tierDiscountPercent > 0 || $unitPrice < $baseUnitPrice),
                'savings'               => $savings,
                'quantity'              => $qty,
                'line_total'            => $lineTotal,
                'gst_rate'              => $gstRate,
                'hsn_code'              => $hsnCode,
                'line_tax'              => $lineTax,
                'tax_amount'            => $lineTax,
                'free_delivery'         => (int)$product['free_delivery'],
                'custom_design_path'    => (string)($row['custom_design_path'] ?? ''),
                'custom_note'           => $customNote,
                'size_breakdown'        => $sizeBreakdown,
                'user_note'             => $userNote,
            ];
        }

        $flatShipping = (float)store_setting('shipping_flat_rate', '60');
        $freeThreshold = (float)store_setting('free_shipping_threshold', '999');

        if ($count === 0) {
            $shipping = 0.0;
        } elseif ($allFreeDelivery || ($freeThreshold > 0 && $subtotal >= $freeThreshold)) {
            $shipping = 0.0;
        } else {
            $shipping = (float)round($flatShipping);
        }

        return [
            'items'             => $hydrated,
            'count'             => $count,
            'subtotal'          => (float)round($subtotal),
            'tax_total'         => round($taxTotal, 2),
            'shipping'          => $shipping,
            'total'             => (float)round($subtotal + $shipping),
            'all_free_delivery' => $allFreeDelivery,
            'free_threshold'    => $freeThreshold,
        ];
    }

    public function resolveVariantImage(array $product, ?array $variant, string $preferredImage = ''): string
    {
        if ($preferredImage !== '') {
            $parsed = parse_url($preferredImage, PHP_URL_PATH) ?? $preferredImage;
            $clean = '/' . ltrim($parsed, '/');
            if (file_exists(FCPATH . ltrim($clean, '/'))) {
                return $clean;
            }
        }

        if (!$variant) {
            return (string)($product['featured_image'] ?? ($product['images'][0]['src'] ?? ''));
        }

        $images = $product['images'] ?? [];

        // 1. Detect color name from product options or variant fields
        $color = '';
        $options = $product['options'] ?? [];
        foreach ($options as $idx => $opt) {
            $name = strtolower((string)($opt['name'] ?? ''));
            if (str_contains($name, 'color') || str_contains($name, 'colour')) {
                $pos = (int)($opt['position'] ?? ($idx + 1));
                $val = trim((string)($variant['option' . $pos] ?? ''));
                if ($val !== '') {
                    $color = $val;
                    break;
                }
            }
        }

        if ($color === '') {
            $knownColors = [
                'beige', 'black', 'maroon', 'white', 'off-white', 'blue', 'navy',
                'green', 'red', 'grey', 'gray', 'yellow', 'orange', 'pink', 'purple',
                'lavender', 'olive', 'charcoal'
            ];
            $candidates = [
                (string)($variant['option1'] ?? ''),
                (string)($variant['option2'] ?? ''),
                (string)($variant['option3'] ?? ''),
                (string)($variant['title'] ?? ''),
            ];
            foreach ($candidates as $cand) {
                $lowerCand = strtolower(trim($cand));
                foreach ($knownColors as $kc) {
                    if ($lowerCand === $kc || str_contains($lowerCand, $kc)) {
                        $color = $cand;
                        break 2;
                    }
                }
            }
        }

        if ($color !== '') {
            $lowerColor = strtolower(trim($color));

            // A. Check product images by 'alt' tag
            foreach ($images as $img) {
                if (!empty($img['alt']) && stripos($img['alt'], $color) !== false) {
                    return (string)$img['src'];
                }
            }

            // B. Check product images by known color hashes/keywords in filename
            $colorHashes = [
                'maroon'    => ['74d844', 'maroon'],
                'beige'     => ['02cfe9', 'beige'],
                'black'     => ['c6ed92', 'fa716d', 'black'],
                'white'     => ['1a6c77', 'white'],
                'off-white' => ['fe889d', '1a6c77', 'off-white'],
            ];

            foreach ($colorHashes as $cKey => $patterns) {
                if (str_contains($lowerColor, $cKey)) {
                    foreach ($images as $img) {
                        $src = (string)($img['src'] ?? '');
                        foreach ($patterns as $pattern) {
                            if (stripos($src, $pattern) !== false) {
                                return $src;
                            }
                        }
                    }
                }
            }

            // C. Check if any image in $images has color name in src
            foreach ($images as $img) {
                if (stripos((string)($img['src'] ?? ''), $lowerColor) !== false) {
                    return (string)$img['src'];
                }
            }

            // D. Global fallback across known apparel assets in public/assets/media/products
            $isHoodie = str_contains(strtolower((string)($product['title'] ?? '')), 'hoodie');
            $globalColorMap = [
                'maroon'    => '/assets/media/products/custom-design-240-gsm-premium-74d844-1.png',
                'beige'     => '/assets/media/products/custom-design-240-gsm-premium-02cfe9-1.png',
                'black'     => $isHoodie
                    ? '/assets/media/products/custom-design-350-gsm-premium-fa716d-1.png'
                    : '/assets/media/products/premium-240-gsm-oversized-t-sh-c6ed92-1.png',
                'white'     => $isHoodie
                    ? '/assets/media/products/custom-design-350-gsm-premium-fe889d-1.png'
                    : '/assets/media/products/premium-240-gsm-oversized-t-sh-1a6c77-1.png',
                'off-white' => '/assets/media/products/custom-design-350-gsm-premium-fe889d-1.png',
            ];
            foreach ($globalColorMap as $cKey => $path) {
                if (str_contains($lowerColor, $cKey) && file_exists(FCPATH . ltrim($path, '/'))) {
                    return $path;
                }
            }
        }

        return (string)($product['featured_image'] ?? ($images[0]['src'] ?? ''));
    }

    /**
     * Append chest size in inches (e.g., S -> S (36)) for clear cart size clarity.
     */
    private function formatSizeLabelWithChest(string $rawLabel): string
    {
        $label = trim($rawLabel);
        if ($label === '' || preg_match('/\(\d+\)/', $label)) {
            return $label;
        }

        $chestMap = [
            'S'   => '36',
            'M'   => '38',
            'L'   => '40',
            'XL'  => '42',
            'XXL' => '44',
            '2XL' => '44',
        ];

        $upper = strtoupper($label);
        if (isset($chestMap[$upper])) {
            return $label . ' (' . $chestMap[$upper] . ')';
        }

        return $label;
    }
}
