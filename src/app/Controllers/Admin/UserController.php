<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\CredentialSheetExporter;
use App\Libraries\PasswordGenerator;
use App\Libraries\SessionInvalidation;
use App\Libraries\UserAuthState;
use App\Models\UserModel;
use App\Models\GroupModel;
use App\Models\ActivityLogModel;

class UserController extends BaseController
{
    protected UserModel $userModel;
    protected GroupModel $groupModel;
    protected ActivityLogModel $activityLog;

    public function __construct()
    {
        $this->userModel   = new UserModel();
        $this->groupModel  = new GroupModel();
        $this->activityLog = new ActivityLogModel();
    }

    public function index()
    {
        $search      = $this->request->getGet('search');
        $role        = $this->request->getGet('role');
        $groupFilter = trim((string) ($this->request->getGet('group_filter') ?? ''));

        $query = $this->userModel;

        if ($search) {
            $query = $query->groupStart()
                           ->like('username', $search)
                           ->orLike('firstname', $search)
                           ->orLike('lastname', $search)
                           ->orLike('email', $search)
                           ->groupEnd();
        }

        if ($role) {
            $query = $query->where('role', $role);
        }

        if ($groupFilter === 'none') {
            $query = $query->where(
                'NOT EXISTS (SELECT 1 FROM user_groups ug INNER JOIN groups g ON g.id = ug.group_id WHERE ug.user_id = users.id AND g.deleted_at IS NULL)',
                null,
                false
            );
        } elseif ($groupFilter !== '' && ctype_digit($groupFilter) && (int) $groupFilter > 0) {
            $gid   = (int) $groupFilter;
            $query = $query->where(
                "EXISTS (SELECT 1 FROM user_groups ug WHERE ug.user_id = users.id AND ug.group_id = {$gid})",
                null,
                false
            );
        } else {
            $groupFilter = '';
        }

        $users = $query->orderBy('id', 'DESC')->paginate(15);
        $pager = $this->userModel->pager;

        // Fetch groups for all users in a single query to avoid N+1 queries
        $userIds = array_column($users, 'id');
        $userGroupsMap = [];
        if (!empty($userIds)) {
            $rawGroups = $this->groupModel->getUsersGroups($userIds);
            foreach ($rawGroups as $group) {
                $userId = (int) $group->user_id;
                if (!isset($userGroupsMap[$userId])) {
                    $userGroupsMap[$userId] = [];
                }
                $userGroupsMap[$userId][] = $group;
            }
        }

        foreach ($users as $user) {
            $user->groups = $userGroupsMap[$user->id] ?? [];
            $user->is_locked = $this->userModel->isLocked($user);
        }

        return view('admin/users/index', [
            'users'       => $users,
            'pager'       => $pager,
            'search'      => $search,
            'role'        => $role,
            'groupFilter' => $groupFilter,
            'allGroups'   => $this->groupModel->getActiveCached(),
        ]);
    }

    public function create()
    {
        return view('admin/users/form', [
            'user'       => null,
            'userGroups' => [],
            'allGroups'  => $this->groupModel->getActiveCached()
        ]);
    }

    public function store()
    {
        $rules = $this->resolveUserValidationRules();
        $rules['password'] = 'required|min_length[6]';

        if (!$this->validate($rules, $this->userModel->getValidationMessages())) {
            return $this->respondUserValidationErrors($this->validator->getErrors());
        }

        $data = $this->request->getPost();
        unset($data['id'], $data['auth_version'], $data['cred_version'], $data['cred_grace_until']);
        $data['is_active'] = $this->request->getPost('is_active') ? 1 : 0;

        $nullableFields = ['birthdate', 'birthplace', 'registration_number', 'ssn', 'email'];
        foreach ($nullableFields as $field) {
            if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
                $data[$field] = null;
            } else {
                $data[$field] = trim((string) $data[$field]);
            }
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        // Check if there is a soft-deleted user with the same username to reuse
        $deletedUser = $this->userModel->findDeletedByUsername((string) $data['username']);
        if ($deletedUser) {
            if (\App\Libraries\DemoMode::isProtectedPrimaryAdmin($deletedUser)) {
                return redirect()->back()->withInput()->with(
                    'error',
                    'Mode Demo: Akun Administrator utama dilindungi dan tidak dapat ditimpa.'
                );
            }
            $reused = false;
            $dupErrors = [];
            try {
                $reused = $this->userModel->reuseDeletedUser($deletedUser->id, $data);
            } catch (\Throwable $e) {
                $dupErrors = $this->extractDuplicateErrors($e);
                if ($dupErrors === []) {
                    throw $e;
                }
            }
            if ($dupErrors !== []) {
                return $this->respondUserValidationErrors($dupErrors);
            }
            if (!$reused) {
                $dbErr = $this->extractDbDuplicateErrors();
                if ($dbErr !== []) {
                    return $this->respondUserValidationErrors($dbErr);
                }
            }
            if ($reused) {
                $userId = $deletedUser->id;

                $db = \Config\Database::connect();
                $db->table('user_groups')->where('user_id', $userId)->delete();

                $groups = $this->request->getPost('groups') ?? [];
                foreach ($groups as $groupId) {
                    $this->groupModel->addUserToGroup($userId, $groupId);
                }

                $this->activityLog->log('create', session('user_id'), 'user', $userId, "Membuat pengguna (reuse): {$data['username']}");
                return redirect()->to('/admin/users')->with('success', 'Pengguna berhasil ditambahkan (mengaktifkan kembali data lama).');
            }
        } else {
            $inserted = false;
            $dupErrors = [];
            try {
                $inserted = (bool) $this->userModel->insert($data);
            } catch (\Throwable $e) {
                $dupErrors = $this->extractDuplicateErrors($e);
                if ($dupErrors === []) {
                    throw $e;
                }
            }
            if ($dupErrors !== []) {
                return $this->respondUserValidationErrors($dupErrors);
            }
            if ($inserted) {
                $userId = $this->userModel->getInsertID();

                $groups = $this->request->getPost('groups') ?? [];
                foreach ($groups as $groupId) {
                    $this->groupModel->addUserToGroup($userId, $groupId);
                }

                $this->activityLog->log('create', session('user_id'), 'user', $userId, "Membuat pengguna: {$data['username']}");
                return redirect()->to('/admin/users')->with('success', 'Pengguna berhasil ditambahkan.');
            }

            $dbErr = $this->extractDbDuplicateErrors();
            if ($dbErr !== []) {
                return $this->respondUserValidationErrors($dbErr);
            }
            $modelErrors = $this->userModel->errors();
            if (!empty($modelErrors)) {
                return $this->respondUserValidationErrors($modelErrors);
            }
        }

        return redirect()->back()->withInput()->with('error', 'Gagal menambahkan pengguna.');
    }

    public function edit($id)
    {
        $user = $this->userModel->find($id);
        if (!$user) {
            return redirect()->to('/admin/users')->with('error', 'Pengguna tidak ditemukan.');
        }

        // Get user groups as simple array of IDs
        $userGroups = array_column($this->groupModel->getUserGroups($id), 'id');

        return view('admin/users/form', [
            'user'       => $user,
            'userGroups' => $userGroups,
            'allGroups'  => $this->groupModel->getActiveCached()
        ]);
    }

    public function update($id)
    {
        $user = $this->userModel->find($id);
        if (!$user) {
            return redirect()->to('/admin/users')->with('error', 'Pengguna tidak ditemukan.');
        }

        // Mode Demo: larang perubahan password, username, role, atau penonaktifan Administrator utama (ID #1).
        if (\App\Libraries\DemoMode::isProtectedPrimaryAdmin($user)) {
            $incomingPassword = trim((string) $this->request->getPost('password'));
            $incomingUsername = trim((string) $this->request->getPost('username'));
            $incomingRole     = trim((string) $this->request->getPost('role'));
            $incomingActive   = $this->request->getPost('is_active') ? 1 : 0;

            if (
                $incomingPassword !== ''
                || ($incomingUsername !== '' && strtolower($incomingUsername) !== strtolower((string) $user->username))
                || ($incomingRole !== '' && $incomingRole !== 'admin')
                || $incomingActive !== 1
            ) {
                return redirect()->back()->withInput()->with(
                    'error',
                    'Mode Demo: Akun Administrator utama dilindungi. Kata sandi, username, role, dan status aktif tidak dapat diubah.'
                );
            }
        }

        $rules = $this->resolveUserValidationRules((int) $id);
        if ($this->request->getPost('password')) {
            $rules['password'] = 'min_length[6]';
        } else {
            unset($rules['password']);
        }

        if (!$this->validate($rules, $this->userModel->getValidationMessages())) {
            return $this->respondUserValidationErrors($this->validator->getErrors());
        }

        $data = $this->request->getPost();
        unset($data['auth_version'], $data['cred_version'], $data['cred_grace_until']);
        $data['id']        = (int) $id;
        $data['is_active'] = $this->request->getPost('is_active') ? 1 : 0;

        $nullableFields = ['birthdate', 'birthplace', 'registration_number', 'ssn', 'email'];
        foreach ($nullableFields as $field) {
            if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
                $data[$field] = null;
            } else {
                $data[$field] = trim((string) $data[$field]);
            }
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        if (\App\Libraries\DemoMode::isProtectedPrimaryAdmin($user)) {
            unset($data['password']);
            $data['username']  = (string) $user->username;
            $data['role']      = 'admin';
            $data['is_active'] = 1;
        }

        // Larang perubahan role siswa ke role mana pun selagi masih "Sedang Mengerjakan"
        // (test_attempts.status IN (1, 2) — kriteria pie chart DashboardController).
        $incomingRole = (string) ($data['role'] ?? $user->role);
        if ($user->role === 'siswa' && $incomingRole !== 'siswa' && UserAuthState::isStudentTakingExam((int) $id)) {
            return redirect()->back()->withInput()->with('error', 'Tidak dapat mengubah role siswa yang sedang mengerjakan ujian.');
        }

        $nowTs        = time();
        $wasInactive  = (int) ($user->is_active ?? 1) !== 1;
        $nowActive    = (int) ($data['is_active'] ?? 0) === 1;
        if ($wasInactive && $nowActive) {
            $data['unbanned_at'] = date('Y-m-d H:i:s', $nowTs);
        }
        $changeType = SessionInvalidation::classifyUserUpdate($user, $data);

        if ($changeType === SessionInvalidation::CHANGE_IMMEDIATE_REVOKE) {
            $data['auth_version']     = SessionInvalidation::normalizeVersion($user->auth_version ?? 1) + 1;
            $data['cred_grace_until'] = null;
        } elseif ($changeType === SessionInvalidation::CHANGE_STUDENT_GRACE) {
            $data['cred_version']     = SessionInvalidation::normalizeVersion($user->cred_version ?? 1) + 1;
            $data['cred_grace_until'] = date('Y-m-d H:i:s', $nowTs + SessionInvalidation::STUDENT_GRACE_SECONDS);
        }

        $updated = false;
        $dupErrors = [];
        try {
            $updated = (bool) $this->userModel->update($id, $data);
        } catch (\Throwable $e) {
            $dupErrors = $this->extractDuplicateErrors($e);
            if ($dupErrors === []) {
                throw $e;
            }
        }
        if ($dupErrors !== []) {
            return $this->respondUserValidationErrors($dupErrors);
        }
        if (!$updated) {
            $dbErr = $this->extractDbDuplicateErrors();
            if ($dbErr !== []) {
                return $this->respondUserValidationErrors($dbErr);
            }
            $modelErrors = $this->userModel->errors();
            if (!empty($modelErrors)) {
                return $this->respondUserValidationErrors($modelErrors);
            }
        }

        if ($updated) {
            // Update groups
            $newGroups = $this->request->getPost('groups') ?? [];
            $oldGroups = array_column($this->groupModel->getUserGroups($id), 'id');

            // Add new groups
            $toAdd = array_diff($newGroups, $oldGroups);
            foreach ($toAdd as $groupId) {
                $this->groupModel->addUserToGroup($id, $groupId);
            }

            // Remove old groups
            $toRemove = array_diff($oldGroups, $newGroups);
            foreach ($toRemove as $groupId) {
                $this->groupModel->removeUserFromGroup($id, $groupId);
            }

            $this->activityLog->log('update', session('user_id'), 'user', $id, "Mengupdate pengguna: {$user->username}");

            $updatedUser = $this->userModel->find($id);
            if ($updatedUser) {
                $newState = UserAuthState::fromUserRow($updatedUser);

                if ($changeType === SessionInvalidation::CHANGE_IMMEDIATE_REVOKE) {
                    UserAuthState::revokeImmediatelyInRedis(
                        (int) $id,
                        $newState,
                        false,
                        'Informasi akun atau hak akses Anda telah diperbarui. Silakan login kembali.'
                    );

                    // Bila admin mengubah kredensial/akses miliknya sendiri, putus juga sesi tab ini seketika.
                    if ((int) $id === (int) session('user_id')) {
                        session()->destroy();
                        return redirect()->to('/login')->with('success', 'Informasi akun Anda telah diperbarui. Silakan login kembali.');
                    }
                } elseif ($changeType === SessionInvalidation::CHANGE_STUDENT_GRACE) {
                    UserAuthState::notifyStudentGraceInRedis((int) $id, $newState, $nowTs);
                } elseif ($changeType === SessionInvalidation::CHANGE_REFRESH_ONLY) {
                    UserAuthState::writeCache((int) $id, $newState);
                }

                // Jika akun sebelumnya nonaktif/ter-ban lalu diaktifkan via Edit User,
                // bersihkan sentinel 'BANNED' & idle revocation di Redis agar sinkron.
                if ($wasInactive && $nowActive) {
                    try {
                        $redis = \App\Libraries\RedisClient::getInstance();
                        if ($redis) {
                            if ($redis->get("user_login_token:{$id}") === 'BANNED') {
                                $redis->del("user_login_token:{$id}");
                                $redis->del(\App\Libraries\SessionTakeover::deviceKey((int) $id));
                            }
                            $redis->del("ban_signal:{$id}");
                            $idleState = \App\Libraries\StudentIdleSession::readState($redis, (int) $id);
                            if (is_array($idleState) && ($idleState['revocation_reason'] ?? '') === 'banned') {
                                $redis->del(\App\Libraries\StudentIdleSession::idleKey((int) $id));
                            }
                        }
                    } catch (\Throwable $e) {
                        log_message('warning', 'UserController::update Redis unban sync warning: ' . $e->getMessage());
                    }
                }
            }

            return redirect()->to('/admin/users')->with('success', 'Pengguna berhasil diperbarui.');
        }

        return redirect()->back()->withInput()->with('error', 'Gagal memperbarui pengguna.');
    }

    public function delete($id)
    {
        $user = $this->userModel->find($id);
        if (!$user) {
            return redirect()->back()->with('error', 'Pengguna tidak ditemukan.');
        }

        // Prevent deleting self, protected demo admin, or other admins (role-independent protection)
        if (\App\Libraries\DemoMode::isProtectedPrimaryAdmin($user)) {
            return redirect()->back()->with('error', 'Mode Demo: Akun Administrator utama tidak dapat dihapus.');
        }
        if ($id == session('user_id') || $user->role === 'admin') {
            return redirect()->back()->with('error', 'Anda tidak dapat menghapus akun ini.');
        }

        // Clean up user pointers/relations before soft deleting
        $this->userModel->cleanPointers($id);

        if ($this->userModel->delete($id)) {
            UserAuthState::revokeImmediatelyInRedis(
                (int) $id,
                [
                    'auth_version'        => PHP_INT_MAX,
                    'cred_version'        => PHP_INT_MAX,
                    'cred_grace_until_ts' => null,
                    'is_active'           => 0,
                    'role'                => '',
                ],
                false,
                'Akun Anda telah dihapus oleh Administrator.'
            );
            $this->activityLog->log('delete', session('user_id'), 'user', $id, "Menghapus pengguna: {$user->username}");
            return redirect()->to('/admin/users')->with('success', 'Pengguna berhasil dihapus.');
        }

        return redirect()->back()->with('error', 'Gagal menghapus pengguna.');
    }

    public function bulkDelete()
    {
        $userIds = $this->request->getPost('user_ids');
        
        if (empty($userIds) || !is_array($userIds)) {
            return redirect()->back()->with('error', 'Tidak ada pengguna yang dipilih untuk dihapus.');
        }

        $successCount = 0;
        $skipCount = 0;

        foreach ($userIds as $id) {
            $user = $this->userModel->find($id);
            if (!$user) {
                continue;
            }

            // Prevent deleting self, protected demo admin, or other admins (role-independent protection)
            if (\App\Libraries\DemoMode::isProtectedPrimaryAdmin($user) || $id == session('user_id') || $user->role === 'admin') {
                $skipCount++;
                continue;
            }

            // Clean up user pointers/relations before soft deleting
            $this->userModel->cleanPointers($id);

            if ($this->userModel->delete($id)) {
                UserAuthState::revokeImmediatelyInRedis(
                    (int) $id,
                    [
                        'auth_version'        => PHP_INT_MAX,
                        'cred_version'        => PHP_INT_MAX,
                        'cred_grace_until_ts' => null,
                        'is_active'           => 0,
                        'role'                => '',
                    ],
                    false,
                    'Akun Anda telah dihapus oleh Administrator.'
                );
                $this->activityLog->log('delete', session('user_id'), 'user', $id, "Menghapus pengguna (bulk): {$user->username}");
                $successCount++;
            }
        }

        $msg = "Berhasil menghapus $successCount pengguna.";
        if ($skipCount > 0) {
            $msg .= " ($skipCount pengguna dilewati demi keamanan).";
        }

        if ($successCount > 0) {
            return redirect()->to('/admin/users')->with('success', $msg);
        } else {
            return redirect()->to('/admin/users')->with('error', 'Gagal menghapus pengguna. Pastikan Anda tidak memilih akun Anda sendiri.');
        }
    }
    public function unlock($id)
    {
        $user = $this->userModel->find($id);
        if (!$user) {
            return redirect()->back()->with('error', 'Pengguna tidak ditemukan.');
        }

        $this->userModel->resetLoginAttempts($id);

        $this->clearUserIpLockout((int) $id, (string) $user->username);

        $this->activityLog->log('unlock', session('user_id'), 'user', $id, "Membuka kunci akun: {$user->username}");
        
        return redirect()->back()->with('success', 'Akun berhasil dibuka kuncinya.');
    }

    /**
     * 1-Click Admin Quick Password Reset for non-admin users.
     * Generates a readable random password, hashes it one-way, preserves the 10-minute
     * exam grace window for active students, unlocks any lockout, and returns the
     * one-time plaintext password in JSON so Admin can copy/share it immediately.
     */
    public function quickResetPassword($id)
    {
        $uid  = (int) $id;
        $user = $this->userModel->find($uid);
        if (! $user) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setJSON([
                'status'    => 'error',
                'message'   => 'Pengguna tidak ditemukan.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        if ($uid === 1 || $user->role === 'admin') {
            return $this->response->setStatusCode(403)->setHeader('Cache-Control', 'no-store')->setJSON([
                'status'    => 'error',
                'message'   => 'Reset sandi cepat tidak diizinkan untuk akun Administrator.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $plainPassword = PasswordGenerator::generate([
            'pattern' => (string) ($this->request->getPost('pw_pattern') ?: PasswordGenerator::PATTERN_LETTERS_DIGITS),
            'length'  => (int) ($this->request->getPost('pw_length') ?: 6),
            'prefix'  => (string) ($this->request->getPost('pw_prefix') ?? ''),
        ]);

        $pwHash = $this->userModel->hashPasswordManually($plainPassword);
        $nowTs  = time();
        $isActive = (int) ($user->is_active ?? 0) === 1;

        $updateRow = [
            'password'       => $pwHash,
            'login_attempts' => 0,
            'locked_until'   => null,
            'updated_at'     => date('Y-m-d H:i:s', $nowTs),
        ];

        if ($user->role === 'siswa') {
            $updateRow['cred_version']     = SessionInvalidation::normalizeVersion($user->cred_version ?? 1) + 1;
            $updateRow['cred_grace_until'] = $isActive
                ? date('Y-m-d H:i:s', $nowTs + SessionInvalidation::STUDENT_GRACE_SECONDS)
                : null;
        } else {
            $updateRow['auth_version']     = SessionInvalidation::normalizeVersion($user->auth_version ?? 1) + 1;
            $updateRow['cred_grace_until'] = null;
        }

        $saved = $this->userModel->builder()->where('id', $uid)->update($updateRow);
        if (! $saved) {
            return $this->response->setStatusCode(500)->setHeader('Cache-Control', 'no-store')->setJSON([
                'status'    => 'error',
                'message'   => 'Gagal memperbarui kata sandi pengguna.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $this->clearUserIpLockout($uid, (string) $user->username);

        $freshUser = $this->userModel->find($uid);
        if ($freshUser) {
            $newState = UserAuthState::fromUserRow($freshUser);
            if ($user->role === 'siswa') {
                if ($isActive) {
                    UserAuthState::notifyStudentGraceInRedis($uid, $newState, $nowTs);
                } else {
                    UserAuthState::writeCache($uid, $newState);
                }
            } else {
                UserAuthState::revokeImmediatelyInRedis(
                    $uid,
                    $newState,
                    false,
                    'Kata sandi akun Anda telah direset oleh Administrator. Silakan login kembali.'
                );
            }
        }

        $this->activityLog->log(
            'reset_password',
            session('user_id'),
            'user',
            $uid,
            "Reset sandi cepat: {$user->username}"
        );

        return $this->response->setStatusCode(200)->setHeader('Cache-Control', 'no-store')->setJSON([
            'status'       => 'ok',
            'username'     => (string) $user->username,
            'full_name'    => trim(($user->firstname ?? '') . ' ' . ($user->lastname ?? '')),
            'role'         => (string) $user->role,
            'new_password' => $plainPassword,
            'csrf_hash'    => csrf_hash(),
        ]);
    }

    /**
     * Controlled Bulk Random Password Generator + Owner-Bound `.xlsx` Credential Export.
     * Supports scope: `group` (by class group), `selected` (checked user IDs), or `all_siswa`.
     */
    public function bulkGeneratePasswords()
    {
        @set_time_limit(180);

        $scope   = trim((string) $this->request->getPost('scope'));
        $pwOpts  = PasswordGenerator::normalizeOptions([
            'pattern' => $this->request->getPost('pw_pattern'),
            'length'  => $this->request->getPost('pw_length'),
            'prefix'  => $this->request->getPost('pw_prefix'),
        ]);

        $query = $this->userModel
            ->where('users.role !=', 'admin')
            ->where('users.id !=', 1)
            ->where('users.is_active', 1);

        if ($scope === 'group') {
            $groupId = (int) $this->request->getPost('group_id');
            if ($groupId < 1 || ! $this->groupModel->find($groupId)) {
                return $this->response->setStatusCode(422)->setHeader('Cache-Control', 'no-store')->setJSON([
                    'status'    => 'error',
                    'message'   => 'Pilih Grup / Kelas yang valid terlebih dahulu.',
                    'csrf_hash' => csrf_hash(),
                ]);
            }
            $targets = $query->select('users.*')
                ->join('user_groups', 'user_groups.user_id = users.id')
                ->where('user_groups.group_id', $groupId)
                ->orderBy('users.username', 'ASC')
                ->findAll();
        } elseif ($scope === 'selected') {
            $rawIds  = $this->request->getPost('user_ids');
            $idList  = is_array($rawIds) ? $rawIds : explode(',', (string) $rawIds);
            $userIds = array_values(array_unique(array_filter(array_map('intval', $idList), static fn ($v) => $v > 1)));
            if ($userIds === []) {
                return $this->response->setStatusCode(422)->setHeader('Cache-Control', 'no-store')->setJSON([
                    'status'    => 'error',
                    'message'   => 'Pilih minimal satu pengguna non-admin pada tabel.',
                    'csrf_hash' => csrf_hash(),
                ]);
            }
            $targets = $query->whereIn('users.id', $userIds)
                ->orderBy('users.username', 'ASC')
                ->findAll();
        } elseif ($scope === 'all_siswa') {
            $targets = $query->where('users.role', 'siswa')
                ->orderBy('users.username', 'ASC')
                ->findAll();
        } else {
            return $this->response->setStatusCode(422)->setHeader('Cache-Control', 'no-store')->setJSON([
                'status'    => 'error',
                'message'   => 'Cakupan generate kata sandi tidak dikenali.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        if ($targets === []) {
            return $this->response->setStatusCode(422)->setHeader('Cache-Control', 'no-store')->setJSON([
                'status'    => 'error',
                'message'   => 'Tidak ditemukan akun aktif pada cakupan yang dipilih.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $targetIds = array_map(static fn ($u) => (int) $u->id, $targets);
        $groupMap  = [];
        foreach ($this->groupModel->getUsersGroups($targetIds) as $gRow) {
            $groupMap[(int) $gRow->user_id][] = (string) $gRow->name;
        }

        $useFastBatchHash = count($targets) > 40;
        $nowTs            = time();
        $nowSql           = date('Y-m-d H:i:s', $nowTs);
        $graceSql         = date('Y-m-d H:i:s', $nowTs + SessionInvalidation::STUDENT_GRACE_SECONDS);
        $preparedUpdates  = [];
        $exportedRows     = [];

        foreach ($targets as $u) {
            $uid   = (int) $u->id;
            $plain = PasswordGenerator::generate($pwOpts);
            $hash  = $useFastBatchHash
                ? $this->hashPasswordFastBatch($plain)
                : $this->userModel->hashPasswordManually($plain);

            if ($u->role === 'siswa') {
                $newCredVer = SessionInvalidation::normalizeVersion($u->cred_version ?? 1) + 1;
                $preparedUpdates[] = [
                    'uid'      => $uid,
                    'username' => (string) $u->username,
                    'role'     => 'siswa',
                    'db'       => [
                        'password'         => $hash,
                        'cred_version'     => $newCredVer,
                        'cred_grace_until' => $graceSql,
                        'login_attempts'   => 0,
                        'locked_until'     => null,
                        'updated_at'       => $nowSql,
                    ],
                    'state'    => [
                        'auth_version'        => SessionInvalidation::normalizeVersion($u->auth_version ?? 1),
                        'cred_version'        => $newCredVer,
                        'cred_grace_until_ts' => $nowTs + SessionInvalidation::STUDENT_GRACE_SECONDS,
                        'is_active'           => 1,
                        'role'                => 'siswa',
                    ],
                ];
            } else {
                $newAuthVer = SessionInvalidation::normalizeVersion($u->auth_version ?? 1) + 1;
                $preparedUpdates[] = [
                    'uid'      => $uid,
                    'username' => (string) $u->username,
                    'role'     => (string) $u->role,
                    'db'       => [
                        'password'         => $hash,
                        'auth_version'     => $newAuthVer,
                        'cred_grace_until' => null,
                        'login_attempts'   => 0,
                        'locked_until'     => null,
                        'updated_at'       => $nowSql,
                    ],
                    'state'    => [
                        'auth_version'        => $newAuthVer,
                        'cred_version'        => SessionInvalidation::normalizeVersion($u->cred_version ?? 1),
                        'cred_grace_until_ts' => null,
                        'is_active'           => 1,
                        'role'                => (string) $u->role,
                    ],
                ];
            }

            $exportedRows[] = [
                'username'  => (string) $u->username,
                'password'  => $plain,
                'firstname' => (string) ($u->firstname ?? $u->username),
                'lastname'  => (string) ($u->lastname ?? ''),
                'email'     => (string) ($u->email ?? ''),
                'group'     => implode(', ', $groupMap[$uid] ?? []),
            ];
        }

        $ownerId = (int) session('user_id');
        $db      = \Config\Database::connect();
        $token   = null;

        $db->transBegin();
        try {
            foreach ($preparedUpdates as $item) {
                $ok = $db->table('users')->where('id', $item['uid'])->update($item['db']);
                if (!$ok) {
                    throw new \RuntimeException('Gagal memperbarui akun #' . $item['uid']);
                }
            }
            // Buat berkas .xlsx SEBELUM commit agar perubahan DB tidak pernah permanen tanpa file daftar sandi.
            $token = CredentialSheetExporter::saveForOwner($ownerId, $exportedRows, 'bulk');
            if (!$db->transCommit()) {
                throw new \RuntimeException('Gagal commit transaksi generate sandi massal.');
            }
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'bulkGeneratePasswords aborted: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setHeader('Cache-Control', 'no-store')->setJSON([
                'status'    => 'error',
                'message'   => 'Gagal menyelesaikan generate sandi massal. Tidak ada sandi yang diubah.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        foreach ($preparedUpdates as $item) {
            if ($item['role'] === 'siswa') {
                UserAuthState::notifyStudentGraceInRedis($item['uid'], $item['state'], $nowTs);
            } else {
                UserAuthState::revokeImmediatelyInRedis(
                    $item['uid'],
                    $item['state'],
                    false,
                    'Kata sandi akun Anda telah diperbarui oleh Administrator. Silakan login kembali.'
                );
            }
            $this->clearUserIpLockout($item['uid'], $item['username']);
        }

        $this->activityLog->log(
            'bulk_reset_password',
            $ownerId,
            'user',
            null,
            'Generate sandi terkontrol untuk ' . count($exportedRows) . " akun (cakupan: {$scope})"
        );

        return $this->response->setStatusCode(200)->setHeader('Cache-Control', 'no-store')->setJSON([
            'status'       => 'ok',
            'count'        => count($exportedRows),
            'token'        => $token,
            'download_url' => base_url('/admin/users/credential-export/' . $token),
            'print_url'    => base_url('/admin/users/print-cards'),
            'csrf_hash'    => csrf_hash(),
        ]);
    }

    /**
     * Download an owner-bound `.xlsx` credential sheet generated within the last 15 minutes.
     */
    public function downloadCredentialExport(string $token = '')
    {
        $ownerId  = (int) session('user_id');
        $filePath = CredentialSheetExporter::resolveForOwner($ownerId, $token);

        if ($filePath === null) {
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setJSON([
                    'status'  => 'error',
                    'message' => 'Berkas daftar sandi sudah kedaluwarsa (batas 15 menit) atau tidak ditemukan.',
                ]);
            }

            return redirect()->to('/admin/users')->with(
                'error',
                'Berkas daftar sandi sudah kedaluwarsa (batas 15 menit) atau tidak ditemukan. Silakan generate ulang.'
            );
        }

        $filename = 'Daftar_Sandi_Kartu_Peserta_' . date('Ymd_His') . '.xlsx';

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0')
            ->setBody((string) file_get_contents($filePath));
    }

    private function clearUserIpLockout(int $userId, string $username): void
    {
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $failedIp = $redis->get("last_failed_login_ip:{$userId}");
                if ($failedIp) {
                    \App\Libraries\LoginThrottle::clearForPair((string) $failedIp, $username);
                    $redis->del("last_failed_login_ip:{$userId}");
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'Failed to clear pair rate limit for user ' . $username . ': ' . $e->getMessage());
        }
    }

    private function hashPasswordFastBatch(string $plain): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($plain, PASSWORD_ARGON2ID, [
                'memory_cost' => 19456,
                'time_cost'   => 2,
                'threads'     => 1,
            ]);
        }

        return password_hash($plain, PASSWORD_DEFAULT, ['cost' => 10]);
    }

    public function template()
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Headers
        $sheet->setCellValue('A1', 'Username');
        $sheet->setCellValue('B1', 'Password');
        $sheet->setCellValue('C1', 'Nama Depan');
        $sheet->setCellValue('D1', 'Nama Belakang');
        $sheet->setCellValue('E1', 'Email');
        $sheet->setCellValue('F1', 'GROUP');

        // Styles
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2EFDA']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ];
        $sheet->getStyle('A1:F1')->applyFromArray($headerStyle);
        
        // Auto-size columns
        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $filename = 'Template_Import_Siswa.xlsx';
        
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="'. $filename .'"');
        header('Cache-Control: max-age=0');
        
        $writer->save('php://output');
        exit();
    }

    public function import()
    {
        try {
            $rawGroupId = trim((string) ($this->request->getPost('group_id') ?? ''));
            $groupId    = 0;

            if ($rawGroupId === 'new') {
                $newGroupName = trim((string) ($this->request->getPost('new_group_name') ?? ''));
                if ($newGroupName === '') {
                    throw new \App\Libraries\Import\ImportFailure('Nama grup baru wajib diisi saat memilih "+ Buat Grup / Kelas Baru".');
                }
                try {
                    $resolved = $this->groupModel->findOrCreateByName($newGroupName);
                } catch (\InvalidArgumentException $e) {
                    throw new \App\Libraries\Import\ImportFailure($e->getMessage());
                }
                $groupId = (int) $resolved['id'];
                if ($resolved['created']) {
                    $this->activityLog->log('create', session('user_id'), 'group', $groupId, "Membuat grup baru saat impor siswa: {$resolved['name']}");
                } elseif ($resolved['reactivated']) {
                    $this->activityLog->log('update', session('user_id'), 'group', $groupId, "Mengaktifkan kembali grup saat impor siswa: {$resolved['name']}");
                }
            } elseif ($rawGroupId !== '') {
                $groupId = (int) $rawGroupId;
                if ($groupId > 0 && !$this->groupModel->find($groupId)) {
                    throw new \App\Libraries\Import\ImportFailure('Grup tujuan tidak ditemukan.');
                }
            }

            $job = \App\Libraries\Import\ImportUpload::enqueue(
                'students', (int) session('user_id'), $this->request->getFile('excel_file'),
                ['group_id' => $groupId], (string) $this->request->getPost('import_request_id')
            );
            return $this->response->setStatusCode(202)->setHeader('Cache-Control', 'no-store')->setJSON($job);
        } catch (\Throwable $error) { return ImportController::error($error); }
    }

    /**
     * Aksi massal: masukkan pengguna terpilih ke grup yang ada atau buat grup baru inline.
     * Mendukung mode `add` (default: tambahkan ke grup) dan `replace` (ganti grup lama).
     */
    public function bulkAssignGroup()
    {
        $rawIds = $this->request->getPost('user_ids');
        if (!is_array($rawIds)) {
            $rawIds = $rawIds !== null && $rawIds !== '' ? [$rawIds] : [];
        }
        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $rawIds),
            static fn (int $uid): bool => $uid > 0
        )));

        if ($userIds === []) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'     => 'error',
                'message'    => 'Pilih minimal satu pengguna terlebih dahulu.',
                'csrf_token' => csrf_hash(),
            ]);
        }

        $mode = strtolower(trim((string) ($this->request->getPost('mode') ?? 'add')));
        if (!in_array($mode, ['add', 'replace'], true)) {
            $mode = 'add';
        }

        $rawGroupId   = trim((string) ($this->request->getPost('group_id') ?? ''));
        $newGroupName = trim((string) ($this->request->getPost('new_group_name') ?? ''));
        $targetGroup  = null;
        $createdGroup = false;

        if ($rawGroupId === 'new') {
            try {
                $resolved     = $this->groupModel->findOrCreateByName($newGroupName);
                $targetGroup  = (object) ['id' => $resolved['id'], 'name' => $resolved['name']];
                $createdGroup = $resolved['created'];
                if ($resolved['created']) {
                    $this->activityLog->log('create', session('user_id'), 'group', $resolved['id'], "Membuat grup baru via aksi massal: {$resolved['name']}");
                } elseif ($resolved['reactivated']) {
                    $this->activityLog->log('update', session('user_id'), 'group', $resolved['id'], "Mengaktifkan kembali grup via aksi massal: {$resolved['name']}");
                }
            } catch (\InvalidArgumentException $e) {
                return $this->response->setStatusCode(422)->setJSON([
                    'status'     => 'error',
                    'message'    => $e->getMessage(),
                    'csrf_token' => csrf_hash(),
                ]);
            }
        } elseif ($rawGroupId !== '' && ctype_digit($rawGroupId) && (int) $rawGroupId > 0) {
            $found = $this->groupModel->find((int) $rawGroupId);
            if ($found) {
                $targetGroup = $found;
            }
        }

        if (!$targetGroup) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'     => 'error',
                'message'    => 'Pilih grup tujuan atau buat grup baru terlebih dahulu.',
                'csrf_token' => csrf_hash(),
            ]);
        }

        $validUsers = $this->userModel->select('id')->whereIn('id', $userIds)->findAll();
        $validIds   = array_map(static fn ($u): int => (int) $u->id, $validUsers);
        if ($validIds === []) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'     => 'error',
                'message'    => 'Pengguna yang dipilih tidak ditemukan.',
                'csrf_token' => csrf_hash(),
            ]);
        }

        $targetGroupId = (int) $targetGroup->id;
        $db            = \Config\Database::connect();
        $db->transStart();
        if ($mode === 'replace') {
            $db->table('user_groups')->whereIn('user_id', $validIds)->delete();
        }
        foreach ($validIds as $uid) {
            $this->groupModel->addUserToGroup($uid, $targetGroupId);
        }
        $db->transComplete();

        if (!$db->transStatus()) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'message'    => 'Gagal menyimpan keanggotaan grup pengguna.',
                'csrf_token' => csrf_hash(),
            ]);
        }

        try {
            $cache = service('cache');
            foreach ($validIds as $uid) {
                $cache->delete("student_dashboard_tests_{$uid}");
            }
        } catch (\Throwable $e) {
            // Best-effort cache invalidation
        }

        $count     = count($validIds);
        $modeLabel = $mode === 'replace' ? 'mengganti grup lama ke' : 'menambahkan ke';
        $this->activityLog->log(
            'bulk_assign_group',
            session('user_id'),
            'group',
            $targetGroupId,
            "Aksi massal: {$modeLabel} grup \"{$targetGroup->name}\" untuk {$count} pengguna"
        );

        $suffix = $createdGroup ? ' (grup baru otomatis dibuat)' : '';
        return $this->response->setJSON([
            'status'         => 'success',
            'assigned_count' => $count,
            'group'          => ['id' => $targetGroupId, 'name' => (string) $targetGroup->name],
            'created_group'  => $createdGroup,
            'mode'           => $mode,
            'message'        => "{$count} pengguna berhasil dimasukkan ke grup \"{$targetGroup->name}\"{$suffix}.",
            'csrf_token'     => csrf_hash(),
        ]);
    }

    /** Legacy URL is now read-only: no parsing, hashing, or database writes. */
    public function importBatch()
    {
        $json = $this->request->getJSON(true);
        return (new ImportController())->status((string) ($json['job_id'] ?? ''));
    }

    public function printCardsIndex()
    {
        $settingModel  = new \App\Models\SettingModel();
        $appName       = trim((string) $settingModel->getValue('app_name', 'CBT-MF'));
        $siteAuthor    = trim((string) $settingModel->getValue('site_author', ''));
        $rawSchool     = trim((string) $settingModel->getValue('school_name', ''));
        $defaultSchool = $rawSchool !== '' ? $rawSchool : ($siteAuthor !== '' ? $siteAuthor : $appName);

        $yearNow       = (int) date('Y');
        $academicYear  = ((int) date('n') >= 7)
            ? ($yearNow . '/' . ($yearNow + 1))
            : (($yearNow - 1) . '/' . $yearNow);

        $data = [
            'title'         => 'Cetak Kartu Peserta Ujian',
            'groups'        => $this->groupModel->where('is_active', 1)->orderBy('name', 'ASC')->findAll(),
            'defaultSchool' => $defaultSchool,
            'appName'       => $appName,
            'appLogo'       => (string) $settingModel->getValue('app_logo', ''),
            'academicYear'  => 'Tahun Pelajaran ' . $academicYear,
        ];
        return view('admin/users/print_cards_form', $data);
    }

    public function printCardsProcess()
    {
        $file = $this->request->getFile('excel_file');

        if (!$file || !$file->isValid() || $file->hasMoved()) {
            return redirect()->back()->with('error', 'File tidak valid atau gagal diunggah.');
        }

        $fileMime = $file->getMimeType();
        $allowedMimes = [
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/wps-office.xls',
            'application/wps-office.xlsx'
        ];
        
        $ext = strtolower($file->getClientExtension());
        if (!in_array($ext, ['xls', 'xlsx']) || !in_array($fileMime, $allowedMimes)) {
            return redirect()->back()->with('error', 'Format file harus .xls atau .xlsx');
        }

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getTempName());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, false);
            $spreadsheet->disconnectWorksheets();

            // Extract header (row 0) to detect optional GROUP/Kelas & RUANG/Sesi columns
            $headerRow = array_shift($rows) ?? [];
            $groupColIndex = 5;
            $roomColIndex  = null;
            foreach ($headerRow as $colIdx => $headerLabel) {
                $idx = (int) $colIdx;
                if ($idx < 5) {
                    continue;
                }
                $labelStr = (string) $headerLabel;
                if (\App\Libraries\Import\StudentImporter::isGroupHeader($labelStr)) {
                    $groupColIndex = $idx;
                } else {
                    $normHeader = mb_strtolower(trim($labelStr, " \t\r\n\"'"), 'UTF-8');
                    if ($roomColIndex === null && in_array($normHeader, ['ruang', 'ruangan', 'room', 'ruang ujian', 'sesi', 'ruang / sesi', 'ruang/sesi'], true)) {
                        $roomColIndex = $idx;
                    }
                }
            }

            $defaultRoom = mb_substr(trim((string) $this->request->getPost('default_room')), 0, 60);

            $students = [];
            $groupSet = [];
            foreach ($rows as $row) {
                $username  = trim((string) ($row[0] ?? ''));
                $password  = trim((string) ($row[1] ?? ''));
                $firstname = trim((string) ($row[2] ?? ''));
                $lastname  = trim((string) ($row[3] ?? ''));
                $rawGroup  = trim((string) ($row[$groupColIndex] ?? ''));
                $groupName = implode(', ', \App\Libraries\Import\StudentImporter::parseGroupNames($rawGroup));
                $rowRoom   = $roomColIndex !== null ? mb_substr(trim((string) ($row[$roomColIndex] ?? '')), 0, 60) : '';

                if ($username === '' || $password === '' || $firstname === '') {
                    continue; // Skip invalid row
                }

                if ($groupName !== '') {
                    $groupSet[$groupName] = true;
                }

                $students[] = [
                    'username' => $username,
                    'password' => $password,
                    'name'     => (string) preg_replace('/\s+/u', ' ', trim($firstname . ' ' . $lastname)),
                    'group'    => $groupName,
                    'room'     => $rowRoom !== '' ? $rowRoom : $defaultRoom,
                ];
            }

            if (empty($students)) {
                return redirect()->back()->with('error', 'Tidak ada data siswa yang valid di dalam file Excel.');
            }

            $availableGroups = array_keys($groupSet);
            natcasesort($availableGroups);
            $availableGroups = array_values($availableGroups);

            $settingModel  = new \App\Models\SettingModel();
            $appName       = trim((string) $settingModel->getValue('app_name', 'CBT-MF'));
            $siteAuthor    = trim((string) $settingModel->getValue('site_author', ''));
            $savedSchool   = trim((string) $settingModel->getValue('school_name', ''));
            $fallbackSch   = $savedSchool !== '' ? $savedSchool : ($siteAuthor !== '' ? $siteAuthor : $appName);

            $yearNow       = (int) date('Y');
            $defaultPeriod = 'Tahun Pelajaran ' . (((int) date('n') >= 7) ? ($yearNow . '/' . ($yearNow + 1)) : (($yearNow - 1) . '/' . $yearNow));

            $schoolName    = mb_substr(trim((string) $this->request->getPost('school_name')), 0, 120) ?: $fallbackSch;
            $cardTitle     = mb_substr(trim((string) $this->request->getPost('card_title')), 0, 80) ?: 'KARTU PESERTA UJIAN';
            $examSubtitle  = mb_substr(trim((string) $this->request->getPost('exam_subtitle')), 0, 100);
            $academicYear  = mb_substr(trim((string) $this->request->getPost('academic_year')), 0, 60);
            if ($examSubtitle === '' && $academicYear === '') {
                $academicYear = $defaultPeriod;
            }

            $signerRole    = mb_substr(trim((string) $this->request->getPost('signer_role')), 0, 60) ?: 'Ketua Panitia Ujian';
            $signerName    = mb_substr(trim((string) $this->request->getPost('signer_name')), 0, 80);
            $signerId      = mb_substr(trim((string) $this->request->getPost('signer_id')), 0, 50);

            $rawTheme      = (string) $this->request->getPost('card_theme');
            $cardTheme     = in_array($rawTheme, ['emerald', 'navy', 'mono'], true) ? $rawTheme : 'emerald';
            $rawDensity    = (int) ($this->request->getPost('grid_density') ?: 8);
            $gridDensity   = $rawDensity === 10 ? 10 : 8;
            $showPhoto     = $this->request->getPost('show_photo') !== '0';
            $showCutlines  = $this->request->getPost('show_cutlines') !== '0';

            $data = [
                'students'        => $students,
                'availableGroups' => $availableGroups,
                'appName'         => $appName,
                'schoolName'      => $schoolName,
                'appLogo'         => (string) $settingModel->getValue('app_logo', ''),
                'cardTitle'       => $cardTitle,
                'examSubtitle'    => $examSubtitle,
                'academicYear'    => $academicYear,
                'signerRole'      => $signerRole,
                'signerName'      => $signerName,
                'signerId'        => $signerId,
                'cardTheme'       => $cardTheme,
                'gridDensity'     => $gridDensity,
                'showPhoto'       => $showPhoto,
                'showCutlines'    => $showCutlines,
            ];

            return view('admin/users/print_cards_layout', $data);

        } catch (\Exception $e) {
            log_message('error', '[PrintCards] ' . $e->getMessage());
            return redirect()->back()->with('error', 'Terjadi kesalahan saat membaca file Excel.');
        }
    }

    /**
     * Resolve UserModel validation rules with optional {id} substitution for updates.
     */
    private function resolveUserValidationRules(?int $ignoreId = null): array
    {
        $rules = $this->userModel->getValidationRules();
        if ($ignoreId !== null) {
            foreach ($rules as $field => $rule) {
                $rules[$field] = str_replace('{id}', (string) $ignoreId, (string) $rule);
            }
        }
        return $rules;
    }

    /**
     * Return validation errors as 422 JSON for XHR/JSON callers or redirect with input for forms.
     */
    private function respondUserValidationErrors(array $errors)
    {
        if (
            $this->request->isAJAX()
            || str_contains(strtolower($this->request->getHeaderLine('Accept')), 'application/json')
        ) {
            return $this->response->setStatusCode(422)->setJSON([
                'status' => 'error',
                'errors' => $errors,
            ]);
        }

        return redirect()->back()->withInput()->with('errors', $errors);
    }

    /**
     * Map a caught DB duplicate-key exception (1062) to user-facing field error messages.
     */
    private function extractDuplicateErrors(\Throwable $e): array
    {
        $code    = (int) $e->getCode();
        $message = $e->getMessage();

        return $this->mapDuplicateKeyError($code, $message);
    }

    /**
     * Inspect the latest DB driver error when DBDebug is disabled and insert/update returns false.
     */
    private function extractDbDuplicateErrors(): array
    {
        try {
            $err = \Config\Database::connect()->error();
        } catch (\Throwable $e) {
            return [];
        }

        return $this->mapDuplicateKeyError((int) ($err['code'] ?? 0), (string) ($err['message'] ?? ''));
    }

    /**
     * Shared mapper from SQL duplicate-key error codes/messages to UserModel validation messages.
     */
    private function mapDuplicateKeyError(int $code, string $message): array
    {
        $isDuplicate = $code === 1062
            || str_contains($message, '1062')
            || str_contains($message, 'Duplicate entry');

        if (!$isDuplicate) {
            return [];
        }

        $messages = $this->userModel->getValidationMessages();
        $indexMap = [
            'uq_active_username'            => ['username',            $messages['username']['is_unique'] ?? 'Username sudah digunakan.'],
            'uq_active_email'               => ['email',               $messages['email']['is_unique'] ?? 'Email sudah digunakan.'],
            'uq_active_registration_number' => ['registration_number', $messages['registration_number']['is_unique'] ?? 'Nomor registrasi / NISN / NIP sudah digunakan.'],
            'uq_active_ssn'                 => ['ssn',                 $messages['ssn']['is_unique'] ?? 'Nomor identitas (NIK) sudah digunakan.'],
        ];

        foreach ($indexMap as $indexName => [$field, $msg]) {
            if (str_contains($message, $indexName)) {
                return [$field => $msg];
            }
        }

        return ['username' => 'Data identitas pengguna (username/email/NISN/NIK) sudah digunakan.'];
    }
}
