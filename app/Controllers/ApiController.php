<?php

namespace App\Controllers;

use App\Libraries\CartService;
use App\Libraries\CatalogService;

class ApiController extends BaseController
{
    protected CatalogService $catalog;
    protected CartService $cart;

    public function __construct()
    {
        $this->catalog = new CatalogService();
        $this->cart = new CartService();
    }

    public function searchSuggest()
    {
        $q = trim((string)$this->request->getGet('q'));
        if (mb_strlen($q) < 1) {
            return $this->response->setJSON(['ok' => true, 'products' => []]);
        }

        $matches = $this->catalog->searchProducts($q, 6);
        $out = [];
        foreach ($matches as $p) {
            $out[] = [
                'id'        => (int)$p['id'],
                'handle'    => $p['handle'],
                'title'     => product_short_title((string)$p['title']),
                'price'     => money_format_inr($p['price']),
                'available' => (bool)$p['available'],
                'image'     => $p['featured_image'] ? base_url($p['featured_image']) : '',
                'url'       => base_url('/products/' . $p['handle']),
            ];
        }
        return $this->response->setJSON(['ok' => true, 'products' => $out, 'query' => $q]);
    }

    private function enrichCartSummary(array $cart): array
    {
        $totalSavings = 0.0;
        if (!empty($cart['items']) && is_array($cart['items'])) {
            foreach ($cart['items'] as &$it) {
                $it['short_title'] = product_short_title((string)($it['title'] ?? ''));
                $it['product_url'] = base_url('/products/' . ($it['handle'] ?? ''));
                $it['image_url'] = !empty($it['image']) ? base_url($it['image']) : '';
                $it['custom_design_url'] = !empty($it['custom_design_path']) ? base_url($it['custom_design_path']) : '';
                $it['unit_price_formatted'] = money_clean_inr((float)($it['unit_price'] ?? 0));
                $it['base_unit_price_formatted'] = money_clean_inr((float)($it['base_unit_price'] ?? 0));
                $it['compare_line_total_formatted'] = money_clean_inr((float)($it['compare_line_total'] ?? $it['line_total'] ?? 0));
                $it['line_total_formatted'] = money_clean_inr((float)($it['line_total'] ?? 0));
                $it['savings_formatted'] = money_clean_inr((float)($it['savings'] ?? 0));
                $totalSavings += (float)($it['savings'] ?? 0);
            }
            unset($it);
        }
        $cart['subtotal_formatted'] = money_clean_inr((float)($cart['subtotal'] ?? 0));
        $cart['shipping_formatted'] = ((float)($cart['shipping'] ?? 0)) <= 0 ? 'FREE' : money_clean_inr((float)$cart['shipping']);
        $cart['total_formatted'] = money_clean_inr((float)($cart['total'] ?? 0));
        $cart['total_savings'] = $totalSavings;
        $cart['total_savings_formatted'] = money_clean_inr($totalSavings);
        return $cart;
    }

    public function cartGet()
    {
        return $this->response->setJSON(['ok' => true, 'cart' => $this->enrichCartSummary($this->cart->summary())]);
    }

    public function cartAdd()
    {
        $productId = (int)$this->request->getPost('product_id');
        $variantId = $this->request->getPost('variant_id') ? (int)$this->request->getPost('variant_id') : null;
        $qty = max(1, (int)($this->request->getPost('quantity') ?: 1));
        $customNote = trim((string)$this->request->getPost('custom_note'));
        $variantImage = trim((string)$this->request->getPost('variant_image'));
        $customDesignPath = '';

        $designFile = $this->request->getFile('custom_design');
        if ($designFile && $designFile->isValid() && !$designFile->hasMoved()) {
            $up = handle_ci4_image_upload($designFile, 'designs');
            if (!$up['ok']) {
                return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => $up['error']]);
            }
            $customDesignPath = $up['path'];
        }

        $res = $this->cart->add($productId, $variantId, $qty, $customDesignPath, $customNote, $variantImage);
        if (!$res['ok']) {
            return $this->response->setStatusCode(422)->setJSON($res);
        }

        $res['cart'] = $this->enrichCartSummary($res['cart']);
        if (!empty($res['item']['image'])) {
            $res['item']['image_url'] = base_url($res['item']['image']);
        }
        $res['item']['unit_price_formatted'] = money_clean_inr((float)($res['item']['unit_price'] ?? 0));
        return $this->response->setJSON($res);
    }

    public function cartUpdate()
    {
        $key = (string)$this->request->getPost('key');
        $qty = (int)$this->request->getPost('quantity');
        $res = $this->cart->updateQuantity($key, $qty);
        if (!empty($res['cart'])) {
            $res['cart'] = $this->enrichCartSummary($res['cart']);
        }
        return $this->response->setStatusCode($res['ok'] ? 200 : 404)->setJSON($res);
    }

    public function cartRemove()
    {
        $key = (string)$this->request->getPost('key');
        $res = $this->cart->remove($key);
        if (!empty($res['cart'])) {
            $res['cart'] = $this->enrichCartSummary($res['cart']);
        }
        return $this->response->setJSON($res);
    }
}
