<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\LearningAttachmentGuard;
use App\Libraries\LearningModule;
use App\Models\ActivityLogModel;
use App\Models\AssignmentModel;
use App\Models\AssignmentSubmissionModel;
use App\Models\GroupModel;
use App\Models\SubjectModel;

class AssignmentController extends BaseController
{
    private AssignmentModel $model;
    private AssignmentSubmissionModel $subModel;

    public function __construct()
    {
        $this->model    = new AssignmentModel();
        $this->subModel = new AssignmentSubmissionModel();
    }

    private function guardEnabled()
    {
        if (! LearningModule::isEnabled()) {
            return redirect()->to('/admin/dashboard')->with('error', 'Modul Pembelajaran belum diaktifkan di Pengaturan Sistem.');
        }
        if (! LearningModule::hasSchema()) {
            return redirect()->to('/admin/dashboard')->with('error', 'Tabel Modul Pembelajaran belum dibuat. Jalankan "php spark migrate" terlebih dahulu.');
        }
        return null;
    }

    public function index()
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $db = \Config\Database::connect();
        $builder = $db->table('assignments a')
            ->select('a.*, s.name AS subject_name, t.name AS linked_test_name, u.firstname AS author_firstname, u.lastname AS author_lastname')
            ->join('subjects s', 's.id = a.subject_id', 'left')
            ->join('tests t', 't.id = a.linked_test_id AND t.deleted_at IS NULL', 'left')
            ->join('users u', 'u.id = a.user_id', 'left')
            ->where('a.deleted_at', null);

        if ($this->isGuruRole()) {
            $builder->where('a.user_id', (int) session('user_id'));
        }

        $assignments = $builder->orderBy('a.created_at', 'DESC')->get()->getResult();

        $groupMap = [];
        $statsMap = [];
        $ids = array_map(static fn ($r): int => (int) $r->id, $assignments);
        if ($ids !== []) {
            $gRows = $db->table('assignment_groups ag')
                ->select('ag.assignment_id, g.name')
                ->join('groups g', 'g.id = ag.group_id', 'inner')
                ->whereIn('ag.assignment_id', $ids)
                ->get()
                ->getResult();
            foreach ($gRows as $gr) {
                $groupMap[(int) $gr->assignment_id][] = (string) $gr->name;
            }

            $in = implode(',', array_fill(0, count($ids), '?'));
            $sRows = $db->query(
                "SELECT assignment_id,
                        COUNT(*) AS total_sub,
                        SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) AS graded_sub
                 FROM assignment_submissions
                 WHERE assignment_id IN ({$in})
                 GROUP BY assignment_id",
                $ids
            )->getResult();
            foreach ($sRows as $sr) {
                $statsMap[(int) $sr->assignment_id] = [
                    'total'  => (int) $sr->total_sub,
                    'graded' => (int) $sr->graded_sub,
                ];
            }
        }

        return view('admin/assignments/index', [
            'assignments' => $assignments,
            'groupMap'    => $groupMap,
            'statsMap'    => $statsMap,
        ]);
    }

    public function create()
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        return view('admin/assignments/form', [
            'assignment'     => null,
            'subjects'       => $this->getAccessibleSubjects(),
            'tests'          => $this->getAccessibleTests(),
            'groups'         => (new GroupModel())->getActiveCached(),
            'selectedGroups' => [],
        ]);
    }

    public function store()
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->withInput()->with('error', 'Judul tugas wajib diisi.');
        }

        $extUrl = LearningModule::sanitizeExternalUrl($this->request->getPost('external_url'));
        if ($extUrl === false) {
            return redirect()->back()->withInput()->with('error', 'Tautan eksternal harus diawali http:// atau https:// yang valid.');
        }

        $upload = LearningAttachmentGuard::storeUploadedFile($this->request->getFile('attachment'));
        if (! $upload['ok']) {
            return redirect()->back()->withInput()->with('error', $upload['error']);
        }

        $subjectId    = (int) $this->request->getPost('subject_id');
        $linkedTestId = (int) $this->request->getPost('linked_test_id');
        $maxScore     = max(1.0, min(1000.0, (float) ($this->request->getPost('max_score') ?: 100)));

        $id = $this->model->insert([
            'user_id'               => (int) session('user_id'),
            'subject_id'            => $subjectId > 0 ? $subjectId : null,
            'linked_test_id'        => $linkedTestId > 0 ? $linkedTestId : null,
            'title'                 => mb_substr($title, 0, 200),
            'description'           => trim((string) $this->request->getPost('description')),
            'external_url'          => $extUrl,
            'attachment_path'       => $upload['path'] ?? null,
            'attachment_name'       => $upload['name'] ?? null,
            'attachment_size'       => (int) ($upload['size'] ?? 0),
            'attachment_mime'       => $upload['mime'] ?? null,
            'allow_text_submission' => $this->request->getPost('allow_text_submission') ? 1 : 0,
            'allow_file_submission' => $this->request->getPost('allow_file_submission') ? 1 : 0,
            'max_score'             => $maxScore,
            'due_at'                => $this->normalizeDateTime($this->request->getPost('due_at')),
            'is_published'          => $this->request->getPost('is_published') ? 1 : 0,
        ]);

        $groupIds = $this->request->getPost('group_ids');
        $this->model->syncGroups((int) $id, is_array($groupIds) ? $groupIds : []);

        (new ActivityLogModel())->log('assignment_create', (int) session('user_id'), 'assignment', (int) $id, $title);

        return redirect()->to('/admin/assignments')->with('success', 'Tugas berhasil disimpan.');
    }

    public function edit(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $row = $this->model->find($id);
        if (! $row) {
            return redirect()->to('/admin/assignments')->with('error', 'Tugas tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($row->user_id)) {
            return $this->denyOwnershipRedirect('/admin/assignments', 'Anda tidak memiliki akses untuk mengubah tugas ini.');
        }

        return view('admin/assignments/form', [
            'assignment'     => $row,
            'subjects'       => $this->getAccessibleSubjects(),
            'tests'          => $this->getAccessibleTests(),
            'groups'         => (new GroupModel())->getActiveCached(),
            'selectedGroups' => $this->model->getGroupIds($id),
        ]);
    }

    public function update(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $row = $this->model->find($id);
        if (! $row) {
            return redirect()->to('/admin/assignments')->with('error', 'Tugas tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($row->user_id)) {
            return $this->denyOwnershipRedirect('/admin/assignments', 'Anda tidak memiliki akses untuk mengubah tugas ini.');
        }

        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->withInput()->with('error', 'Judul tugas wajib diisi.');
        }

        $extUrl = LearningModule::sanitizeExternalUrl($this->request->getPost('external_url'));
        if ($extUrl === false) {
            return redirect()->back()->withInput()->with('error', 'Tautan eksternal harus diawali http:// atau https:// yang valid.');
        }

        $upload = LearningAttachmentGuard::storeUploadedFile($this->request->getFile('attachment'));
        if (! $upload['ok']) {
            return redirect()->back()->withInput()->with('error', $upload['error']);
        }

        $subjectId    = (int) $this->request->getPost('subject_id');
        $linkedTestId = (int) $this->request->getPost('linked_test_id');
        $maxScore     = max(1.0, min(1000.0, (float) ($this->request->getPost('max_score') ?: 100)));

        $payload = [
            'subject_id'            => $subjectId > 0 ? $subjectId : null,
            'linked_test_id'        => $linkedTestId > 0 ? $linkedTestId : null,
            'title'                 => mb_substr($title, 0, 200),
            'description'           => trim((string) $this->request->getPost('description')),
            'external_url'          => $extUrl,
            'allow_text_submission' => $this->request->getPost('allow_text_submission') ? 1 : 0,
            'allow_file_submission' => $this->request->getPost('allow_file_submission') ? 1 : 0,
            'max_score'             => $maxScore,
            'due_at'                => $this->normalizeDateTime($this->request->getPost('due_at')),
            'is_published'          => $this->request->getPost('is_published') ? 1 : 0,
        ];

        if (! empty($upload['path'])) {
            LearningAttachmentGuard::deleteStoredFile($row->attachment_path ?? null);
            $payload['attachment_path'] = $upload['path'];
            $payload['attachment_name'] = $upload['name'];
            $payload['attachment_size'] = (int) $upload['size'];
            $payload['attachment_mime'] = $upload['mime'];
        } elseif ($this->request->getPost('remove_attachment')) {
            LearningAttachmentGuard::deleteStoredFile($row->attachment_path ?? null);
            $payload['attachment_path'] = null;
            $payload['attachment_name'] = null;
            $payload['attachment_size'] = 0;
            $payload['attachment_mime'] = null;
        }

        $this->model->update($id, $payload);

        $groupIds = $this->request->getPost('group_ids');
        $this->model->syncGroups($id, is_array($groupIds) ? $groupIds : []);

        (new ActivityLogModel())->log('assignment_update', (int) session('user_id'), 'assignment', $id, $title);

        return redirect()->to('/admin/assignments')->with('success', 'Tugas berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $row = $this->model->find($id);
        if (! $row) {
            return redirect()->to('/admin/assignments')->with('error', 'Tugas tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($row->user_id)) {
            return $this->denyOwnershipRedirect('/admin/assignments', 'Anda tidak memiliki akses untuk menghapus tugas ini.');
        }

        LearningAttachmentGuard::deleteStoredFile($row->attachment_path ?? null);
        $this->model->delete($id);
        (new ActivityLogModel())->log('assignment_delete', (int) session('user_id'), 'assignment', $id, (string) $row->title);

        return redirect()->to('/admin/assignments')->with('success', 'Tugas berhasil dihapus.');
    }

    public function submissions(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $assignment = $this->model->find($id);
        if (! $assignment) {
            return redirect()->to('/admin/assignments')->with('error', 'Tugas tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($assignment->user_id)) {
            return $this->denyOwnershipRedirect('/admin/assignments', 'Anda tidak memiliki akses untuk menilai tugas ini.');
        }

        return view('admin/assignments/submissions', [
            'assignment'  => $assignment,
            'submissions' => $this->subModel->getForAssignment($id),
        ]);
    }

    public function grade(int $submissionId)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $sub = $this->subModel->find($submissionId);
        if (! $sub) {
            return redirect()->back()->with('error', 'Pengumpulan tugas tidak ditemukan.');
        }

        $assignment = $this->model->find((int) $sub->assignment_id);
        if (! $assignment || ! $this->canAccessOwnedResource($assignment->user_id)) {
            return $this->denyOwnershipRedirect('/admin/assignments', 'Anda tidak memiliki akses untuk menilai tugas ini.');
        }

        $rawScore = $this->request->getPost('score');
        if ($rawScore === null || $rawScore === '' || ! is_numeric($rawScore)) {
            return redirect()->back()->with('error', 'Nilai harus berupa angka yang valid.');
        }

        $maxScore = (float) ($assignment->max_score ?: 100);
        $score    = max(0.0, min($maxScore, (float) $rawScore));
        $feedback = trim((string) $this->request->getPost('feedback'));

        $this->subModel->update($submissionId, [
            'score'      => $score,
            'feedback'   => $feedback !== '' ? $feedback : null,
            'status'     => AssignmentSubmissionModel::STATUS_GRADED,
            'graded_by'  => (int) session('user_id'),
            'graded_at'  => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        (new ActivityLogModel())->log('assignment_grade', (int) session('user_id'), 'assignment_submission', $submissionId, "Skor={$score}");

        return redirect()->to('/admin/assignments/submissions/' . (int) $assignment->id)->with('success', 'Nilai tugas berhasil disimpan.');
    }

    public function downloadAttachment(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $row = $this->model->find($id);
        if (! $row || empty($row->attachment_path)) {
            return $this->response->setStatusCode(404)->setBody('Lampiran tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($row->user_id)) {
            return $this->response->setStatusCode(403)->setBody('Akses ditolak.');
        }

        $absPath = LearningAttachmentGuard::resolveAbsolutePath($row->attachment_path);
        if ($absPath === null) {
            return $this->response->setStatusCode(404)->setBody('File lampiran tidak ditemukan di server.');
        }

        return $this->response
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->download($absPath, null, true)
            ->setFileName($row->attachment_name ?: basename($absPath));
    }

    public function downloadSubmission(int $submissionId)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $sub = $this->subModel->find($submissionId);
        if (! $sub || empty($sub->attachment_path)) {
            return $this->response->setStatusCode(404)->setBody('Lampiran pengumpulan tidak ditemukan.');
        }

        $assignment = $this->model->find((int) $sub->assignment_id);
        if (! $assignment || ! $this->canAccessOwnedResource($assignment->user_id)) {
            return $this->response->setStatusCode(403)->setBody('Akses ditolak.');
        }

        $absPath = LearningAttachmentGuard::resolveAbsolutePath($sub->attachment_path);
        if ($absPath === null) {
            return $this->response->setStatusCode(404)->setBody('File lampiran tidak ditemukan di server.');
        }

        return $this->response
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->download($absPath, null, true)
            ->setFileName($sub->attachment_name ?: basename($absPath));
    }

    private function getAccessibleSubjects(): array
    {
        $all = (new SubjectModel())->getAllWithModuleCached();
        if (! $this->isGuruRole()) {
            return $all;
        }
        $uid = (int) session('user_id');
        return array_values(array_filter($all, static fn ($s): bool => (int) ($s->user_id ?? 0) === $uid));
    }

    private function getAccessibleTests(): array
    {
        $db = \Config\Database::connect();
        $builder = $db->table('tests')
            ->select('id, name, user_id')
            ->where('deleted_at', null)
            ->orderBy('created_at', 'DESC')
            ->limit(100);
        if ($this->isGuruRole()) {
            $builder->where('user_id', (int) session('user_id'));
        }
        return $builder->get()->getResult();
    }

    private function normalizeDateTime($raw): ?string
    {
        $v = trim((string) ($raw ?? ''));
        if ($v === '') {
            return null;
        }
        $v = str_replace('T', ' ', $v);
        if (strlen($v) === 16) {
            $v .= ':00';
        }
        $ts = strtotime($v);
        return $ts === false ? null : date('Y-m-d H:i:s', $ts);
    }
}
