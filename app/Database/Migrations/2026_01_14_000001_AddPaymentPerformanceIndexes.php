<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;

class AddPaymentPerformanceIndexes extends Migration
{
    private const INDEXES = [
        'orders' => [
            'idx_orders_customer_id'    => ['customer_id'],
            'idx_orders_payment_status' => ['payment_status'],
            'idx_orders_created_at'     => ['created_at'],
        ],
        'payment_transactions' => [
            'idx_pt_order_status' => ['order_id', 'status'],
        ],
    ];

    public function up()
    {
        /** @var BaseConnection $db */
        $db = $this->db;
        $db->resetDataCache();

        foreach (self::INDEXES as $table => $defs) {
            if (!$db->tableExists($table)) {
                continue;
            }
            $fields = $db->getFieldNames($table) ?: [];
            foreach ($defs as $indexName => $columns) {
                $hasColumns = true;
                foreach ($columns as $col) {
                    if (!in_array($col, $fields, true)) {
                        $hasColumns = false;
                        break;
                    }
                }
                if (!$hasColumns || $this->indexExists($db, $table, $indexName)) {
                    continue;
                }
                $prefixedTable = $db->prefixTable($table);
                $colList = implode(', ', array_map(static fn(string $c): string => '`' . $c . '`', $columns));
                $db->query("CREATE INDEX `{$indexName}` ON `{$prefixedTable}` ({$colList})");
            }
        }
    }

    public function down()
    {
        /** @var BaseConnection $db */
        $db = $this->db;
        $driver = strtolower((string)$db->DBDriver);

        foreach (self::INDEXES as $table => $defs) {
            if (!$db->tableExists($table)) {
                continue;
            }
            $prefixedTable = $db->prefixTable($table);
            foreach (array_keys($defs) as $indexName) {
                if (!$this->indexExists($db, $table, $indexName)) {
                    continue;
                }
                if ($driver === 'sqlite3') {
                    $db->query("DROP INDEX IF EXISTS `{$indexName}`");
                } else {
                    $db->query("ALTER TABLE `{$prefixedTable}` DROP INDEX `{$indexName}`");
                }
            }
        }
    }

    private function indexExists(BaseConnection $db, string $table, string $indexName): bool
    {
        $prefixedTable = $db->prefixTable($table);
        $driver = strtolower((string)$db->DBDriver);

        if ($driver === 'sqlite3') {
            $rows = $db->query("PRAGMA index_list('{$prefixedTable}')")->getResultArray();
            foreach ($rows as $row) {
                if (strcasecmp((string)($row['name'] ?? ''), $indexName) === 0) {
                    return true;
                }
            }
            return false;
        }

        $rows = $db->query("SHOW INDEX FROM `{$prefixedTable}` WHERE Key_name = ?", [$indexName])->getResultArray();
        return !empty($rows);
    }
}
