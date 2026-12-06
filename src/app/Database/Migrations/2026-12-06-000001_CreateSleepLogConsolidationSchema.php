<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Skema Optimasi & Konsolidasi Log (Journald + Sleep Mechanism):
 * 1. `content_snapshots`: kamus konten terdeduplikasi & terkompresi gzip (SHA-256).
 * 2. `log_daily_rollups`: ringkasan harian sebelum baris low-salience dipangkas.
 * 3. `log_consolidation_runs`: riwayat & metrik penghematan tiap siklus tidur.
 * 4. Kolom pointer nullable `test_logs.question_snapshot_id`,
 *    `test_log_answers.answer_snapshot_id`, dan `test_attempts.logs_pruned_at`.
 *
 * Dirancang aman untuk sekolah eksisting dengan tabel besar:
 * - Tidak ada backfill/kompresi di dalam migrasi.
 * - Penambahan kolom nullable di akhir tabel (tanpa AFTER) mencoba ALGORITHM=INSTANT.
 * - Penambahan index dilakukan terpisah (ALGORITHM=INPLACE, LOCK=NONE dengan fallback).
 */
class CreateSleepLogConsolidationSchema extends Migration
{
    public function up(): void
    {
        $isMysql = $this->isMySqlDriver();
        $tableAttrs = $isMysql ? [
            'ENGINE'          => 'InnoDB',
            'DEFAULT CHARSET' => 'utf8mb4',
            'COLLATE'         => 'utf8mb4_unicode_ci',
        ] : [];

        // 1. content_snapshots
        if (! $this->db->tableExists('content_snapshots')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'sha256' => [
                    'type'       => 'CHAR',
                    'constraint' => 64,
                ],
                'content_gz' => [
                    'type' => $isMysql ? 'MEDIUMBLOB' : 'BLOB',
                ],
                'raw_bytes' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'gz_bytes' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'created_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('sha256', 'uq_content_snapshots_sha256');
            $this->forge->createTable('content_snapshots', true, $tableAttrs);
        }

        // 2. log_daily_rollups
        if (! $this->db->tableExists('log_daily_rollups')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'rollup_date' => [
                    'type' => 'DATE',
                ],
                'source_table' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 32,
                ],
                'event_key' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 64,
                ],
                'salience' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'unsigned'   => true,
                    'default'    => 0,
                ],
                'event_count' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'unique_users' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'meta_json' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'updated_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['rollup_date', 'source_table', 'event_key'], 'uq_log_rollups_day_source_event');
            $this->forge->addKey(['source_table', 'rollup_date'], false, false, 'idx_log_rollups_source_date');
            $this->forge->createTable('log_daily_rollups', true, $tableAttrs);
        }

        // 3. log_consolidation_runs
        if (! $this->db->tableExists('log_consolidation_runs')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'trigger_mode' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 16,
                    'default'    => 'cron',
                ],
                'status' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 24,
                    'default'    => 'completed',
                ],
                'reason' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 191,
                    'null'       => true,
                ],
                'test_logs_compacted' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'test_log_answers_compacted' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'archived_attempts_pruned' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'activity_logs_pruned' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'kiosk_events_pruned' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'intruder_reports_pruned' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'snapshots_gc_deleted' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'bytes_saved_estimate' => [
                    'type'     => 'BIGINT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'duration_ms' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'started_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
                'finished_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('started_at', false, false, 'idx_log_runs_started_at');
            $this->forge->createTable('log_consolidation_runs', true, $tableAttrs);
        }

        // 4. Kolom pointer nullable (di akhir tabel, tanpa AFTER -> ALGORITHM=INSTANT di MariaDB 10.4+)
        $this->addNullableColumnInstant('test_logs', 'question_snapshot_id', 'BIGINT UNSIGNED NULL');
        $this->addNullableColumnInstant('test_log_answers', 'answer_snapshot_id', 'BIGINT UNSIGNED NULL');
        $this->addNullableColumnInstant('test_attempts', 'logs_pruned_at', 'DATETIME NULL');

        // 5. Index terpisah (INPLACE / LOCK=NONE pada MariaDB)
        $this->addIndexSafe('test_logs', 'idx_test_logs_question_snapshot_id', ['question_snapshot_id']);
        $this->addIndexSafe('test_log_answers', 'idx_test_log_answers_answer_snapshot_id', ['answer_snapshot_id']);
        $this->addIndexSafe('test_attempts', 'idx_test_attempts_status_finished', ['status', 'finished_at']);
    }

    public function down(): void
    {
        $this->dropIndexSafe('test_attempts', 'idx_test_attempts_status_finished');
        $this->dropIndexSafe('test_log_answers', 'idx_test_log_answers_answer_snapshot_id');
        $this->dropIndexSafe('test_logs', 'idx_test_logs_question_snapshot_id');

        foreach ([
            ['test_attempts', 'logs_pruned_at'],
            ['test_log_answers', 'answer_snapshot_id'],
            ['test_logs', 'question_snapshot_id'],
        ] as [$table, $col]) {
            if ($this->db->tableExists($table) && $this->columnExists($table, $col)) {
                $this->forge->dropColumn($table, $col);
            }
        }

        $this->forge->dropTable('log_consolidation_runs', true);
        $this->forge->dropTable('log_daily_rollups', true);
        $this->forge->dropTable('content_snapshots', true);
    }

    private function addNullableColumnInstant(string $table, string $column, string $mysqlTypeDef): void
    {
        if (! $this->db->tableExists($table) || $this->columnExists($table, $column)) {
            return;
        }

        if ($this->isMySqlDriver()) {
            try {
                $this->db->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$mysqlTypeDef}, ALGORITHM=INSTANT");
            } catch (\Throwable $e) {
                $this->db->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$mysqlTypeDef}");
            }
            return;
        }

        $sqliteType = stripos($mysqlTypeDef, 'DATETIME') !== false ? 'DATETIME' : 'BIGINT';
        $this->forge->addColumn($table, [
            $column => [
                'type' => $sqliteType,
                'null' => true,
            ],
        ]);
    }

    private function addIndexSafe(string $table, string $indexName, array $columns): void
    {
        if (! $this->db->tableExists($table) || $this->indexExists($table, $indexName)) {
            return;
        }
        foreach ($columns as $col) {
            if (! $this->columnExists($table, $col)) {
                return;
            }
        }

        $colsSql = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns));
        if ($this->isMySqlDriver()) {
            try {
                $this->db->query("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$colsSql}), ALGORITHM=INPLACE, LOCK=NONE");
            } catch (\Throwable $e) {
                $this->db->query("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$colsSql})");
            }
            return;
        }

        $this->db->query("CREATE INDEX IF NOT EXISTS `{$indexName}` ON `{$table}` ({$colsSql})");
    }

    private function dropIndexSafe(string $table, string $indexName): void
    {
        if (! $this->db->tableExists($table) || ! $this->indexExists($table, $indexName)) {
            return;
        }
        if ($this->isMySqlDriver()) {
            $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
        } else {
            $this->db->query("DROP INDEX IF EXISTS `{$indexName}`");
        }
    }

    private function isMySqlDriver(): bool
    {
        return stripos((string) $this->db->DBDriver, 'MySQL') !== false;
    }

    private function columnExists(string $table, string $column): bool
    {
        if (method_exists($this->db, 'fieldExists')) {
            return $this->db->fieldExists($column, $table);
        }
        return false;
    }

    private function indexExists(string $table, string $indexName): bool
    {
        if ($this->isMySqlDriver()) {
            $row = $this->db->query(
                'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
                [$table, $indexName]
            )->getRow();
            return $row !== null;
        }

        $rows = $this->db->query("PRAGMA index_list(`{$table}`)")->getResultArray();
        foreach ($rows as $r) {
            if (($r['name'] ?? '') === $indexName) {
                return true;
            }
        }
        return false;
    }
}
