<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\LearningModule;
use App\Models\ActivityLogModel;
use App\Models\AnnouncementModel;
use App\Models\GroupModel;

class AnnouncementController extends BaseController
{
    private AnnouncementModel $model;

    public function __construct()
    {
        $this->model = new AnnouncementModel();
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
        $builder = $db->table('announcements a')
            ->select('a.*, u.firstname AS author_firstname, u.lastname AS author_lastname')
            ->join('users u', 'u.id = a.user_id', 'left')
            ->where('a.deleted_at', null);

        if ($this->isGuruRole()) {
            $builder->where('a.user_id', (int) session('user_id'));
        }

        $announcements = $builder
            ->orderBy('a.is_pinned', 'DESC')
            ->orderBy('a.created_at', 'DESC')
            ->get()
            ->getResult();

        $groupMap = [];
        $ids = array_map(static fn ($r): int => (int) $r->id, $announcements);
        if ($ids !== []) {
            $gRows = $db->table('announcement_groups ag')
                ->select('ag.announcement_id, g.name')
                ->join('groups g', 'g.id = ag.group_id', 'inner')
                ->whereIn('ag.announcement_id', $ids)
                ->get()
                ->getResult();
            foreach ($gRows as $gr) {
                $groupMap[(int) $gr->announcement_id][] = (string) $gr->name;
            }
        }

        return view('admin/announcements/index', [
            'announcements' => $announcements,
            'groupMap'      => $groupMap,
        ]);
    }

    public function create()
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $groupModel = new GroupModel();
        return view('admin/announcements/form', [
            'announcement'   => null,
            'groups'         => $groupModel->getActiveCached(),
            'selectedGroups' => [],
        ]);
    }

    public function store()
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $title   = trim((string) $this->request->getPost('title'));
        $content = trim((string) $this->request->getPost('content'));
        if ($title === '' || $content === '') {
            return redirect()->back()->withInput()->with('error', 'Judul dan isi pengumuman wajib diisi.');
        }

        $publishedAt = $this->normalizeDateTime($this->request->getPost('published_at'));
        $expiresAt   = $this->normalizeDateTime($this->request->getPost('expires_at'));

        $id = $this->model->insert([
            'user_id'      => (int) session('user_id'),
            'title'        => mb_substr($title, 0, 200),
            'content'      => $content,
            'is_pinned'    => $this->request->getPost('is_pinned') ? 1 : 0,
            'is_published' => $this->request->getPost('is_published') ? 1 : 0,
            'published_at' => $publishedAt,
            'expires_at'   => $expiresAt,
        ]);

        $groupIds = $this->request->getPost('group_ids');
        $this->model->syncGroups((int) $id, is_array($groupIds) ? $groupIds : []);

        (new ActivityLogModel())->log('announcement_create', (int) session('user_id'), 'announcement', (int) $id, $title);

        return redirect()->to('/admin/announcements')->with('success', 'Pengumuman berhasil disimpan.');
    }

    public function edit(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $row = $this->model->find($id);
        if (! $row) {
            return redirect()->to('/admin/announcements')->with('error', 'Pengumuman tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($row->user_id)) {
            return $this->denyOwnershipRedirect('/admin/announcements', 'Anda tidak memiliki akses untuk mengubah pengumuman ini.');
        }

        $groupModel = new GroupModel();
        return view('admin/announcements/form', [
            'announcement'   => $row,
            'groups'         => $groupModel->getActiveCached(),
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
            return redirect()->to('/admin/announcements')->with('error', 'Pengumuman tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($row->user_id)) {
            return $this->denyOwnershipRedirect('/admin/announcements', 'Anda tidak memiliki akses untuk mengubah pengumuman ini.');
        }

        $title   = trim((string) $this->request->getPost('title'));
        $content = trim((string) $this->request->getPost('content'));
        if ($title === '' || $content === '') {
            return redirect()->back()->withInput()->with('error', 'Judul dan isi pengumuman wajib diisi.');
        }

        $this->model->update($id, [
            'title'        => mb_substr($title, 0, 200),
            'content'      => $content,
            'is_pinned'    => $this->request->getPost('is_pinned') ? 1 : 0,
            'is_published' => $this->request->getPost('is_published') ? 1 : 0,
            'published_at' => $this->normalizeDateTime($this->request->getPost('published_at')),
            'expires_at'   => $this->normalizeDateTime($this->request->getPost('expires_at')),
        ]);

        $groupIds = $this->request->getPost('group_ids');
        $this->model->syncGroups($id, is_array($groupIds) ? $groupIds : []);

        (new ActivityLogModel())->log('announcement_update', (int) session('user_id'), 'announcement', $id, $title);

        return redirect()->to('/admin/announcements')->with('success', 'Pengumuman berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        if ($resp = $this->guardEnabled()) {
            return $resp;
        }

        $row = $this->model->find($id);
        if (! $row) {
            return redirect()->to('/admin/announcements')->with('error', 'Pengumuman tidak ditemukan.');
        }
        if (! $this->canAccessOwnedResource($row->user_id)) {
            return $this->denyOwnershipRedirect('/admin/announcements', 'Anda tidak memiliki akses untuk menghapus pengumuman ini.');
        }

        $this->model->delete($id);
        (new ActivityLogModel())->log('announcement_delete', (int) session('user_id'), 'announcement', $id, (string) $row->title);

        return redirect()->to('/admin/announcements')->with('success', 'Pengumuman berhasil dihapus.');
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
