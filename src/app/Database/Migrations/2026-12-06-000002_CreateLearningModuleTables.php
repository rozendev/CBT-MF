<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Skema Modul Pembelajaran Fase 1 (Opt-In):
 * - announcements + announcement_groups
 * - learning_materials + learning_material_groups
 * - assignments + assignment_groups
 * - assignment_submissions
 *
 * Kompatibel MariaDB/MySQL (InnoDB utf8mb4) dan SQLite3 (PHPUnit).
 */
class CreateLearningModuleTables extends Migration
{
    public function up(): void
    {
        $isMysql = stripos((string) $this->db->DBDriver, 'MySQL') !== false;
        $attrs   = $isMysql ? [
            'ENGINE'          => 'InnoDB',
            'DEFAULT CHARSET' => 'utf8mb4',
            'COLLATE'         => 'utf8mb4_unicode_ci',
        ] : [];

        // 1. announcements
        if (! $this->db->tableExists('announcements')) {
            $this->forge->addField([
                'id'           => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'user_id'      => ['type' => 'BIGINT', 'unsigned' => true],
                'title'        => ['type' => 'VARCHAR', 'constraint' => 200],
                'content'      => ['type' => 'TEXT'],
                'is_pinned'    => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
                'is_published' => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
                'published_at' => ['type' => 'DATETIME', 'null' => true],
                'expires_at'   => ['type' => 'DATETIME', 'null' => true],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
                'updated_at'   => ['type' => 'DATETIME', 'null' => true],
                'deleted_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['is_published', 'is_pinned', 'created_at'], false, false, 'idx_announcements_pub_pin');
            $this->forge->addKey(['user_id', 'deleted_at'], false, false, 'idx_announcements_owner');
            $this->forge->createTable('announcements', true, $attrs);
        }

        // 2. announcement_groups (kosong = semua kelas)
        if (! $this->db->tableExists('announcement_groups')) {
            $this->forge->addField([
                'announcement_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'group_id'        => ['type' => 'BIGINT', 'unsigned' => true],
            ]);
            $this->forge->addPrimaryKey(['announcement_id', 'group_id']);
            $this->forge->addKey('group_id', false, false, 'idx_ann_groups_gid');
            $this->forge->createTable('announcement_groups', true, $attrs);
        }

        // 3. learning_materials
        if (! $this->db->tableExists('learning_materials')) {
            $this->forge->addField([
                'id'              => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'user_id'         => ['type' => 'BIGINT', 'unsigned' => true],
                'subject_id'      => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'title'           => ['type' => 'VARCHAR', 'constraint' => 200],
                'content'         => ['type' => $isMysql ? 'MEDIUMTEXT' : 'TEXT', 'null' => true],
                'external_url'    => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'attachment_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'attachment_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'attachment_size' => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
                'attachment_mime' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'is_published'    => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
                'updated_at'      => ['type' => 'DATETIME', 'null' => true],
                'deleted_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['is_published', 'deleted_at', 'created_at'], false, false, 'idx_materials_pub');
            $this->forge->addKey(['user_id', 'deleted_at'], false, false, 'idx_materials_owner');
            $this->forge->addKey('subject_id', false, false, 'idx_materials_subject');
            $this->forge->createTable('learning_materials', true, $attrs);
        }

        // 4. learning_material_groups
        if (! $this->db->tableExists('learning_material_groups')) {
            $this->forge->addField([
                'material_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'group_id'    => ['type' => 'BIGINT', 'unsigned' => true],
            ]);
            $this->forge->addPrimaryKey(['material_id', 'group_id']);
            $this->forge->addKey('group_id', false, false, 'idx_mat_groups_gid');
            $this->forge->createTable('learning_material_groups', true, $attrs);
        }

        // 5. assignments
        if (! $this->db->tableExists('assignments')) {
            $this->forge->addField([
                'id'                    => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'user_id'               => ['type' => 'BIGINT', 'unsigned' => true],
                'subject_id'            => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'linked_test_id'        => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'title'                 => ['type' => 'VARCHAR', 'constraint' => 200],
                'description'           => ['type' => $isMysql ? 'MEDIUMTEXT' : 'TEXT', 'null' => true],
                'external_url'          => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'attachment_path'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'attachment_name'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'attachment_size'       => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
                'attachment_mime'       => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'allow_text_submission' => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
                'allow_file_submission' => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
                'max_score'             => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 100.00],
                'due_at'                => ['type' => 'DATETIME', 'null' => true],
                'is_published'          => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
                'created_at'            => ['type' => 'DATETIME', 'null' => true],
                'updated_at'            => ['type' => 'DATETIME', 'null' => true],
                'deleted_at'            => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['is_published', 'deleted_at', 'due_at'], false, false, 'idx_assignments_pub_due');
            $this->forge->addKey(['user_id', 'deleted_at'], false, false, 'idx_assignments_owner');
            $this->forge->addKey('subject_id', false, false, 'idx_assignments_subject');
            $this->forge->createTable('assignments', true, $attrs);
        }

        // 6. assignment_groups
        if (! $this->db->tableExists('assignment_groups')) {
            $this->forge->addField([
                'assignment_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'group_id'      => ['type' => 'BIGINT', 'unsigned' => true],
            ]);
            $this->forge->addPrimaryKey(['assignment_id', 'group_id']);
            $this->forge->addKey('group_id', false, false, 'idx_asg_groups_gid');
            $this->forge->createTable('assignment_groups', true, $attrs);
        }

        // 7. assignment_submissions
        if (! $this->db->tableExists('assignment_submissions')) {
            $this->forge->addField([
                'id'              => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'assignment_id'   => ['type' => 'BIGINT', 'unsigned' => true],
                'user_id'         => ['type' => 'BIGINT', 'unsigned' => true],
                'answer_text'     => ['type' => $isMysql ? 'MEDIUMTEXT' : 'TEXT', 'null' => true],
                'external_url'    => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'attachment_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'attachment_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'attachment_size' => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
                'attachment_mime' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'status'          => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1], // 1=submitted, 2=graded
                'is_late'         => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
                'score'           => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => true],
                'feedback'        => ['type' => 'TEXT', 'null' => true],
                'graded_by'       => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'graded_at'       => ['type' => 'DATETIME', 'null' => true],
                'submitted_at'    => ['type' => 'DATETIME', 'null' => true],
                'updated_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['assignment_id', 'user_id'], 'uq_asg_sub_user');
            $this->forge->addKey(['user_id', 'status'], false, false, 'idx_asg_sub_student');
            $this->forge->createTable('assignment_submissions', true, $attrs);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('assignment_submissions', true);
        $this->forge->dropTable('assignment_groups', true);
        $this->forge->dropTable('assignments', true);
        $this->forge->dropTable('learning_material_groups', true);
        $this->forge->dropTable('learning_materials', true);
        $this->forge->dropTable('announcement_groups', true);
        $this->forge->dropTable('announcements', true);
    }
}
