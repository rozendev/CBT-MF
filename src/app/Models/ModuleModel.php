<?php

namespace App\Models;

use CodeIgniter\Model;

class ModuleModel extends Model
{
    protected $table            = 'modules';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'name', 'is_enabled', 'user_id', 'archived_at'
    ];

    protected $validationRules = [
        'name' => 'required|max_length[255]',
    ];

    public const CACHE_KEY_ALL = 'master_modules_all';
    public const CACHE_TTL     = 86400; // 24 jam (di-invalidate otomatis saat mutasi)

    protected $afterInsert = ['clearMasterCache'];
    protected $afterUpdate = ['clearMasterCache'];
    protected $afterDelete = ['clearMasterCache'];

    /**
     * Ambil seluruh modul aktif (non-deleted) terurut nama dari cache 24 jam.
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

    /**
     * Saring daftar modul dari cache (enabled, owner, dan status arsip).
     *
     * @return list<object>
     */
    public function getFilteredCached(bool $onlyEnabled = false, ?int $ownerUserId = null, bool $excludeArchived = false): array
    {
        $rows = $this->getAllCached();

        return array_values(array_filter($rows, static function ($module) use ($onlyEnabled, $ownerUserId, $excludeArchived): bool {
            if ($onlyEnabled && (int) ($module->is_enabled ?? 0) !== 1) {
                return false;
            }
            if ($ownerUserId !== null && (int) ($module->user_id ?? 0) !== $ownerUserId) {
                return false;
            }
            if ($excludeArchived && !empty($module->archived_at)) {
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
        // Subject & Topic me-join nama/status arsip modul, sehingga ikut dibersihkan
        SubjectModel::invalidateCache();
    }

    protected function clearMasterCache(array $data): array
    {
        self::invalidateCache();
        return $data;
    }

    /**
     * Get module with author details and subject count
     */
    public function getModulesWithDetails()
    {
        return $this->select('modules.*, users.firstname as author_name, users.lastname as author_lastname, users.username as author_username, COUNT(subjects.id) as subject_count')
                    ->join('users', 'users.id = modules.user_id', 'left')
                    ->join('subjects', 'subjects.module_id = modules.id AND subjects.deleted_at IS NULL', 'left')
                    ->groupBy('modules.id')
                    ->orderBy('modules.name', 'ASC');
    }

    /**
     * Restore and update a soft-deleted module
     */
    public function reuseDeletedModule($id, $data)
    {
        $data['deleted_at'] = null;
        if ($this->db->fieldExists('archived_at', $this->table) && ! array_key_exists('archived_at', $data)) {
            $data['archived_at'] = null;
        }
        $updated = $this->db->table($this->table)->where('id', $id)->update($data);
        if ($updated) {
            self::invalidateCache();
        }
        return $updated;
    }
}
