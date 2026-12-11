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
        return $this->where('event_key', $eventKey)->countAllResults() > 0;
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
