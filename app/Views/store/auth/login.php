<?= $this->extend('layout') ?>
<?= $this->section('content') ?>

<section class="account-page" style="padding: 4rem 1.6rem 6rem;">
  <div class="page-width--narrow" style="max-width: 44rem; margin: 0 auto;">

    <div class="checkout-card" style="padding: 3.2rem 2.8rem; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,0.06);">

      <div style="text-align: center; margin-bottom: 2.4rem;">
        <h1 class="h2" style="margin-bottom: 0.6rem; font-weight: 700;">Sign In or Create Account</h1>
        <p style="color: var(--color-muted); font-size: 1.45rem; margin: 0;">
          Verify with Google or an instant 6-digit Email OTP to access orders, wishlist, and checkout.
        </p>
      </div>

      <?php if (!empty($error)): ?>
        <div class="flash flash--error" style="margin-bottom: 2rem; border-radius: 8px;">
          <?= e($error) ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($success)): ?>
        <div class="flash flash--success" style="margin-bottom: 2rem; border-radius: 8px;">
          <?= e($success) ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($info)): ?>
        <div class="flash" style="background:#f0f9ff; color:#0369a1; border-color:#bae6fd; margin-bottom: 2rem; border-radius: 8px;">
          <?= e($info) ?>
        </div>
      <?php endif; ?>

      <?= view('store/partials/email_otp_widget', [
        'idPrefix'       => 'page',
        'redirectVal'    => $redirect ?? '',
        'googleClientId' => $googleClientId ?? '',
      ]) ?>

    </div>

    <div style="text-align: center; margin-top: 2rem;">
      <a href="<?= base_url('/account/track') ?>" style="color: var(--color-muted); font-size: 1.35rem; text-decoration: none;">
        Looking for a guest order? <span style="text-decoration: underline;">Track order with Order Number &rarr;</span>
      </a>
    </div>

  </div>
</section>

<?= $this->endSection() ?>
