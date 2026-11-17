<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddExplicitAttemptReasonsToTestAttempts extends Migration
{
    public function up(): void
    {
        $fields = [];

        if (!$this->db->fieldExists('pause_reason', 'test_attempts')) {
            $fields['pause_reason'] = [
                'type'       => 'VARCHAR',
                'constraint' => 32,
                'null'       => false,
                'default'    => 'none',
                'after'      => 'status',
                'comment'    => 'none|cheat_ban|account_ban|proctor_eject|device_ban_eject',
            ];
        }

        if (!$this->db->fieldExists('completion_reason', 'test_attempts')) {
            $fields['completion_reason'] = [
                'type'       => 'VARCHAR',
                'constraint' => 32,
                'null'       => false,
                'default'    => 'none',
                'after'      => 'pause_reason',
                'comment'    => 'none|manual_submit|auto_submit_cheat|expiry_cron',
            ];
        }

        if ($fields !== []) {
            $this->forge->addColumn('test_attempts', $fields);
        }

        // Backfill explicit reasons for historical rows where unambiguous.
        $this->db->query(
            "UPDATE test_attempts ta
             JOIN users u ON u.id = ta.user_id
             SET ta.status = 4,
                 ta.pause_reason = CASE WHEN ta.cheat_strikes > 0 THEN 'cheat_ban' ELSE 'account_ban' END
             WHERE ta.status = 2 AND u.is_active = 0"
        );

        $this->db->query(
            "UPDATE test_attempts ta
             JOIN users u ON u.id = ta.user_id
             SET ta.pause_reason = CASE WHEN ta.cheat_strikes > 0 THEN 'cheat_ban' ELSE 'proctor_eject' END
             WHERE ta.status = 2 AND u.is_active = 1 AND ta.pause_reason = 'none'"
        );
    }

    public function down(): void
    {
        if ($this->db->fieldExists('completion_reason', 'test_attempts')) {
            $this->forge->dropColumn('test_attempts', 'completion_reason');
        }
        if ($this->db->fieldExists('pause_reason', 'test_attempts')) {
            $this->forge->dropColumn('test_attempts', 'pause_reason');
        }
    }
}
