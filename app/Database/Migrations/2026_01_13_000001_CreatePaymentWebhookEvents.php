<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;

class CreatePaymentWebhookEvents extends Migration
{
    public function up()
    {
        /** @var BaseConnection $db */
        $db = $this->db;
        if ($db->tableExists('payment_webhook_events')) {
            return;
        }

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'gateway'          => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'cashfree'],
            'event_key'        => ['type' => 'VARCHAR', 'constraint' => 128],
            'event_type'       => ['type' => 'VARCHAR', 'constraint' => 80],
            'gateway_order_id' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'processed'],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('event_key');
        $this->forge->addKey('gateway_order_id');
        $this->forge->createTable('payment_webhook_events', true);
    }

    public function down()
    {
        /** @var BaseConnection $db */
        $db = $this->db;
        if ($db->tableExists('payment_webhook_events')) {
            $this->forge->dropTable('payment_webhook_events', true);
        }
    }
}
