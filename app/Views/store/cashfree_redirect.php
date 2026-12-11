<?= $this->extend('layout') ?>
<?= $this->section('content') ?>

<section class="account-page" style="padding: 5rem 1.6rem 7rem;">
  <div class="page-width--narrow" style="max-width: 52rem; margin: 0 auto;">
    <div class="checkout-card" style="text-align: center; padding: 3.6rem 2.8rem; border-radius: 16px;">
      <div style="width: 5.2rem; height: 5.2rem; border-radius: 50%; background: #f8fafc; border: 2px solid #e2e8f0; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 1.6rem;">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#0f172a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <rect x="2" y="5" width="20" height="14" rx="2"/>
          <line x1="2" y1="10" x2="22" y2="10"/>
        </svg>
      </div>
      <h1 class="h2" style="margin: 0 0 0.6rem;">Connecting to Secure Payment...</h1>
      <p style="font-size: 1.45rem; color: var(--color-muted); margin: 0 0 2rem;">
        Order <strong>#<?= e($order['order_number']) ?></strong> · Payable <strong><?= e(money_clean_inr($order['total'])) ?></strong>
      </p>

      <div id="cf-redirect-msg" style="font-size: 1.35rem; color: #475569; margin-bottom: 2rem;">
        Please wait while we redirect you to Cashfree Payments (UPI, Cards, NetBanking). Do not close this tab.
      </div>

      <div style="display: flex; flex-direction: column; gap: 1rem;">
        <button type="button" id="cf-manual-pay-btn" class="button button--full-width">
          Proceed to Pay <?= e(money_clean_inr($order['total'])) ?> &rarr;
        </button>
        <a href="<?= base_url('/checkout') ?>" class="button button--secondary button--full-width">
          Cancel &amp; Return to Checkout
        </a>
      </div>

      <div style="margin-top: 1.8rem; font-size: 1.2rem; color: #64748b;">
        Secured by Cashfree Payments <?= $jsMode === 'sandbox' ? '(Sandbox Mode)' : '' ?>
      </div>
    </div>
  </div>
</section>

<script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var sessionId = <?= json_encode((string)$paymentSessionId) ?>;
  var mode = <?= json_encode((string)$jsMode) ?>;
  var msgEl = document.getElementById('cf-redirect-msg');
  var btn = document.getElementById('cf-manual-pay-btn');

  function launchCashfree() {
    if (typeof Cashfree !== 'function') {
      if (msgEl) {
        msgEl.style.color = '#dc2626';
        msgEl.textContent = 'Could not load Cashfree script. Check your internet connection or click Proceed to Pay below.';
      }
      return;
    }
    try {
      var cashfree = Cashfree({ mode: mode });
      cashfree.checkout({
        paymentSessionId: sessionId,
        redirectTarget: '_self'
      }).then(function (result) {
        if (result && result.error && msgEl) {
          msgEl.style.color = '#dc2626';
          msgEl.textContent = result.error.message || 'Unable to start payment.';
        }
      });
    } catch (e) {
      if (msgEl) {
        msgEl.style.color = '#dc2626';
        msgEl.textContent = 'Payment launch failed. Please click Proceed to Pay.';
      }
    }
  }

  if (btn) {
    btn.addEventListener('click', launchCashfree);
  }
  launchCashfree();
});
</script>

<?= $this->endSection() ?>
