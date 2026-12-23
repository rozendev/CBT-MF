<?php

namespace App\Models;

use CodeIgniter\Model;

class TopicModel extends Model
{
    protected $table            = 'topics';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $deletedField     = 'deleted_at';

    protected $allowedFields = [
        'subject_id', 'name', 'description'
    ];

    protected $validationRules = [
        'subject_id' => 'required|is_natural_no_zero',
        'name'       => 'required|max_length[255]',
    ];

    protected $validationMessages = [
        'subject_id' => [
            'required' => 'Subjek wajib dipilih.',
        ],
        'name' => [
            'required' => 'Nama topik wajib diisi.',
        ],
    ];

    public const CACHE_KEY_ALL = 'master_topics_all';
    public const CACHE_TTL     = 86400; // 24 jam (di-invalidate otomatis saat mutasi)

    protected $afterInsert = ['clearMasterCache'];
    protected $afterUpdate = ['clearMasterCache'];
    protected $afterDelete = ['clearMasterCache'];

    /**
     * Ambil seluruh topik aktif terurut nama dari cache 24 jam.
     *
     * @return list<object>
     */
    public function getAllCached(): array
    {
        try {
            $cache  = service('cache');
            $cached = $cache->get(self::CACHE_KEY_ALL);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            $cache = null;
        }

        $rows = $this->orderBy('name', 'ASC')->findAll();

        if (isset($cache) && $cache !== null) {
            try {
                $cache->save(self::CACHE_KEY_ALL, $rows, self::CACHE_TTL);
            } catch (\Throwable $e) {
                // Abaikan jika driver cache sedang tidak tersedia
            }
        }

        return $rows;
    }

    public static function invalidateCache(): void
    {
        try {
            service('cache')->delete(self::CACHE_KEY_ALL);
        } catch (\Throwable $e) {
            // Abaikan jika driver cache sedang tidak tersedia
        }
    }

    protected function clearMasterCache(array $data): array
    {
        self::invalidateCache();
        return $data;
    }

    /**
     * Get topics with subject and module info, optionally filtered by subject
     */
    public function getTopicsWithDetails(?int $subjectId = null)
    {
        $builder = $this->select('topics.*, subjects.name as subject_name, modules.name as module_name')
                        ->join('subjects', 'subjects.id = topics.subject_id')
                        ->join('modules', 'modules.id = subjects.module_id');

        if ($subjectId) {
            $builder->where('topics.subject_id', $subjectId);
        }

        return $builder->orderBy('subjects.name', 'ASC')
                       ->orderBy('topics.name', 'ASC');
    }

    /**
     * Get active (non-deleted) topics for a subject, for dropdowns
     */
    public function getTopicsBySubject(int $subjectId)
    {
        return array_values(array_filter(
            $this->getAllCached(),
            static fn ($topic): bool => (int) ($topic->subject_id ?? 0) === $subjectId
        ));
    }

    /**
     * Restore and update a soft-deleted topic (prevents duplicate key exception)
     */
    public function reuseDeletedTopic($id, $data)
    {
        $data['deleted_at'] = null;
        $updated = $this->db->table($this->table)->where('id', $id)->update($data);
        if ($updated) {
            self::invalidateCache();
        }
        return $updated;
    }
}
