<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Mengubah constraint UNIQUE nama pada `modules` dan `tests` dari global
 * (`active_name`) menjadi per-pemilik (`active_owner_id`, `active_name`),
 * agar strict ownership antar-guru/admin tidak saling memblokir nama yang sama
 * sementara pemilik yang sama tetap dicegah membuat duplikat aktif.
 */
class ScopeUniqueNameByOwner extends Migration
{
    public function up(): void
    {
        foreach (['modules', 'tests'] as $table) {
            if (! $this->db->tableExists($table) || ! $this->columnExists($table, 'deleted_at')) {
                continue;
            }

            // Cabut unique index global lama (uq_*_active_name maupun legacy `name`)
            $this->dropUniqueIndexesOnColumn($table, 'active_name');
            $this->dropUniqueIndexesOnColumn($table, 'name');

            if (! $this->columnExists($table, 'active_name')) {
                $this->db->query(
                    "ALTER TABLE `{$table}` ADD `active_name` VARCHAR(255) GENERATED ALWAYS AS (IF(`deleted_at` IS NULL, `name`, NULL)) VIRTUAL"
                );
            }

            if (! $this->columnExists($table, 'active_owner_id')) {
                $this->db->query(
                    "ALTER TABLE `{$table}` ADD `active_owner_id` BIGINT GENERATED ALWAYS AS (IF(`deleted_at` IS NULL, COALESCE(`user_id`, 0), NULL)) VIRTUAL"
                );
            }

            $idxName = "uq_{$table}_owner_active_name";
            if (! $this->indexExists($table, $idxName)) {
                $this->db->query(
                    "ALTER TABLE `{$table}` ADD UNIQUE INDEX `{$idxName}` (`active_owner_id`, `active_name`)"
                );
            }
        }
    }

    public function down(): void
    {
        foreach (['modules', 'tests'] as $table) {
            if (! $this->db->tableExists($table)) {
                continue;
            }

            $ownerIdx = "uq_{$table}_owner_active_name";
            if ($this->indexExists($table, $ownerIdx)) {
                $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$ownerIdx}`");
            }
            if ($this->columnExists($table, 'active_owner_id')) {
                $this->db->query("ALTER TABLE `{$table}` DROP COLUMN `active_owner_id`");
            }

            $globalIdx = "uq_{$table}_active_name";
            if ($this->columnExists($table, 'active_name') && ! $this->indexExists($table, $globalIdx)) {
                try {
                    $this->db->query("ALTER TABLE `{$table}` ADD UNIQUE INDEX `{$globalIdx}` (`active_name`)");
                } catch (\Throwable $e) {
                    log_message('warning', "Rollback global unique index {$globalIdx} skipped: " . $e->getMessage());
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
               AND INDEX_NAME <> 'PRIMARY'",
            [$table, $column]
        )->getResultArray();

        foreach ($rows as $row) {
            $idx = (string) ($row['INDEX_NAME'] ?? '');
            if ($idx !== '' && $idx !== "uq_{$table}_owner_active_name") {
                $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$idx}`");
            }
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        $row = $this->db->query(
            'SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        )->getRowArray();

        return ! empty($row);
    }

    private function indexExists(string $table, string $index): bool
    {
        $row = $this->db->query(
            'SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        )->getRowArray();

        return ! empty($row);
    }
}
