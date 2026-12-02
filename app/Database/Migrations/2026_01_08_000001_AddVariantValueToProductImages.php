<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddVariantValueToProductImages extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('product_images')) {
            $fields = $this->db->getFieldNames('product_images');
            if ($fields && !in_array('variant_value', $fields, true)) {
                $this->forge->addColumn('product_images', [
                    'variant_value' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 120,
                        'null'       => true,
                        'after'      => 'alt',
                    ],
                ]);
            }
        }
    }

    public function down()
    {
        if ($this->db->tableExists('product_images')) {
            $fields = $this->db->getFieldNames('product_images');
            if ($fields && in_array('variant_value', $fields, true)) {
                $this->forge->dropColumn('product_images', 'variant_value');
            }
        }
    }
}
