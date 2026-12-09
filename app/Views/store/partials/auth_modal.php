<?php
// If already logged in, no modal needed
if (!empty($currentCustomer)) {
    return;
}
$googleClientId = store_setting('google_client_id', '');
?>

<script>window.OC_GOOGLE_CLIENT_ID = <?= json_encode($googleClientId) ?>;</script>

<?php if (!empty($googleClientId)): ?>
  <script src="https://accounts.google.com/gsi/client" async defer></script>
  <div id="g_id_onload"
       data-client_id="<?= e($googleClientId) ?>"
       data-callback="handleGoogleLogin"
       data-auto_prompt="false">
  </div>
<?php endif; ?>

<!-- Customer Auth Popup Modal (Unified Passwordless Google + Email OTP) -->
<div id="auth-modal" class="auth-modal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="auth-modal-title">
  <div class="auth-modal__backdrop" data-close-auth-modal></div>
  <div class="auth-modal__dialog auth-modal__compact">

    <div class="auth-modal__head">
      <div>
        <h2 class="auth-modal__head-title" id="auth-modal-title">Sign In or Continue</h2>
        <p class="auth-modal__head-subtitle" id="auth-modal-subtitle">Quick verification via Google or Email OTP</p>
      </div>

      <button type="button" class="auth-modal__close-btn" data-close-auth-modal aria-label="Close dialog">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
          <line x1="18" y1="6" x2="6" y2="18"></line>
          <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>
      </button>
    </div>

    <div class="auth-modal__body-wrap">
      <input type="hidden" class="auth-modal-redirect-input" value="">

      <?= view('store/partials/email_otp_widget', [
        'idPrefix'       => 'modal',
        'redirectVal'    => '',
        'googleClientId' => $googleClientId,
      ]) ?>

      <a href="<?= base_url('/account/track') ?>" class="auth-guest-link">
        Looking for a guest order? <span>Track with Order Number &rarr;</span>
      </a>

      <div class="auth-value-props">
        <div class="auth-prop-item">
          <div class="auth-prop-icon">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="m7.5 4.27 9 5.15"/>
              <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/>
              <path d="m3.3 7 8.7 5 8.7-5"/>
              <path d="M12 22V12"/>
            </svg>
          </div>
          <span class="auth-prop-label">Track Orders</span>
        </div>

        <div class="auth-prop-item">
          <div class="auth-prop-icon">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
            </svg>
          </div>
          <span class="auth-prop-label">My Wishlist</span>
        </div>

        <div class="auth-prop-item">
          <div class="auth-prop-icon">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
            </svg>
          </div>
          <span class="auth-prop-label">Fast Checkout</span>
        </div>
      </div>

    </div>
  </div>
</div>
