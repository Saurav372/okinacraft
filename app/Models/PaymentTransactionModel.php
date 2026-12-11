<?php

namespace App\Models;

use CodeIgniter\Model;

class PaymentTransactionModel extends Model
{
    protected $table = 'payment_transactions';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'order_id',
        'gateway',
        'gateway_order_id',
        'gateway_payment_id',
        'payment_session_id',
        'amount',
        'currency',
        'status',
        'payment_method',
        'response_code',
        'failure_reason',
        'created_at',
        'updated_at',
    ];

    public function findByGatewayOrderId(string $gatewayOrderId): ?array
    {
        $row = $this->where('gateway_order_id', $gatewayOrderId)->first();
        return is_array($row) ? $row : null;
    }

    public function getByOrderId(int $orderId): array
    {
        return $this->where('order_id', $orderId)
            ->orderBy('id', 'DESC')
            ->findAll();
    }

    public function getLatestByOrderId(int $orderId): ?array
    {
        $row = $this->where('order_id', $orderId)
            ->orderBy('id', 'DESC')
            ->first();
        return is_array($row) ? $row : null;
    }

    public function getLatestPaidByOrderId(int $orderId): ?array
    {
        return $this->getLatestSettledByOrderId($orderId);
    }

    public function getLatestSettledByOrderId(int $orderId): ?array
    {
        $row = $this->where('order_id', $orderId)
            ->whereIn('status', ['paid', 'partially_refunded', 'refunded'])
            ->orderBy('id', 'DESC')
            ->first();
        return is_array($row) ? $row : null;
    }

    public function recordOrUpdateByGatewayOrder(string $gatewayOrderId, array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $existing = $this->where('gateway_order_id', $gatewayOrderId)->first();
        if ($existing) {
            $txId = (int)$existing['id'];
            $cur = (string)($existing['status'] ?? '');
            $next = (string)($data['status'] ?? $cur);

            // Prevent stale reversals: paid -> only partially_refunded/refunded; partially_refunded -> only refunded; refunded -> immutable
            if ($cur === 'refunded' && $next !== 'refunded') {
                return $txId;
            }
            if ($cur === 'partially_refunded' && !in_array($next, ['partially_refunded', 'refunded'], true)) {
                return $txId;
            }
            if ($cur === 'paid' && !in_array($next, ['paid', 'partially_refunded', 'refunded'], true)) {
                return $txId;
            }

            $data['updated_at'] = $now;
            $this->update($txId, $data);
            return $txId;
        }

        $data['gateway_order_id'] = $gatewayOrderId;
        $data['created_at'] = $data['created_at'] ?? $now;
        $data['updated_at'] = $now;
        return (int)$this->insert($data, true);
    }
}
