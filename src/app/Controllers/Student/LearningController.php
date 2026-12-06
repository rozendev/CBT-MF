<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Libraries\LearningAttachmentGuard;
use App\Libraries\LearningModule;
use App\Models\AnnouncementModel;
use App\Models\AssignmentModel;
use App\Models\AssignmentSubmissionModel;
use App\Models\LearningMaterialModel;

class LearningController extends BaseController
{
    private function guardEnabled()
    {
        if (! LearningModule::isEnabled()) {
            return redirect()->to('/student/dashboard')->with('error', 'Modul Pembelajaran sedang tidak aktif.');
        }
        if (! LearningModule::hasSchema()) {
            return redirect()->to('/student/dashboard')->with('error', 'Tabel Modul Pembelajaran belum siap. Hubungi Admin untuk menjalankan migrasi database.');
        }
        return null;
    }

    public function announcements()
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $db       = \Config\Database::connect();
        $groupIds = LearningModule::getUserGroupIds($db, (int) session('user_id'));
        $items    = (new AnnouncementModel())->getVisibleForStudent($groupIds, 50);

        return view('student/learning/announcements', [
            'announcements' => $items,
        ]);
    }

    public function materials()
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $db        = \Config\Database::connect();
        $groupIds  = LearningModule::getUserGroupIds($db, (int) session('user_id'));
        $subjectId = (int) ($this->request->getGet('subject_id') ?? 0);
        $items     = (new LearningMaterialModel())->getVisibleForStudent($groupIds, 60, $subjectId > 0 ? $subjectId : null);

        return view('student/learning/materials', [
            'materials' => $items,
            'subjectId' => $subjectId,
        ]);
    }

    public function materialDetail(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $db       = \Config\Database::connect();
        $groupIds = LearningModule::getUserGroupIds($db, (int) session('user_id'));
        $model    = new LearningMaterialModel();
        $row      = $db->table('learning_materials m')
            ->select('m.*, s.name AS subject_name, u.firstname AS author_firstname, u.lastname AS author_lastname')
            ->join('subjects s', 's.id = m.subject_id', 'left')
            ->join('users u', 'u.id = m.user_id', 'left')
            ->where('m.id', $id)
            ->where('m.deleted_at', null)
            ->where('m.is_published', 1)
            ->get()
            ->getRow();

        if (! $row || ! $model->isVisibleToStudent($id, $groupIds)) {
            return redirect()->to('/student/materials')->with('error', 'Materi tidak ditemukan atau tidak tersedia untuk kelas Anda.');
        }

        return view('student/learning/material_detail', [
            'material' => $row,
        ]);
    }

    public function downloadMaterial(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $db       = \Config\Database::connect();
        $groupIds = LearningModule::getUserGroupIds($db, (int) session('user_id'));
        $model    = new LearningMaterialModel();
        $row      = $model->where('id', $id)->where('is_published', 1)->first();

        if (! $row || empty($row->attachment_path) || ! $model->isVisibleToStudent($id, $groupIds)) {
            return $this->response->setStatusCode(404)->setBody('Lampiran tidak ditemukan.');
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

    public function assignments()
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $db       = \Config\Database::connect();
        $userId   = (int) session('user_id');
        $groupIds = LearningModule::getUserGroupIds($db, $userId);
        $items    = (new AssignmentModel())->getVisibleForStudent($userId, $groupIds, 60);

        return view('student/learning/assignments', [
            'assignments' => $items,
        ]);
    }

    public function assignmentDetail(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $db       = \Config\Database::connect();
        $userId   = (int) session('user_id');
        $groupIds = LearningModule::getUserGroupIds($db, $userId);
        $model    = new AssignmentModel();

        $assignment = $db->table('assignments a')
            ->select('a.*, s.name AS subject_name, t.name AS linked_test_name, u.firstname AS author_firstname, u.lastname AS author_lastname')
            ->join('subjects s', 's.id = a.subject_id', 'left')
            ->join('tests t', 't.id = a.linked_test_id AND t.deleted_at IS NULL', 'left')
            ->join('users u', 'u.id = a.user_id', 'left')
            ->where('a.id', $id)
            ->where('a.deleted_at', null)
            ->where('a.is_published', 1)
            ->get()
            ->getRow();

        if (! $assignment || ! $model->isVisibleToStudent($id, $groupIds)) {
            return redirect()->to('/student/assignments')->with('error', 'Tugas tidak ditemukan atau tidak tersedia untuk kelas Anda.');
        }

        $submission = (new AssignmentSubmissionModel())->findByAssignmentAndUser($id, $userId);

        return view('student/learning/assignment_detail', [
            'assignment' => $assignment,
            'submission' => $submission,
        ]);
    }

    public function submitAssignment(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $db       = \Config\Database::connect();
        $userId   = (int) session('user_id');
        $groupIds = LearningModule::getUserGroupIds($db, $userId);
        $model    = new AssignmentModel();
        $subModel = new AssignmentSubmissionModel();

        $assignment = $model->where('id', $id)->where('is_published', 1)->first();
        if (! $assignment || ! $model->isVisibleToStudent($id, $groupIds)) {
            return redirect()->to('/student/assignments')->with('error', 'Tugas tidak ditemukan atau tidak tersedia untuk kelas Anda.');
        }

        $existing = $subModel->findByAssignmentAndUser($id, $userId);
        // Aturan yang disetujui: boleh ubah/kumpul ulang sebelum dinilai guru
        if ($existing !== null && (int) $existing->status === AssignmentSubmissionModel::STATUS_GRADED) {
            return redirect()->to('/student/assignments/' . $id)->with('error', 'Tugas ini sudah dinilai oleh guru sehingga tidak dapat diubah lagi.');
        }

        $answerText = (int) $assignment->allow_text_submission === 1
            ? trim((string) $this->request->getPost('answer_text'))
            : '';

        $extUrl = (int) $assignment->allow_text_submission === 1
            ? LearningModule::sanitizeExternalUrl($this->request->getPost('external_url'))
            : null;
        if ($extUrl === false) {
            return redirect()->back()->withInput()->with('error', 'Tautan jawaban harus diawali http:// atau https:// yang valid.');
        }

        $upload = ['ok' => true];
        if ((int) $assignment->allow_file_submission === 1) {
            $upload = LearningAttachmentGuard::storeUploadedFile($this->request->getFile('attachment'));
            if (! $upload['ok']) {
                return redirect()->back()->withInput()->with('error', $upload['error']);
            }
        }

        $hasExistingFile = $existing !== null && ! empty($existing->attachment_path);
        $hasNewFile      = ! empty($upload['path']);
        if ($answerText === '' && $extUrl === null && ! $hasNewFile && ! $hasExistingFile) {
            return redirect()->back()->withInput()->with('error', 'Isi jawaban teks, tautan, atau unggah file lampiran sebelum mengumpulkan.');
        }

        $now    = date('Y-m-d H:i:s');
        $isLate = (! empty($assignment->due_at) && strtotime($now) > strtotime((string) $assignment->due_at)) ? 1 : 0;

        $payload = [
            'assignment_id' => $id,
            'user_id'       => $userId,
            'answer_text'   => $answerText !== '' ? $answerText : null,
            'external_url'  => $extUrl,
            'status'        => AssignmentSubmissionModel::STATUS_SUBMITTED,
            'is_late'       => $isLate,
            'submitted_at'  => $now,
            'updated_at'    => $now,
        ];

        if ($hasNewFile) {
            if ($hasExistingFile) {
                LearningAttachmentGuard::deleteStoredFile($existing->attachment_path);
            }
            $payload['attachment_path'] = $upload['path'];
            $payload['attachment_name'] = $upload['name'];
            $payload['attachment_size'] = (int) $upload['size'];
            $payload['attachment_mime'] = $upload['mime'];
        }

        if ($existing !== null) {
            $subModel->update((int) $existing->id, $payload);
            $msg = 'Pengumpulan tugas berhasil diperbarui.';
        } else {
            $subModel->insert($payload);
            $msg = 'Tugas berhasil dikumpulkan.';
        }

        if ($isLate === 1) {
            $msg .= ' (Ditandai terlambat karena melewati tenggat waktu.)';
        }

        return redirect()->to('/student/assignments/' . $id)->with('success', $msg);
    }

    public function downloadAssignment(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $db       = \Config\Database::connect();
        $groupIds = LearningModule::getUserGroupIds($db, (int) session('user_id'));
        $model    = new AssignmentModel();
        $row      = $model->where('id', $id)->where('is_published', 1)->first();

        if (! $row || empty($row->attachment_path) || ! $model->isVisibleToStudent($id, $groupIds)) {
            return $this->response->setStatusCode(404)->setBody('Lampiran tugas tidak ditemukan.');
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

    public function downloadMySubmission(int $assignmentId)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $sub = (new AssignmentSubmissionModel())->findByAssignmentAndUser($assignmentId, (int) session('user_id'));
        if (! $sub || empty($sub->attachment_path)) {
            return $this->response->setStatusCode(404)->setBody('Lampiran pengumpulan Anda tidak ditemukan.');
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
}
