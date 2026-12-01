<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * - Menyelaraskan keunikan nama tabel soft-delete (`modules`, `subjects`, `groups`, `tests`)
 *   memakai GENERATED VIRTUAL column (`active_name`) seperti tabel `users`, sehingga entri baru
 *   bernama sama tidak perlu menghidupkan ulang baris lama yang telah dihapus (`deleted_at`).
 * - Memastikan sisa FK legacy `test_logs.question_id` / `test_log_answers.answer_id` dicabut
 *   melalui lookup dinamis `information_schema` terlepas dari nama constraint bawaan DB.
 */
class VirtualUniqueOnSoftDeleteTables extends Migration
{
    public function up(): void
    {
        // 1. Lookup dinamis & hapus sisa FK yang masih mengunci snapshot test_logs / test_log_answers
        $fkTargets = [
            ['table' => 'test_logs', 'column' => 'question_id', 'ref' => 'questions'],
            ['table' => 'test_log_answers', 'column' => 'answer_id', 'ref' => 'answers'],
        ];
        foreach ($fkTargets as $fk) {
            if (! $this->db->tableExists($fk['table'])) {
                continue;
            }
            $rows = $this->db->query(
                "SELECT DISTINCT CONSTRAINT_NAME
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND COLUMN_NAME = ?
                   AND REFERENCED_TABLE_NAME = ?",
                [$fk['table'], $fk['column'], $fk['ref']]
            )->getResultArray();
            foreach ($rows as $row) {
                $cname = (string) ($row['CONSTRAINT_NAME'] ?? '');
                if ($cname !== '') {
                    $this->db->query("ALTER TABLE `{$fk['table']}` DROP FOREIGN KEY `{$cname}`");
                }
            }
        }

        // 2. Virtual column active_name untuk modules, groups, tests, dan subjects (module_id, active_name)
        $singleNameTables = ['modules', 'groups', 'tests'];
        foreach ($singleNameTables as $table) {
            if (! $this->db->tableExists($table) || ! $this->columnExists($table, 'deleted_at')) {
                continue;
            }
            $this->dropUniqueIndexesOnColumn($table, 'name');
            if (! $this->columnExists($table, 'active_name')) {
                $this->db->query(
                    "ALTER TABLE `{$table}` ADD `active_name` VARCHAR(255) GENERATED ALWAYS AS (IF(`deleted_at` IS NULL, `name`, NULL)) VIRTUAL"
                );
            }
            $idxName = "uq_{$table}_active_name";
            if (! $this->indexExists($table, $idxName)) {
                $this->db->query("ALTER TABLE `{$table}` ADD UNIQUE INDEX `{$idxName}` (`active_name`)");
            }
        }

        if ($this->db->tableExists('subjects') && $this->columnExists('subjects', 'deleted_at')) {
            // InnoDB memakai prefix leftmost `module_id` dari `module_id_name` untuk
            // menopang FK `subjects_module_id_foreign`, dan menolak indeks kolom VIRTUAL
            // (`uq_subjects_active_mod_name`) sebagai penopang FK. Pasang indeks biasa
            // pada `module_id` dulu sebelum mencabut indeks unik lama agar migrasi
            // tidak gagal pada instalasi baru maupun upgrade.
            if (! $this->indexExists('subjects', 'idx_subjects_module_id')) {
                $this->db->query('ALTER TABLE `subjects` ADD INDEX `idx_subjects_module_id` (`module_id`)');
            }
            $this->dropUniqueIndexesOnColumn('subjects', 'name');
            if (! $this->columnExists('subjects', 'active_name')) {
                $this->db->query(
                    "ALTER TABLE `subjects` ADD `active_name` VARCHAR(255) GENERATED ALWAYS AS (IF(`deleted_at` IS NULL, `name`, NULL)) VIRTUAL"
                );
            }
            if (! $this->indexExists('subjects', 'uq_subjects_active_mod_name')) {
                $this->db->query(
                    'ALTER TABLE `subjects` ADD UNIQUE INDEX `uq_subjects_active_mod_name` (`module_id`, `active_name`)'
                );
            }
        }
    }

    public function down(): void
    {
        foreach (['modules', 'groups', 'tests'] as $table) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            $idxName = "uq_{$table}_active_name";
            if ($this->indexExists($table, $idxName)) {
                $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$idxName}`");
            }
            if ($this->columnExists($table, 'active_name')) {
                $this->db->query("ALTER TABLE `{$table}` DROP COLUMN `active_name`");
            }
            if (! $this->indexExists($table, 'name')) {
                try {
                    $this->db->query("ALTER TABLE `{$table}` ADD UNIQUE INDEX `name` (`name`)");
                } catch (\Throwable) {
                }
            }
        }

        if ($this->db->tableExists('subjects')) {
            if ($this->indexExists('subjects', 'uq_subjects_active_mod_name')) {
                $this->db->query('ALTER TABLE `subjects` DROP INDEX `uq_subjects_active_mod_name`');
            }
            if ($this->columnExists('subjects', 'active_name')) {
                $this->db->query('ALTER TABLE `subjects` DROP COLUMN `active_name`');
            }
            if (! $this->indexExists('subjects', 'module_id_name')) {
                try {
                    $this->db->query('ALTER TABLE `subjects` ADD UNIQUE INDEX `module_id_name` (`module_id`, `name`)');
                } catch (\Throwable) {
                }
            }
            if ($this->indexExists('subjects', 'module_id_name') && $this->indexExists('subjects', 'idx_subjects_module_id')) {
                try {
                    $this->db->query('ALTER TABLE `subjects` DROP INDEX `idx_subjects_module_id`');
                } catch (\Throwable) {
                }
            }
        }
    }

    private function dropUniqueIndexesOnColumn(string $table, string $column): void
    {
        $rows = $this->db->query(
            "SELECT DISTINCT INDEX_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
               AND NON_UNIQUE = 0
               AND INDEX_NAME != 'PRIMARY'
               AND INDEX_NAME NOT LIKE 'uq_%'",
            [$table, $column]
        )->getResultArray();

        foreach ($rows as $row) {
            $idx = (string) ($row['INDEX_NAME'] ?? '');
            if ($idx !== '') {
                $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$idx}`");
            }
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        $row = $this->db->query(
            "SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
             LIMIT 1",
            [$table, $column]
        )->getRowArray();

        return $row !== null;
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $row = $this->db->query(
            "SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND INDEX_NAME = ?
             LIMIT 1",
            [$table, $indexName]
        )->getRowArray();

        return $row !== null;
    }
}
