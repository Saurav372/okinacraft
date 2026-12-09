<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddGstDetailsToOrders extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('orders')) {
            $fields = $this->db->getFieldNames('orders');
            if ($fields && !in_array('business_name', $fields, true)) {
                $this->forge->addColumn('orders', [
                    'business_name' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 150,
                        'null'       => true,
                    ],
                ]);
            }
            if ($fields && !in_array('gst_number', $fields, true)) {
                $this->forge->addColumn('orders', [
                    'gst_number' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 20,
                        'null'       => true,
                    ],
                ]);
            }
        }
    }

    public function down()
    {
        if ($this->db->tableExists('orders')) {
            $fields = $this->db->getFieldNames('orders');
            if ($fields && in_array('business_name', $fields, true)) {
                $this->forge->dropColumn('orders', 'business_name');
            }
            if ($fields && in_array('gst_number', $fields, true)) {
                $this->forge->dropColumn('orders', 'gst_number');
            }
        }
    }
}
