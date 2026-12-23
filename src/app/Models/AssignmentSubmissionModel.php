<?php

namespace App\Models;

use CodeIgniter\Model;

class AssignmentSubmissionModel extends Model
{
    public const STATUS_SUBMITTED = 1;
    public const STATUS_GRADED    = 2;

    protected $table            = 'assignment_submissions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = false;
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'assignment_id', 'user_id', 'answer_text', 'external_url',
        'attachment_path', 'attachment_name', 'attachment_size', 'attachment_mime',
        'status', 'is_late', 'score', 'feedback', 'graded_by', 'graded_at',
        'submitted_at', 'updated_at',
    ];

    public function findByAssignmentAndUser(int $assignmentId, int $userId): ?object
    {
        $row = $this->where('assignment_id', $assignmentId)
            ->where('user_id', $userId)
            ->first();

        return is_object($row) ? $row : null;
    }

    /**
     * @return list<object>
     */
    public function getForAssignment(int $assignmentId): array
    {
        $sql = "
            SELECT sub.*,
                   u.username, u.firstname, u.lastname, u.registration_number,
                   g.firstname AS grader_firstname, g.lastname AS grader_lastname
            FROM assignment_submissions sub
            INNER JOIN users u ON u.id = sub.user_id
            LEFT JOIN users g ON g.id = sub.graded_by
            WHERE sub.assignment_id = ?
            ORDER BY sub.status ASC, sub.submitted_at DESC
        ";

        return $this->db->query($sql, [$assignmentId])->getResult();
    }
}
