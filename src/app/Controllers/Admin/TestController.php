<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\TestModel;
use App\Models\TestAttemptModel;
use App\Models\ActivityLogModel;

class TestController extends BaseController
{
    protected TestModel $testModel;
    protected ActivityLogModel $activityLog;

    public function __construct()
    {
        $this->testModel   = new TestModel();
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
        $status      = trim((string) ($this->request->getGet('status') ?? ''));

        $this->testModel
            ->select('tests.*, users.firstname as owner_firstname, users.lastname as owner_lastname, users.username as owner_username')
            ->join('users', 'users.id = tests.user_id', 'left');

        if ($effectiveId !== null) {
            $this->testModel->where('tests.user_id', $effectiveId);
        }

        if ($isArchived) {
            $this->testModel->where('tests.archived_at IS NOT NULL', null, false);
        } else {
            $this->testModel->where('tests.archived_at IS NULL', null, false);
            if ($status === 'active') {
                $this->testModel->where('tests.is_enabled', 1);
            } elseif ($status === 'inactive') {
                $this->testModel->where('tests.is_enabled', 0);
            }
        }

        if ($search !== '') {
            $this->testModel->groupStart()
                ->like('tests.name', $search);
            if (!$isGuru && $scope === 'all') {
                $this->testModel
                    ->orLike('users.firstname', $search)
                    ->orLike('users.lastname', $search)
                    ->orLike('users.username', $search);
            }
            $this->testModel->groupEnd();
        }

        $tests = $this->testModel->orderBy('tests.id', 'DESC')->paginate(15);
        $pager = $this->testModel->pager;

        $db = \Config\Database::connect();

        // Hitung jumlah ujian aktif & arsip pada scope saat ini untuk badge tab
        $activeCountBuilder = $db->table('tests')
            ->where('deleted_at IS NULL', null, false)
            ->where('archived_at IS NULL', null, false);
        $archivedCountBuilder = $db->table('tests')
            ->where('deleted_at IS NULL', null, false)
            ->where('archived_at IS NOT NULL', null, false);
        if ($effectiveId !== null) {
            $activeCountBuilder->where('user_id', $effectiveId);
            $archivedCountBuilder->where('user_id', $effectiveId);
        }
        $activeCount   = (int) $activeCountBuilder->countAllResults();
        $archivedCount = (int) $archivedCountBuilder->countAllResults();

        // Daftar pembuat untuk dropdown filter khusus Admin
        $owners = [];
        if (!$isGuru) {
            $owners = $db->table('tests')
                ->select('users.id, users.firstname, users.lastname, users.username')
                ->join('users', 'users.id = tests.user_id', 'inner')
                ->where('tests.deleted_at IS NULL', null, false)
                ->groupBy('users.id, users.firstname, users.lastname, users.username')
                ->orderBy('users.firstname', 'ASC')
                ->get()
                ->getResult();
        }

        $outdatedStaticIds = [];
        foreach ($tests as $t) {
            if (empty($t->archived_at) && StaticExamController::isStaticExamOutdated($t)) {
                $outdatedStaticIds[(int) $t->id] = true;
            }
        }

        // Hitung total ujian statis usang (non-arsip) lintas halaman yang terlihat pada scope aktif ini
        $staticCheckModel = new TestModel();
        $staticCheckModel->where('archived_at IS NULL', null, false);
        if ($effectiveId !== null) {
            $staticCheckModel->where('user_id', $effectiveId);
        }
        $allStaticTests      = $staticCheckModel->where('exam_mode', 'static')->findAll();
        $outdatedStaticTotal = 0;
        foreach ($allStaticTests as $st) {
            if (StaticExamController::isStaticExamOutdated($st)) {
                $outdatedStaticTotal++;
            }
        }

        return view('admin/tests/index', [
            'tests'               => $tests,
            'pager'               => $pager,
            'outdatedStaticIds'   => $outdatedStaticIds,
            'outdatedStaticTotal' => $outdatedStaticTotal,
            'search'              => $search,
            'statusFilter'        => $isArchived ? '' : $status,
            'ownerFilter'         => $ownerFilter,
            'owners'              => $owners,
            'isGuru'              => $isGuru,
            'scope'               => $scope,
            'isArchived'          => $isArchived,
            'activeCount'         => $activeCount,
            'archivedCount'       => $archivedCount,
        ]);
    }

    public function create()
    {
        $settingModel = new \App\Models\SettingModel();

        return view('admin/tests/form', [
            'test'                   => null,
            'defaultDuration'        => (int) $settingModel->getValue('default_duration', 90),
            'defaultPassingGrade'    => (float) $settingModel->getValue('default_passing_grade', 0),
            'defaultScoreRight'      => (float) $settingModel->getValue('default_score_right', 1.0),
            'defaultScoreWrong'      => (float) $settingModel->getValue('default_score_wrong', 0.0),
            'defaultScoreUnanswered' => (float) $settingModel->getValue('default_score_unanswered', 0.0),
            'defaultMcmaPartial'     => (bool) $settingModel->getValue('mcma_partial_score', true) ? '1' : '0',
            'defaultRandomQuestions' => (bool) $settingModel->getValue('default_random_questions', true) ? '1' : '0',
            'defaultRandomAnswers'   => (bool) $settingModel->getValue('default_random_answers', true) ? '1' : '0',
            'defaultAutoSubmit'      => (bool) $settingModel->getValue('auto_submit', false) ? '1' : '0',
        ]);
    }

    private function hasDuplicateTestNameForOwner(string $name, ?int $ownerId, ?int $excludeId = null): bool
    {
        $builder = $this->testModel->where('name', $name);
        if ($ownerId === null) {
            $builder->where('user_id IS NULL', null, false);
        } else {
            $builder->where('user_id', $ownerId);
        }
        if ($excludeId !== null) {
            $builder->where('id !=', $excludeId);
        }
        return $builder->first() !== null;
    }

    public function store()
    {
        if (!$this->validate($this->testModel->getValidationRules())) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data = $this->request->getPost();
        $data['name'] = trim((string) ($data['name'] ?? ''));
        $ownerId = $this->actorUserId();

        if ($this->hasDuplicateTestNameForOwner($data['name'], $ownerId)) {
            return redirect()->back()->withInput()->with('errors', [
                'name' => 'Anda sudah memiliki ujian dengan nama ini, silakan pilih nama lain.',
            ]);
        }
        
        // Handle checkboxes (boolean fields)
        $checkboxFields = [
            'results_visible', 'report_visible', 'random_questions', 
            'random_answers', 'show_menu', 'allow_noanswer', 
            'mcma_partial_score', 'is_repeatable', 'auto_logout_on_timeout', 
            'auto_submit_on_cheat', 'require_kiosk', 'is_enabled'
        ];

        foreach ($checkboxFields as $field) {
            $data[$field] = $this->request->getPost($field) ? 1 : 0;
        }
        unset($data['archived_at']);

        $triStateFields = ['show_score_after_exam', 'show_correct_answers', 'allow_review'];
        foreach ($triStateFields as $field) {
            $val = $this->request->getPost($field);
            $data[$field] = ($val === '' || $val === 'default' || $val === null) ? null : (int) $val;
        }

        $globals = \App\Libraries\ExamVisibility::globals();
        $data['results_visible'] = $data['show_score_after_exam'] !== null
            ? (int) $data['show_score_after_exam']
            : (int) ($globals['show_score'] ?? 1);

        $resolvedEnd = $this->resolveScheduleEndTime($data);
        if (!$resolvedEnd['ok']) {
            return redirect()->back()->withInput()->with('errors', ['end_time' => $resolvedEnd['error']]);
        }
        $data['end_time'] = $resolvedEnd['end_time'];

        if (empty($data['password'])) $data['password'] = null;

        $data['user_id'] = $this->actorUserId();

        if ($this->testModel->skipValidation(true)->insert($data)) {
            $insertId = $this->testModel->getInsertID();
            $this->activityLog->log('create', session('user_id'), 'test', $insertId, "Membuat ujian: {$data['name']}");
            
            // Redirect to test configuration page where they can add groups and subjects
            return redirect()->to("/admin/tests/config/{$insertId}")->with('success', 'Ujian berhasil dibuat. Silakan atur soal dan grup peserta.');
        }

        return redirect()->back()->withInput()->with('error', 'Gagal menyimpan ujian.');
    }

    public function edit($id)
    {
        $test = $this->testModel->find($id);
        if (!$test) {
            return redirect()->to('/admin/tests')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses ke ujian ini.');
        }

        return view('admin/tests/form', ['test' => $test]);
    }

    public function update($id)
    {
        $test = $this->testModel->find($id);
        if (!$test) {
            return redirect()->to('/admin/tests')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses ke ujian ini.');
        }

        $rules = $this->testModel->getValidationRules();

        if (!$this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data = $this->request->getPost();
        $data['name'] = trim((string) ($data['name'] ?? ''));
        unset($data['user_id']);

        $ownerId = $test->user_id !== null ? (int) $test->user_id : null;
        if ($this->hasDuplicateTestNameForOwner($data['name'], $ownerId, (int) $id)) {
            return redirect()->back()->withInput()->with('errors', [
                'name' => 'Pemilik ujian ini sudah memiliki ujian aktif dengan nama yang sama, silakan pilih nama lain.',
            ]);
        }
        
        $checkboxFields = [
            'results_visible', 'report_visible', 'random_questions', 
            'random_answers', 'show_menu', 'allow_noanswer', 
            'mcma_partial_score', 'is_repeatable', 'auto_logout_on_timeout', 
            'auto_submit_on_cheat', 'require_kiosk', 'is_enabled'
        ];

        foreach ($checkboxFields as $field) {
            $data[$field] = $this->request->getPost($field) ? 1 : 0;
        }

        // Ujian yang sedang diarsipkan selalu dipaksa nonaktif hingga dipulihkan dari arsip.
        if (!empty($test->archived_at)) {
            $data['is_enabled'] = 0;
        }
        unset($data['archived_at']);

        $triStateFields = ['show_score_after_exam', 'show_correct_answers', 'allow_review'];
        foreach ($triStateFields as $field) {
            $val = $this->request->getPost($field);
            $data[$field] = ($val === '' || $val === 'default' || $val === null) ? null : (int) $val;
        }

        $globals = \App\Libraries\ExamVisibility::globals();
        $data['results_visible'] = $data['show_score_after_exam'] !== null
            ? (int) $data['show_score_after_exam']
            : (int) ($globals['show_score'] ?? 1);

        $resolvedEnd = $this->resolveScheduleEndTime($data);
        if (!$resolvedEnd['ok']) {
            return redirect()->back()->withInput()->with('errors', ['end_time' => $resolvedEnd['error']]);
        }
        $data['end_time'] = $resolvedEnd['end_time'];

        if (empty($data['password'])) $data['password'] = null;

        if ($this->testModel->skipValidation(true)->update($id, $data)) {
            $this->invalidateStudentDashboardCachesForTest((int) $id);
            $this->activityLog->log('update', session('user_id'), 'test', $id, "Mengupdate ujian: {$data['name']}");
            return redirect()->to('/admin/tests')->with('success', 'Pengaturan ujian berhasil diperbarui.');
        }

        return redirect()->back()->withInput()->with('error', 'Gagal memperbarui ujian.');
    }

    /**
     * Hitung/validasi `end_time`:
     * - Kosong = mode otomatis (ujian serentak ketat): `begin_time + duration_minutes`.
     * - Terisi = batas tutup manual (jendela fleksibel/susulan), wajib >= `begin_time + duration_minutes`
     *   dan > `begin_time`.
     *
     * @param array<string, mixed> $data
     * @return array{ok:bool, end_time:?string, error:?string}
     */
    private function resolveScheduleEndTime(array $data): array
    {
        $beginRaw = trim((string) ($data['begin_time'] ?? ''));
        $endRaw   = trim((string) ($data['end_time'] ?? ''));
        $duration = max(0, (int) ($data['duration_minutes'] ?? 0));
        $beginTs  = $beginRaw !== '' ? strtotime($beginRaw) : false;

        if ($endRaw === '') {
            if ($beginTs !== false && $duration > 0) {
                return [
                    'ok'       => true,
                    'end_time' => date('Y-m-d H:i:s', $beginTs + ($duration * 60)),
                    'error'    => null,
                ];
            }
            return ['ok' => true, 'end_time' => null, 'error' => null];
        }

        $endTs = strtotime($endRaw);
        if ($endTs === false) {
            return ['ok' => false, 'end_time' => null, 'error' => 'Format Waktu Berakhir tidak valid.'];
        }

        if ($beginTs !== false) {
            if ($endTs <= $beginTs) {
                return ['ok' => false, 'end_time' => null, 'error' => 'Waktu Berakhir harus lebih lambat dari Waktu Mulai.'];
            }
            if ($duration > 0 && $endTs < ($beginTs + ($duration * 60))) {
                $minEnd = date('d/m/Y H:i', $beginTs + ($duration * 60));
                return [
                    'ok'       => false,
                    'end_time' => null,
                    'error'    => "Waktu Berakhir minimal {$minEnd} (Waktu Mulai + Durasi Pengerjaan {$duration} menit).",
                ];
            }
        }

        return [
            'ok'       => true,
            'end_time' => date('Y-m-d H:i:s', $endTs),
            'error'    => null,
        ];
    }

    /**
     * Hapus seluruh test_log_answers, test_logs, dan test_attempts milik satu ujian,
     * serta bersihkan cache Redis & cabut token sesi ujian.
     */
    private function _purgeTestAttempts(int $id): array
    {
        $db = \Config\Database::connect();
        $attempts = $db->table('test_attempts')->where('test_id', $id)->get()->getResult();
        $attemptModel = new TestAttemptModel();
        $attemptModel->clearCacheWhereIn('test_id', $id);

        foreach ($attempts as $attempt) {
            $logIds = $db->table('test_logs')
                ->where('test_attempt_id', $attempt->id)
                ->select('id')
                ->get()->getResultArray();
            $logIds = array_column($logIds, 'id');

            if (!empty($logIds)) {
                $db->table('test_log_answers')->whereIn('test_log_id', $logIds)->delete();
            }
            $db->table('test_logs')->where('test_attempt_id', $attempt->id)->delete();

            try {
                $redis = \App\Libraries\RedisClient::getInstance();
                if ($redis) {
                    $redis->del("exam_answers:{$attempt->id}");
                    \App\Libraries\WebSocketToken::revokeAttemptToken((int) $attempt->id, $redis, false);
                    $redis->publish('exam_events', json_encode([
                        'event'      => 'kick',
                        'attempt_id' => (int) $attempt->id,
                        'user_id'    => (int) $attempt->user_id,
                        'test_id'    => (int) $id,
                        'message'    => 'Sesi ujian ini telah di-reset oleh pengawas/admin.',
                    ]));
                    $redis->publish('exam_events', json_encode([
                        'event'   => 'proctor_alert',
                        'test_id' => (int) $id,
                        'data'    => [
                            'event'      => 'attempt_removed',
                            'user_id'    => (int) $attempt->user_id,
                            'attempt_id' => (int) $attempt->id,
                            'test_id'    => (int) $id,
                        ],
                    ]));
                }
            } catch (\Exception $e) {
                log_message('error', 'Redis error in TestController::_purgeTestAttempts: ' . $e->getMessage());
            }
        }
        $db->table('test_attempts')->where('test_id', $id)->delete();

        return $attempts;
    }

    /**
     * Reset seluruh sesi & hasil peserta pada satu ujian tanpa menghapus ujian itu sendiri,
     * sehingga ujian siap dikerjakan ulang dari awal dan tabel test_logs/test_log_answers bersih.
     */
    public function resetAttempts($id)
    {
        $test = $this->testModel->find($id);
        if (!$test) {
            return redirect()->back()->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses untuk mereset ujian ini.');
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $attempts = $this->_purgeTestAttempts((int) $id);
        $db->transComplete();

        if ($db->transStatus() !== false) {
            $attemptModel = new TestAttemptModel();
            foreach ($attempts as $attempt) {
                $attemptModel->clearCacheForAttempt($attempt->id, $attempt->test_id, $attempt->user_id);
            }
            $count = count($attempts);
            $this->activityLog->log('reset_test', session('user_id'), 'test', $id, "Mereset seluruh ({$count}) sesi peserta pada ujian: {$test->name}");
            return redirect()->back()->with('success', "Seluruh sesi & hasil peserta ({$count} sesi) untuk ujian \"{$test->name}\" berhasil di-reset. Ujian siap digunakan ulang.");
        }

        return redirect()->back()->with('error', 'Gagal mereset sesi peserta ujian.');
    }

    /**
     * Arsipkan ujian: set `archived_at = NOW()` dan otomatis nonaktifkan (`is_enabled = 0`)
     * agar tidak tampil di dashboard siswa baru, sambil menjaga seluruh attempt/nilai/laporan tetap utuh.
     */
    public function archive($id)
    {
        $test = $this->testModel->find($id);
        if (!$test) {
            return redirect()->to('/admin/tests')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses untuk mengarsipkan ujian ini.');
        }

        $now = date('Y-m-d H:i:s');
        if ($this->testModel->skipValidation(true)->update($id, [
            'archived_at' => $now,
            'is_enabled'  => 0,
        ])) {
            try {
                service('cache')->delete("test_details_{$id}");
            } catch (\Throwable $e) {
            }
            $this->invalidateStudentDashboardCachesForTest((int) $id);
            $this->activityLog->log('archive_test', session('user_id'), 'test', (int) $id, "Mengarsipkan ujian (otomatis nonaktif): {$test->name}");

            return redirect()->back()->with('success', "Ujian \"{$test->name}\" berhasil diarsipkan dan dinonaktifkan. Riwayat nilai serta laporan tetap utuh.");
        }

        return redirect()->back()->with('error', 'Gagal mengarsipkan ujian.');
    }

    /**
     * Pulihkan ujian dari arsip: set `archived_at = NULL`. Status `is_enabled` dibiarkan apa adanya
     * (Nonaktif) agar tidak langsung aktif ke dashboard siswa sebelum diaktifkan secara sadar.
     */
    public function unarchive($id)
    {
        $test = $this->testModel->find($id);
        if (!$test) {
            return redirect()->to('/admin/tests')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses untuk memulihkan ujian ini.');
        }

        if ($this->testModel->skipValidation(true)->update($id, ['archived_at' => null])) {
            try {
                service('cache')->delete("test_details_{$id}");
            } catch (\Throwable $e) {
            }
            $this->invalidateStudentDashboardCachesForTest((int) $id);
            $this->activityLog->log('unarchive_test', session('user_id'), 'test', (int) $id, "Memulihkan ujian dari arsip: {$test->name}");

            return redirect()->back()->with('success', "Ujian \"{$test->name}\" berhasil dipulihkan dari arsip.");
        }

        return redirect()->back()->with('error', 'Gagal memulihkan ujian dari arsip.');
    }

    public function delete($id)
    {
        $test = $this->testModel->find($id);
        if (!$test) {
            return redirect()->back()->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses untuk menghapus ujian ini.');
        }

        $db = \Config\Database::connect();
        $db->transStart();

        // 1. Clean up all attempts, logs, and answers for this test
        $attempts = $this->_purgeTestAttempts((int) $id);
        $this->invalidateStudentDashboardCachesForTest((int) $id);

        // 2. Clean up test relations & static page if any
        $db->table('test_groups')->where('test_id', $id)->delete();
        $db->table('test_subject_sets')->where('test_id', $id)->delete();

        // 3. Delete test itself permanently
        $this->testModel->delete($id, true);

        $db->transComplete();

        if ($db->transStatus() !== false) {
            if (!empty($test->static_page_path)) {
                $staticFile = FCPATH . ltrim($test->static_page_path, '/');
                if (is_file($staticFile)) {
                    @unlink($staticFile);
                    @rmdir(dirname($staticFile));
                }
            }
            $attemptModel = new TestAttemptModel();
            foreach ($attempts as $attempt) {
                $attemptModel->clearCacheForAttempt($attempt->id, $attempt->test_id, $attempt->user_id);
            }
            $this->activityLog->log('delete', session('user_id'), 'test', $id, "Menghapus ujian: {$test->name}");
            return redirect()->back()->with('success', 'Ujian beserta seluruh sesi dan log jawaban siswa berhasil dihapus.');
        }

        return redirect()->back()->with('error', 'Gagal menghapus ujian.');
    }

    public function extendTime($id)
    {
        $test = $this->testModel->find($id);
        if (!$test) {
            return redirect()->back()->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses untuk memperpanjang waktu ujian ini.');
        }

        $extraMinutes = (int) $this->request->getPost('minutes');
        if ($extraMinutes <= 0) {
            return redirect()->back()->with('error', 'Waktu tambahan tidak valid.');
        }

        $reopenExpired = in_array(
            strtolower(trim((string) $this->request->getPost('reopen_expired_attempts'))),
            ['1', 'true', 'on', 'yes'],
            true
        );

        $nowTs        = time();
        $nowStr       = date('Y-m-d H:i:s', $nowTs);
        $currentEndTs = !empty($test->end_time) ? strtotime((string) $test->end_time) : false;
        $beginTs      = !empty($test->begin_time) ? strtotime((string) $test->begin_time) : false;
        if ($currentEndTs === false && $beginTs !== false && (int) $test->duration_minutes > 0) {
            $currentEndTs = $beginTs + ((int) $test->duration_minutes * 60);
        }

        $baseEndTs   = ($currentEndTs !== false && $currentEndTs > 0) ? max($nowTs, $currentEndTs) : $nowTs;
        $newEndTs    = $baseEndTs + ($extraMinutes * 60);
        $newDuration = max(0, (int) $test->duration_minutes) + $extraMinutes;

        if ($beginTs !== false) {
            if ($currentEndTs !== false && $nowTs > $currentEndTs) {
                $neededFromBegin = (int) ceil(($newEndTs - $beginTs) / 60);
                $newDuration     = max($newDuration, $neededFromBegin);
            }
            $newEndTs = max($newEndTs, $beginTs + ($newDuration * 60));
        }

        $db            = \Config\Database::connect();
        $hasReasonCols = \App\Libraries\AttemptReasonSchema::hasColumns($db);
        $reopenRows    = [];
        if ($reopenExpired && $hasReasonCols) {
            $reopenRows = $db->table('test_attempts ta')
                ->select('ta.id, ta.user_id, ta.started_at')
                ->join('users u', 'u.id = ta.user_id')
                ->where('ta.test_id', (int) $id)
                ->where('ta.status', \App\Libraries\AttemptStatus::COMPLETED->value)
                ->where('ta.completion_reason', 'expiry_cron')
                ->where('u.is_active', 1)
                ->where('u.deleted_at', null)
                ->get()
                ->getResultArray();
        }

        $minStartedTs = null;
        foreach ($reopenRows as $row) {
            $st = !empty($row['started_at']) ? strtotime((string) $row['started_at']) : false;
            if ($st !== false && ($minStartedTs === null || $st < $minStartedTs)) {
                $minStartedTs = $st;
            }
        }
        $openRows = $db->table('test_attempts')
            ->select('started_at')
            ->where('test_id', (int) $id)
            ->whereIn('status', \App\Libraries\AttemptStatus::activeQueryValues())
            ->get()
            ->getResultArray();
        foreach ($openRows as $row) {
            $st = !empty($row['started_at']) ? strtotime((string) $row['started_at']) : false;
            if ($st !== false && ($minStartedTs === null || $st < $minStartedTs)) {
                $minStartedTs = $st;
            }
        }
        if ($minStartedTs !== null) {
            $targetAttemptEndTs = $nowTs + ($extraMinutes * 60);
            if (($minStartedTs + ($newDuration * 60)) < $targetAttemptEndTs) {
                $newDuration = max($newDuration, (int) ceil(($targetAttemptEndTs - $minStartedTs) / 60));
            }
        }

        $newEndTime   = date('Y-m-d H:i:s', $newEndTs);
        $attemptModel = new TestAttemptModel();

        $txResult = \App\Libraries\AttemptTransition::runWithPostCommit(
            $db,
            function () use ($db, $id, $newDuration, $newEndTime, $reopenRows, $nowStr): array {
                $this->testModel->skipValidation(true)->update($id, [
                    'duration_minutes' => $newDuration,
                    'end_time'         => $newEndTime,
                ]);

                $reopenedIds = [];
                if ($reopenRows !== []) {
                    $candidateIds = array_map(static fn (array $r): int => (int) $r['id'], $reopenRows);
                    $db->table('test_attempts')
                        ->whereIn('id', $candidateIds)
                        ->where('test_id', (int) $id)
                        ->where('status', \App\Libraries\AttemptStatus::COMPLETED->value)
                        ->where('completion_reason', 'expiry_cron')
                        ->update([
                            'status'            => \App\Libraries\AttemptStatus::ACTIVE->value,
                            'completion_reason' => 'none',
                            'finished_at'       => null,
                            'updated_at'        => $nowStr,
                        ]);
                    $reopenedIds = $candidateIds;
                }

                return ['reopened_rows' => $reopenRows, 'reopened_ids' => $reopenedIds];
            },
            function (array $payload) use ($id, $test, $extraMinutes, $newDuration, $newEndTime, $newEndTs, $nowTs, $attemptModel): void {
                try {
                    service('cache')->delete("test_details_{$id}");
                } catch (\Throwable $e) {
                }
                $this->invalidateStudentDashboardCachesForTest((int) $id);

                $reopenedRows  = $payload['reopened_rows'] ?? [];
                $reopenedCount = count($reopenedRows);
                foreach ($reopenedRows as $row) {
                    $attemptModel->clearCacheForAttempt((int) $row['id'], (int) $id, (int) $row['user_id']);
                }

                $suffix = $reopenedCount > 0 ? " dan membuka kembali {$reopenedCount} sesi kedaluwarsa" : '';
                $this->activityLog->log('update', session('user_id'), 'test', $id, "Menambahkan waktu {$extraMinutes} menit ke ujian: {$test->name}{$suffix}");

                try {
                    $redis = \App\Libraries\RedisClient::getInstance();
                    if ($redis) {
                        foreach ($reopenedRows as $row) {
                            $attId = (int) $row['id'];
                            $uId   = (int) $row['user_id'];
                            \App\Libraries\KioskPresence::grantEntryGrace(
                                (int) $id,
                                $uId,
                                \App\Libraries\KioskPresence::ENTRY_GRACE_TTL_SECONDS,
                                $redis
                            );
                            $redis->del("kiosk_hb_ctx:{$attId}");
                            $redis->publish('exam_events', json_encode([
                                'event'   => 'proctor_alert',
                                'test_id' => (int) $id,
                                'data'    => [
                                    'event'             => 'attempt_released',
                                    'sub_event'         => 'reopen_expired',
                                    'user_id'           => $uId,
                                    'attempt_id'        => $attId,
                                    'test_id'           => (int) $id,
                                    'status'            => \App\Libraries\AttemptStatus::ACTIVE->value,
                                    'completion_reason' => 'none',
                                ],
                            ], JSON_UNESCAPED_UNICODE));
                        }

                        $redis->publish('exam_events', json_encode([
                            'event'            => 'extend_time',
                            'test_id'          => (int) $id,
                            'duration_minutes' => $newDuration,
                            'end_time'         => $newEndTime,
                            'end_time_ms'      => $newEndTs * 1000,
                            'server_time_ms'   => $nowTs * 1000,
                            'reopened_count'   => $reopenedCount,
                        ]));
                    }
                } catch (\Throwable $e) {
                    log_message('error', 'Redis publish error in TestController::extendTime: ' . $e->getMessage());
                }
            }
        );

        if ($txResult['ok']) {
            $reopenedCount = count($txResult['payload']['reopened_rows'] ?? []);
            $extraMsg      = $reopenedCount > 0 ? " {$reopenedCount} sesi kedaluwarsa (expiry_cron) dibuka kembali." : '';
            return redirect()->back()->with('success', "Berhasil menambahkan waktu {$extraMinutes} menit untuk semua peserta.{$extraMsg}");
        }

        return redirect()->back()->with('error', 'Gagal menambahkan waktu.');
    }

    // ─── Ujian Configuration (Peserta & Set Soal) ───────────────

    public function config($id)
    {
        $test = $this->testModel->find($id);
        if (!$test) {
            return redirect()->to('/admin/tests')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses ke konfigurasi ujian ini.');
        }

        $groupModel = new \App\Models\GroupModel();
        $testGroupModel = new \App\Models\TestGroupModel();
        $subjectModel = new \App\Models\SubjectModel();
        $testSubjectSetModel = new \App\Models\TestSubjectSetModel();

        $allGroups = $groupModel->where('is_active', 1)->findAll();
        $testGroups = array_column($testGroupModel->getTestGroups($id), 'id');

        $subjectQuery = $subjectModel->select('subjects.*, modules.name as module_name')
            ->join('modules', 'modules.id = subjects.module_id')
            ->where('subjects.is_enabled', 1)
            ->where('modules.deleted_at IS NULL', null, false)
            ->where('modules.archived_at IS NULL', null, false);
        if ($this->isGuruRole()) {
            $subjectQuery->where('subjects.user_id', $this->actorUserId());
        }
        $dbSubjects = $subjectQuery->orderBy('modules.name', 'ASC')
            ->orderBy('subjects.name', 'ASC')
            ->findAll();
        
        $subjectsByModule = [];
        foreach ($dbSubjects as $sub) {
            $subjectsByModule[$sub->module_name][] = $sub;
        }

        $subjectSets = $testSubjectSetModel->getSetsByTest($id);

        $db = \Config\Database::connect();

        // 1 batch query: jumlah soal aktif per subjek (cocok dengan kriteria ExamService)
        $subjectQuestionCounts = [];
        $allSubjectIds = array_map(static fn ($s): int => (int) $s->id, $dbSubjects);
        if (!empty($allSubjectIds)) {
            $qCountRows = $db->table('questions')
                ->select('subject_id, COUNT(*) as total')
                ->whereIn('subject_id', $allSubjectIds)
                ->where('is_enabled', 1)
                ->where('deleted_at', null)
                ->groupBy('subject_id')
                ->get()
                ->getResultArray();
            foreach ($qCountRows as $row) {
                $subjectQuestionCounts[(int) $row['subject_id']] = (int) $row['total'];
            }
        }

        // 1 batch query: jumlah siswa aktif per grup peserta
        $groupStudentCounts = [];
        $allGroupIds = array_map(static fn ($g): int => (int) $g->id, $allGroups);
        if (!empty($allGroupIds)) {
            $gCountRows = $db->table('user_groups ug')
                ->select('ug.group_id, COUNT(DISTINCT ug.user_id) as total')
                ->join('users u', 'u.id = ug.user_id')
                ->whereIn('ug.group_id', $allGroupIds)
                ->where('u.role', 'siswa')
                ->where('u.is_active', 1)
                ->where('u.deleted_at', null)
                ->groupBy('ug.group_id')
                ->get()
                ->getResultArray();
            foreach ($gCountRows as $row) {
                $groupStudentCounts[(int) $row['group_id']] = (int) $row['total'];
            }
        }

        return view('admin/tests/config', [
            'test'                  => $test,
            'allGroups'             => $allGroups,
            'testGroups'            => $testGroups,
            'subjectsByModule'      => $subjectsByModule,
            'subjectSets'           => $subjectSets,
            'subjectQuestionCounts' => $subjectQuestionCounts,
            'groupStudentCounts'    => $groupStudentCounts,
        ]);
    }

    public function updateGroups($id)
    {
        $test = $this->testModel->find($id);
        if (!$test) {
            return redirect()->to('/admin/tests')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses untuk mengubah grup peserta ujian ini.');
        }

        $testGroupModel = new \App\Models\TestGroupModel();
        $oldGroupIds = array_map(
            static fn ($row): int => (int) ($row['group_id'] ?? 0),
            $testGroupModel->asArray()->select('group_id')->where('test_id', $id)->findAll()
        );

        $rawGroups = $this->request->getPost('groups') ?? [];
        $groupIds  = array_values(array_unique(array_filter(
            array_map('intval', is_array($rawGroups) ? $rawGroups : [$rawGroups]),
            static fn (int $gid): bool => $gid > 0
        )));

        if (!empty($groupIds)) {
            $validRows = (new \App\Models\GroupModel())
                ->asArray()
                ->select('id')
                ->where('is_active', 1)
                ->whereIn('id', $groupIds)
                ->findAll();
            $groupIds = array_map(static fn (array $r): int => (int) $r['id'], $validRows);
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $testGroupModel->where('test_id', $id)->delete();
        if (!empty($groupIds)) {
            $batch = array_map(
                static fn (int $gid): array => ['test_id' => (int) $id, 'group_id' => $gid],
                $groupIds
            );
            $testGroupModel->insertBatch($batch);
        }
        $db->transComplete();

        if (!$db->transStatus()) {
            return redirect()->back()->with('error', 'Gagal menyimpan pengaturan grup peserta.');
        }

        $this->invalidateStudentDashboardCachesForTest((int) $id, $oldGroupIds);
        $this->activityLog->log('update', session('user_id'), 'test_groups', $id, "Mengupdate grup peserta untuk ujian ID: {$id}");
        return redirect()->back()->with('success', 'Pengaturan peserta grup berhasil disimpan.');
    }

    public function addSubjectSet($id)
    {
        $test = $this->testModel->find($id);
        if (!$test) {
            return redirect()->to('/admin/tests')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses ke konfigurasi ujian ini.');
        }

        $rules = [
            'subjects'      => 'required',
            'topic_id'      => 'permit_empty|is_natural_no_zero',
            'question_type' => 'required|in_list[0,1,2,3,4,5]',
            'difficulty'    => 'required|is_natural',
            'quantity'      => 'required|is_natural_no_zero',
        ];

        if (!$this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $rawSubjects = $this->request->getPost('subjects') ?? [];
        $subjectIds  = array_values(array_unique(array_filter(
            array_map('intval', is_array($rawSubjects) ? $rawSubjects : [$rawSubjects]),
            static fn ($sid) => $sid > 0
        )));
        if (empty($subjectIds)) {
            return redirect()->back()->withInput()->with('error', 'Pilih minimal satu subjek yang valid.');
        }

        $subjectModel  = new \App\Models\SubjectModel();
        $foundSubjects = $subjectModel
            ->select('subjects.*, modules.archived_at as module_archived_at')
            ->join('modules', 'modules.id = subjects.module_id')
            ->whereIn('subjects.id', $subjectIds)
            ->findAll();
        if (count($foundSubjects) !== count($subjectIds)) {
            return redirect()->back()->withInput()->with('error', 'Sebagian subjek yang dipilih tidak ditemukan.');
        }
        foreach ($foundSubjects as $subject) {
            if (!$this->canAccessOwnedResource($subject->user_id)) {
                return $this->denyOwnershipRedirect("/admin/tests/config/{$id}", 'Anda tidak memiliki akses ke subjek yang dipilih.');
            }
            if (!empty($subject->module_archived_at)) {
                return redirect()->back()->withInput()->with('error', 'Subjek yang dipilih berasal dari modul terarsip. Pulihkan modul terlebih dahulu untuk menambah set soal baru.');
            }
        }

        $topicId = $this->request->getPost('topic_id') ?: null;
        if ($topicId !== null) {
            $validTopic = (new \App\Models\TopicModel())->where('id', (int) $topicId)->whereIn('subject_id', $subjectIds)->first();
            if (!$validTopic) {
                return redirect()->back()->withInput()->with('error', 'Topik yang dipilih tidak sesuai dengan subjek set soal.');
            }
            $topicId    = (int) $validTopic->id;
            $subjectIds = [(int) $validTopic->subject_id];
        }

        $testSubjectSetModel = new \App\Models\TestSubjectSetModel();
        $testSubjectModel = new \App\Models\TestSubjectModel();

        $setData = [
            'test_id'       => (int) $id,
            'topic_id'      => $topicId,
            'question_type' => (int) $this->request->getPost('question_type'),
            'difficulty'    => (int) $this->request->getPost('difficulty'),
            'quantity'      => (int) $this->request->getPost('quantity'),
            'num_answers'   => (int) ($this->request->getPost('num_answers') ?: 0),
        ];

        $db = \Config\Database::connect();
        $db->transStart();
        $inserted = $testSubjectSetModel->insert($setData);
        if ($inserted) {
            $setId = (int) $testSubjectSetModel->getInsertID();
            $batch = array_map(
                static fn (int $sid): array => [
                    'test_subject_set_id' => $setId,
                    'subject_id'          => $sid,
                ],
                $subjectIds
            );
            $testSubjectModel->insertBatch($batch);
        }
        $db->transComplete();

        if ($inserted && $db->transStatus()) {
            return redirect()->back()->with('success', 'Set penarikan soal berhasil ditambahkan.');
        }

        return redirect()->back()->with('error', 'Gagal menambahkan set penarikan soal.');
    }

    public function deleteSubjectSet($setId)
    {
        $testSubjectSetModel = new \App\Models\TestSubjectSetModel();
        $testSubjectModel = new \App\Models\TestSubjectModel();
        
        $set = $testSubjectSetModel->find($setId);
        if (!$set) {
            return redirect()->back()->with('error', 'Set penarikan soal tidak ditemukan.');
        }

        $test = $this->testModel->find($set->test_id);
        if (!$test) {
            return redirect()->to('/admin/tests')->with('error', 'Ujian terkait tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses untuk menghapus set soal ujian ini.');
        }

        $testSubjectModel->where('test_subject_set_id', $setId)->delete();
        $testSubjectSetModel->delete($setId);
        return redirect()->back()->with('success', 'Set penarikan soal berhasil dihapus.');
    }

    /**
     * Invalidate student dashboard test list caches for all students in groups assigned to a test.
     *
     * @param list<int> $extraGroupIds
     */
    private function invalidateStudentDashboardCachesForTest(int $testId, array $extraGroupIds = []): void
    {
        try {
            $db = \Config\Database::connect();
            $rows = $db->table('test_groups')->select('group_id')->where('test_id', $testId)->get()->getResultArray();
            $groupIds = array_values(array_unique(array_filter(
                array_merge(array_column($rows, 'group_id'), $extraGroupIds),
                static fn ($gid): bool => (int) $gid > 0
            )));
            if ($groupIds === []) {
                return;
            }
            $userRows = $db->table('user_groups')->select('user_id')->whereIn('group_id', $groupIds)->distinct()->get()->getResultArray();
            $cache = service('cache');
            foreach ($userRows as $uRow) {
                $uid = (int) ($uRow['user_id'] ?? 0);
                if ($uid > 0) {
                    $cache->delete("student_dashboard_tests_{$uid}");
                }
            }
        } catch (\Throwable $e) {
            // Best-effort cache invalidation
        }
    }
}
