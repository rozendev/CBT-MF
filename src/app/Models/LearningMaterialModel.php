<?php

namespace App\Models;

use CodeIgniter\Model;

class LearningMaterialModel extends Model
{
    protected $table            = 'learning_materials';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $deletedField     = 'deleted_at';

    protected $allowedFields = [
        'user_id', 'subject_id', 'title', 'content', 'external_url',
        'attachment_path', 'attachment_name', 'attachment_size', 'attachment_mime',
        'is_published',
    ];

    /**
     * @param list<int> $groupIds
     */
    public function syncGroups(int $materialId, array $groupIds): void
    {
        $db = $this->db;
        $db->table('learning_material_groups')->where('material_id', $materialId)->delete();
        $clean = array_values(array_unique(array_filter(array_map('intval', $groupIds), static fn (int $g): bool => $g > 0)));
        if ($clean !== []) {
            $rows = array_map(static fn (int $gid): array => [
                'material_id' => $materialId,
                'group_id'    => $gid,
            ], $clean);
            $db->table('learning_material_groups')->insertBatch($rows);
        }
    }

    /**
     * @return list<int>
     */
    public function getGroupIds(int $materialId): array
    {
        $rows = $this->db->table('learning_material_groups')
            ->select('group_id')
            ->where('material_id', $materialId)
            ->get()
            ->getResult();

        return array_map(static fn ($r): int => (int) $r->group_id, $rows);
    }

    /**
     * @param list<int> $userGroupIds
     * @return list<object>
     */
    public function getVisibleForStudent(array $userGroupIds, int $limit = 30, ?int $subjectId = null): array
    {
        $params = [];
        $groupClause = 'NOT EXISTS (SELECT 1 FROM learning_material_groups mg WHERE mg.material_id = m.id)';
        if ($userGroupIds !== []) {
            $in = implode(',', array_fill(0, count($userGroupIds), '?'));
            $groupClause = "({$groupClause} OR EXISTS (SELECT 1 FROM learning_material_groups mg WHERE mg.material_id = m.id AND mg.group_id IN ({$in})))";
            array_push($params, ...$userGroupIds);
        }

        $subjectClause = '';
        if ($subjectId !== null && $subjectId > 0) {
            $subjectClause = 'AND m.subject_id = ?';
            $params[] = $subjectId;
        }

        $limitInt = max(1, (int) $limit);
        $sql = "
            SELECT m.*, s.name AS subject_name, u.firstname AS author_firstname, u.lastname AS author_lastname
            FROM learning_materials m
            LEFT JOIN subjects s ON s.id = m.subject_id
            LEFT JOIN users u ON u.id = m.user_id
            WHERE m.deleted_at IS NULL
              AND m.is_published = 1
              AND {$groupClause}
              {$subjectClause}
            ORDER BY m.created_at DESC, m.id DESC
            LIMIT {$limitInt}
        ";

        return $this->db->query($sql, $params)->getResult();
    }

    /**
     * @param list<int> $userGroupIds
     */
    public function isVisibleToStudent(int $materialId, array $userGroupIds): bool
    {
        $targetGroups = $this->getGroupIds($materialId);
        if ($targetGroups === []) {
            return true;
        }
        return array_intersect($targetGroups, $userGroupIds) !== [];
    }
}
