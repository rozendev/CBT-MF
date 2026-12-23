<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class HardenAttemptSnapshotsAndNullability extends Migration
{
    public function up()
    {
        $db = \Config\Database::connect();

        // #2: Retire legacy CREATED (0) rows by normalizing them to ACTIVE (1).
        $db->table('test_attempts')
            ->where('status', 0)
            ->update(['status' => 1]);

        // #6: Snapshot test scoring weights onto test_attempts so post-exam bank edits never alter history.
        $attemptFields = $db->getFieldNames('test_attempts');
        $attemptAdd    = [];
        if (!in_array('score_right', $attemptFields, true)) {
            $attemptAdd['score_right'] = ['type' => 'DECIMAL', 'constraint' => '10,3', 'null' => true, 'after' => 'score'];
        }
        if (!in_array('score_wrong', $attemptFields, true)) {
            $attemptAdd['score_wrong'] = ['type' => 'DECIMAL', 'constraint' => '10,3', 'null' => true, 'after' => 'score_right'];
        }
        if (!in_array('score_unanswered', $attemptFields, true)) {
            $attemptAdd['score_unanswered'] = ['type' => 'DECIMAL', 'constraint' => '10,3', 'null' => true, 'after' => 'score_wrong'];
        }
        if (!in_array('max_score', $attemptFields, true)) {
            $attemptAdd['max_score'] = ['type' => 'DECIMAL', 'constraint' => '10,3', 'null' => true, 'after' => 'score_unanswered'];
        }
        if ($attemptAdd !== []) {
            $this->forge->addColumn('test_attempts', $attemptAdd);
            try {
                $db->query("
                    UPDATE test_attempts ta
                    JOIN tests t ON t.id = ta.test_id
                    SET ta.score_right = COALESCE(ta.score_right, t.score_right),
                        ta.score_wrong = COALESCE(ta.score_wrong, t.score_wrong),
                        ta.score_unanswered = COALESCE(ta.score_unanswered, t.score_unanswered),
                        ta.max_score = COALESCE(ta.max_score, t.max_score)
                ");
            } catch (\Throwable $e) {
                log_message('warning', 'Backfill test_attempts weight snapshot skipped: ' . $e->getMessage());
            }
        }

        // #6: Snapshot answer_mode onto test_logs so bank edits don't alter scoring/grading of past attempts.
        $logFields = $db->getFieldNames('test_logs');
        if (!in_array('answer_mode', $logFields, true)) {
            $this->forge->addColumn('test_logs', [
                'answer_mode' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 16,
                    'null'       => true,
                    'after'      => 'question_type',
                ],
            ]);
            try {
                $db->query("
                    UPDATE test_logs tl
                    LEFT JOIN questions q ON q.id = tl.question_id
                    SET tl.answer_mode = COALESCE(NULLIF(tl.answer_mode, ''), q.answer_mode, 'exact')
                ");
            } catch (\Throwable $e) {
                log_message('warning', 'Backfill test_logs.answer_mode skipped: ' . $e->getMessage());
            }
        }

        // #7 & #27: Restore NULLability on enlarged text snapshot columns and align question_text with LONGTEXT.
        $this->forge->modifyColumn('test_logs', [
            'question_text' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'answer_text' => [
                'type' => 'MEDIUMTEXT',
                'null' => true,
            ],
        ]);
        $this->forge->modifyColumn('test_log_answers', [
            'answer_text' => [
                'type' => 'MEDIUMTEXT',
                'null' => true,
            ],
        ]);
    }

    public function down()
    {
        $db = \Config\Database::connect();
        $attemptFields = $db->getFieldNames('test_attempts');
        foreach (['max_score', 'score_unanswered', 'score_wrong', 'score_right'] as $col) {
            if (in_array($col, $attemptFields, true)) {
                $this->forge->dropColumn('test_attempts', $col);
            }
        }
        $logFields = $db->getFieldNames('test_logs');
        if (in_array('answer_mode', $logFields, true)) {
            $this->forge->dropColumn('test_logs', 'answer_mode');
        }
    }
}
