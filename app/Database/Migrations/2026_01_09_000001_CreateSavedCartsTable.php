<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSavedCartsTable extends Migration
{
    public function up()
    {
        if (!$this->db->tableExists('saved_carts')) {
            $this->forge->addField([
                'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'cart_token'  => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                'customer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'items_json'  => ['type' => 'TEXT', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('cart_token');
            $this->forge->addKey('customer_id');
            $this->forge->createTable('saved_carts', true);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('saved_carts')) {
            $this->forge->dropTable('saved_carts', true);
        }
    }
}
