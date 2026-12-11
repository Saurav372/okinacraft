<?= $this->extend('layout') ?>
<?= $this->section('content') ?>

<?php
$whatsappNo = store_setting('whatsapp_number', '7827747556');
$isPending = ($status ?? 'failed') === 'pending';
$titleHeading = $isPending ? 'Payment Verification Pending' : 'Payment Not Completed';
?>
<section class="account-page" style="padding: 4.5rem 1.6rem 7rem;">
  <div class="page-width--narrow" style="max-width: 56rem; margin: 0 auto;">
    <div class="checkout-card" style="text-align: center; padding: 3.6rem 2.8rem; border-radius: 16px;">
      <div style="width: 5.4rem; height: 5.4rem; border-radius: 50%; background: <?= $isPending ? '#fef3c7' : '#fef2f2' ?>; color: <?= $isPending ? '#b45309' : '#dc2626' ?>; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 1.6rem; font-size: 2.4rem; font-weight: 700;">
        !
      </div>
      <h1 class="h2" style="margin: 0 0 0.8rem;"><?= e($titleHeading) ?></h1>
      <p style="font-size: 1.5rem; color: var(--color-muted); margin: 0 0 1.4rem; line-height: 1.55;">
        <?= e($message ?? 'Your payment could not be completed.') ?>
      </p>
      <?php if (!empty($detail)): ?>
        <div style="background:#fef2f2;color:#991b1b;padding:0.9rem 1.2rem;border-radius:8px;font-size:1.25rem;margin-bottom:1.6rem;text-align:left;word-break:break-word;">
          <?= e($detail) ?>
        </div>
      <?php endif; ?>

      <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:1.4rem 1.8rem;margin-bottom:2.2rem;text-align:left;font-size:1.4rem;">
        <div style="display:flex;justify-content:space-between;margin-bottom:0.4rem;">
          <span style="color:var(--color-muted);">Order Number</span>
          <strong>#<?= e($order['order_number']) ?></strong>
        </div>
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--color-muted);">Order Amount</span>
          <strong><?= e(money_clean_inr($order['total'])) ?></strong>
        </div>
      </div>

      <div style="display: flex; flex-direction: column; gap: 1rem;">
        <?php if (!empty($gatewayOrderId) && ($status ?? '') !== 'error'): ?>
          <a href="<?= base_url('/payment/cashfree/return?order_id=' . urlencode((string)$gatewayOrderId)) ?>" class="button <?= $isPending ? '' : 'button--secondary' ?> button--full-width">
            Re-check Payment Status
          </a>
        <?php endif; ?>
        <a href="<?= base_url('/payment/cashfree/pay/' . (int)$order['id'] . '?retry=1') ?>" class="button button--full-width" style="background:#e83535;border-color:#e83535;">
          Retry Payment Now &rarr;
        </a>
        <a href="<?= base_url('/checkout') ?>" class="button button--secondary button--full-width">
          Back to Checkout
        </a>
        <a href="https://wa.me/<?= e($whatsappNo) ?>?text=<?= rawurlencode('Hi Okina Craft! I need help with payment for Order #' . $order['order_number'] . ' (' . money_clean_inr($order['total']) . ').') ?>" target="_blank" rel="noopener noreferrer" class="link--underline" style="margin-top:0.6rem;font-size:1.35rem;color:#059669;">
          Need help? Chat on WhatsApp
        </a>
      </div>
    </div>
  </div>
</section>

<?= $this->endSection() ?>
