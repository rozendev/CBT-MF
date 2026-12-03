<?php

namespace App\Models;

use CodeIgniter\Model;

class SubjectModel extends Model
{
    protected $table            = 'subjects';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'module_id', 'name', 'description', 'is_enabled', 'user_id'
    ];

    protected $validationRules = [
        'module_id' => 'required|is_natural_no_zero',
        'name'      => 'required|max_length[255]',
    ];

    public const CACHE_KEY_ALL = 'master_subjects_all';
    public const CACHE_TTL     = 86400; // 24 jam (di-invalidate otomatis saat mutasi)

    protected $afterInsert = ['clearMasterCache'];
    protected $afterUpdate = ['clearMasterCache'];
    protected $afterDelete = ['clearMasterCache'];

    /**
     * Ambil seluruh bank soal (subjects) aktif beserta metadata modul dari cache 24 jam.
     *
     * @return list<object>
     */
    public function getAllWithModuleCached(): array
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

        $rows = $this->select('subjects.*, modules.name as module_name, modules.archived_at as module_archived_at')
            ->join('modules', 'modules.id = subjects.module_id')
            ->where('modules.deleted_at', null)
            ->orderBy('modules.name', 'ASC')
            ->orderBy('subjects.name', 'ASC')
            ->findAll();

        if (isset($cache) && $cache !== null) {
            try {
                $cache->save(self::CACHE_KEY_ALL, $rows, self::CACHE_TTL);
            } catch (\Throwable $e) {
                // Abaikan jika driver cache sedang tidak tersedia
            }
        }

        return $rows;
    }

    /**
     * Saring daftar bank soal dari cache 24 jam tanpa query ulang.
     *
     * @return list<object>
     */
    public function getFilteredCached(
        ?int $moduleId = null,
        ?int $ownerUserId = null,
        bool $onlyEnabled = false,
        bool $excludeArchivedModules = false
    ): array {
        $rows = $this->getAllWithModuleCached();

        return array_values(array_filter($rows, static function ($subject) use ($moduleId, $ownerUserId, $excludeArchivedModules, $onlyEnabled): bool {
            if ($moduleId !== null && (int) ($subject->module_id ?? 0) !== $moduleId) {
                return false;
            }
            if ($ownerUserId !== null && (int) ($subject->user_id ?? 0) !== $ownerUserId) {
                return false;
            }
            if ($onlyEnabled && (int) ($subject->is_enabled ?? 0) !== 1) {
                return false;
            }
            if ($excludeArchivedModules && !empty($subject->module_archived_at)) {
                return false;
            }
            return true;
        }));
    }

    public static function invalidateCache(): void
    {
        try {
            service('cache')->delete(self::CACHE_KEY_ALL);
        } catch (\Throwable $e) {
            // Abaikan jika driver cache sedang tidak tersedia
        }
        TopicModel::invalidateCache();
    }

    protected function clearMasterCache(array $data): array
    {
        self::invalidateCache();
        return $data;
    }

    /**
     * Get subjects with module name and author details
     */
    public function getSubjectsWithDetails(?int $moduleId = null)
    {
        $builder = $this->select('subjects.*, modules.name as module_name, modules.archived_at as module_archived_at, users.firstname as author_name, users.lastname as author_lastname, users.username as author_username')
                        ->join('modules', 'modules.id = subjects.module_id')
                        ->join('users', 'users.id = subjects.user_id', 'left');

        if ($moduleId) {
            $builder->where('subjects.module_id', $moduleId);
        }

        return $builder->orderBy('modules.name', 'ASC')
                       ->orderBy('subjects.name', 'ASC');
    }

    /**
     * Restore and update a soft-deleted subject
     */
    public function reuseDeletedSubject($id, $data)
    {
        $data['deleted_at'] = null;
        $updated = $this->db->table($this->table)->where('id', $id)->update($data);
        if ($updated) {
            self::invalidateCache();
        }
        return $updated;
    }
}
