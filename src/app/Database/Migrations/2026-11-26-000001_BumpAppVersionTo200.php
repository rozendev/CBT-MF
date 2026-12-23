<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class BumpAppVersionTo200 extends Migration
{
    public function up()
    {
        $now = date('Y-m-d H:i:s');
        $row = $this->db->table('settings')->where('key', 'app_version')->get()->getRowArray();

        if ($row) {
            $this->db->table('settings')
                ->where('key', 'app_version')
                ->update([
                    'value'      => '2.0.0',
                    'updated_at' => $now,
                ]);
        } else {
            $this->db->table('settings')->insert([
                'key'         => 'app_version',
                'value'       => '2.0.0',
                'type'        => 'string',
                'group'       => 'general',
                'description' => 'Versi aplikasi',
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }
    }

    public function down()
    {
        $this->db->table('settings')
            ->where('key', 'app_version')
            ->update([
                'value'      => '1.30',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
    }
}
