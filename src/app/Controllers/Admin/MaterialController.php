<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\LearningAttachmentGuard;
use App\Libraries\LearningModule;
use App\Models\ActivityLogModel;
use App\Models\GroupModel;
use App\Models\LearningMaterialModel;
use App\Models\SubjectModel;

class MaterialController extends BaseController
{
    private LearningMaterialModel $model;

    public function __construct()
    {
        $this->model = new LearningMaterialModel();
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
        $builder = $db->table('learning_materials m')
            ->select('m.*, s.name AS subject_name, u.firstname AS author_firstname, u.lastname AS author_lastname')
            ->join('subjects s', 's.id = m.subject_id', 'left')
            ->join('users u', 'u.id = m.user_id', 'left')
            ->where('m.deleted_at', null);

        if ($this->isGuruRole()) {
            $builder->where('m.user_id', (int) session('user_id'));
        }

        $materials = $builder->orderBy('m.created_at', 'DESC')->get()->getResult();

        $groupMap = [];
        $ids = array_map(static fn ($r): int => (int) $r->id, $materials);
        if ($ids !== []) {
            $gRows = $db->table('learning_material_groups mg')
                ->select('mg.material_id, g.name')
                ->join('groups g', 'g.id = mg.group_id', 'inner')
                ->whereIn('mg.material_id', $ids)
                ->get()
                ->getResult();
            foreach ($gRows as $gr) {
                $groupMap[(int) $gr->material_id][] = (string) $gr->name;
            }
        }

        return view('admin/materials/index', [
            'materials' => $materials,
            'groupMap'  => $groupMap,
        ]);
    }

    public function create()
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        return view('admin/materials/form', [
            'material'       => null,
            'subjects'       => $this->getAccessibleSubjects(),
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
            return redirect()->back()->withInput()->with('error', 'Judul materi wajib diisi.');
        }

        $extUrl = LearningModule::sanitizeExternalUrl($this->request->getPost('external_url'));
        if ($extUrl === false) {
            return redirect()->back()->withInput()->with('error', 'Tautan eksternal harus diawali http:// atau https:// yang valid.');
        }

        $upload = LearningAttachmentGuard::storeUploadedFile($this->request->getFile('attachment'));
        if (! $upload['ok']) {
            return redirect()->back()->withInput()->with('error', $upload['error']);
        }

        $subjectId = (int) $this->request->getPost('subject_id');
        $id = $this->model->insert([
            'user_id'         => (int) session('user_id'),
            'subject_id'      => $subjectId > 0 ? $subjectId : null,
            'title'           => mb_substr($title, 0, 200),
            'content'         => trim((string) $this->request->getPost('content')),
            'external_url'    => $extUrl,
            'attachment_path' => $upload['path'] ?? null,
            'attachment_name' => $upload['name'] ?? null,
            'attachment_size' => (int) ($upload['size'] ?? 0),
            'attachment_mime' => $upload['mime'] ?? null,
            'is_published'    => $this->request->getPost('is_published') ? 1 : 0,
        ]);

        $groupIds = $this->request->getPost('group_ids');
        $this->model->syncGroups((int) $id, is_array($groupIds) ? $groupIds : []);

        (new ActivityLogModel())->log('material_create', (int) session('user_id'), 'learning_material', (int) $id, $title);

        return redirect()->to('/admin/materials')->with('success', 'Materi pembelajaran berhasil disimpan.');
    }

    public function edit(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $row = $this->model->find($id);
        if (! $row) {
            return redirect()->to('/admin/materials')->with('error', 'Materi tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($row->user_id)) {
            return $this->denyOwnershipRedirect('/admin/materials', 'Anda tidak memiliki akses untuk mengubah materi ini.');
        }

        return view('admin/materials/form', [
            'material'       => $row,
            'subjects'       => $this->getAccessibleSubjects(),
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
            return redirect()->to('/admin/materials')->with('error', 'Materi tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($row->user_id)) {
            return $this->denyOwnershipRedirect('/admin/materials', 'Anda tidak memiliki akses untuk mengubah materi ini.');
        }

        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->withInput()->with('error', 'Judul materi wajib diisi.');
        }

        $extUrl = LearningModule::sanitizeExternalUrl($this->request->getPost('external_url'));
        if ($extUrl === false) {
            return redirect()->back()->withInput()->with('error', 'Tautan eksternal harus diawali http:// atau https:// yang valid.');
        }

        $upload = LearningAttachmentGuard::storeUploadedFile($this->request->getFile('attachment'));
        if (! $upload['ok']) {
            return redirect()->back()->withInput()->with('error', $upload['error']);
        }

        $subjectId = (int) $this->request->getPost('subject_id');
        $payload = [
            'subject_id'   => $subjectId > 0 ? $subjectId : null,
            'title'        => mb_substr($title, 0, 200),
            'content'      => trim((string) $this->request->getPost('content')),
            'external_url' => $extUrl,
            'is_published' => $this->request->getPost('is_published') ? 1 : 0,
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

        (new ActivityLogModel())->log('material_update', (int) session('user_id'), 'learning_material', $id, $title);

        return redirect()->to('/admin/materials')->with('success', 'Materi pembelajaran berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $row = $this->model->find($id);
        if (! $row) {
            return redirect()->to('/admin/materials')->with('error', 'Materi tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($row->user_id)) {
            return $this->denyOwnershipRedirect('/admin/materials', 'Anda tidak memiliki akses untuk menghapus materi ini.');
        }

        LearningAttachmentGuard::deleteStoredFile($row->attachment_path ?? null);
        $this->model->delete($id);
        (new ActivityLogModel())->log('material_delete', (int) session('user_id'), 'learning_material', $id, (string) $row->title);

        return redirect()->to('/admin/materials')->with('success', 'Materi pembelajaran berhasil dihapus.');
    }

    public function download(int $id)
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

    private function getAccessibleSubjects(): array
    {
        $subjectModel = new SubjectModel();
        $all = $subjectModel->getAllWithModuleCached();
        if (! $this->isGuruRole()) {
            return $all;
        }
        $uid = (int) session('user_id');
        return array_values(array_filter($all, static fn ($s): bool => (int) ($s->user_id ?? 0) === $uid));
    }
}
