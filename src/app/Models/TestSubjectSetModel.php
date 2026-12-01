<?php

namespace App\Models;

use CodeIgniter\Model;

class TestSubjectSetModel extends Model
{
    protected $table            = 'test_subject_sets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = false;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = ''; // Table only has created_at

    protected $allowedFields = [
        'test_id', 'topic_id', 'question_type', 'difficulty', 'quantity', 'num_answers'
    ];

    /**
     * Get subject sets for a test with their mapped subjects and topics (batch, tanpa N+1).
     */
    public function getSetsByTest(int $testId)
    {
        $sets = $this->where('test_id', $testId)->findAll();
        if (empty($sets)) {
            return [];
        }

        $db     = $this->db;
        $setIds = array_map(static fn ($s): int => (int) $s->id, $sets);

        // 1 batch query untuk seluruh subjek pada semua set ujian ini
        $subjectRows = $db->table('test_subjects')
            ->select('test_subjects.test_subject_set_id, subjects.id, subjects.name, modules.name as module_name')
            ->join('subjects', 'subjects.id = test_subjects.subject_id')
            ->join('modules', 'modules.id = subjects.module_id')
            ->whereIn('test_subjects.test_subject_set_id', $setIds)
            ->orderBy('modules.name', 'ASC')
            ->orderBy('subjects.name', 'ASC')
            ->get()
            ->getResult();

        $subjectsBySet = [];
        foreach ($subjectRows as $row) {
            $sid = (int) $row->test_subject_set_id;
            $subjectsBySet[$sid][] = $row;
        }

        // 1 batch query untuk topik (hanya bila ada set yang memakai topic_id)
        $topicIds = array_values(array_unique(array_filter(
            array_map(static fn ($s): int => (int) ($s->topic_id ?? 0), $sets),
            static fn (int $tid): bool => $tid > 0
        )));

        $topicsById = [];
        if (!empty($topicIds)) {
            $topicRows = $db->table('topics')
                ->whereIn('id', $topicIds)
                ->where('deleted_at', null)
                ->get()
                ->getResult();
            foreach ($topicRows as $tr) {
                $topicsById[(int) $tr->id] = $tr;
            }
        }

        foreach ($sets as $set) {
            $set->subjects = $subjectsBySet[(int) $set->id] ?? [];
            $tid           = (int) ($set->topic_id ?? 0);
            $set->topic    = $tid > 0 ? ($topicsById[$tid] ?? null) : null;
        }

        return $sets;
    }
}
