# Cashfree Payment Gateway Integration Audit

**Application:** Okina Craft (CodeIgniter 4.7.6, PHP 8.4.28, MySQLi / SQLite3 dev)  
**Target Gateway SDK:** `cashfree/cashfree-pg` v6.0.8 (`Cashfree\Cashfree`, Redirect Checkout via `cashfree.js` v3)

---

## 1. Existing Checkout Architecture

- **Routes (`app/Config/Routes.php`):**
  - `GET /checkout` → `StoreController::checkout`
  - `POST /checkout` → `StoreController::checkoutPost` (protected by `customerauth` filter)
  - `GET /order/(:segment)` → `StoreController::orderSuccess/$1`
  - `POST /account/orders/(:num)/checkout` → `CustomerAccountController::resumeOrderCheckout/$1` (protected by `customerauth` filter)
- **Order Creation Flow:**
  1. Customer builds cart (`CartService`) with per-product bulk pricing tiers and optional GST rate metadata.
  2. Authenticated customer submits contact, shipping, landmark, optional GSTIN/business name, notes, and `payment_method` at `POST /checkout`.
  3. `StoreController::checkoutPost()` validates inputs (`GSTIN` regex, 6-digit PIN, 10-digit phone), computes `order_number` (`OC-YYYY/YY-XXXX`), inserts `orders` and `order_items` inside a DB transaction, saves shipping address to `customer_addresses`, and handles `_retrying_order_id` replacement if retrying an earlier unpaid order.

---

## 2. Existing Payment Status Handling & Order Lifecycle

- **Fulfilment Statuses (`orders.order_status`):**
  - `pending`, `confirmed`, `printing`, `shipped`, `delivered`, `cancelled`
- **Payment Statuses (`orders.payment_status`):**
  - `pending`, `awaiting_verification`, `paid`, `failed`, `refunded`, `replaced`, `cancelled`
- **Separation Rule:**
  - Payment confirmation updates `payment_status` to `paid` and only advances `order_status` from `pending` → `confirmed` (ready for production/dispatch), never automatically to `shipped` or `delivered`.
- **Order Cancellation & Retries (`CustomerAccountController`):**
  - Customers can resume (`resumeOrderCheckout`) or cancel (`cancelOrder`) orders in `order_status = 'pending'` with `payment_status` in `['pending', 'awaiting_verification', 'failed']`.
  - Paid orders in `pending`/`confirmed` show **Request Cancellation** (WhatsApp support link).

---

## 3. Relevant Database Schema & Migrations

- **`orders` base table (`2026_01_01_000001_CreateStoreTables.php` + GST/Customer upgrades):**
  - `id`, `customer_id`, `order_number` (`VARCHAR(40) UNIQUE`), `customer_name`, `customer_email`, `customer_phone`, `shipping_address`, `shipping_city`, `shipping_state`, `shipping_pincode`, `payment_method`, `payment_status`, `order_status`, `subtotal`, `tax_amount`, `shipping_cost`, `total`, `customer_note`, `business_name`, `gst_number`, `tracking_number`, `created_at`, `updated_at`.
- **`order_items` (`OrderItemModel.php`):**
  - `order_id`, `product_id`, `variant_id`, `product_title`, `variant_title`, `product_handle`, `image_src`, `unit_price`, `quantity`, `gst_rate`, `tax_amount`, `line_total`, `custom_design_path`, `custom_note`.
- **Cashfree Extension (`2026_01_11_000001_AddCashfreePaymentFieldsToOrders.php` & `CatalogService::ensureSchemaUpgrades()`):**
  - Adds `gateway_order_id`, `cf_order_id`, `payment_session_id`, `cf_payment_id`, and `gateway_status` to `orders`, mirrored in `OrderModel::$allowedFields`.

---

## 4. Authentication & Security Filters

- **Route Filters (`app/Config/Filters.php`, `app/Filters/`):**
  - `customerauth` (`App\Filters\CustomerAuth`): protects `POST /checkout` and `/account/*`.
  - `adminauth` (`App\Filters\AdminAuth`): protects `/admin/*`.
  - Global `csrf` filter is commented out in `Filters.php` (`// 'csrf'`), while HTML forms include `csrf_field()`.
  - Admin settings UI supports `upi_id`, `cod_enabled`, `google_client_id`, `smtp_*`, and Cashfree gateway settings (`settings` table via `SettingModel` / `store_setting()`).

---

## 5. Verified Cashfree PG PHP SDK v6.0.8 API (`vendor/cashfree/cashfree-pg`)

Direct inspection of `cashfree/cashfree-pg` `6.0.8` (`lib/Cashfree.php`, `lib/ApiException.php`, `lib/Model/*.php`):

- **Client Instantiation (`Cashfree\Cashfree`):**
  - `__construct($XEnvironment, $XClientId, $XClientSecret, $XPartnerApiKey, $XPartnerMerchantId, $XClientSignature, $XEnableErrorAnalytics)` — all 7 parameters are positional (no defaults).
  - `$SANDBOX = 0` and `$PRODUCTION = 1` are instance properties (not static).
  - **SDK Quirks Observed:** When `$XEnableErrorAnalytics = true`, constructor line 93 passes undefined `$env` into `\Sentry\init(['environment' => $env."", ...])`. Passing `false` for the 7th parameter prevents a PHP 8.4 warning/exception.
- **Order Creation & Verification Methods:**
  - `PGCreateOrder($create_order_request, ...)` → returns `[OrderEntity $entity, int $statusCode, array $headers]` (note: `$x_api_version` is NOT passed as an argument in v6.0.8; `$this->XApiVersion = "2026-01-01"` is handled internally).
  - `PGFetchOrder($order_id, ...)` → returns `[OrderEntity $entity, int $statusCode, array $headers]`.
  - `PGOrderFetchPayments($order_id, ...)` → returns `[PaymentEntity[] $payments, int $statusCode, array $headers]`.
  - `PGVerifyWebhookSignature($signature, $rawBody, $timestamp)` → validates HMAC-SHA256 of `$timestamp . $rawBody` with `$this->XClientSecret` and returns `Cashfree\PGWebhookEvent` (throws `Exception` on mismatch).
- **Models & Exceptions:**
  - `CreateOrderRequest`: `setOrderId()` requires `3..45` characters matching `[A-Za-z0-9_-]` only.
  - `CustomerDetails`: `setCustomerId()`, `setCustomerPhone()`, `setCustomerEmail()`, `setCustomerName()`.
  - `OrderMeta`: `setReturnUrl()`, `setNotifyUrl()`.
  - `ApiException`: exposes `getMessage()`, `getCode()`, `getResponseBody()`, `getResponseHeaders()`.

---

## 6. Potential Integration Conflicts & Mitigations

1. **Slashes in Local Order Numbers (`OC-2026/27-1003`):**
   - **Conflict:** Cashfree `CreateOrderRequest::setOrderId()` rejects `/`, and Apache shared hosting (`AllowEncodedSlashes Off`) returns HTTP 404 on `%2F` in URL path segments.
   - **Mitigation:** Generate a dedicated Cashfree-safe `gateway_order_id` (`[A-Za-z0-9_-]{3,45}`, e.g., `OC-2026-27-1003_xxxxxx`), store it in `orders.gateway_order_id`, and redirect payment/return URLs using numeric order ID (`/payment/cashfree/pay/{id}` and `/order/{id}`).
2. **Tracked `vendor/` vs. Server-Installed SDK:**
   - **Conflict:** `vendor/` is tracked in Git for cPanel deployment while `cashfree/cashfree-pg` `6.0.8` was installed directly on the live hosting environment; static `\Cashfree\...` type hints fail local static analysis when `vendor/cashfree/cashfree-pg` is absent locally, and modifying `vendor/` or `composer.json` locally would cause `git pull` merge conflicts on the server.
   - **Mitigation:** `CashfreeService` loads SDK classes dynamically via string class constants and `class_exists()` checks without touching `vendor/`, `composer.json`, or `composer.lock`.
3. **Cart Clearing & Abandoned/Retry Checkouts:**
   - **Conflict:** Immediate cart clearing before gateway redirect causes cart loss on browser back/drop.
   - **Mitigation:** For `cashfree`, defer `$this->cart->clear()` until server-verified `PAID` confirmation (`CashfreeController::returnCallback()`), persist `_retrying_order_id` for clean replacement on checkout resubmission, and generate a fresh `gateway_order_id` on failed payment retries.

---

## 7. Recommended Implementation Approach

- Encapsulate all SDK calls in `App\Libraries\CashfreeService` (`buildClient()`, `createGatewayOrder()`, `verifyAndSyncOrder()`, `verifyWebhookSignature()`).
- Expose `CashfreeController` endpoints:
  - `GET /payment/cashfree/pay/(:num)` (renders `store/cashfree_redirect.php` using `https://sdk.cashfree.com/js/v3/cashfree.js` with `redirectTarget: '_self'`).
  - `GET /payment/cashfree/return` (server-side verification before order confirmation or retry page `store/cashfree_status.php`).
  - `POST /payment/cashfree/webhook` (HMAC signature check + server-side sync).
- Keep credentials configurable via Admin Settings (`admin/settings.php`) or `.env` placeholders (`.env.example`), defaulting safely to `sandbox`.

---

## 8. Final Implemented Architecture & `2026-01-01` Webhook Addendum

The final implementation incorporates the following security, database, and webhook upgrades:

- **Isolated Payment Schema (`2026_01_12`, `2026_01_13`, `2026_01_14`):** Gateway attempts and webhook events are stored in `payment_transactions` and `payment_webhook_events` (with indexed `orders` & `payment_transactions` lookups) rather than adding gateway columns onto `orders`.
- **`.env`-Only Credentials & Sanitized Admin Sync:** `CASHFREE_APP_ID`, `CASHFREE_SECRET_KEY`, `CASHFREE_ENV`, and `CASHFREE_API_VERSION` are read strictly from `.env`; Admin Settings only toggles storefront enablement and purges legacy DB credential rows. `AdminController::orderCashfreeSync()` logs sanitized diagnostics server-side and shows generic error notices.
- **Global CSRF Protection with Webhook Exemptions:** Enabled global CI4 `csrf` filter (`App\Config\Filters::$globals['before']`) protecting all POST forms/APIs while exempting `webhooks/cashfree` and `payment/cashfree/webhook`.
- **Cashfree Webhook `2026-01-01` Compatibility (`CashfreeWebhookController`):**
  - Verifies untouched raw `php://input` via SDK `PGVerifyWebhookSignature()` and enforces `x-webhook-timestamp` freshness (`±300s` default via `CASHFREE_WEBHOOK_TOLERANCE`, handling both 10-digit seconds and 13-digit milliseconds).
  - Extracts `gateway_order_id` across payment (`data.order.order_id`, `data.payment.order_id`) and `2026-01-01` refund (`data.refund.order_id`) payloads.
  - Atomically claims processing locks (`PaymentWebhookEventModel::claimProcessing()`) using `event_type`, `order_id`, `cf_payment_id`, `cf_refund_id`, `refund_status`, and `x-idempotency-key` (or `event_time`), releasing claims on failure for safe Cashfree retries and transitioning `paid` → `partially_refunded` / `refunded` while keeping `order_status` independent.
  - Outbound `CASHFREE_API_VERSION` remains independently configurable in `.env` while Dashboard webhooks target `2026-01-01`.
