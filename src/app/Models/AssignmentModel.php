<?php

namespace App\Models;

use CodeIgniter\Model;

class AssignmentModel extends Model
{
    protected $table            = 'assignments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $deletedField     = 'deleted_at';

    protected $allowedFields = [
        'user_id', 'subject_id', 'linked_test_id', 'title', 'description', 'external_url',
        'attachment_path', 'attachment_name', 'attachment_size', 'attachment_mime',
        'allow_text_submission', 'allow_file_submission', 'max_score', 'due_at', 'is_published',
    ];

    /**
     * @param list<int> $groupIds
     */
    public function syncGroups(int $assignmentId, array $groupIds): void
    {
        $db = $this->db;
        $db->table('assignment_groups')->where('assignment_id', $assignmentId)->delete();
        $clean = array_values(array_unique(array_filter(array_map('intval', $groupIds), static fn (int $g): bool => $g > 0)));
        if ($clean !== []) {
            $rows = array_map(static fn (int $gid): array => [
                'assignment_id' => $assignmentId,
                'group_id'      => $gid,
            ], $clean);
            $db->table('assignment_groups')->insertBatch($rows);
        }
    }

    /**
     * @return list<int>
     */
    public function getGroupIds(int $assignmentId): array
    {
        $rows = $this->db->table('assignment_groups')
            ->select('group_id')
            ->where('assignment_id', $assignmentId)
            ->get()
            ->getResult();

        return array_map(static fn ($r): int => (int) $r->group_id, $rows);
    }

    /**
     * @param list<int> $userGroupIds
     * @return list<object>
     */
    public function getVisibleForStudent(int $userId, array $userGroupIds, int $limit = 50): array
    {
        $params = [$userId];
        $groupClause = 'NOT EXISTS (SELECT 1 FROM assignment_groups ag WHERE ag.assignment_id = a.id)';
        if ($userGroupIds !== []) {
            $in = implode(',', array_fill(0, count($userGroupIds), '?'));
            $groupClause = "({$groupClause} OR EXISTS (SELECT 1 FROM assignment_groups ag WHERE ag.assignment_id = a.id AND ag.group_id IN ({$in})))";
            array_push($params, ...$userGroupIds);
        }

        $limitInt = max(1, (int) $limit);
        $sql = "
            SELECT a.*,
                   s.name AS subject_name,
                   t.name AS linked_test_name,
                   u.firstname AS author_firstname,
                   u.lastname AS author_lastname,
                   sub.id AS submission_id,
                   sub.status AS submission_status,
                   sub.is_late AS submission_is_late,
                   sub.score AS submission_score,
                   sub.submitted_at AS submission_submitted_at
            FROM assignments a
            LEFT JOIN subjects s ON s.id = a.subject_id
            LEFT JOIN tests t ON t.id = a.linked_test_id AND t.deleted_at IS NULL
            LEFT JOIN users u ON u.id = a.user_id
            LEFT JOIN assignment_submissions sub ON sub.assignment_id = a.id AND sub.user_id = ?
            WHERE a.deleted_at IS NULL
              AND a.is_published = 1
              AND {$groupClause}
            ORDER BY
              CASE WHEN sub.id IS NULL THEN 0 ELSE 1 END ASC,
              CASE WHEN a.due_at IS NULL THEN 1 ELSE 0 END ASC,
              a.due_at ASC,
              a.created_at DESC
            LIMIT {$limitInt}
        ";

        return $this->db->query($sql, $params)->getResult();
    }

    /**
     * @param list<int> $userGroupIds
     */
    public function isVisibleToStudent(int $assignmentId, array $userGroupIds): bool
    {
        $targetGroups = $this->getGroupIds($assignmentId);
        if ($targetGroups === []) {
            return true;
        }
        return array_intersect($targetGroups, $userGroupIds) !== [];
    }
}
