<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\ModuleModel;
use App\Models\ActivityLogModel;

class ModuleController extends BaseController
{
    protected ModuleModel $moduleModel;
    protected ActivityLogModel $activityLog;

    public function __construct()
    {
        $this->moduleModel = new ModuleModel();
        $this->activityLog = new ActivityLogModel();
    }

    public function index()
    {
        $scopeInfo   = $this->resolveOwnerScope();
        $isGuru      = $scopeInfo['is_guru'];
        $scope       = $scopeInfo['scope'];
        $ownerFilter = $scopeInfo['owner_filter'];
        $effectiveId = $scopeInfo['effective_owner_id'];
        $isArchived  = $this->isArchivedFilterActive();
        $search      = trim((string) ($this->request->getGet('q') ?? ''));

        $query = $this->moduleModel->getModulesWithDetails();
        if ($effectiveId !== null) {
            $query->where('modules.user_id', $effectiveId);
        }

        if ($isArchived) {
            $query->where('modules.archived_at IS NOT NULL', null, false);
        } else {
            $query->where('modules.archived_at IS NULL', null, false);
        }

        if ($search !== '') {
            $query->groupStart()
                ->like('modules.name', $search);
            if (!$isGuru && $scope === 'all') {
                $query->orLike('users.firstname', $search)
                    ->orLike('users.lastname', $search)
                    ->orLike('users.username', $search);
            }
            $query->groupEnd();
        }

        $modules = $query->paginate(10);
        $pager   = $this->moduleModel->pager;

        $db = \Config\Database::connect();

        // Hitung jumlah modul aktif & arsip pada scope saat ini untuk badge tab
        $activeCountBuilder = $db->table('modules')
            ->where('deleted_at IS NULL', null, false)
            ->where('archived_at IS NULL', null, false);
        $archivedCountBuilder = $db->table('modules')
            ->where('deleted_at IS NULL', null, false)
            ->where('archived_at IS NOT NULL', null, false);
        if ($effectiveId !== null) {
            $activeCountBuilder->where('user_id', $effectiveId);
            $archivedCountBuilder->where('user_id', $effectiveId);
        }
        $activeCount   = (int) $activeCountBuilder->countAllResults();
        $archivedCount = (int) $archivedCountBuilder->countAllResults();

        $owners = [];
        if (!$isGuru) {
            $owners = $db->table('modules')
                ->select('users.id, users.firstname, users.lastname, users.username')
                ->join('users', 'users.id = modules.user_id', 'inner')
                ->where('modules.deleted_at IS NULL', null, false)
                ->groupBy('users.id, users.firstname, users.lastname, users.username')
                ->orderBy('users.firstname', 'ASC')
                ->get()
                ->getResult();
        }

        return view('admin/modules/index', [
            'modules'       => $modules,
            'pager'         => $pager,
            'isGuru'        => $isGuru,
            'scope'         => $scope,
            'ownerFilter'   => $ownerFilter,
            'owners'        => $owners,
            'search'        => $search,
            'isArchived'    => $isArchived,
            'activeCount'   => $activeCount,
            'archivedCount' => $archivedCount,
            'actorUserId'   => $this->actorUserId(),
        ]);
    }

    public function create()
    {
        return view('admin/modules/form', ['module' => null]);
    }

    public function store()
    {
        if (!$this->validate($this->moduleModel->getValidationRules())) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $name    = trim((string) $this->request->getPost('name'));
        $ownerId = $this->actorUserId();

        // Cek duplikat aktif hanya untuk pemilik yang sama (strict ownership)
        $activeQuery = $this->moduleModel->where('name', $name);
        if ($ownerId === null) {
            $activeQuery->where('user_id IS NULL', null, false);
        } else {
            $activeQuery->where('user_id', $ownerId);
        }
        if ($activeQuery->first()) {
            return redirect()->back()->withInput()->with('error', 'Anda sudah memiliki modul dengan nama yang sama.');
        }

        // Jika ada modul soft-deleted milik pemilik yang sama, restore modul tersebut
        $deletedQuery = $this->moduleModel->onlyDeleted()->where('name', $name);
        if ($ownerId === null) {
            $deletedQuery->where('user_id IS NULL', null, false);
        } else {
            $deletedQuery->where('user_id', $ownerId);
        }
        $deletedOwned = $deletedQuery->first();
        if ($deletedOwned) {
            $data = [
                'is_enabled' => $this->request->getPost('is_enabled') ? 1 : 0,
                'user_id'    => $ownerId,
            ];
            if ($this->moduleModel->reuseDeletedModule($deletedOwned->id, $data)) {
                $this->activityLog->log('update', session('user_id'), 'module', $deletedOwned->id, "Me-restore modul: {$name}");
                return redirect()->to('/admin/modules')->with('success', 'Modul berhasil direstore dan ditambahkan.');
            }
            return redirect()->back()->withInput()->with('error', 'Gagal merestore modul.');
        }

        $data = [
            'name'       => $name,
            'is_enabled' => $this->request->getPost('is_enabled') ? 1 : 0,
            'user_id'    => $ownerId,
        ];

        if ($this->moduleModel->skipValidation(true)->insert($data)) {
            $insertId = $this->moduleModel->getInsertID();
            $this->activityLog->log('create', session('user_id'), 'module', $insertId, "Membuat modul: {$name}");
            return redirect()->to('/admin/modules')->with('success', 'Modul berhasil ditambahkan.');
        }

        return redirect()->back()->withInput()->with('error', 'Gagal menambahkan modul.');
    }

    public function edit($id)
    {
        $module = $this->moduleModel->find($id);
        if (!$module) {
            return redirect()->to('/admin/modules')->with('error', 'Modul tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($module->user_id)) {
            return $this->denyOwnershipRedirect('/admin/modules', 'Anda tidak memiliki akses ke modul ini.');
        }

        return view('admin/modules/form', ['module' => $module]);
    }

    public function update($id)
    {
        $module = $this->moduleModel->find($id);
        if (!$module) {
            return redirect()->to('/admin/modules')->with('error', 'Modul tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($module->user_id)) {
            return $this->denyOwnershipRedirect('/admin/modules', 'Anda tidak memiliki akses ke modul ini.');
        }

        $rules = [
            'name' => "required|max_length[255]",
        ];

        if (!$this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $name    = trim((string) $this->request->getPost('name'));
        $ownerId = $module->user_id !== null ? (int) $module->user_id : null;

        $dupQuery = $this->moduleModel->where('name', $name)->where('id !=', $id);
        if ($ownerId === null) {
            $dupQuery->where('user_id IS NULL', null, false);
        } else {
            $dupQuery->where('user_id', $ownerId);
        }
        if ($dupQuery->first()) {
            return redirect()->back()->withInput()->with('error', 'Pemilik modul ini sudah memiliki modul aktif dengan nama yang sama.');
        }

        $data = [
            'name'       => $name,
            'is_enabled' => $this->request->getPost('is_enabled') ? 1 : 0,
        ];

        if ($this->moduleModel->skipValidation(true)->update($id, $data)) {
            $this->activityLog->log('update', session('user_id'), 'module', $id, "Mengupdate modul: {$data['name']}");
            return redirect()->to('/admin/modules')->with('success', 'Modul berhasil diperbarui.');
        }

        return redirect()->back()->withInput()->with('error', 'Gagal memperbarui modul.');
    }

    public function archive($id)
    {
        $module = $this->moduleModel->find($id);
        if (!$module) {
            return redirect()->to('/admin/modules')->with('error', 'Modul tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($module->user_id)) {
            return $this->denyOwnershipRedirect('/admin/modules', 'Anda tidak memiliki akses untuk mengarsipkan modul ini.');
        }

        $now = date('Y-m-d H:i:s');
        if ($this->moduleModel->skipValidation(true)->update($id, ['archived_at' => $now])) {
            $this->activityLog->log('archive_module', session('user_id'), 'module', (int) $id, "Mengarsipkan modul: {$module->name}");
            return redirect()->back()->with('success', "Modul \"{$module->name}\" berhasil diarsipkan. Soal dan ujian lama yang memakainya tetap utuh.");
        }

        return redirect()->back()->with('error', 'Gagal mengarsipkan modul.');
    }

    public function unarchive($id)
    {
        $module = $this->moduleModel->find($id);
        if (!$module) {
            return redirect()->to('/admin/modules')->with('error', 'Modul tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($module->user_id)) {
            return $this->denyOwnershipRedirect('/admin/modules', 'Anda tidak memiliki akses untuk memulihkan modul ini.');
        }

        if ($this->moduleModel->skipValidation(true)->update($id, ['archived_at' => null])) {
            $this->activityLog->log('unarchive_module', session('user_id'), 'module', (int) $id, "Memulihkan modul dari arsip: {$module->name}");
            return redirect()->back()->with('success', "Modul \"{$module->name}\" berhasil dipulihkan dari arsip.");
        }

        return redirect()->back()->with('error', 'Gagal memulihkan modul dari arsip.');
    }

    public function delete($id)
    {
        $module = $this->moduleModel->find($id);
        if (!$module) {
            return redirect()->back()->with('error', 'Modul tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($module->user_id)) {
            return $this->denyOwnershipRedirect('/admin/modules', 'Anda tidak memiliki akses untuk menghapus modul ini.');
        }

        if ($id == 1) {
            return redirect()->back()->with('error', 'Modul Default tidak dapat dihapus.');
        }

        if ($this->moduleModel->delete($id)) {
            // Cascade delete subjects
            $subjectModel = new \App\Models\SubjectModel();
            $subjects = $subjectModel->where('module_id', $id)->findAll();
            if (!empty($subjects)) {
                $subIds = array_column($subjects, 'id');
                $subjectModel->delete($subIds);
                
                // Cascade delete questions
                $questionModel = new \App\Models\QuestionModel();
                $questionModel->whereIn('subject_id', $subIds)->delete();
            }

            $this->activityLog->log('delete', session('user_id'), 'module', $id, "Menghapus modul: {$module->name}");
            return redirect()->to('/admin/modules')->with('success', 'Modul beserta seluruh subjek dan soal di dalamnya berhasil dihapus.');
        }

        return redirect()->back()->with('error', 'Gagal menghapus modul.');
    }
}
