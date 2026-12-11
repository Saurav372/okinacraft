<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;

class CreatePaymentTransactions extends Migration
{
    public function up()
    {
        /** @var BaseConnection $db */
        $db = $this->db;
        if ($db->tableExists('payment_transactions')) {
            return;
        }

        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'order_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'gateway'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'cashfree'],
            'gateway_order_id'   => ['type' => 'VARCHAR', 'constraint' => 64],
            'gateway_payment_id' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'payment_session_id' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'amount'             => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => '0.00'],
            'currency'           => ['type' => 'VARCHAR', 'constraint' => 3, 'default' => 'INR'],
            'status'             => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pending'],
            'payment_method'     => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'response_code'      => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'failure_reason'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('order_id');
        $this->forge->addKey('status');
        $this->forge->addUniqueKey('gateway_order_id');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('payment_transactions', true);
    }

    public function down()
    {
        /** @var BaseConnection $db */
        $db = $this->db;
        if ($db->tableExists('payment_transactions')) {
            $this->forge->dropTable('payment_transactions', true);
        }
    }
}
