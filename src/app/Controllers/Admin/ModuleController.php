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
        $query = $this->moduleModel->getModulesWithDetails();
        if ($this->isGuruRole()) {
            $query->where('modules.user_id', $this->actorUserId());
        }
        $modules = $query->paginate(10);
        $pager   = $this->moduleModel->pager;

        return view('admin/modules/index', [
            'modules' => $modules,
            'pager'   => $pager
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
