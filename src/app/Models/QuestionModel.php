<?php

namespace App\Models;

use CodeIgniter\Model;

class QuestionModel extends Model
{
    protected $table            = 'questions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $deletedField     = 'deleted_at';

    protected $allowedFields = [
        'subject_id', 'topic_id', 'description', 'explanation', 'type', 'answer_mode',
        'difficulty', 'is_enabled', 'position', 'timer', 
        'is_fullscreen', 'inline_answers', 'auto_next'
    ];

    protected $validationRules = [
        'subject_id'  => 'required|is_natural_no_zero',
        'description' => 'required',
        'type'        => 'required|in_list[1,2,3,4,5]',
        'difficulty'  => 'required|in_list[1,2,3,4,5,6,7,8,9,10]',
    ];

    protected $validationMessages = [
        'subject_id'  => [
            'required' => 'Subjek wajib dipilih.',
        ],
        'description' => [
            'required' => 'Pertanyaan/Soal wajib diisi.',
        ],
    ];

    /**
     * Get questions with module and subject info
     */
    public function getQuestionsWithDetails(int $subjectId = 0)
    {
        $builder = $this->select('questions.*, subjects.name as subject_name, subjects.user_id as owner_user_id, modules.name as module_name, modules.archived_at as module_archived_at, users.firstname as owner_firstname, users.lastname as owner_lastname, users.username as owner_username')
                        ->join('subjects', 'subjects.id = questions.subject_id')
                        ->join('modules', 'modules.id = subjects.module_id')
                        ->join('users', 'users.id = subjects.user_id', 'left');
        
        if ($subjectId > 0) {
            $builder->where('questions.subject_id', $subjectId);
        }

        return $builder->orderBy('questions.id', 'DESC');
    }

    /**
     * Delete question completely along with its answers (force delete)
     * Because tests rely on it, we might prefer soft delete.
     * But if we really want to delete it from admin:
     */
    public function forceDeleteWithAnswers(int $id)
    {
        $db = \Config\Database::connect();
        $db->transStart();

        // Bersihkan juga snapshot di test_log_answers & test_logs untuk soal ini
        // agar penghapusan soal ikut membebaskan ruang tabel log ujian.
        $logRows = $db->table('test_logs')
            ->where('question_id', $id)
            ->select('id, test_attempt_id')
            ->get()
            ->getResultArray();
        $logIds     = array_column($logRows, 'id');
        $attemptIds = array_values(array_unique(array_filter(array_map('intval', array_column($logRows, 'test_attempt_id')))));
        if (!empty($logIds)) {
            $db->table('test_log_answers')->whereIn('test_log_id', $logIds)->delete();
            $db->table('test_logs')->where('question_id', $id)->delete();
        }

        // Answers will be deleted via CASCADE FK or we can delete manually
        $this->delete($id, true);

        $db->transComplete();
        $ok = $db->transStatus();
        if ($ok && !empty($attemptIds)) {
            (new TestAttemptModel())->clearCacheWhereIn('id', $attemptIds);
            try {
                $cache = service('cache');
                foreach ($attemptIds as $attemptId) {
                    $cache->delete("attempt_questions_{$attemptId}");
                    $cache->delete("attempt_answers_{$attemptId}");
                }
            } catch (\Throwable $e) {
            }
        }
        return $ok;
    }

    protected $afterUpdate = ['clearRelatedAttemptCache'];
    protected $afterDelete = ['clearRelatedAttemptCache'];

    protected function clearRelatedAttemptCache(array $data)
    {
        if (isset($data['id'])) {
            $ids = is_array($data['id']) ? $data['id'] : [$data['id']];
            if (!empty($ids)) {
                $db = \Config\Database::connect();
                $attempts = $db->table('test_logs')
                              ->select('test_attempt_id')
                              ->whereIn('question_id', $ids)
                              ->distinct()
                              ->get()
                              ->getResult();
                
                $cache = service('cache');
                foreach ($attempts as $att) {
                    try {
                        $cache->delete("attempt_questions_{$att->test_attempt_id}");
                        $cache->delete("attempt_answers_{$att->test_attempt_id}");
                    } catch (\Exception $e) {}
                }
            }
        }
        return $data;
    }
}
