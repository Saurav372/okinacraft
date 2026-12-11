<?php

namespace App\Models;

use CodeIgniter\Model;

class PaymentWebhookEventModel extends Model
{
    protected $table = 'payment_webhook_events';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'gateway',
        'event_key',
        'event_type',
        'gateway_order_id',
        'status',
        'created_at',
    ];

    public function hasProcessed(string $eventKey): bool
    {
        return $this->where('event_key', $eventKey)
            ->where('status !=', 'processing')
            ->where('status !=', 'failed')
            ->countAllResults() > 0;
    }

    /**
     * Atomically claim an event key before processing to serialize concurrent duplicates
     * without prematurely marking failed runs as permanently processed.
     *
     * @return string 'claimed'|'duplicate_completed'|'duplicate_in_progress'
     */
    public function claimProcessing(string $eventKey, string $eventType, string $gatewayOrderId, int $staleSeconds = 120): string
    {
        $now = date('Y-m-d H:i:s');
        $db = $this->db;
        $existing = $this->where('event_key', $eventKey)->first();

        if (is_array($existing)) {
            $status = (string)($existing['status'] ?? '');
            if ($status !== 'processing' && $status !== 'failed') {
                return 'duplicate_completed';
            }

            if ($status === 'processing') {
                $createdTs = strtotime((string)($existing['created_at'] ?? '')) ?: 0;
                if ($createdTs > 0 && (time() - $createdTs) < $staleSeconds) {
                    return 'duplicate_in_progress';
                }
            }

            // Atomic reclaim for failed attempts or stale/orphaned processing claims
            $db->table($this->table)
                ->where('id', (int)$existing['id'])
                ->where('status', $status)
                ->update([
                    'status'     => 'processing',
                    'created_at' => $now,
                ]);
            return $db->affectedRows() === 1 ? 'claimed' : 'duplicate_in_progress';
        }

        try {
            $this->insert([
                'gateway'          => 'cashfree',
                'event_key'        => $eventKey,
                'event_type'       => substr($eventType, 0, 80),
                'gateway_order_id' => $gatewayOrderId !== '' ? substr($gatewayOrderId, 0, 64) : null,
                'status'           => 'processing',
                'created_at'       => $now,
            ]);
            return 'claimed';
        } catch (\Throwable) {
            // Another concurrent request won the unique constraint race
            $raced = $this->where('event_key', $eventKey)->first();
            $racedStatus = is_array($raced) ? (string)($raced['status'] ?? '') : '';
            return ($racedStatus === 'processing') ? 'duplicate_in_progress' : 'duplicate_completed';
        }
    }

    public function markCompleted(string $eventKey, string $status = 'processed'): void
    {
        $this->where('event_key', $eventKey)
            ->set(['status' => substr($status, 0, 30)])
            ->update();
    }

    public function releaseClaim(string $eventKey): void
    {
        $this->where('event_key', $eventKey)
            ->where('status', 'processing')
            ->delete();
    }

    public function recordEvent(string $eventKey, string $eventType, string $gatewayOrderId, string $status = 'processed'): bool
    {
        if ($this->hasProcessed($eventKey)) {
            return false;
        }
        try {
            $this->insert([
                'gateway'          => 'cashfree',
                'event_key'        => $eventKey,
                'event_type'       => substr($eventType, 0, 80),
                'gateway_order_id' => $gatewayOrderId !== '' ? substr($gatewayOrderId, 0, 64) : null,
                'status'           => substr($status, 0, 30),
                'created_at'       => date('Y-m-d H:i:s'),
            ]);
            return true;
        } catch (\Throwable) {
            // Unique constraint race fallback
            return false;
        }
    }
}
