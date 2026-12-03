<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\SubjectModel;
use App\Models\ModuleModel;
use App\Models\ActivityLogModel;

class SubjectController extends BaseController
{
    protected SubjectModel $subjectModel;
    protected ModuleModel $moduleModel;
    protected ActivityLogModel $activityLog;

    public function __construct()
    {
        $this->subjectModel = new SubjectModel();
        $this->moduleModel  = new ModuleModel();
        $this->activityLog  = new ActivityLogModel();
    }

    /**
     * Ambil daftar modul aktif dari cache 24 jam dengan filter kepemilikan & arsip.
     *
     * @return list<object>
     */
    private function getOwnedModulesCached(?int $ownerId = null, bool $includeArchived = false, ?int $alwaysIncludeId = null): array
    {
        $effectiveOwner = $this->isGuruRole() ? $this->actorUserId() : $ownerId;
        $modules        = $this->moduleModel->getAllCached();

        return array_values(array_filter($modules, static function ($module) use ($effectiveOwner, $includeArchived, $alwaysIncludeId): bool {
            if ((int) ($module->is_enabled ?? 0) !== 1) {
                return false;
            }
            if ($effectiveOwner !== null && (int) ($module->user_id ?? 0) !== $effectiveOwner) {
                return false;
            }
            if (!$includeArchived && !empty($module->archived_at)) {
                if ($alwaysIncludeId === null || (int) $module->id !== $alwaysIncludeId) {
                    return false;
                }
            }
            return true;
        }));
    }

    public function index()
    {
        $scopeInfo   = $this->resolveOwnerScope();
        $isGuru      = $scopeInfo['is_guru'];
        $scope       = $scopeInfo['scope'];
        $ownerFilter = $scopeInfo['owner_filter'];
        $effectiveId = $scopeInfo['effective_owner_id'];
        $search      = trim((string) ($this->request->getGet('q') ?? ''));

        $moduleId = $this->request->getGet('module_id');
        if ($isGuru && $moduleId !== null && $moduleId !== '') {
            $filterModule = $this->moduleModel->find((int) $moduleId);
            if ($filterModule && !$this->canAccessOwnedResource($filterModule->user_id)) {
                return $this->denyOwnershipRedirect('/admin/subjects', 'Anda tidak memiliki akses ke modul ini.');
            }
        }

        $query = $this->subjectModel->getSubjectsWithDetails($moduleId ? (int) $moduleId : null);
        if ($effectiveId !== null) {
            $query->where('subjects.user_id', $effectiveId);
        }

        if ($search !== '') {
            $query->groupStart()
                ->like('subjects.name', $search)
                ->orLike('subjects.description', $search)
                ->orLike('modules.name', $search);
            if (!$isGuru && $scope === 'all') {
                $query->orLike('users.firstname', $search)
                    ->orLike('users.lastname', $search)
                    ->orLike('users.username', $search);
            }
            $query->groupEnd();
        }

        $subjects = $query->paginate(15);
        $pager    = $this->subjectModel->pager;
        $modules  = $this->getOwnedModulesCached($effectiveId, true);

        $owners = [];
        if (!$isGuru) {
            $db     = \Config\Database::connect();
            $owners = $db->table('subjects')
                ->select('users.id, users.firstname, users.lastname, users.username')
                ->join('users', 'users.id = subjects.user_id', 'inner')
                ->where('subjects.deleted_at IS NULL', null, false)
                ->groupBy('users.id, users.firstname, users.lastname, users.username')
                ->orderBy('users.firstname', 'ASC')
                ->get()
                ->getResult();
        }

        return view('admin/subjects/index', [
            'subjects'    => $subjects,
            'pager'       => $pager,
            'modules'     => $modules,
            'moduleId'    => $moduleId,
            'isGuru'      => $isGuru,
            'scope'       => $scope,
            'ownerFilter' => $ownerFilter,
            'owners'      => $owners,
            'search'      => $search,
            'actorUserId' => $this->actorUserId(),
        ]);
    }

    public function create()
    {
        return view('admin/subjects/form', [
            'subject' => null,
            'modules' => $this->getOwnedModulesCached(null, false),
        ]);
    }

    public function store()
    {
        if (!$this->validate($this->subjectModel->getValidationRules())) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // Check unique constraint (module_id + name) and verify target module ownership
        $moduleId = (int) $this->request->getPost('module_id');
        $targetModule = $this->moduleModel->find($moduleId);
        if (!$targetModule) {
            return redirect()->back()->withInput()->with('error', 'Modul tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($targetModule->user_id)) {
            return $this->denyOwnershipRedirect('/admin/subjects', 'Anda tidak memiliki akses ke modul tujuan tersebut.');
        }
        if (!empty($targetModule->archived_at)) {
            return redirect()->back()->withInput()->with('error', 'Modul tujuan sedang diarsipkan. Pulihkan modul terlebih dahulu untuk menambah subjek baru.');
        }

        $name    = trim((string) $this->request->getPost('name'));
        $ownerId = $this->actorUserId();

        if ($this->subjectModel->where('module_id', $moduleId)->where('name', $name)->first()) {
            return redirect()->back()->withInput()->with('error', 'Subjek dengan nama yang sama sudah ada di modul ini.');
        }

        $deletedOwned = $this->subjectModel->onlyDeleted()
            ->where('module_id', $moduleId)
            ->where('user_id', $ownerId)
            ->where('name', $name)
            ->first();
        if ($deletedOwned) {
            $data = [
                'description' => $this->request->getPost('description'),
                'is_enabled'  => $this->request->getPost('is_enabled') ? 1 : 0,
                'user_id'     => $ownerId,
            ];
            if ($this->subjectModel->reuseDeletedSubject($deletedOwned->id, $data)) {
                $this->activityLog->log('update', session('user_id'), 'subject', $deletedOwned->id, "Me-restore subjek: {$name}");
                return redirect()->to('/admin/subjects')->with('success', 'Subjek berhasil direstore dan ditambahkan.');
            }
            return redirect()->back()->withInput()->with('error', 'Gagal merestore subjek.');
        }

        $data = [
            'module_id'   => $moduleId,
            'name'        => $name,
            'description' => $this->request->getPost('description'),
            'is_enabled'  => $this->request->getPost('is_enabled') ? 1 : 0,
            'user_id'     => session('user_id'),
        ];

        if ($this->subjectModel->skipValidation(true)->insert($data)) {
            $insertId = $this->subjectModel->getInsertID();
            $this->activityLog->log('create', session('user_id'), 'subject', $insertId, "Membuat subjek: {$data['name']}");
            return redirect()->to('/admin/subjects')->with('success', 'Subjek berhasil ditambahkan.');
        }

        return redirect()->back()->withInput()->with('error', 'Gagal menambahkan subjek.');
    }

    public function edit($id)
    {
        $subject = $this->subjectModel->find($id);
        if (!$subject) {
            return redirect()->to('/admin/subjects')->with('error', 'Subjek tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($subject->user_id)) {
            return $this->denyOwnershipRedirect('/admin/subjects', 'Anda tidak memiliki akses ke subjek ini.');
        }

        return view('admin/subjects/form', [
            'subject' => $subject,
            'modules' => $this->getOwnedModulesCached(null, false, (int) $subject->module_id),
        ]);
    }

    public function update($id)
    {
        $subject = $this->subjectModel->find($id);
        if (!$subject) {
            return redirect()->to('/admin/subjects')->with('error', 'Subjek tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($subject->user_id)) {
            return $this->denyOwnershipRedirect('/admin/subjects', 'Anda tidak memiliki akses ke subjek ini.');
        }

        if (!$this->validate($this->subjectModel->getValidationRules())) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $moduleId = (int) $this->request->getPost('module_id');
        $targetModule = $this->moduleModel->find($moduleId);
        if (!$targetModule) {
            return redirect()->back()->withInput()->with('error', 'Modul tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($targetModule->user_id)) {
            return $this->denyOwnershipRedirect('/admin/subjects', 'Anda tidak memiliki akses ke modul tujuan tersebut.');
        }
        if (!empty($targetModule->archived_at) && (int) $subject->module_id !== $moduleId) {
            return redirect()->back()->withInput()->with('error', 'Tidak dapat memindahkan subjek ke modul yang sedang diarsipkan.');
        }
        $name = trim((string) $this->request->getPost('name'));

        $exists = $this->subjectModel->where('module_id', $moduleId)
                                     ->where('name', $name)
                                     ->where('id !=', $id)
                                     ->first();
        if ($exists) {
            return redirect()->back()->withInput()->with('error', 'Subjek dengan nama yang sama sudah ada di modul ini.');
        }

        $data = [
            'module_id'   => $moduleId,
            'name'        => $name,
            'description' => $this->request->getPost('description'),
            'is_enabled'  => $this->request->getPost('is_enabled') ? 1 : 0,
        ];

        if ($this->subjectModel->skipValidation(true)->update($id, $data)) {
            $this->activityLog->log('update', session('user_id'), 'subject', $id, "Mengupdate subjek: {$data['name']}");
            return redirect()->to('/admin/subjects')->with('success', 'Subjek berhasil diperbarui.');
        }

        return redirect()->back()->withInput()->with('error', 'Gagal memperbarui subjek.');
    }

    public function delete($id)
    {
        $subject = $this->subjectModel->find($id);
        if (!$subject) {
            return redirect()->back()->with('error', 'Subjek tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($subject->user_id)) {
            return $this->denyOwnershipRedirect('/admin/subjects', 'Anda tidak memiliki akses untuk menghapus subjek ini.');
        }

        if ($this->subjectModel->delete($id)) {
            // Cascade delete questions
            $questionModel = new \App\Models\QuestionModel();
            $questions = $questionModel->where('subject_id', $id)->findAll();
            if (!empty($questions)) {
                $qIds = array_column($questions, 'id');
                $questionModel->delete($qIds);
            }
            $this->activityLog->log('delete', session('user_id'), 'subject', $id, "Menghapus subjek: {$subject->name}");
            return redirect()->to('/admin/subjects')->with('success', 'Subjek beserta semua soal di dalamnya berhasil dihapus.');
        }

        return redirect()->back()->with('error', 'Gagal menghapus subjek.');
    }
}
