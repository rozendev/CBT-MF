<?php

namespace App\Models;

use CodeIgniter\Model;

class AnnouncementModel extends Model
{
    protected $table            = 'announcements';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $deletedField     = 'deleted_at';

    protected $allowedFields = [
        'user_id', 'title', 'content', 'is_pinned', 'is_published', 'published_at', 'expires_at',
    ];

    /**
     * @param list<int> $groupIds
     */
    public function syncGroups(int $announcementId, array $groupIds): void
    {
        $db = $this->db;
        $db->table('announcement_groups')->where('announcement_id', $announcementId)->delete();
        $clean = array_values(array_unique(array_filter(array_map('intval', $groupIds), static fn (int $g): bool => $g > 0)));
        if ($clean !== []) {
            $rows = array_map(static fn (int $gid): array => [
                'announcement_id' => $announcementId,
                'group_id'        => $gid,
            ], $clean);
            $db->table('announcement_groups')->insertBatch($rows);
        }
    }

    /**
     * @return list<int>
     */
    public function getGroupIds(int $announcementId): array
    {
        $rows = $this->db->table('announcement_groups')
            ->select('group_id')
            ->where('announcement_id', $announcementId)
            ->get()
            ->getResult();

        return array_map(static fn ($r): int => (int) $r->group_id, $rows);
    }

    /**
     * Ambil pengumuman aktif yang terlihat oleh siswa (global atau cocok group_id siswa).
     *
     * @param list<int> $userGroupIds
     * @return list<object>
     */
    public function getVisibleForStudent(array $userGroupIds, int $limit = 10): array
    {
        $now = date('Y-m-d H:i:s');
        $params = [$now, $now];
        $groupClause = 'NOT EXISTS (SELECT 1 FROM announcement_groups ag WHERE ag.announcement_id = a.id)';

        if ($userGroupIds !== []) {
            $in = implode(',', array_fill(0, count($userGroupIds), '?'));
            $groupClause = "({$groupClause} OR EXISTS (SELECT 1 FROM announcement_groups ag WHERE ag.announcement_id = a.id AND ag.group_id IN ({$in})))";
            array_push($params, ...$userGroupIds);
        }

        $limitInt = max(1, (int) $limit);
        $sql = "
            SELECT a.*, u.firstname AS author_firstname, u.lastname AS author_lastname
            FROM announcements a
            LEFT JOIN users u ON u.id = a.user_id
            WHERE a.deleted_at IS NULL
              AND a.is_published = 1
              AND (a.published_at IS NULL OR a.published_at <= ?)
              AND (a.expires_at IS NULL OR a.expires_at >= ?)
              AND {$groupClause}
            ORDER BY a.is_pinned DESC, COALESCE(a.published_at, a.created_at) DESC, a.id DESC
            LIMIT {$limitInt}
        ";

        return $this->db->query($sql, $params)->getResult();
    }
}
