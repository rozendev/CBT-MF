<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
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
        $search = $this->request->getGet('search');
        $role   = $this->request->getGet('role');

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
            'users'     => $users,
            'pager'     => $pager,
            'search'    => $search,
            'role'      => $role,
            'allGroups' => $this->groupModel->where('is_active', 1)->findAll()
        ]);
    }

    public function create()
    {
        return view('admin/users/form', [
            'user'       => null,
            'userGroups' => [],
            'allGroups'  => $this->groupModel->where('is_active', 1)->findAll()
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
            'allGroups'  => $this->groupModel->where('is_active', 1)->findAll()
        ]);
    }

    public function update($id)
    {
        $user = $this->userModel->find($id);
        if (!$user) {
            return redirect()->to('/admin/users')->with('error', 'Pengguna tidak ditemukan.');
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

        // Larang perubahan role siswa ke role mana pun selagi masih "Sedang Mengerjakan"
        // (test_attempts.status IN (1, 2) — kriteria pie chart DashboardController).
        $incomingRole = (string) ($data['role'] ?? $user->role);
        if ($user->role === 'siswa' && $incomingRole !== 'siswa' && UserAuthState::isStudentTakingExam((int) $id)) {
            return redirect()->back()->withInput()->with('error', 'Tidak dapat mengubah role siswa yang sedang mengerjakan ujian.');
        }

        $nowTs      = time();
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

        // Prevent deleting self or other admins (role-independent protection)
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

            // Prevent deleting self or other admins (role-independent protection)
            if ($id == session('user_id') || $user->role === 'admin') {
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

        // Clear IP-level rate limit from Redis if a failed IP was logged
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $failedIp = $redis->get("last_failed_login_ip:{$id}");
                if ($failedIp) {
                    $redis->del("login_attempts_ip:{$failedIp}");
                    $redis->del("last_failed_login_ip:{$id}");
                }
            }
        } catch (\Exception $e) {
            log_message('error', 'Failed to clear IP rate limit for user ' . $user->username . ': ' . $e->getMessage());
        }

        $this->activityLog->log('unlock', session('user_id'), 'user', $id, "Membuka kunci akun: {$user->username}");
        
        return redirect()->back()->with('success', 'Akun berhasil dibuka kuncinya.');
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

        // Styles
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2EFDA']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ];
        $sheet->getStyle('A1:E1')->applyFromArray($headerStyle);
        
        // Auto-size columns
        foreach (range('A', 'E') as $col) {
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
            $groupId = (int) $this->request->getPost('group_id');
            if ($groupId && !$this->groupModel->find($groupId)) {
                throw new \App\Libraries\Import\ImportFailure('Grup tujuan tidak ditemukan.');
            }
            $job = \App\Libraries\Import\ImportUpload::enqueue(
                'students', (int) session('user_id'), $this->request->getFile('excel_file'),
                ['group_id' => $groupId], (string) $this->request->getPost('import_request_id')
            );
            return $this->response->setStatusCode(202)->setHeader('Cache-Control', 'no-store')->setJSON($job);
        } catch (\Throwable $error) { return ImportController::error($error); }
    }

    /** Legacy URL is now read-only: no parsing, hashing, or database writes. */
    public function importBatch()
    {
        $json = $this->request->getJSON(true);
        return (new ImportController())->status((string) ($json['job_id'] ?? ''));
    }

    public function printCardsIndex()
    {
        $data = [
            'title' => 'Cetak Kartu Ujian (Excel)',
            'groups' => $this->groupModel->findAll()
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
            $rows = $sheet->toArray();

            // Skip header (row 0)
            array_shift($rows);

            $students = [];
            foreach ($rows as $row) {
                $username  = trim((string)($row[0] ?? ''));
                $password  = trim((string)($row[1] ?? ''));
                $firstname = trim((string)($row[2] ?? ''));
                $lastname  = trim((string)($row[3] ?? ''));
                $groupName = trim((string)($row[5] ?? '')); // Group column if they added it, but not strictly necessary for print

                if (empty($username) || empty($password) || empty($firstname)) {
                    continue; // Skip invalid row
                }

                $students[] = [
                    'username' => $username,
                    'password' => $password,
                    'name'     => trim($firstname . ' ' . $lastname)
                ];
            }

            if (empty($students)) {
                return redirect()->back()->with('error', 'Tidak ada data siswa yang valid di dalam file Excel.');
            }

            $settingModel = new \App\Models\SettingModel();
            
            $data = [
                'students'   => $students,
                'appName'    => $settingModel->getValue('app_name', 'Sistem Ujian'),
                'schoolName' => $settingModel->getValue('school_name', 'Sekolah Kita'),
                'appLogo'    => $settingModel->getValue('app_logo', '')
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
