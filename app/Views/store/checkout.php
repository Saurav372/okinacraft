<?= $this->extend('layout') ?>
<?= $this->section('content') ?>

<?php
$upiId = store_setting('upi_id', '');
$codEnabled = store_setting('cod_enabled', '0') === '1';
$old = $old ?? [];
?>
<section class="checkout-page">
  <div class="page-width">
    <div class="cart-header">
      <h1 class="h1" style="margin:0;">Checkout</h1>
      <a href="<?= base_url('/cart') ?>" class="link--underline" style="font-size:1.5rem;">Return to cart</a>
    </div>

    <div class="checkout-grid">
      <div>
        <?php if (empty($customer)): ?>
          <div class="checkout-card co-auth-gate" style="margin-bottom: 2rem; border: 1.5px solid #e2e8f0;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;margin-bottom:1.2rem;">
              <div>
                <h2 class="h2" style="margin:0 0 0.3rem;font-size:1.9rem;">Step 1: Quick Email Verification</h2>
                <p style="margin:0;font-size:1.35rem;color:var(--color-muted);">Verify with Google or Email OTP to complete your order — your cart stays saved.</p>
              </div>
              <span style="background:#fff5f5;color:#e83535;border:1px solid #fecaca;font-size:1.15rem;font-weight:700;padding:0.35rem 0.9rem;border-radius:9999px;white-space:nowrap;">1-Step Sign In</span>
            </div>
            <?= view('store/partials/email_otp_widget', [
              'idPrefix'       => 'co',
              'redirectVal'    => '/checkout',
              'googleClientId' => $googleClientId ?? '',
            ]) ?>
          </div>
        <?php endif; ?>

        <form action="<?= base_url('/checkout') ?>" method="post">
          <?= csrf_field() ?>
          <fieldset <?= empty($customer) ? 'disabled' : '' ?> style="border:0;padding:0;margin:0;min-width:0;<?= empty($customer) ? 'opacity:0.55;pointer-events:none;' : '' ?>">
            <div class="checkout-card">
              <h2 class="h2" style="margin-bottom: 2rem;"><?= empty($customer) ? 'Step 2: Contact & Shipping Details' : 'Contact & Shipping Details' ?></h2>

              <?php if (!empty($customer)): ?>
                <div style="display:flex;justify-content:space-between;align-items:center;background:#f8fafc;padding:1.2rem 1.4rem;border-radius:8px;border:1px solid #e2e8f0;margin-bottom:2rem;font-size:1.35rem;">
                  <span>Signed in as <strong><?= e($customer['name']) ?></strong> (<?= e($customer['email']) ?>)</span>
                  <a href="<?= base_url('/account/logout') ?>" style="color:#dc2626;font-weight:600;text-decoration:underline;">Switch</a>
                </div>
              <?php endif; ?>

        <div class="form-row">
          <label class="form-label" for="co-name">Full Name *</label>
          <input id="co-name" name="name" type="text" class="field__input" required value="<?= e($old['name'] ?? '') ?>" placeholder="Enter your full name">
        </div>

        <div class="form-grid-2">
          <div class="form-row">
            <label class="form-label" for="co-email">Email Address *</label>
            <input id="co-email" name="email" type="email" class="field__input" required value="<?= e($old['email'] ?? '') ?>" placeholder="you@example.com">
          </div>
          <div class="form-row">
            <label class="form-label" for="co-phone">Phone / WhatsApp Number *</label>
            <input id="co-phone" name="phone" type="tel" class="field__input" required value="<?= e($old['phone'] ?? '') ?>" placeholder="10-digit mobile number">
          </div>
        </div>

        <div class="form-row">
          <label class="form-label" for="co-address">Shipping Address *</label>
          <textarea id="co-address" name="address" class="textarea__input" style="min-height:8.5rem;" required placeholder="House/Flat No., Building, Street, Area"><?= e($old['address'] ?? '') ?></textarea>
        </div>

        <div class="form-grid-2">
          <div class="form-row">
            <label class="form-label" for="co-city">City *</label>
            <input id="co-city" name="city" type="text" class="field__input" required value="<?= e($old['city'] ?? '') ?>" placeholder="e.g., Pune">
          </div>
          <div class="form-row">
            <label class="form-label" for="co-state">State *</label>
            <input id="co-state" name="state" type="text" class="field__input" required value="<?= e($old['state'] ?? '') ?>" placeholder="e.g., Maharashtra">
          </div>
        </div>

        <div class="form-grid-2">
          <div class="form-row">
            <label class="form-label" for="co-pin">PIN Code (6 digits) *</label>
            <input id="co-pin" name="pincode" type="text" pattern="\d{6}" maxlength="6" class="field__input" required value="<?= e($old['pincode'] ?? '') ?>" placeholder="431513">
          </div>
          <div class="form-row">
            <label class="form-label" for="co-landmark">Landmark (Optional)</label>
            <input id="co-landmark" name="landmark" type="text" maxlength="160" class="field__input" value="<?= e($old['landmark'] ?? '') ?>" placeholder="e.g., Near City Mall, Opp. Bus Stand">
          </div>
        </div>

        <div class="form-grid-2">
          <div class="form-row">
            <label class="form-label" for="co-gst">GST Number (Optional)</label>
            <input id="co-gst" name="gst_number" type="text" maxlength="15" class="field__input" style="text-transform:uppercase;" value="<?= e($old['gst_number'] ?? '') ?>" placeholder="15-digit GSTIN (e.g., 27AABCU9603R1ZM)">
          </div>
          <div class="form-row">
            <label class="form-label" for="co-business">Business / Company Name (Optional)</label>
            <input id="co-business" name="business_name" type="text" maxlength="150" class="field__input" value="<?= e($old['business_name'] ?? '') ?>" placeholder="For GST invoice (if applicable)">
          </div>
        </div>

        <div class="form-row">
          <label class="form-label" for="co-note">Notes (Optional)</label>
          <textarea id="co-note" name="note" class="textarea__input" style="min-height:7.5rem;" placeholder="Delivery or printing instructions"><?= e($old['note'] ?? '') ?></textarea>
        </div>

        <h2 class="h2" style="margin: 2.6rem 0 1.4rem;">Payment Method</h2>

        <?php
          $selectedPm = (string)($old['payment_method'] ?? '');
          if (!empty($cashfreeReady)):
            $isCfChecked = ($selectedPm === '' || $selectedPm === 'cashfree' || $selectedPm === 'upi');
        ?>
        <label class="payment-option">
          <input type="radio" name="payment_method" value="cashfree" <?= $isCfChecked ? 'checked' : '' ?> style="margin-top:0.5rem;">
          <div>
            <strong style="color:#000;">Online Payment — UPI, Cards, NetBanking, Wallets (Cashfree)</strong>
            <div style="font-size:1.35rem;color:var(--color-muted);">
              Pay instantly and securely via Cashfree Checkout<?= ($cashfreeEnv ?? 'sandbox') === 'sandbox' ? ' (Sandbox Test Mode)' : '' ?>.
            </div>
          </div>
        </label>
        <?php else: ?>
        <label class="payment-option">
          <input type="radio" name="payment_method" value="upi" <?= ($selectedPm !== 'cod') ? 'checked' : '' ?> style="margin-top:0.5rem;">
          <div>
            <strong style="color:#000;">UPI / Online Payment (Prepaid)</strong>
            <div style="font-size:1.35rem;color:var(--color-muted);">
              Pay securely via UPI (PhonePe, Google Pay, Paytm, BHIM)<?= $upiId ? ' to <strong>' . e($upiId) . '</strong>' : '' ?> or confirm via WhatsApp.
            </div>
          </div>
        </label>
        <?php endif; ?>

        <?php if ($codEnabled): ?>
        <label class="payment-option">
          <input type="radio" name="payment_method" value="cod" <?= $selectedPm === 'cod' ? 'checked' : '' ?> style="margin-top:0.5rem;">
          <div>
            <strong style="color:#000;">Cash on Delivery (COD)</strong>
            <div style="font-size:1.35rem;color:var(--color-muted);">
              Pay in cash/UPI upon delivery at your doorstep.
            </div>
          </div>
        </label>
        <?php endif; ?>

        <div style="margin-top: 2.4rem;">
          <button type="submit" class="button button--full-width">
            <?= !empty($cashfreeReady) ? 'Proceed to Pay' : 'Complete Order' ?> · <?= e(money_clean_inr($cart['total'])) ?>
          </button>
        </div>
            </div>
          </fieldset>
        </form>
      </div>

      <!-- Order Summary -->
      <aside class="checkout-summary">
        <h2 class="h2" style="margin-bottom: 1.8rem;">Order Summary</h2>
        <div style="display:flex;flex-direction:column;gap:1.4rem;margin-bottom:2rem;">
          <?php foreach ($cart['items'] as $item): ?>
            <div style="display:flex;gap:1.2rem;align-items:flex-start;">
              <?php if (!empty($item['image'])): ?>
                <img src="<?= base_url($item['image']) ?>" alt="<?= e($item['title']) ?>" style="width:6rem;height:6rem;object-fit:cover;border-radius:8px;background:#fff;border:1px solid rgba(0,0,0,0.08);flex-shrink:0;">
              <?php endif; ?>
              <div style="flex:1;min-width:0;">
                <?php
                  $qtyInt = (int)$item['quantity'];
                  $pcsLabel = $qtyInt === 1 ? '1 pc' : $qtyInt . ' pcs';
                  $optLabel = !empty($item['color_label']) ? (string)$item['color_label'] : (string)($item['variant_title'] ?? '');
                ?>
                <div style="font-size:1.4rem;color:#000;line-height:1.35;font-weight:600;"><?= e(product_short_title((string)$item['title'])) ?></div>
                <div style="margin-top:0.35rem;">
                  <span class="cart-drawer__pack-pill"><?= e($optLabel !== '' ? ($pcsLabel . ' / ' . $optLabel) : $pcsLabel) ?></span>
                </div>
                <div class="cart-drawer__logo-line" style="margin-top:0.3rem;">
                  Logo: <?php if (!empty($item['custom_design_path'])): ?><strong class="is-uploaded">Uploaded</strong><?php else: ?><strong>To be shared after order</strong><?php endif; ?>
                </div>
                <?php if (!empty($item['size_breakdown']) && is_array($item['size_breakdown'])): ?>
                  <div class="cart-drawer__size-grid" style="margin-top:0.35rem;">
                    <?php foreach ($item['size_breakdown'] as $sz): ?>
                      <span class="cart-drawer__size-pill"><?= e($sz['label']) ?>: <?= (int)$sz['qty'] ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
                <?php if (!empty($item['user_note'])): ?>
                  <div style="font-size:1.2rem;color:var(--color-muted);margin-top:0.25rem;">
                    Note: <?= e($item['user_note']) ?>
                  </div>
                <?php endif; ?>
                <?php if (!empty($item['is_bulk_discounted'])): ?>
                  <div style="font-size:1.15rem;color:#16a34a;font-weight:600;">
                    <?= $item['tier_discount_percent'] ?>% Volume Discount (Saved <?= e(money_clean_inr($item['savings'])) ?>)
                  </div>
                <?php endif; ?>
              </div>
              <div style="font-size:1.45rem;color:#000;white-space:nowrap;">
                <?= e(money_clean_inr($item['line_total'])) ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <div style="border-top:1px solid rgba(0,0,0,0.1);padding-top:1.4rem;display:flex;flex-direction:column;gap:0.8rem;font-size:1.5rem;">
          <div style="display:flex;justify-content:space-between;">
            <span>Subtotal</span>
            <span><?= e(money_clean_inr($cart['subtotal'])) ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;">
            <span>Shipping</span>
            <span><?= $cart['shipping'] == 0 ? '<strong style="color:#065f46;">FREE</strong>' : e(money_clean_inr($cart['shipping'])) ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;font-size:1.8rem;font-weight:700;color:#000;border-top:1px solid rgba(0,0,0,0.1);padding-top:1.2rem;margin-top:0.4rem;">
            <span>Total</span>
            <span><?= e(money_clean_inr($cart['total'])) ?></span>
          </div>
          <div style="font-size:1.25rem;color:var(--color-muted);text-align:right;margin-top:-0.4rem;">
            Inclusive of all taxes (GST)
          </div>
        </div>
      </aside>
    </div>
  </div>
</section>

<?= $this->endSection() ?>
