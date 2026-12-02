<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Menambahkan kolom `archived_at` (nullable) pada `tests` dan `modules`,
 * index komposit untuk skala puluhan ribu data lintas guru/semester,
 * serta FULLTEXT INDEX `ft_questions_text` pada kolom teks soal (`questions.description`).
 *
 * Seluruh operasi bersifat idempoten (memeriksa keberadaan kolom/index lebih dulu).
 */
class AddArchiveAndScaleIndexes extends Migration
{
    public function up(): void
    {
        // 1. Kolom archived_at DATETIME NULL pada tests & modules
        foreach (['tests', 'modules'] as $table) {
            if (! $this->db->tableExists($table) || $this->columnExists($table, 'archived_at')) {
                continue;
            }

            if ($this->isMySqlDriver()) {
                $afterClause = $this->columnExists($table, 'deleted_at') ? ' AFTER `deleted_at`' : '';
                $this->db->query("ALTER TABLE `{$table}` ADD COLUMN `archived_at` DATETIME NULL{$afterClause}");
            } else {
                $this->forge->addColumn($table, [
                    'archived_at' => [
                        'type' => 'DATETIME',
                        'null' => true,
                    ],
                ]);
            }
        }

        // 2. Index komposit untuk filter kepemilikan, soft-delete, arsip & pagination
        $compositeIndexes = [
            'tests'     => [
                'name'    => 'idx_tests_owner_active_archived',
                'columns' => ['user_id', 'deleted_at', 'archived_at', 'id'],
            ],
            'modules'   => [
                'name'    => 'idx_modules_owner_active_archived',
                'columns' => ['user_id', 'deleted_at', 'archived_at', 'id'],
            ],
            'subjects'  => [
                'name'    => 'idx_subjects_owner_deleted',
                'columns' => ['user_id', 'deleted_at', 'id'],
            ],
            'questions' => [
                'name'    => 'idx_questions_subject_deleted',
                'columns' => ['subject_id', 'deleted_at', 'id'],
            ],
        ];

        foreach ($compositeIndexes as $table => $spec) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            if (! $this->allColumnsExist($table, $spec['columns'])) {
                continue;
            }
            if ($this->indexExists($table, $spec['name'])) {
                continue;
            }

            $colsSql = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $spec['columns']));
            if ($this->isMySqlDriver()) {
                $this->db->query("ALTER TABLE `{$table}` ADD INDEX `{$spec['name']}` ({$colsSql})");
            } else {
                $this->db->query("CREATE INDEX IF NOT EXISTS `{$spec['name']}` ON `{$table}` ({$colsSql})");
            }
        }

        // 3. FULLTEXT INDEX pada kolom teks soal di tabel `questions` (MariaDB/MySQL)
        // Skema aktual tabel `questions` menyimpan teks soal pada kolom `description` (LONGTEXT).
        if ($this->isMySqlDriver() && $this->db->tableExists('questions') && ! $this->indexExists('questions', 'ft_questions_text')) {
            $textColumn = null;
            if ($this->columnExists('questions', 'description')) {
                $textColumn = 'description';
            } elseif ($this->columnExists('questions', 'question_text')) {
                $textColumn = 'question_text';
            }

            if ($textColumn !== null) {
                $this->db->query("ALTER TABLE `questions` ADD FULLTEXT INDEX `ft_questions_text` (`{$textColumn}`)");
            }
        }
    }

    public function down(): void
    {
        if ($this->isMySqlDriver() && $this->db->tableExists('questions') && $this->indexExists('questions', 'ft_questions_text')) {
            $this->db->query('ALTER TABLE `questions` DROP INDEX `ft_questions_text`');
        }

        $indexesToDrop = [
            'questions' => 'idx_questions_subject_deleted',
            'subjects'  => 'idx_subjects_owner_deleted',
            'modules'   => 'idx_modules_owner_active_archived',
            'tests'     => 'idx_tests_owner_active_archived',
        ];

        foreach ($indexesToDrop as $table => $indexName) {
            if (! $this->db->tableExists($table) || ! $this->indexExists($table, $indexName)) {
                continue;
            }
            if ($this->isMySqlDriver()) {
                $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
            } else {
                $this->db->query("DROP INDEX IF EXISTS `{$indexName}`");
            }
        }

        foreach (['modules', 'tests'] as $table) {
            if ($this->db->tableExists($table) && $this->columnExists($table, 'archived_at')) {
                $this->forge->dropColumn($table, 'archived_at');
            }
        }
    }

    private function isMySqlDriver(): bool
    {
        return stripos((string) $this->db->DBDriver, 'MySQL') !== false;
    }

    private function columnExists(string $table, string $column): bool
    {
        if ($this->isMySqlDriver()) {
            $row = $this->db->query(
                'SELECT 1 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            )->getRowArray();

            return ! empty($row);
        }

        $safeTable = str_replace('`', '', $table);
        $rows      = $this->db->query("PRAGMA table_info(`{$safeTable}`)")->getResultArray();
        foreach ($rows as $row) {
            if (($row['name'] ?? '') === $column) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $columns
     */
    private function allColumnsExist(string $table, array $columns): bool
    {
        foreach ($columns as $column) {
            if (! $this->columnExists($table, $column)) {
                return false;
            }
        }

        return true;
    }

    private function indexExists(string $table, string $index): bool
    {
        if ($this->isMySqlDriver()) {
            $row = $this->db->query(
                'SELECT 1 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
                [$table, $index]
            )->getRowArray();

            return ! empty($row);
        }

        $safeTable = str_replace('`', '', $table);
        $rows      = $this->db->query("PRAGMA index_list(`{$safeTable}`)")->getResultArray();
        foreach ($rows as $row) {
            if (($row['name'] ?? '') === $index) {
                return true;
            }
        }

        return false;
    }
}
