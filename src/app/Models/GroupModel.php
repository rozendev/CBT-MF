<?php

namespace App\Models;

use CodeIgniter\Model;

class GroupModel extends Model
{
    protected $table            = 'groups';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $deletedField     = 'deleted_at';

    protected $allowedFields = [
        'name', 'description', 'is_active',
    ];

    protected $validationRules = [
        'name' => 'required|max_length[255]|is_unique[groups.name,id,{id}]',
    ];

    public const CACHE_KEY_ALL = 'master_groups_all';
    public const CACHE_TTL     = 86400; // 24 jam (di-invalidate otomatis saat mutasi)

    protected $afterInsert = ['clearMasterCache'];
    protected $afterUpdate = ['clearMasterCache'];
    protected $afterDelete = ['clearMasterCache'];

    /**
     * Ambil seluruh grup aktif (non-deleted) terurut nama dari cache 24 jam.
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
     * Ambil hanya grup dengan is_active = 1 dari cache 24 jam.
     *
     * @return list<object>
     */
    public function getActiveCached(): array
    {
        return array_values(array_filter(
            $this->getAllCached(),
            static fn ($group): bool => (int) ($group->is_active ?? 0) === 1
        ));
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
     * Get groups a user belongs to
     */
    public function getUserGroups(int $userId): array
    {
        return $this->select('groups.*')
                    ->join('user_groups', 'user_groups.group_id = groups.id')
                    ->where('user_groups.user_id', $userId)
                    ->findAll();
    }

    /**
     * Get groups for multiple users in a single query (resolves N+1 query issue)
     */
    public function getUsersGroups(array $userIds): array
    {
        if (empty($userIds)) {
            return [];
        }

        return $this->select('groups.*, user_groups.user_id')
                    ->join('user_groups', 'user_groups.group_id = groups.id')
                    ->whereIn('user_groups.user_id', $userIds)
                    ->findAll();
    }

    /**
     * Add user to group
     */
    public function addUserToGroup(int $userId, int $groupId): bool
    {
        $db = \Config\Database::connect();
        $existing = $db->table('user_groups')
                       ->where('user_id', $userId)
                       ->where('group_id', $groupId)
                       ->countAllResults();

        if ($existing > 0) {
            return true;
        }

        return $db->table('user_groups')->insert([
            'user_id'    => $userId,
            'group_id'   => $groupId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Remove user from group
     */
    public function removeUserFromGroup(int $userId, int $groupId): bool
    {
        $db = \Config\Database::connect();
        return $db->table('user_groups')
                  ->where('user_id', $userId)
                  ->where('group_id', $groupId)
                  ->delete();
    }

    /**
     * Get member count for a group
     */
    public function getMemberCount(int $groupId): int
    {
        $db = \Config\Database::connect();
        return $db->table('user_groups')
                  ->where('group_id', $groupId)
                  ->countAllResults();
    }

    /**
     * Normalisasi nama grup dan temukan (case-insensitive) atau buat baru.
     * Jika grup dengan nama sama pernah di-soft-delete atau nonaktif, otomatis diaktifkan kembali.
     *
     * @return array{id: int, name: string, created: bool, reactivated: bool}
     * @throws \InvalidArgumentException jika nama kosong setelah normalisasi
     */
    public function findOrCreateByName(string $rawName): array
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', trim($rawName)));
        $clean = mb_substr($clean, 0, 255);
        if ($clean === '') {
            throw new \InvalidArgumentException('Nama grup tidak boleh kosong.');
        }

        $lower = mb_strtolower($clean, 'UTF-8');
        $db    = \Config\Database::connect();
        $row   = $db->table($this->table)
            ->where('LOWER(name)', $lower)
            ->get()
            ->getRow();

        if ($row) {
            $gid         = (int) $row->id;
            $reactivated = false;
            if (! empty($row->deleted_at) || (int) ($row->is_active ?? 1) !== 1) {
                $db->table($this->table)->where('id', $gid)->update([
                    'deleted_at' => null,
                    'is_active'  => 1,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                self::invalidateCache();
                $reactivated = true;
            }

            return [
                'id'          => $gid,
                'name'        => (string) $row->name,
                'created'     => false,
                'reactivated' => $reactivated,
            ];
        }

        try {
            $insertedId = $this->skipValidation(true)->insert([
                'name'      => $clean,
                'is_active' => 1,
            ], true);
        } catch (\Throwable $e) {
            if ((int) $e->getCode() === 1062 || str_contains($e->getMessage(), '1062') || str_contains($e->getMessage(), 'UNIQUE') || str_contains($e->getMessage(), 'Duplicate')) {
                $raced = $db->table($this->table)->where('LOWER(name)', $lower)->get()->getRow();
                if ($raced) {
                    $gid = (int) $raced->id;
                    if (! empty($raced->deleted_at) || (int) ($raced->is_active ?? 1) !== 1) {
                        $db->table($this->table)->where('id', $gid)->update([
                            'deleted_at' => null,
                            'is_active'  => 1,
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                        self::invalidateCache();
                    }
                    return [
                        'id'          => $gid,
                        'name'        => (string) $raced->name,
                        'created'     => false,
                        'reactivated' => ! empty($raced->deleted_at),
                    ];
                }
            }
            throw $e;
        }

        if ($insertedId === false || (int) $insertedId < 1) {
            throw new \RuntimeException("Gagal membuat grup '{$clean}'.");
        }

        return [
            'id'          => (int) $insertedId,
            'name'        => $clean,
            'created'     => true,
            'reactivated' => false,
        ];
    }
}
