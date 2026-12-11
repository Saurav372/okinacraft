<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Cashfree extends BaseConfig
{
    public const SANDBOX_BASE_URL    = 'https://sandbox.cashfree.com/pg';
    public const PRODUCTION_BASE_URL = 'https://api.cashfree.com/pg';

    /**
     * Gateway environment: 'sandbox' or 'production'.
     */
    public string $environment = 'sandbox';

    /**
     * Cashfree App ID (Client ID), loaded from environment variables.
     */
    public string $appId = '';

    /**
     * Cashfree Secret Key (Client Secret), loaded from environment variables.
     */
    public string $secretKey = '';

    /**
     * Cashfree PG REST / SDK API version.
     */
    public string $apiVersion = '2025-01-01';

    /**
     * Whether Cashfree checkout is enabled via environment configuration.
     */
    public ?bool $enabled = null;

    /**
     * Sensible shared-hosting HTTP timeouts (seconds) to avoid hung PHP-FPM workers.
     */
    public float $httpTimeout = 15.0;
    public float $httpConnectTimeout = 5.0;

    /**
     * Maximum allowed webhook timestamp age/skew (seconds) for replay protection.
     */
    public int $webhookToleranceSeconds = 300;

    public function __construct()
    {
        parent::__construct();

        $rawEnv = trim((string)(env('CASHFREE_ENV') ?: env('cashfree.env') ?: 'sandbox'));
        $this->environment = in_array(strtolower($rawEnv), ['production', 'prod', 'live'], true)
            ? 'production'
            : 'sandbox';

        $this->appId = trim((string)(env('CASHFREE_APP_ID') ?: env('cashfree.appId') ?: ''));
        $this->secretKey = trim((string)(env('CASHFREE_SECRET_KEY') ?: env('cashfree.secretKey') ?: ''));

        $apiVer = trim((string)(env('CASHFREE_API_VERSION') ?: env('cashfree.apiVersion') ?: '2025-01-01'));
        $this->apiVersion = $apiVer !== '' ? $apiVer : '2025-01-01';

        $rawEnabled = env('CASHFREE_ENABLED');
        if ($rawEnabled === null || $rawEnabled === '') {
            $rawEnabled = env('cashfree.enabled');
        }
        if ($rawEnabled !== null && $rawEnabled !== '') {
            $this->enabled = filter_var($rawEnabled, FILTER_VALIDATE_BOOLEAN);
        }

        $rawTimeout = env('CASHFREE_HTTP_TIMEOUT');
        if ($rawTimeout !== null && $rawTimeout !== '' && is_numeric($rawTimeout)) {
            $this->httpTimeout = max(5.0, min(45.0, (float)$rawTimeout));
        }

        $rawConnect = env('CASHFREE_CONNECT_TIMEOUT');
        if ($rawConnect !== null && $rawConnect !== '' && is_numeric($rawConnect)) {
            $this->httpConnectTimeout = max(2.0, min(15.0, (float)$rawConnect));
        }

        $rawTol = env('CASHFREE_WEBHOOK_TOLERANCE');
        if ($rawTol !== null && $rawTol !== '' && is_numeric($rawTol)) {
            $this->webhookToleranceSeconds = max(60, min(3600, (int)$rawTol));
        }
    }

    public function isProduction(): bool
    {
        return $this->environment === 'production';
    }

    public function getBaseUrl(): string
    {
        return $this->isProduction() ? self::PRODUCTION_BASE_URL : self::SANDBOX_BASE_URL;
    }

    /**
     * Validate environment configuration without exposing secret values.
     *
     * @return list<string> Missing/invalid config keys
     */
    public function validateMissing(): array
    {
        $missing = [];
        if ($this->appId === '') {
            $missing[] = 'CASHFREE_APP_ID';
        }
        if ($this->secretKey === '') {
            $missing[] = 'CASHFREE_SECRET_KEY';
        }
        if ($this->apiVersion === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->apiVersion)) {
            $missing[] = 'CASHFREE_API_VERSION';
        }
        return $missing;
    }

    public function isConfigured(): bool
    {
        return empty($this->validateMissing());
    }
}
