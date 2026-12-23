<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class SetDefaultAppNameToCbtMf extends Migration
{
    public function up()
    {
        $now = date('Y-m-d H:i:s');
        $row = $this->db->table('settings')->where('key', 'app_name')->get()->getRowArray();

        $legacyDefaults = ['Sistem Ujian', 'Sistem Ujian CBT', 'Sistem Ujian Online', 'E-EXAM', 'CBT', ''];

        if ($row) {
            $current = trim((string) ($row['value'] ?? ''));
            if (in_array($current, $legacyDefaults, true)) {
                $this->db->table('settings')
                    ->where('key', 'app_name')
                    ->update([
                        'value'      => 'CBT-MF',
                        'updated_at' => $now,
                    ]);
            }
        } else {
            $this->db->table('settings')->insert([
                'key'         => 'app_name',
                'value'       => 'CBT-MF',
                'type'        => 'string',
                'group'       => 'general',
                'description' => 'Nama aplikasi',
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }

        try {
            service('cache')->delete('setting_app_name');
            service('cache')->delete('app_settings_all');
        } catch (\Throwable $ignored) {
        }
    }

    public function down()
    {
        // Non-destructive: keep configured app_name intact on rollback.
    }
}
