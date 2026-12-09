<?php

namespace App\Libraries;

use App\Models\CustomerModel;

class CustomerAuthService
{
    private function session()
    {
        return \Config\Services::session();
    }

    /**
     * Get currently authenticated customer
     */
    public function customer(): ?array
    {
        $id = $this->session()->get('_customer_id');
        $model = new CustomerModel();

        if (!$id) {
            // Check 30-day Remember Me cookie
            $token = $_COOKIE['oc_customer_remember'] ?? null;
            if ($token && strlen($token) === 64) {
                $matched = $model->where('remember_token', $token)->first();
                if ($matched && ($matched['status'] ?? 'active') === 'active') {
                    $id = (int)$matched['id'];
                    $this->session()->set('_customer_id', $id);
                    (new CartService())->syncOnLogin($id);
                    return $matched;
                }
            }
            return null;
        }

        $customer = $model->find((int)$id);
        if (!$customer || ($customer['status'] ?? 'active') !== 'active') {
            $this->session()->remove('_customer_id');
            return null;
        }

        return $customer;
    }

    /**
     * Check if customer is logged in
     */
    public function check(): bool
    {
        return $this->customer() !== null;
    }

    /**
     * Get customer ID
     */
    public function id(): ?int
    {
        $customer = $this->customer();
        return $customer ? (int)$customer['id'] : null;
    }

    /**
     * Login customer by ID directly (e.g. after Email OTP or Google sign-in)
     */
    public function loginById(int $customerId, bool $remember = true): void
    {
        $preservedCart = $this->session()->get('_cs_cart');
        $preservedCartToken = $this->session()->get('_oc_cart_token');

        $this->session()->regenerate(false);
        $this->session()->set('_customer_id', $customerId);

        if (is_array($preservedCart) && !empty($preservedCart)) {
            $this->session()->set('_cs_cart', $preservedCart);
        }
        if (is_string($preservedCartToken) && $preservedCartToken !== '') {
            $this->session()->set('_oc_cart_token', $preservedCartToken);
        }

        if ($remember && PHP_SAPI !== 'cli' && !headers_sent()) {
            $model = new CustomerModel();
            $row = $model->find($customerId);
            $token = (string)($row['remember_token'] ?? '');
            if (strlen($token) !== 64) {
                $token = bin2hex(random_bytes(32));
                $model->update($customerId, ['remember_token' => $token]);
            }
            setcookie('oc_customer_remember', $token, [
                'expires'  => time() + 86400 * 30,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        (new CartService())->syncOnLogin($customerId);
    }

    /**
     * Send 6-digit Email OTP with progressive +10s cooldown on every retry.
     */
    public function sendEmailOtp(string $rawEmail, string $ipAddress = ''): array
    {
        $email = strtolower(trim($rawEmail));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.'];
        }

        $model = new CustomerModel();
        $existingCustomer = $model->findByEmail($email);
        if ($existingCustomer && ($existingCustomer['status'] ?? 'active') !== 'active') {
            return ['ok' => false, 'error' => 'This account has been suspended. Please contact customer support.'];
        }

        $now = time();
        $windowSeconds = 1800; // 30-minute abuse window
        $maxSends = 6;         // Cooldown progression: 10s, 20s, 30s, 40s, 50s, 60s
        $emailKey = 'otp_email_' . md5($email);
        $ipKey = 'otp_ip_' . md5($ipAddress !== '' ? $ipAddress : 'unknown');

        $rate = $this->readRateState($emailKey);
        if (!$rate || ($now - (int)($rate['window_start'] ?? 0)) >= $windowSeconds) {
            $rate = [
                'count'           => 0,
                'last_sent'       => 0,
                'next_allowed_at' => 0,
                'window_start'    => $now,
            ];
        }

        if ((int)$rate['count'] >= $maxSends) {
            $waitSec = max(1, ((int)$rate['window_start'] + $windowSeconds) - $now);
            $waitMin = max(1, (int)ceil($waitSec / 60));
            return [
                'ok'          => false,
                'error'       => "Too many OTP requests. Please wait {$waitMin} minute(s) or continue with Google.",
                'retry_after' => $waitSec,
            ];
        }

        if ($now < (int)$rate['next_allowed_at']) {
            $waitSec = (int)$rate['next_allowed_at'] - $now;
            return [
                'ok'          => false,
                'error'       => "Please wait {$waitSec} second(s) before requesting another OTP.",
                'retry_after' => $waitSec,
            ];
        }

        $ipRate = $this->readRateState($ipKey);
        if (!$ipRate || ($now - (int)($ipRate['window_start'] ?? 0)) >= $windowSeconds) {
            $ipRate = ['count' => 0, 'window_start' => $now];
        }
        if ((int)$ipRate['count'] >= 20) {
            $waitSec = max(1, ((int)$ipRate['window_start'] + $windowSeconds) - $now);
            return [
                'ok'          => false,
                'error'       => 'Too many verification requests from this network. Please wait a few minutes or continue with Google.',
                'retry_after' => $waitSec,
            ];
        }

        $otp = (string)random_int(100000, 999999);
        $storeName = store_setting('store_name', 'Okina Craft');
        $subject = "{$otp} is your {$storeName} verification code";
        $body = "Hi,\n\nYour one-time verification code for {$storeName} is:\n\n{$otp}\n\nThis code is valid for 10 minutes. For your security, please do not share this code with anyone.\n\nWarm regards,\n{$storeName} Team";

        $mailRes = send_store_email($email, $subject, $body);
        if (empty($mailRes['ok'])) {
            log_message('error', 'Email OTP send failed for ' . $email . ': ' . ($mailRes['error'] ?? 'unknown error'));
            return [
                'ok'    => false,
                'error' => 'Could not send verification email right now. Please try Continue with Google or check your email address.',
            ];
        }

        $newCount = (int)$rate['count'] + 1;
        $cooldownSeconds = $newCount * 10; // +10s per retry: 10s, 20s, 30s, 40s...

        $rate['count'] = $newCount;
        $rate['last_sent'] = $now;
        $rate['next_allowed_at'] = $now + $cooldownSeconds;
        $this->writeRateState($emailKey, $rate, $windowSeconds);

        $ipRate['count'] = (int)$ipRate['count'] + 1;
        $this->writeRateState($ipKey, $ipRate, $windowSeconds);

        $this->session()->set('_customer_email_otp', [
            'email'      => $email,
            'code_hash'  => password_hash($otp, PASSWORD_DEFAULT),
            'expires_at' => $now + 600,
            'attempts'   => 0,
        ]);

        return [
            'ok'               => true,
            'email'            => $email,
            'cooldown_seconds' => $cooldownSeconds,
            'send_count'       => $newCount,
            'max_sends'        => $maxSends,
            'is_existing'      => $existingCustomer !== null,
        ];
    }

    /**
     * Verify 6-digit Email OTP and log in or auto-create customer account.
     */
    public function verifyEmailOtp(string $rawEmail, string $otp): array
    {
        $email = strtolower(trim($rawEmail));
        $cleanCode = preg_replace('/\D+/', '', trim($otp));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.'];
        }

        $sessionOtp = $this->session()->get('_customer_email_otp');
        if (!is_array($sessionOtp) || ($sessionOtp['email'] ?? '') !== $email) {
            return ['ok' => false, 'error' => 'OTP session expired or email mismatch. Please request a new code.'];
        }

        if (time() > (int)($sessionOtp['expires_at'] ?? 0)) {
            $this->session()->remove('_customer_email_otp');
            return ['ok' => false, 'error' => 'This verification code has expired. Please request a new code.'];
        }

        $attempts = (int)($sessionOtp['attempts'] ?? 0);
        if ($attempts >= 5) {
            $this->session()->remove('_customer_email_otp');
            return ['ok' => false, 'error' => 'Too many incorrect attempts. Please request a new verification code.'];
        }

        if (strlen($cleanCode) !== 6 || !password_verify($cleanCode, (string)($sessionOtp['code_hash'] ?? ''))) {
            $attempts++;
            if ($attempts >= 5) {
                $this->session()->remove('_customer_email_otp');
                return ['ok' => false, 'error' => 'Too many incorrect attempts. Please request a new verification code.'];
            }
            $sessionOtp['attempts'] = $attempts;
            $this->session()->set('_customer_email_otp', $sessionOtp);
            $left = 5 - $attempts;
            return ['ok' => false, 'error' => "Incorrect verification code. {$left} attempt(s) remaining."];
        }

        $this->session()->remove('_customer_email_otp');
        $this->clearRateState('otp_email_' . md5($email));

        return $this->loginOrCreateByEmail($email);
    }

    /**
     * Authenticate existing customer by verified email, or create a passwordless account.
     */
    public function loginOrCreateByEmail(string $rawEmail): array
    {
        $email = strtolower(trim($rawEmail));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'A valid email address is required.'];
        }

        $model = new CustomerModel();
        $existing = $model->findByEmail($email);
        if ($existing) {
            if (($existing['status'] ?? 'active') !== 'active') {
                return ['ok' => false, 'error' => 'This account has been suspended. Please contact customer support.'];
            }
            $this->loginById((int)$existing['id']);
            return ['ok' => true, 'customer' => $existing, 'is_new' => false];
        }

        $localPart = trim((string)strstr($email, '@', true));
        $derivedName = ucwords(trim(preg_replace('/[^a-zA-Z0-9]+/', ' ', $localPart)));
        if ($derivedName === '') {
            $derivedName = 'Customer';
        }
        $derivedName = substr($derivedName, 0, 120);

        $now = date('Y-m-d H:i:s');
        $newId = $model->insert([
            'name'          => $derivedName,
            'email'         => $email,
            'phone'         => null,
            'password_hash' => null,
            'status'        => 'active',
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        if (!$newId) {
            return ['ok' => false, 'error' => 'Failed to create your account. Please try again.'];
        }

        $this->loginById((int)$newId);
        return ['ok' => true, 'customer' => $model->find((int)$newId), 'is_new' => true];
    }

    private function readRateState(string $key): ?array
    {
        try {
            $cached = \Config\Services::cache()->get($key);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            // Fall back to session rate map
        }
        $sessMap = $this->session()->get('_otp_rate_map');
        return (is_array($sessMap) && isset($sessMap[$key]) && is_array($sessMap[$key])) ? $sessMap[$key] : null;
    }

    private function writeRateState(string $key, array $state, int $ttl): void
    {
        try {
            \Config\Services::cache()->save($key, $state, $ttl);
        } catch (\Throwable $e) {
            // Fall back to session rate map
        }
        $sessMap = $this->session()->get('_otp_rate_map');
        if (!is_array($sessMap)) {
            $sessMap = [];
        }
        $sessMap[$key] = $state;
        $this->session()->set('_otp_rate_map', $sessMap);
    }

    private function clearRateState(string $key): void
    {
        try {
            \Config\Services::cache()->delete($key);
        } catch (\Throwable $e) {
            // Ignore
        }
        $sessMap = $this->session()->get('_otp_rate_map');
        if (is_array($sessMap) && isset($sessMap[$key])) {
            unset($sessMap[$key]);
            $this->session()->set('_otp_rate_map', $sessMap);
        }
    }

    /**
     * Authenticate via email or phone + password
     */
    public function attempt(string $identifier, string $password, bool $remember = false): array
    {
        $identifier = trim($identifier);

        // Session-based rate limiting on customer logins
        $attempts = $this->session()->get('_customer_login_attempts') ?? ['count' => 0, 'until' => 0];
        if (time() < ($attempts['until'] ?? 0) && ($attempts['count'] ?? 0) >= 5) {
            $wait = max(1, (int)ceil(($attempts['until'] - time()) / 60));
            return ['ok' => false, 'error' => "Too many failed login attempts. Please try again in {$wait} minute(s)."];
        }

        $model = new CustomerModel();

        // Check if identifier is email or phone number
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $customer = $model->findByEmail($identifier);
        } else {
            $customer = $model->findByPhone($identifier);
        }

        if (!$customer) {
            $this->recordFailedAttempt();
            return ['ok' => false, 'error' => 'No account found matching those credentials.'];
        }

        if (($customer['status'] ?? 'active') !== 'active') {
            return ['ok' => false, 'error' => 'This account has been suspended. Please contact customer support.'];
        }

        // If registered with Google only and has no local password
        if (empty($customer['password_hash'])) {
            return ['ok' => false, 'error' => 'This account was registered using Google. Please sign in with Google or reset your password.'];
        }

        if (!password_verify($password, (string)$customer['password_hash'])) {
            $this->recordFailedAttempt();
            return ['ok' => false, 'error' => 'Incorrect password. Please try again.'];
        }

        $this->session()->remove('_customer_login_attempts');
        $this->loginById((int)$customer['id']);

        if ($remember) {
            $token = bin2hex(random_bytes(32));
            $model->update((int)$customer['id'], ['remember_token' => $token]);
            setcookie('oc_customer_remember', $token, [
                'expires'  => time() + 86400 * 30,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        return ['ok' => true, 'customer' => $customer];
    }

    /**
     * Authenticate or register customer via Google OAuth
     */
    public function loginWithGoogle(array $googleData): array
    {
        $googleId = trim((string)($googleData['sub'] ?? $googleData['id'] ?? ''));
        $email = strtolower(trim((string)($googleData['email'] ?? '')));
        $name = trim((string)($googleData['name'] ?? 'Google Customer'));
        $avatar = trim((string)($googleData['picture'] ?? ''));

        if ($email === '' || $googleId === '') {
            return ['ok' => false, 'error' => 'Google account data could not be verified.'];
        }

        $model = new CustomerModel();

        // Check if user exists by google_id or email
        $customer = $model->findByGoogleId($googleId) ?: $model->findByEmail($email);

        if ($customer) {
            // Update google_id and avatar if missing
            $updates = [];
            if (empty($customer['google_id'])) {
                $updates['google_id'] = $googleId;
            }
            if (!empty($avatar) && empty($customer['avatar_url'])) {
                $updates['avatar_url'] = $avatar;
            }
            if ($updates) {
                $model->update((int)$customer['id'], $updates);
                $customer = array_merge($customer, $updates);
            }

            $this->loginById((int)$customer['id']);
            return ['ok' => true, 'customer' => $customer, 'is_new' => false];
        }

        // Create new customer account via Google
        $newId = $model->insert([
            'name'          => $name,
            'email'         => $email,
            'google_id'     => $googleId,
            'avatar_url'    => $avatar,
            'password_hash' => null,
            'status'        => 'active',
            'created_at'    => date('Y-m-d H:i:s'),
            'updated_at'    => date('Y-m-d H:i:s'),
        ]);

        if (!$newId) {
            return ['ok' => false, 'error' => 'Failed to create customer account from Google profile.'];
        }

        $this->loginById((int)$newId);
        $newCustomer = $model->find((int)$newId);
        return ['ok' => true, 'customer' => $newCustomer, 'is_new' => true];
    }

    /**
     * Register a new customer with email/phone/password
     */
    public function register(array $data): array
    {
        $name = trim((string)($data['name'] ?? ''));
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $phone = trim((string)($data['phone'] ?? ''));
        $password = (string)($data['password'] ?? '');

        if ($name === '') {
            return ['ok' => false, 'error' => 'Full name is required.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'A valid email address is required.'];
        }
        $cleanPhone = preg_replace('/\D+/', '', $phone);
        if (strlen($cleanPhone) < 10) {
            return ['ok' => false, 'error' => 'A valid 10-digit mobile number is required.'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters long.'];
        }

        $model = new CustomerModel();
        if ($model->findByEmail($email)) {
            return ['ok' => false, 'error' => 'An account with this email already exists. Please log in instead.'];
        }

        $customerId = $model->insert([
            'name'          => $name,
            'email'         => $email,
            'phone'         => $cleanPhone,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'status'        => 'active',
            'created_at'    => date('Y-m-d H:i:s'),
            'updated_at'    => date('Y-m-d H:i:s'),
        ]);

        if (!$customerId) {
            return ['ok' => false, 'error' => 'Failed to create account. Please try again.'];
        }

        $this->loginById((int)$customerId);
        $customer = $model->find((int)$customerId);

        return ['ok' => true, 'customer' => $customer];
    }

    /**
     * Logout customer only (Admin session _admin_id is never touched!)
     */
    public function logout(): void
    {
        $id = $this->session()->get('_customer_id');
        if ($id) {
            $model = new CustomerModel();
            $model->update((int)$id, ['remember_token' => null]);
        }
        (new CartService())->clearLocalStateForLogout();
        $this->session()->remove('_customer_id');
        $this->session()->regenerate(false);
        setcookie('oc_customer_remember', '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * Update customer password
     */
    public function updatePassword(int $customerId, string $newPassword): void
    {
        $model = new CustomerModel();
        $model->update($customerId, [
            'password_hash'    => password_hash($newPassword, PASSWORD_DEFAULT),
            'reset_token'      => null,
            'reset_expires_at' => null,
            'updated_at'       => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Generate password reset token
     */
    public function createPasswordResetToken(string $email): ?string
    {
        $model = new CustomerModel();
        $customer = $model->findByEmail($email);
        if (!$customer) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $model->update((int)$customer['id'], [
            'reset_token'      => $token,
            'reset_expires_at' => date('Y-m-d H:i:s', strtotime('+2 hours')),
        ]);

        return $token;
    }

    private function recordFailedAttempt(): void
    {
        $attempts = $this->session()->get('_customer_login_attempts') ?? ['count' => 0, 'until' => 0];
        $count = (time() > ($attempts['until'] ?? 0)) ? 1 : (($attempts['count'] ?? 0) + 1);
        $this->session()->set('_customer_login_attempts', [
            'count' => $count,
            'until' => time() + 300,
        ]);
    }
}
