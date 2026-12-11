# Cashfree Payment Gateway Setup Guide (Okina Craft)

This guide covers the manual configuration steps for the Cashfree Hosted Redirect Checkout integration (`cashfree/cashfree-pg` v6.0.8).

---

## 1. Environment Configuration (`.env`)

Add the following placeholder variables to your server `.env` file (**the only supported storage location** for Cashfree credentials and gateway environment):

```dotenv
CASHFREE_ENABLED = true
CASHFREE_ENV = sandbox
CASHFREE_APP_ID = YOUR_CASHFREE_APP_ID
CASHFREE_SECRET_KEY = YOUR_CASHFREE_SECRET_KEY
CASHFREE_API_VERSION = 2025-01-01
CASHFREE_HTTP_TIMEOUT = 15
CASHFREE_CONNECT_TIMEOUT = 5
CASHFREE_WEBHOOK_TOLERANCE = 300
```

- `CASHFREE_ENV`: Use `sandbox` for testing and switch manually to `production` only when going live with live credentials.
- **Admin → Settings → Cashfree Payment Gateway** only controls enabling/disabling Cashfree checkout on the storefront; API credentials are never persisted in the database or rendered in Admin Settings.

---

## 2. Database Migration

Payment integration introduces dedicated tables and performance indexes via CodeIgniter migrations:
- `2026_01_12_000001_CreatePaymentTransactions.php` (`payment_transactions`)
- `2026_01_13_000001_CreatePaymentWebhookEvents.php` (`payment_webhook_events`)
- `2026_01_14_000001_AddPaymentPerformanceIndexes.php` (`orders` & `payment_transactions` indexes)

Run migrations via CLI on the server:

```bash
php spark migrate
```

---

## 3. Cashfree Merchant Dashboard Settings (Manual)

Configure the following endpoints in your **Cashfree Payment Gateway Dashboard** (first in **Sandbox**, then separately in **Production**):

- **Webhook URL:**
  ```text
  https://your-domain.com/webhooks/cashfree
  ```
  Set the Dashboard Webhook API version to **`2026-01-01`** and subscribe to payment and refund status events (`PAYMENT_SUCCESS_WEBHOOK`, `PAYMENT_FAILED_WEBHOOK`, `PAYMENT_USER_DROPPED_WEBHOOK`, and `REFUND_STATUS_WEBHOOK`).
  - `CASHFREE_API_VERSION` in `.env` controls outbound REST requests (`2025-01-01` default or `2026-01-01` supported by `cashfree/cashfree-pg` v6.0.8) independently of the Dashboard webhook version (`2026-01-01`).
- **Return URL (sent dynamically per order via `OrderMeta`):**
  ```text
  https://your-domain.com/payment/cashfree/return?order_id={order_id}
  ```

---

## 4. Security Notes

- **Never** commit `.env`, App IDs, or Secret Keys to Git.
- Only `paymentSessionId` and `mode` (`sandbox` / `production`) are passed to `https://sdk.cashfree.com/js/v3/cashfree.js` in `app/Views/store/cashfree_redirect.php`. Credentials remain strictly server-side in `CashfreeService.php`.
- Payment confirmation in `/payment/cashfree/return` and `/webhooks/cashfree` always verifies the authoritative order & payment status server-to-server (`PGFetchOrder`, `PGOrderFetchPayments`, and `PGOrderFetchRefunds`) and validates order amount and currency (`INR`) before marking `payment_status = 'paid'`.
- Fulfilment status (`order_status`) remains independent: successful payment only updates `payment_status` and never automatically changes `order_status`.
