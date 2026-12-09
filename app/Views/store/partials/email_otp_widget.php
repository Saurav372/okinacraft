<?php
$idPrefix = $idPrefix ?? 'otp';
$redirectVal = $redirectVal ?? '';
$googleClientId = $googleClientId ?? store_setting('google_client_id', '');
$showGoogle = !empty($googleClientId);
?>
<div class="email-otp-widget" data-email-otp-widget data-redirect="<?= e($redirectVal) ?>">
  <?= csrf_field() ?>

  <?php if ($showGoogle): ?>
    <div class="auth-google-wrap">
      <div class="g_id_signin"
           data-type="standard"
           data-shape="rectangular"
           data-theme="outline"
           data-text="continue_with"
           data-size="large"
           data-logo_alignment="left"
           data-width="360">
      </div>
    </div>

    <div class="auth-divider">
      <span>or continue with email OTP</span>
    </div>
  <?php endif; ?>

  <div class="auth-modal__alert" data-otp-alert style="display:none;" role="alert"></div>

  <!-- Step 1: Enter Email -->
  <div class="otp-step" data-otp-step="email">
    <div class="auth-form-field">
      <label class="auth-label" for="<?= e($idPrefix) ?>-otp-email">Email Address *</label>
      <input
        type="email"
        id="<?= e($idPrefix) ?>-otp-email"
        class="auth-input"
        data-otp-email-input
        required
        placeholder="you@example.com"
        autocomplete="email"
      >
      <span class="auth-hint">Existing &amp; new customers: we'll email a 6-digit code — no password needed.</span>
    </div>

    <button type="button" class="auth-primary-btn" data-otp-send-btn>
      <span class="btn-text">Send Verification Code</span>
      <span class="btn-spinner" style="display:none;">
        <svg class="spinner-svg" viewBox="0 0 24 24" width="18" height="18">
          <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round" stroke-dasharray="31.4 31.4"/>
        </svg>
        Sending code...
      </span>
    </button>
  </div>

  <!-- Step 2: Enter 6-Digit OTP -->
  <div class="otp-step" data-otp-step="verify" style="display:none;">
    <div class="otp-sent-banner">
      <span>Code sent to <strong data-otp-sent-email></strong></span>
      <button type="button" class="auth-switch-btn" data-otp-change-email>Change email</button>
    </div>

    <div class="auth-form-field">
      <label class="auth-label" for="<?= e($idPrefix) ?>-otp-code">6-Digit Verification Code *</label>
      <input
        type="text"
        id="<?= e($idPrefix) ?>-otp-code"
        class="auth-input otp-code-input"
        data-otp-code-input
        inputmode="numeric"
        pattern="[0-9]{6}"
        maxlength="6"
        autocomplete="one-time-code"
        placeholder="Enter 6-digit code"
      >
    </div>

    <button type="button" class="auth-primary-btn" data-otp-verify-btn>
      <span class="btn-text">Verify &amp; Continue</span>
      <span class="btn-spinner" style="display:none;">
        <svg class="spinner-svg" viewBox="0 0 24 24" width="18" height="18">
          <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round" stroke-dasharray="31.4 31.4"/>
        </svg>
        Verifying...
      </span>
    </button>

    <div class="otp-resend-row">
      <button type="button" class="otp-resend-btn" data-otp-resend-btn disabled>
        Resend OTP in <span data-otp-timer>10</span>s
      </button>
    </div>
  </div>
</div>
