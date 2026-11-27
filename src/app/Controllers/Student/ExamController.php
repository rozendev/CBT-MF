<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Models\TestModel;
use App\Models\TestAttemptModel;
use App\Models\TestSubjectSetModel;
use App\Models\QuestionModel;
use App\Models\AnswerModel;
use App\Models\TestLogModel;
use App\Models\TestLogAnswerModel;
use App\Models\ActivityLogModel;

class ExamController extends BaseController
{
    protected TestModel $testModel;
    protected TestAttemptModel $attemptModel;
    protected ActivityLogModel $activityLog;
    private ?string $lastKioskGateReason = null;

    public function __construct()
    {
        $this->testModel = new TestModel();
        $this->attemptModel = new TestAttemptModel();
        $this->activityLog = new ActivityLogModel();
    }

    /**
     * Show Preparation Screen (T&C, Start Button)
     */
    public function prepare($id)
    {
        $test = $this->testModel->findCached($id);
        $userId = (int) session('user_id');
        $activeAttempt = $test ? $this->attemptModel->getActiveAttemptCached($id, $userId) : null;

        $auth = (new \App\Libraries\ExamService())->authorizeTestAccess(
            $test,
            $userId,
            $this->request->getIPAddress(),
            $activeAttempt,
            $activeAttempt !== null,
            false
        );
        if (!$auth['ok']) {
            return redirect()->to('/student/dashboard')->with('error', $auth['message']);
        }

        // prepare()/start() adalah pintu masuk web desktop; aplikasi kiosk tidak
        // pernah lewat sini (bundle langsung ke /api/exam/init + /api/exam/start).
        // Jadi ujian ber-require_kiosk ditolak di sini tanpa perlu menunggu
        // heartbeat -- siswa dapat pesannya sebelum menjawab satu soal pun.
        if (\App\Libraries\KioskPresence::isRequired($test)) {
            if (\App\Libraries\SebService::isVerifiedRequest($this->request, $userId)) {
                \App\Libraries\DeviceFlagService::recordSebEntry(
                    (int) $id,
                    $userId,
                    'student/exam/prepare',
                    $activeAttempt ? (int) $activeAttempt->id : null,
                    $this->request
                );
            } elseif (\App\Libraries\DeviceFlagService::isIphoneBrowserAllowedForKiosk($this->request)) {
                \App\Libraries\DeviceFlagService::recordIphoneBypass(
                    (int) $id,
                    $userId,
                    'student/exam/prepare',
                    $activeAttempt ? (int) $activeAttempt->id : null,
                    $this->request
                );
            } elseif (
                !(\App\Libraries\SebService::isEnabled() && \App\Libraries\SebService::isSebRequest($this->request))
                && \App\Libraries\KioskPresence::hasVerifiedKioskEntryContext((int) $id, $userId, $this->request)
            ) {
                // Konteks APK Kiosk terikat sesi diizinkan masuk ke halaman persiapan.
            } else {
                return $this->denyKioskRedirect((int) $id, $userId, 'student/exam/prepare');
            }
        }

        if ($activeAttempt) {
            if (\App\Libraries\AttemptStatus::fromRaw($activeAttempt->status)?->blocksResumption()) {
                return redirect()->to('/student/dashboard')->with('error', 'Sesi ujian Anda sedang dikunci atau dijeda oleh pengawas.');
            }
            if ($test->exam_mode == 'static' && !empty($test->static_page_path)) {
                return redirect()->to(base_url($test->static_page_path));
            }
            return redirect()->to('/student/exam/take/' . $id)->with('info', 'Anda memiliki ujian yang sedang berlangsung.');
        }

        // Check if student already finished and exam is not repeatable
        if (empty($test->is_repeatable)) {
            $completed = $this->attemptModel->where('user_id', $userId)
                                             ->where('test_id', $id)
                                             ->where('status', \App\Libraries\AttemptStatus::COMPLETED->value)
                                             ->first();
            if ($completed) {
                return redirect()->to('/student/results/view/' . $id)->with('error', 'Anda telah menyelesaikan ujian ini.');
            }
        }

        return view('student/exam/prepare', [
            'test' => $test,
            'isAntiCheatEnabled' => (new \App\Models\SettingModel())->getValue('anti_cheat_enabled', false),
        ]);
    }

    /**
     * Generate the exam for the student
     */
    public function start($id)
    {
        $test = $this->testModel->findCached($id);
        $userId = (int) session('user_id');
        $activeAttempt = $test ? $this->attemptModel->getActiveAttemptCached($id, $userId) : null;

        $auth = (new \App\Libraries\ExamService())->authorizeTestAccess(
            $test,
            $userId,
            $this->request->getIPAddress(),
            $activeAttempt,
            $activeAttempt !== null,
            false
        );
        if (!$auth['ok']) {
            return redirect()->to('/student/dashboard')->with('error', $auth['message']);
        }

        $isKioskRequired = \App\Libraries\KioskPresence::isRequired($test);
        $isVerifiedSeb   = \App\Libraries\SebService::isVerifiedRequest($this->request, $userId);
        $isIphoneAllowed = !$isVerifiedSeb && \App\Libraries\DeviceFlagService::isIphoneBrowserAllowedForKiosk($this->request);
        $isKioskEntryOk  = !$isVerifiedSeb && !$isIphoneAllowed
            && !(\App\Libraries\SebService::isEnabled() && \App\Libraries\SebService::isSebRequest($this->request))
            && \App\Libraries\KioskPresence::hasVerifiedKioskEntryContext((int) $id, $userId, $this->request);

        if ($isKioskRequired && !$isVerifiedSeb && !$isIphoneAllowed && !$isKioskEntryOk) {
            return $this->denyKioskRedirect((int) $id, $userId, 'student/exam/start');
        }

        // Verify password if any
        $password = $this->request->getPost('password');
        if (!empty($test->password) && !hash_equals($test->password, (string)$password)) {
            return redirect()->back()->with('error', 'Password ujian salah.');
        }

        if ($activeAttempt) {
            if (\App\Libraries\AttemptStatus::fromRaw($activeAttempt->status)?->blocksResumption()) {
                return redirect()->to('/student/dashboard')->with('error', 'Sesi ujian Anda sedang dikunci atau dijeda oleh pengawas.');
            }
            if ($isVerifiedSeb) {
                \App\Libraries\DeviceFlagService::recordSebEntry(
                    (int) $id,
                    $userId,
                    'student/exam/start',
                    (int) $activeAttempt->id,
                    $this->request
                );
            } elseif ($isIphoneAllowed || \App\Libraries\DeviceFlagService::isIphoneBrowser($this->request)) {
                \App\Libraries\DeviceFlagService::recordInitialDeviceHint(
                    (int) $id,
                    $userId,
                    'student/exam/start',
                    (int) $activeAttempt->id,
                    $isKioskRequired,
                    $this->request
                );
            }
            return redirect()->to('/student/exam/take/' . $id);
        }

        // Check is_repeatable: if not repeatable and student already completed an attempt, block start
        if (empty($test->is_repeatable)) {
            $completed = $this->attemptModel->where('user_id', $userId)
                                             ->where('test_id', $id)
                                             ->where('status', \App\Libraries\AttemptStatus::COMPLETED->value)
                                             ->first();
            if ($completed) {
                return redirect()->to('/student/results/view/' . $id)->with('error', 'Ujian ini hanya dapat dikerjakan satu kali.');
            }
        }

        $examService = new \App\Libraries\ExamService();
        $attempt = $examService->generateAttempt((int)$id, (int)$userId, $this->request->getIPAddress());

        if (!$attempt) {
            return redirect()->to('/student/results/view/' . $id)->with('error', 'Ujian ini hanya dapat dikerjakan satu kali atau terjadi kesalahan saat menyiapkan ujian.');
        }

        if ($isVerifiedSeb) {
            \App\Libraries\DeviceFlagService::recordSebEntry(
                (int) $id,
                $userId,
                'student/exam/start',
                (int) $attempt->id,
                $this->request
            );
        } elseif ($isIphoneAllowed || \App\Libraries\DeviceFlagService::isIphoneBrowser($this->request)) {
            \App\Libraries\DeviceFlagService::recordInitialDeviceHint(
                (int) $id,
                $userId,
                'student/exam/start',
                (int) $attempt->id,
                $isKioskRequired,
                $this->request
            );
        }

        if ($test->exam_mode === 'static' && !empty($test->static_page_path)) {
            return redirect()->to(base_url($test->static_page_path));
        }
        return redirect()->to('/student/exam/take/' . $id);
    }

    /**
     * Exam Taking Interface
     */
    public function take($id)
    {
        $userId = session('user_id');
        $attempt = $this->attemptModel->getActiveAttemptCached($id, $userId);
        
        if (!$attempt) {
            return redirect()->to('/student/dashboard')->with('error', 'Ujian telah selesai atau belum dimulai.');
        }

        $attemptStatus = \App\Libraries\AttemptStatus::fromRaw($attempt->status);
        if (!$attemptStatus || !$attemptStatus->canAcceptWork()) {
            return redirect()->to('/student/dashboard')->with('error', 'Sesi ujian Anda sedang dikunci atau dijeda oleh pengawas.');
        }

        $test = $this->testModel->findCached($id);
        $auth = (new \App\Libraries\ExamService())->authorizeTestAccess(
            $test,
            (int) $userId,
            $this->request->getIPAddress(),
            $attempt,
            true,
            false
        );
        if (!$auth['ok']) {
            return redirect()->to('/student/dashboard')->with('error', $auth['message']);
        }

        $gate = \App\Libraries\KioskPresence::check(
            $test,
            $attempt,
            (int) $userId,
            $this->request,
            null,
            \App\Libraries\KioskPresence::PHASE_ENTRY
        );
        if (!$gate['ok']) {
            return $this->denyKioskRedirect((int) $id, (int) $userId, 'student/exam/take', (string) $gate['reason']);
        }

        if (empty($gate['kiosk_bypass']) && empty($gate['seb_verified'])) {
            \App\Libraries\DeviceFlagService::recordInitialDeviceHint(
                (int) $id,
                (int) $userId,
                'student/exam/take',
                (int) $attempt->id,
                \App\Libraries\KioskPresence::isRequired($test),
                $this->request
            );
        }

        if ($test->exam_mode == 'static' && !empty($test->static_page_path)) {
            return redirect()->to(base_url($test->static_page_path));
        }

        // Fetch questions generated for this attempt
        $db = \Config\Database::connect();
        $cache = service('cache');
        
        $questionsKey = "attempt_questions_{$attempt->id}";
        $questions = $cache->get($questionsKey);
        if (empty($questions)) {
            // Whitelist kolom: jangan pernah expose score/reaction_time/comment ke client
            $sql = "
                SELECT tl.id as log_id, tl.test_attempt_id, tl.question_id,
                       tl.question_text, tl.question_type, tl.question_difficulty,
                       tl.display_order, tl.num_answers, tl.answer_text, tl.is_unsure
                FROM test_logs tl
                WHERE tl.test_attempt_id = ?
                ORDER BY tl.display_order ASC
            ";
            $questions = $db->query($sql, [$attempt->id])->getResult();
            if (!empty($questions)) {
                try {
                    $cache->save($questionsKey, $questions, 7200); // 2 hours
                } catch (\Exception $e) {}
            }
        }

        if (empty($questions)) {
            return redirect()->to('/student/dashboard')->with('error', 'Gagal memuat soal ujian. Belum ada soal yang tersimpan untuk sesi ujian ini.');
        }

        // Fetch answers for all these questions
        $logIds = array_column($questions, 'log_id');
        $answers = [];
        if (!empty($logIds)) {
            $answersKey = "attempt_answers_{$attempt->id}";
            $answers = $cache->get($answersKey);
            if (empty($answers)) {
                // Whitelist kolom: is_correct (kunci jawaban) tidak boleh pernah sampai ke client
                $ansSql = "
                    SELECT tla.id as log_answer_id, tla.test_log_id, tla.answer_id,
                           tla.answer_text, tla.is_selected, tla.display_order, tla.position
                    FROM test_log_answers tla
                    WHERE tla.test_log_id IN ?
                    ORDER BY tla.display_order ASC
                ";
                $rawAnswers = $db->query($ansSql, [$logIds])->getResult();
                
                $answers = [];
                // Group answers by test_log_id
                foreach ($rawAnswers as $ans) {
                    $answers[$ans->test_log_id][] = $ans;
                }
                if (!empty($answers)) {
                    try {
                        $cache->save($answersKey, $answers, 7200); // 2 hours
                    } catch (\Exception $e) {}
                }
            }
        }

        // Merge Redis answers if any
        $redis = \App\Libraries\RedisClient::getInstance();
        try {
            if ($redis) {
                $redisKey = "exam_answers:{$attempt->id}";
                $redisAnswers = $redis->hGetAll($redisKey);
                
                if (!empty($redisAnswers)) {
                    foreach ($questions as &$q) {
                        if (isset($redisAnswers[$q->log_id])) {
                            $saved = json_decode($redisAnswers[$q->log_id], true);
                            if (is_array($saved) && array_key_exists('is_unsure', $saved)) {
                                $q->is_unsure = ((int) $saved['is_unsure']) === 1 ? 1 : 0;
                            }

                            if ($q->question_type == 3) {
                                // Essay override
                                if (is_array($saved) && array_key_exists('answer_text', $saved)) {
                                    $q->answer_text = $saved['answer_text'];
                                }
                            } elseif ($q->question_type == 4 || $q->question_type == 5) {
                                // Matching override
                                if (is_array($saved) && array_key_exists('matching_answers', $saved)) {
                                    $q->answer_text = json_encode($saved['matching_answers'] ?? []);
                                }
                            } else {
                                // Multiple Choice override
                                if (is_array($saved) && array_key_exists('selected_answers', $saved)) {
                                    $selectedIds = $saved['selected_answers'] ?? [];
                                    if (isset($answers[$q->log_id])) {
                                        foreach ($answers[$q->log_id] as &$ans) {
                                            $ans->is_selected = in_array($ans->answer_id, $selectedIds) ? 1 : 0;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            // If Redis fails, gracefully fall back to DB only
        }

        $settingModel = new \App\Models\SettingModel();
        $isAntiCheatEnabled = (bool)$settingModel->getValue('anti_cheat_enabled', false) || !empty($test->auto_submit_on_cheat);

        $wsToken = \App\Libraries\WebSocketToken::issueStudentToken(
            (int) $userId,
            (int) $attempt->id,
            (int) $id,
            \App\Libraries\SessionInvalidation::normalizeVersion(session('auth_version') ?? 1),
            null,
            true,
            session('role') === 'siswa' ? (is_string(session('login_token')) ? session('login_token') : null) : null
        );

        return view('student/exam/take', [
            'test' => $test,
            'attempt' => $attempt,
            'questions' => $questions,
            'answers' => $answers,
            'isAntiCheatEnabled' => $isAntiCheatEnabled,
            'wsToken' => $wsToken,
            'wsUrl' => \App\Libraries\WebSocketUrl::resolve($settingModel)
        ]);
    }


    /**
     * Save an answer via AJAX
     */
    public function saveAnswer()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error', 'message' => 'Bad request']);
        }

        $logId = $this->request->getPost('log_id');

        $testLogModel = new TestLogModel();
        $log = $testLogModel->findCached($logId);
        if (!$log) return $this->response->setJSON(['status' => 'error']);
        $questionType = (int) ($log->question_type ?? 1);

        $attemptModel = new \App\Models\TestAttemptModel();
        $attempt = $attemptModel->findCached($log->test_attempt_id);
        if (!$attempt || $attempt->user_id !== session('user_id')) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Unauthorized']);
        }

        if (!$this->passesKioskGate((int) $attempt->test_id, $attempt, (int) session('user_id'), 'student/exam/autosave')) {
            return $this->kioskBlockedJson();
        }

        if ($blocked = $this->nonWorkableAttemptResponse($attempt)) {
            return $blocked;
        }

        $test = $this->testModel->findCached($attempt->test_id);
        $auth = (new \App\Libraries\ExamService())->authorizeTestAccess(
            $test,
            (int) session('user_id'),
            $this->request->getIPAddress(),
            $attempt,
            true,
            false
        );
        if (!$auth['ok']) {
            if ($auth['reason'] === 'closed') {
                return $this->response->setJSON(['status' => 'kicked', 'message' => $auth['message']]);
            }
            return $this->response->setStatusCode($auth['http_status'] ?? 403)->setJSON([
                'status'  => 'error',
                'reason'  => $auth['reason'],
                'message' => $auth['message'],
            ]);
        }

        // Release session lock early to prevent Redis bottleneck and CSRF token loss on concurrent AJAX
        session_write_close();

        $payload = [];
        $hasUnsureParam = $this->request->getPost('is_unsure') !== null;
        if ($questionType === 3) {
            $answerText = $this->request->getPost('answer_text');
            if ($answerText !== null) {
                $payload['answer_text'] = mb_substr((string) $answerText, 0, 5000);
                $payload['answered_at'] = date('Y-m-d H:i:s');
            }
        } elseif ($questionType === 4 || $questionType === 5) {
            $matchingRaw = $this->request->getPost('matching_answers_json');
            if ($matchingRaw !== null) {
                $payload['matching_answers'] = json_decode((string) $matchingRaw, true) ?: [];
                $payload['answered_at'] = date('Y-m-d H:i:s');
            }
        } else {
            if ($this->request->getPost('selected_answers') !== null || !$hasUnsureParam) {
                $selectedIds = $this->request->getPost('selected_answers') ?? [];
                if (!is_array($selectedIds)) {
                    $selectedIds = [$selectedIds];
                }
                $payload['selected_answers'] = $selectedIds;
                $payload['answered_at'] = date('Y-m-d H:i:s');
            }
        }
        if ($hasUnsureParam) {
            $payload['is_unsure'] = in_array((string) $this->request->getPost('is_unsure'), ['1', 'true', 'on'], true) ? 1 : 0;
        }

        // Save payload to Redis (Write-Behind Cache)
        $attemptId = $log->test_attempt_id;
        $redisKey = "exam_answers:{$attemptId}";
        
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $existingRaw = $redis->hGet($redisKey, (string) $logId);
                if (is_string($existingRaw) && $existingRaw !== '') {
                    $existingPayload = json_decode($existingRaw, true);
                    if (is_array($existingPayload)) {
                        $payload = array_merge($existingPayload, $payload);
                    }
                }
                $redis->hSet($redisKey, $logId, json_encode($payload));
                // Jangan beri TTL pendek: kebijakan volatile-lru dapat meng-evict key ber-TTL.
                // Key dibersihkan eksplisit saat flush/finish/reset/delete.
                $redis->persist($redisKey);
            } else {
                // FAIL-CLOSED: Redis unavailable — refuse to silently drop the answer.
                log_message('critical', "[FAIL-CLOSED] saveAnswer: Redis unavailable for attempt #{$attemptId}, log #{$logId}. Answer NOT saved.");
                return $this->response->setStatusCode(503)->setJSON([
                    'status'  => 'error',
                    'message' => 'Sistem penyimpanan sementara tidak dapat diakses. Jawaban Anda belum tersimpan. Mohon tunggu sebentar dan coba kirim ulang.',
                ]);
            }
        } catch (\Throwable $e) {
            log_message('critical', "[FAIL-CLOSED] saveAnswer: Redis exception for attempt #{$attemptId}, log #{$logId}: " . $e->getMessage());
            return $this->response->setStatusCode(503)->setJSON([
                'status'  => 'error',
                'message' => 'Sistem penyimpanan sementara tidak dapat diakses. Jawaban Anda belum tersimpan. Mohon tunggu sebentar dan coba kirim ulang.',
            ]);
        }

        return $this->response->setJSON(['status' => 'success']);
    }

    /**
     * Finish and Submit Exam
     */
    public function finish($id)
    {
        $userId = session('user_id');
        $attempt = $this->attemptModel->getActiveAttemptCached($id, $userId);
        
        if ($attempt && !\App\Libraries\AttemptStatus::fromRaw($attempt->status)?->canAcceptWork()) {
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(409)->setJSON([
                    'status'               => 'kicked',
                    'reason'               => 'locked',
                    'attempt_id'           => (int) $attempt->id,
                    'access_request_token' => \App\Libraries\StudentAccessRequestService::issueAccessRequestToken((int) $userId, (int) $attempt->id, (int) $attempt->test_id),
                    'message'              => 'Sesi ujian sedang dikunci dan tidak dapat dikumpulkan.',
                ]);
            }
            return redirect()->to('/student/dashboard')->with('error', 'Sesi ujian sedang dikunci dan tidak dapat dikumpulkan.');
        }

        if ($attempt) {
            $test = $this->testModel->findCached($id);
            $auth = (new \App\Libraries\ExamService())->authorizeTestAccess(
                $test,
                (int) $userId,
                $this->request->getIPAddress(),
                $attempt,
                true,
                true
            );
            if (!$auth['ok']) {
                if ($this->request->isAJAX()) {
                    return $this->response->setStatusCode($auth['http_status'] ?? 403)->setJSON([
                        'status'  => 'error',
                        'reason'  => $auth['reason'],
                        'message' => $auth['message'],
                    ]);
                }
                return redirect()->to('/student/dashboard')->with('error', $auth['message']);
            }

            if (!$this->passesKioskGate((int) $id, $attempt, (int) $userId, 'student/exam/finish')) {
                if ($this->request->isAJAX()) {
                    return $this->kioskBlockedJson();
                }
                return $this->denyKioskRedirect((int) $id, (int) $userId, 'student/exam/finish', null, false);
            }

            if (!$this->flushRedisAnswersToDb($attempt->id)) {
                $syncErrMsg = 'Gagal menyinkronkan jawaban ke database. Jawaban Anda tetap tersimpan sementara; silakan coba lagi.';
                if ($this->request->isAJAX()) {
                    return $this->response->setStatusCode(503)->setJSON([
                        'status'  => 'error',
                        'state'   => 'sync_pending_retry',
                        'reason'  => 'flush_failed',
                        'message' => $syncErrMsg,
                    ]);
                }
                return redirect()->to('/student/exam/take/' . $id)->with('error', $syncErrMsg);
            }

            $scorer = new \App\Libraries\ScoringEngine();
            $scored = $scorer->calculateAndSaveScore((int) $attempt->id);
            if (!$scored) {
                $fresh = $this->attemptModel->find($attempt->id);
                if (!$fresh || \App\Libraries\AttemptStatus::fromRaw($fresh->status) !== \App\Libraries\AttemptStatus::COMPLETED) {
                    $scoreErrMsg = 'Gagal menyimpan penilaian akhir ujian. Silakan coba kumpulkan ulang.';
                    if ($this->request->isAJAX()) {
                        return $this->response->setStatusCode(503)->setJSON([
                            'status'  => 'error',
                            'state'   => 'scoring_failed_retry',
                            'reason'  => 'scoring_failed',
                            'message' => $scoreErrMsg,
                        ]);
                    }
                    return redirect()->to('/student/exam/take/' . $id)->with('error', $scoreErrMsg);
                }
            }
            
            $this->activityLog->log('finish_test', $userId, 'test', $id, "Menyelesaikan ujian");
            $this->attemptModel->clearCacheForAttempt($attempt->id, (int)$id, (int)$userId);
            $finishDev = trim((string) ($this->request->getHeaderLine('X-Kiosk-Device-Id') ?: ($this->request->getPost('device_id') ?? '')));
            \App\Libraries\KioskPresence::clearDeviceUserMapping((int) $userId, $finishDev !== '' ? $finishDev : null);
        }

        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'status' => 'success',
                'redirect' => site_url('/student/results/view/' . $id)
            ]);
        }

        return redirect()->to('/student/results/view/' . $id);
    }

    public function reportCheat()
    {
        $userId = session('user_id');
        $attemptId = $this->request->getPost('attempt_id') ?? $this->request->getGet('attempt_id');
        $cheatType = $this->request->getPost('type') ?? 'unknown';

        $examService = new \App\Libraries\ExamService();
        $result = $examService->handleCheat((int)$attemptId, (int)$userId, $cheatType);
        if (($result['status'] ?? '') === 'error' && ($result['action'] ?? '') !== 'kick') {
            return $this->response->setStatusCode(503)->setJSON($result);
        }

        if (isset($result['action']) && $result['action'] === 'lock') {
            session()->destroy();
        }

        return $this->response->setJSON($result);
    }


    private function denyKioskRedirect(int $testId, int $userId, string $endpoint, ?string $reasonOverride = null, bool $shouldAudit = true)
    {
        $resolvedUserId  = $userId > 0 ? $userId : (int) session('user_id');
        $effectiveReason = ($reasonOverride !== null && $reasonOverride !== '')
            ? $reasonOverride
            : \App\Libraries\SebService::denyAuditReason($this->request, null, $resolvedUserId);

        if ($shouldAudit) {
            \App\Libraries\KioskPresence::audit($testId, $userId, $effectiveReason, $endpoint);
        }

        $redirect = redirect()->to('/student/dashboard')
            ->with('error', \App\Libraries\SebService::messageForBlockedRequest($this->request, null, $effectiveReason));
        if (\App\Libraries\SebService::shouldOfferLaunch($this->request)) {
            $redirect = $redirect->with('show_seb_launch', true);
        }

        return $redirect;
    }

    private function kioskBlockedJson(?string $gateReason = null): \CodeIgniter\HTTP\ResponseInterface
    {
        $effectiveReason = $gateReason ?? $this->lastKioskGateReason;
        $userId          = (int) (session('user_id') ?? 0);

        if (in_array($effectiveReason, ['seb_config_mismatch', 'seb_unverified', 'seb_required'], true)) {
            $reason = $effectiveReason;
        } else {
            $sebDeny = \App\Libraries\SebService::denyAuditReason($this->request, null, $userId);
            $reason  = in_array($sebDeny, ['seb_config_mismatch', 'seb_unverified', 'seb_required'], true)
                ? $sebDeny
                : 'kiosk_required';
        }
        $kioskReason = ($effectiveReason !== null && $effectiveReason !== '') ? $effectiveReason : $reason;

        return $this->response->setStatusCode(403)->setJSON([
            'status'       => 'error',
            'message'      => \App\Libraries\SebService::messageForBlockedRequest($this->request, null, $kioskReason),
            'reason'       => $reason,
            'kiosk_reason' => $kioskReason,
            'csrf_name'    => csrf_token(),
            'csrf_token'   => csrf_hash(),
        ]);
    }

    /**
     * Gerbang kiosk untuk jalur web desktop. Lihat App\Libraries\KioskPresence.
     *
     * $userId dioper eksplisit: autoSync() memanggil session_write_close() lebih
     * dulu, jadi jangan mengandalkan helper session di dalam sini.
     */
    private function passesKioskGate(int $testId, $attempt, int $userId, string $endpoint): bool
    {
        $test = $this->testModel->findCached($testId);
        $gate = \App\Libraries\KioskPresence::check($test, $attempt, $userId, $this->request);
        if (!$gate['ok']) {
            $gateReason                = (string) ($gate['reason'] ?? 'no_heartbeat');
            $this->lastKioskGateReason = $gateReason;
            \App\Libraries\KioskPresence::audit($testId, $userId, $gateReason, $endpoint);
            return false;
        }
        $this->lastKioskGateReason = null;
        return true;
    }

    /**
     * Helper to automatically flush Redis cached answers to MySQL every 1 minute
     */
    public function autoSync()
    {
        $attemptId = $this->request->getPost('attempt_id');
        $userId = session('user_id');
        $clientIp = $this->request->getIPAddress();

        // Release session lock early
        session_write_close();

        $attempt = $this->attemptModel->findCached($attemptId);
        if (!$attempt || (string)$attempt->user_id !== (string)$userId) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Invalid attempt.']);
        }
        if ($blocked = $this->nonWorkableAttemptResponse($attempt)) {
            return $blocked;
        }

        $test = $this->testModel->findCached($attempt->test_id);
        $auth = (new \App\Libraries\ExamService())->authorizeTestAccess(
            $test,
            (int) $userId,
            $clientIp,
            $attempt,
            true,
            false
        );
        if (!$auth['ok']) {
            if ($auth['reason'] === 'closed') {
                return $this->response->setJSON(['status' => 'kicked', 'message' => $auth['message']]);
            }
            return $this->response->setStatusCode($auth['http_status'] ?? 403)->setJSON([
                'status'  => 'error',
                'reason'  => $auth['reason'],
                'message' => $auth['message'],
            ]);
        }

        if (!$this->passesKioskGate((int) $attempt->test_id, $attempt, (int) $userId, 'student/exam/auto-sync')) {
            return $this->kioskBlockedJson();
        }

        // Flush redis cache
        if (!$this->flushRedisAnswersToDb($attemptId)) {
            return $this->response->setStatusCode(503)->setJSON([
                'status'  => 'error',
                'state'   => 'sync_pending_retry',
                'reason'  => 'flush_failed',
                'message' => 'Gagal menyinkronkan jawaban ke database.',
            ]);
        }

        return $this->response->setJSON(['status' => 'success']);
    }

    /**
     * Helper to flush Redis cached answers to MySQL and check score
     */
    public function checkCurrentScore()
    {
        $attemptId = $this->request->getPost('attempt_id');
        $userId = session('user_id');
        $clientIp = $this->request->getIPAddress();

        // Release session lock early
        session_write_close();

        $attemptModel = new \App\Models\TestAttemptModel();
        $attempt = $attemptModel->findCached($attemptId);
        if (!$attempt || (string)$attempt->user_id !== (string)$userId) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Invalid attempt.']);
        }
        if ($blocked = $this->nonWorkableAttemptResponse($attempt)) {
            return $blocked;
        }

        $test = $this->testModel->findCached($attempt->test_id);
        $auth = (new \App\Libraries\ExamService())->authorizeTestAccess(
            $test,
            (int) $userId,
            $clientIp,
            $attempt,
            true,
            false
        );
        if (!$auth['ok']) {
            if ($auth['reason'] === 'closed') {
                return $this->response->setJSON(['status' => 'kicked', 'message' => $auth['message']]);
            }
            return $this->response->setStatusCode($auth['http_status'] ?? 403)->setJSON([
                'status'  => 'error',
                'reason'  => $auth['reason'],
                'message' => $auth['message'],
            ]);
        }

        // Flush redis cache first
        if (!$this->flushRedisAnswersToDb($attemptId)) {
            return $this->response->setStatusCode(503)->setJSON([
                'status'  => 'error',
                'state'   => 'sync_pending_retry',
                'reason'  => 'flush_failed',
                'message' => 'Gagal menyinkronkan jawaban sebelum mengecek skor.',
            ]);
        }

        // Preview score
        $scoringEngine = new \App\Libraries\ScoringEngine();
        $score = $scoringEngine->calculateScorePreview($attemptId);

        return $this->response->setJSON([
            'status' => 'success',
            'score' => $score
        ]);
    }

    private function nonWorkableAttemptResponse(object $attempt): ?\CodeIgniter\HTTP\ResponseInterface
    {
        $status = \App\Libraries\AttemptStatus::fromRaw($attempt->status);
        if ($status !== null && $status->canAcceptWork()) {
            return null;
        }

        if ($status === \App\Libraries\AttemptStatus::PAUSED || $status === \App\Libraries\AttemptStatus::LOCKED) {
            $reason = \App\Libraries\AttemptStatus::resolveEffectivePauseReason(
                $status->value,
                $status !== \App\Libraries\AttemptStatus::LOCKED,
                (int) ($attempt->cheat_strikes ?? 0),
                $attempt->pause_reason ?? null
            );
            return $this->response->setJSON([
                'status'               => 'kicked',
                'reason'               => 'locked',
                'pause_reason'         => $reason,
                'attempt_id'           => (int) $attempt->id,
                'access_request_token' => \App\Libraries\StudentAccessRequestService::issueAccessRequestToken((int) $attempt->user_id, (int) $attempt->id, (int) $attempt->test_id),
                'message'              => \App\Libraries\AttemptStatus::messageForPauseReason($reason, $status),
            ]);
        }

        if ($status === \App\Libraries\AttemptStatus::COMPLETED) {
            return $this->response->setJSON([
                'status'  => 'kicked',
                'message' => 'Ujian Anda telah diselesaikan (waktu habis/dikumpulkan).',
            ]);
        }

        return $this->response->setJSON([
            'status'  => 'kicked',
            'message' => 'Ujian Anda telah dikunci karena melanggar aturan.',
        ]);
    }

    private function flushRedisAnswersToDb($attemptId): bool
    {
        $examService = new \App\Libraries\ExamService();
        return $examService->flushRedisAnswersToDb((int)$attemptId);
    }
}
