<?php

namespace App\Libraries;

use App\Models\TestModel;
use App\Models\TestAttemptModel;
use App\Models\QuestionModel;
use App\Models\AnswerModel;
use App\Models\TestLogModel;
use App\Models\TestLogAnswerModel;
use App\Models\ActivityLogModel;
use Config\Database;

class ExamService
{
    protected TestModel $testModel;
    protected TestAttemptModel $attemptModel;
    protected QuestionModel $questionModel;
    protected AnswerModel $answerModel;
    protected TestLogModel $testLogModel;
    protected TestLogAnswerModel $testLogAnswerModel;
    protected ActivityLogModel $activityLog;

    public function __construct()
    {
        $this->testModel = new TestModel();
        $this->attemptModel = new TestAttemptModel();
        $this->questionModel = new QuestionModel();
        $this->answerModel = new AnswerModel();
        $this->testLogModel = new TestLogModel();
        $this->testLogAnswerModel = new TestLogAnswerModel();
        $this->activityLog = new ActivityLogModel();
    }

    /**
     * Unified authorization gate for accessing, starting, or interacting with an exam.
     *
     * Validates: test existence/is_enabled, schedule begin_time/end_time (honouring
     * active attempt duration + submission grace when resuming/saving/finishing),
     * group membership (test_groups + user_groups unless admin or owning guru),
     * and ip_range (exact IP, CIDR, dash range, wildcard, or '*').
     *
     * @return array{ok: bool, reason?: string, message?: string, http_status?: int}
     */
    public function authorizeTestAccess(
        ?object $test,
        int $userId,
        string $clientIp,
        ?object $existingAttempt = null,
        bool $isActiveInteraction = false,
        bool $isFinish = false
    ): array {
        if (!$test || !empty($test->deleted_at)) {
            return [
                'ok'          => false,
                'reason'      => 'not_found',
                'message'     => 'Ujian tidak tersedia.',
                'http_status' => 404,
            ];
        }

        if (!(int) ($test->is_enabled ?? 0)) {
            return [
                'ok'          => false,
                'reason'      => 'disabled',
                'message'     => 'Ujian tidak tersedia atau sedang dinonaktifkan.',
                'http_status' => 403,
            ];
        }

        if ($userId <= 0) {
            return [
                'ok'          => false,
                'reason'      => 'unauthorized',
                'message'     => 'Silakan login terlebih dahulu.',
                'http_status' => 401,
            ];
        }

        $db      = Database::connect();
        $userRow = $db->table('users')
            ->select('id, role, is_active')
            ->where('id', $userId)
            ->where('deleted_at', null)
            ->get()
            ->getRow();

        if (!$userRow || !(int) $userRow->is_active) {
            return [
                'ok'          => false,
                'reason'      => 'inactive_user',
                'message'     => 'Akun Anda tidak aktif. Silakan hubungi pengawas.',
                'http_status' => 403,
            ];
        }

        $isPrivilegedPreview = $userRow->role === 'admin'
            || ($userRow->role === 'guru' && (int) ($test->user_id ?? 0) === $userId);

        if (!$isPrivilegedPreview) {
            $hasGroupAccess = (bool) $db->table('test_groups tg')
                ->select('tg.group_id')
                ->join('user_groups ug', 'ug.group_id = tg.group_id')
                ->where('tg.test_id', (int) $test->id)
                ->where('ug.user_id', $userId)
                ->limit(1)
                ->get()
                ->getRow();

            if (!$hasGroupAccess) {
                return [
                    'ok'          => false,
                    'reason'      => 'group_denied',
                    'message'     => 'Anda tidak terdaftar pada kelompok peserta ujian ini.',
                    'http_status' => 403,
                ];
            }
        }

        if (!self::matchesIpRange($clientIp, $test->ip_range ?? '*')) {
            return [
                'ok'          => false,
                'reason'      => 'ip_denied',
                'message'     => 'Akses ujian tidak diizinkan dari alamat IP Anda.',
                'http_status' => 403,
            ];
        }

        $nowTs = time();
        if (!empty($test->begin_time)) {
            $beginTs = strtotime((string) $test->begin_time);
            if ($beginTs !== false && $nowTs < $beginTs) {
                return [
                    'ok'          => false,
                    'reason'      => 'not_yet',
                    'message'     => 'Ujian belum dimulai.',
                    'http_status' => 403,
                ];
            }
        }

        if (!$existingAttempt || !$isActiveInteraction) {
            if (!empty($test->end_time)) {
                $endTs = strtotime((string) $test->end_time);
                if ($endTs !== false && $nowTs > $endTs) {
                    return [
                        'ok'          => false,
                        'reason'      => 'closed',
                        'message'     => 'Waktu ujian telah berakhir.',
                        'http_status' => 403,
                    ];
                }
            }
            return ['ok' => true];
        }

        $graceSeconds = $isFinish ? 300 : 60;
        $durationMins = (int) ($test->duration_minutes ?? 0);
        if ($durationMins > 0 && !empty($existingAttempt->started_at)) {
            $startedTs = strtotime((string) $existingAttempt->started_at);
            if ($startedTs !== false && $nowTs > ($startedTs + ($durationMins * 60) + $graceSeconds)) {
                return [
                    'ok'          => false,
                    'reason'      => 'closed',
                    'message'     => 'Waktu ujian Anda telah habis.',
                    'http_status' => 403,
                ];
            }
            return ['ok' => true];
        }

        if (!empty($test->end_time)) {
            $endTs = strtotime((string) $test->end_time);
            if ($endTs !== false && $nowTs > ($endTs + $graceSeconds)) {
                return [
                    'ok'          => false,
                    'reason'      => 'closed',
                    'message'     => 'Waktu ujian telah berakhir.',
                    'http_status' => 403,
                ];
            }
        }

        return ['ok' => true];
    }

    /**
     * Evaluate whether a client IP satisfies a test's ip_range rule.
     * Supports '*', comma/whitespace/semicolon lists, exact IPv4/IPv6, CIDR, IPv4 wildcards, and '-' ranges.
     */
    public static function matchesIpRange(string $clientIp, ?string $ipRange): bool
    {
        $rawRange = trim((string) $ipRange);
        if ($rawRange === '' || $rawRange === '*') {
            return true;
        }

        $clientIp = trim($clientIp);
        if ($clientIp === '' || filter_var($clientIp, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $rules = preg_split('/[\s,;]+/', $rawRange, -1, PREG_SPLIT_NO_EMPTY);
        if (!$rules) {
            return true;
        }

        $clientBin = @inet_pton($clientIp);
        if ($clientBin === false) {
            return false;
        }

        foreach ($rules as $rule) {
            if ($rule === '*') {
                return true;
            }

            // 1. CIDR (IPv4 or IPv6)
            if (str_contains($rule, '/')) {
                [$net, $maskStr] = explode('/', $rule, 2);
                if (!ctype_digit($maskStr)) {
                    continue;
                }
                $netBin = @inet_pton(trim($net));
                if ($netBin === false || strlen($netBin) !== strlen($clientBin)) {
                    continue;
                }
                $maxBits = strlen($clientBin) * 8;
                $mask    = (int) $maskStr;
                if ($mask < 0 || $mask > $maxBits) {
                    continue;
                }
                if (self::binMatchesCidr($clientBin, $netBin, $mask)) {
                    return true;
                }
                continue;
            }

            // 2. IPv4 wildcard (e.g. 192.168.1.*, 10.20.*)
            if (str_contains($rule, '*') && filter_var($clientIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                if (self::ipv4MatchesWildcard($clientIp, $rule)) {
                    return true;
                }
                continue;
            }

            // 3. Dash range (e.g. 192.168.1.10-192.168.1.50)
            if (str_contains($rule, '-')) {
                [$startIp, $endIp] = explode('-', $rule, 2);
                $startBin = @inet_pton(trim($startIp));
                $endBin   = @inet_pton(trim($endIp));
                if (
                    $startBin !== false
                    && $endBin !== false
                    && strlen($startBin) === strlen($clientBin)
                    && strlen($endBin) === strlen($clientBin)
                    && strcmp($clientBin, $startBin) >= 0
                    && strcmp($clientBin, $endBin) <= 0
                ) {
                    return true;
                }
                continue;
            }

            // 4. Exact IP match (normalized via inet_pton for IPv6 canonical equivalence)
            $ruleBin = @inet_pton($rule);
            if ($ruleBin !== false && $ruleBin === $clientBin) {
                return true;
            }
        }

        return false;
    }

    private static function binMatchesCidr(string $ipBin, string $netBin, int $maskBits): bool
    {
        $fullBytes     = intdiv($maskBits, 8);
        $remainingBits = $maskBits % 8;

        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($netBin, 0, $fullBytes)) {
            return false;
        }
        if ($remainingBits > 0) {
            $maskByte = (0xFF << (8 - $remainingBits)) & 0xFF;
            if ((ord($ipBin[$fullBytes]) & $maskByte) !== (ord($netBin[$fullBytes]) & $maskByte)) {
                return false;
            }
        }

        return true;
    }

    private static function ipv4MatchesWildcard(string $ip, string $pattern): bool
    {
        $ipParts      = explode('.', $ip);
        $patternParts = explode('.', $pattern);

        if (count($ipParts) !== 4 || count($patternParts) > 4 || count($patternParts) === 0) {
            return false;
        }

        if (end($patternParts) === '*' && count($patternParts) < 4) {
            while (count($patternParts) < 4) {
                $patternParts[] = '*';
            }
        }

        if (count($patternParts) !== 4) {
            return false;
        }

        foreach ($patternParts as $idx => $part) {
            if ($part === '*') {
                continue;
            }
            $regex = '/^' . str_replace('\*', '[0-9]*', preg_quote($part, '/')) . '$/';
            if (preg_match($regex, $ipParts[$idx]) !== 1) {
                return false;
            }
        }

        return true;
    }

    private const GENERATE_MAX_RETRIES = 6;

    /**
     * Generate Exam Attempt for a user.
     * Avoids empty-range `SELECT ... FOR UPDATE` gap locks (which deadlock across
     * concurrent students on the same test) while preserving single-attempt
     * guarantees via PK row locks on retake, unique key `user_test_attempt_unique`,
     * and jittered retries on transient lock/deadlock errors.
     */
    public function generateAttempt(int $testId, int $userId, string $ipAddress, int $retryDepth = 0): ?object
    {
        $db   = Database::connect();
        $test = $this->testModel->find($testId);
        $auth = $this->authorizeTestAccess($test, $userId, $ipAddress, null, false, false);
        if (!$auth['ok']) {
            return null;
        }

        for ($attemptIdx = $retryDepth; $attemptIdx <= self::GENERATE_MAX_RETRIES; $attemptIdx++) {
            $active = $this->findActiveAttemptRow($db, $testId, $userId);
            if ($active) {
                return $active;
            }

            $existing = $db->table('test_attempts')
                ->select('id')
                ->where('user_id', $userId)
                ->where('test_id', $testId)
                ->where('status', AttemptStatus::COMPLETED->value)
                ->orderBy('id', 'DESC')
                ->limit(1)
                ->get()
                ->getRow();

            if ($existing && empty($test->is_repeatable)) {
                return null;
            }

            $nextAttemptNumber = 1;
            if (!$existing) {
                $lastAttempt = $this->attemptModel->where('test_id', $testId)
                    ->where('user_id', $userId)
                    ->selectMax('attempt_number')
                    ->first();
                $nextAttemptNumber = ($lastAttempt && !empty($lastAttempt->attempt_number))
                    ? (int) $lastAttempt->attempt_number + 1
                    : 1;
            }

            $attemptId = 0;
            $txErr     = null;
            $completed = false;

            $db->transStart();
            try {
                if ($existing) {
                    $lockedRow = $db->query(
                        'SELECT id, status FROM test_attempts WHERE id = ? LIMIT 1 FOR UPDATE',
                        [(int) $existing->id]
                    )->getRow();

                    if (!$lockedRow) {
                        $db->transRollback();
                        $db->resetTransStatus();
                        if ($attemptIdx < self::GENERATE_MAX_RETRIES) {
                            $this->sleepRetryJitter($attemptIdx);
                            continue;
                        }
                        return null;
                    }

                    $lockedStatus = (int) $lockedRow->status;
                    if (in_array($lockedStatus, AttemptStatus::activeQueryValues(), true)) {
                        $db->transRollback();
                        $db->resetTransStatus();
                        return $this->attemptModel->find((int) $lockedRow->id);
                    }
                    if ($lockedStatus !== AttemptStatus::COMPLETED->value) {
                        $db->transRollback();
                        $db->resetTransStatus();
                        return null;
                    }

                    $attemptId    = (int) $lockedRow->id;
                    $retakeUpdate = [
                        'status'        => 1,
                        'started_at'    => date('Y-m-d H:i:s'),
                        'finished_at'   => null,
                        'score'         => null,
                        'cheat_strikes' => 0,
                    ];
                    if (AttemptReasonSchema::hasColumns($db)) {
                        $retakeUpdate['pause_reason']      = 'none';
                        $retakeUpdate['completion_reason'] = 'none';
                    }

                    $db->table('test_attempts')
                        ->where('id', $attemptId)
                        ->update($retakeUpdate);

                    $existingLogIds = $db->table('test_logs')->select('id')->where('test_attempt_id', $attemptId)->get()->getResultArray();
                    if (!empty($existingLogIds)) {
                        $logIdList = array_column($existingLogIds, 'id');
                        $db->table('test_log_answers')->whereIn('test_log_id', $logIdList)->delete();
                        $db->table('test_logs')->where('test_attempt_id', $attemptId)->delete();
                    }

                    $this->attemptModel->clearCacheForAttempt($attemptId, $testId, $userId);
                } else {
                    $attemptData = [
                        'test_id'        => $testId,
                        'user_id'        => $userId,
                        'attempt_number' => $nextAttemptNumber,
                        'status'         => 1,
                        'started_at'     => date('Y-m-d H:i:s'),
                    ];

                    $inserted = (bool) $this->attemptModel->insert($attemptData);
                    if (!$inserted) {
                        $dbErr = $db->error();
                        if ($this->isTransientAttemptRace($dbErr, null)) {
                            $db->transRollback();
                            $db->resetTransStatus();
                            $concurrent = $this->findActiveAttemptRow($db, $testId, $userId);
                            if ($concurrent) {
                                return $concurrent;
                            }
                            if ($attemptIdx < self::GENERATE_MAX_RETRIES) {
                                $this->sleepRetryJitter($attemptIdx);
                                continue;
                            }
                            return null;
                        }
                        $db->transRollback();
                        $db->resetTransStatus();
                        return null;
                    }

                    $attemptId = (int) $this->attemptModel->getInsertID();
                    if ($attemptId <= 0) {
                        $db->transRollback();
                        $db->resetTransStatus();
                        return null;
                    }
                }

                $this->populateAttemptQuestions($db, $test, $attemptId, $ipAddress);
                $db->transComplete();
                $completed = $db->transStatus() !== false;
                if (!$completed) {
                    $dbErr = $db->error();
                    if ($this->isTransientAttemptRace($dbErr, null)) {
                        $db->resetTransStatus();
                        $concurrent = $this->findActiveAttemptRow($db, $testId, $userId);
                        if ($concurrent) {
                            return $concurrent;
                        }
                        if ($attemptIdx < self::GENERATE_MAX_RETRIES) {
                            $this->sleepRetryJitter($attemptIdx);
                            continue;
                        }
                    }
                    return null;
                }
            } catch (\Throwable $e) {
                $txErr = $e;
                $dbErr = $db->error();
                try {
                    $db->transRollback();
                    $db->resetTransStatus();
                } catch (\Throwable $rollbackEx) {
                    log_message('warning', 'ExamService::generateAttempt rollback error: ' . $rollbackEx->getMessage());
                }

                if ($this->isTransientAttemptRace($dbErr, $txErr)) {
                    $concurrent = $this->findActiveAttemptRow($db, $testId, $userId);
                    if ($concurrent) {
                        return $concurrent;
                    }
                    if ($attemptIdx < self::GENERATE_MAX_RETRIES) {
                        $this->sleepRetryJitter($attemptIdx);
                        continue;
                    }
                    return null;
                }

                throw $txErr;
            }

            if ($completed && $attemptId > 0) {
                return $this->finalizeCreatedAttempt($db, $test, $testId, $userId, $attemptId);
            }
        }

        return null;
    }

    private function findActiveAttemptRow(object $db, int $testId, int $userId): ?object
    {
        return $this->attemptModel
            ->where('user_id', $userId)
            ->where('test_id', $testId)
            ->whereIn('status', AttemptStatus::activeQueryValues())
            ->orderBy('id', 'DESC')
            ->first() ?: null;
    }

    private function isTransientAttemptRace(array $dbErr, ?\Throwable $e): bool
    {
        $errCode = (int) ($e ? $e->getCode() : ($dbErr['code'] ?? 0));
        $errMsg  = $e ? $e->getMessage() : (string) ($dbErr['message'] ?? '');

        return in_array($errCode, [1062, 1213, 1205], true)
            || str_contains($errMsg, '1062')
            || str_contains($errMsg, '1213')
            || str_contains($errMsg, '1205')
            || str_contains($errMsg, 'Deadlock')
            || str_contains($errMsg, 'Lock wait timeout')
            || str_contains($errMsg, 'user_test_attempt_unique');
    }

    private function sleepRetryJitter(int $attemptIdx): void
    {
        $factor = min(4, $attemptIdx + 1);
        usleep(random_int(15000, 45000) * $factor);
    }

    private function populateAttemptQuestions(object $db, object $test, int $attemptId, string $ipAddress): void
    {
        $testId = (int) $test->id;

        // 2. Generate Questions from Subject Sets
        $sets = $db->table('test_subject_sets')->where('test_id', $testId)->get()->getResult();

        $displayOrder = 1;

        foreach ($sets as $set) {
            $subjects = $db->table('test_subjects')->where('test_subject_set_id', $set->id)->get()->getResultArray();
            $subjectIds = array_column($subjects, 'subject_id');

            if (empty($subjectIds)) {
                continue;
            }

            // Guard: set yang dibatasi topik hanya boleh menarik dari subject pemilik topik.
            // Mencegah exclusion diam-diam soal dari subject lain yang tidak punya topic ini.
            if (!empty($set->topic_id)) {
                $topicOwner = $db->table('topics')
                                 ->select('subject_id')
                                 ->where('id', $set->topic_id)
                                 ->where('deleted_at', null)
                                 ->get()->getRow();
                if ($topicOwner) {
                    $subjectIds = [(int) $topicOwner->subject_id];
                }
            }

            // Fetch eligible question IDs to shuffle in PHP (eliminates ORDER BY RAND())
            $qBuilder = $db->table('questions')
                           ->select('id')
                           ->whereIn('subject_id', $subjectIds)
                           ->where('is_enabled', 1)
                           ->orderBy('id', 'ASC');

            // Jika set dibatasi ke topik/bab tertentu, ambil hanya dari topik itu
            if (!empty($set->topic_id)) {
                $qBuilder->where('topic_id', $set->topic_id);
            }

            if ($set->question_type != 0) {
                $qBuilder->where('type', $set->question_type);
            }
            if ($set->difficulty != 0) {
                $qBuilder->where('difficulty', $set->difficulty);
            }

            $questionRows = $qBuilder->get()->getResult();
            $questionIds = array_column($questionRows, 'id');

            if (empty($questionIds)) {
                continue;
            }

            // Deterministic question pool selection per test & subject set (always fixed set of questions for the test)
            mt_srand($test->id * 100000 + $set->id);
            shuffle($questionIds);
            mt_srand(); // reset seed

            // Slice to get the required quantity
            $selectedIds = array_slice($questionIds, 0, $set->quantity);
            if (empty($selectedIds)) {
                continue;
            }

            // Fetch full rows for the selected IDs
            $questions = $db->table('questions')
                            ->whereIn('id', $selectedIds)
                            ->get()
                            ->getResult();

            // To preserve the initial order, sort the fetched questions based on the position in $selectedIds
            $idToIndex = array_flip($selectedIds);
            usort($questions, function ($a, $b) use ($idToIndex) {
                return $idToIndex[$a->id] <=> $idToIndex[$b->id];
            });

            foreach ($questions as $q) {
                // Insert into test_logs
                $this->testLogModel->insert([
                    'test_attempt_id'     => $attemptId,
                    'question_id'         => $q->id,
                    'question_text'       => $q->description,
                    'question_type'       => $q->type,
                    'question_difficulty' => $q->difficulty,
                    'display_order'       => $displayOrder,
                    'num_answers'         => $set->num_answers ?: 0,
                    'user_ip'             => $ipAddress,
                ]);
                
                $testLogId = $this->testLogModel->getInsertID();

                // Fetch answers
                $answers = $this->answerModel->getAnswersByQuestion($q->id);
                
                // Shuffle answers if test configured to randomize answers
                if ($test->random_answers && in_array($q->type, [1, 2])) {
                    if ($test->exam_mode === 'static') {
                        // Per-attempt seed: each student sees different answer order
                        // while the question pool remains the same.
                        mt_srand($attemptId + $q->id);
                        shuffle($answers);
                        mt_srand(); // reset seed
                    } else {
                        shuffle($answers);
                    }
                }

                $ansOrder = 1;
                foreach ($answers as $ans) {
                    $this->testLogAnswerModel->insert([
                        'test_log_id'   => $testLogId,
                        'answer_id'     => $ans->id,
                        'answer_text'   => $ans->description,
                        'is_correct'    => $ans->is_correct,
                        'display_order' => $ansOrder,
                        'position'      => $ans->position,
                        'is_selected'   => 0
                    ]);
                    $ansOrder++;
                }

                $displayOrder++;
            }
        }

        // If random questions is enabled, shuffle the display_order of the selected questions for this attempt
        if ($test->random_questions) {
            $logs = $this->testLogModel->where('test_attempt_id', $attemptId)->findAll();
            if ($test->exam_mode === 'static') {
                // Per-attempt seed: each student sees different question order.
                mt_srand($attemptId);
                shuffle($logs);
                mt_srand();
            } else {
                shuffle($logs);
            }
            $newOrder = 1;
            foreach ($logs as $l) {
                $this->testLogModel->update($l->id, ['display_order' => $newOrder]);
                $newOrder++;
            }
        }
    }

    private function finalizeCreatedAttempt(object $db, object $test, int $testId, int $userId, int $attemptId): ?object
    {
        $this->activityLog->log('start_test', $userId, 'test', $testId, "Memulai ujian: {$test->name}");
        $createdAttempt = $this->attemptModel->find($attemptId);

        if ($createdAttempt) {
            try {
                $redis = \App\Libraries\RedisClient::getInstance();
                if ($redis) {
                    $uRow = $db->table('users')
                        ->select('username, firstname, lastname, is_active')
                        ->where('id', $userId)
                        ->get()
                        ->getRow();
                    $fullName = $uRow
                        ? trim(((string) ($uRow->firstname ?? '')) . ' ' . ((string) ($uRow->lastname ?? '')))
                        : '';
                    $redis->publish('exam_events', json_encode([
                        'event'   => 'proctor_alert',
                        'test_id' => (int) $testId,
                        'data'    => [
                            'event'             => 'student_started',
                            'test_id'           => (int) $testId,
                            'user_id'           => (int) $userId,
                            'attempt_id'        => (int) $attemptId,
                            'status'            => AttemptStatus::ACTIVE->value,
                            'pause_reason'      => 'none',
                            'completion_reason' => 'none',
                            'strikes'           => 0,
                            'is_active'         => $uRow ? (int) ($uRow->is_active ?? 1) : 1,
                            'username'          => $uRow ? (string) ($uRow->username ?? '') : '',
                            'name'              => $fullName !== '' ? $fullName : ($uRow ? (string) ($uRow->username ?? '') : ('User #' . $userId)),
                        ],
                    ], JSON_UNESCAPED_UNICODE));
                }
            } catch (\Throwable $e) {
                log_message('warning', 'ExamService student_started publish failed: ' . $e->getMessage());
            }
        }

        return $createdAttempt;
    }

    /**
     * Groups all updates to test_logs into a single updateBatch() call.
     * Updates multiple choice answers in batches, only deleting the Redis key if the transaction status is successful.
     */
    public function flushRedisAnswersToDb(int $attemptId): bool
    {
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if (!$redis) {
                return false;
            }

            $redisKey = "exam_answers:{$attemptId}";
            $answers = $redis->hGetAll($redisKey);
            if (empty($answers)) {
                return true;
            }

            $db = Database::connect();
            $db->transStart();

            // C-1 Fix: Acquire row lock to prevent concurrent flushes from corrupting data
            $db->query("SELECT id FROM test_attempts WHERE id = ? FOR UPDATE", [$attemptId]);

            $logsBatch = [];
            $mcLogIds = [];
            $allSelectedAnswerIds = [];

            foreach ($answers as $logId => $payloadJson) {
                $payload = json_decode($payloadJson, true);
                if (!$payload) {
                    continue;
                }

                if (isset($payload['answer_text'])) {
                    // Essay
                    $logsBatch[] = [
                        'id'          => $logId,
                        'answer_text' => $payload['answer_text']
                    ];
                } elseif (isset($payload['matching_answers'])) {
                    // Matching
                    $logsBatch[] = [
                        'id'          => $logId,
                        'answer_text' => json_encode($payload['matching_answers'])
                    ];
                } elseif (isset($payload['selected_answers'])) {
                    // Multiple choice
                    $mcLogIds[] = $logId;
                    $selectedIds = $payload['selected_answers'];
                    if (!empty($selectedIds)) {
                        foreach ($selectedIds as $sId) {
                            $allSelectedAnswerIds[] = $sId;
                        }
                    }
                }
            }

            // Perform batch update for test_logs (essays & matching)
            if (!empty($logsBatch)) {
                $db->table('test_logs')->updateBatch($logsBatch, 'id');
            }

            // Perform optimized updates for test_log_answers (multiple choice)
            if (!empty($mcLogIds)) {
                // Reset all options to 0 in one query
                $db->table('test_log_answers')
                   ->whereIn('test_log_id', $mcLogIds)
                   ->update(['is_selected' => 0]);

                // Set selected to 1 in one query
                if (!empty($allSelectedAnswerIds)) {
                    $db->table('test_log_answers')
                       ->whereIn('test_log_id', $mcLogIds)
                       ->whereIn('answer_id', $allSelectedAnswerIds)
                       ->update(['is_selected' => 1]);
                }
            }

            $db->transComplete();

            if ($db->transStatus() !== false) {
                // Use a Lua script to conditionally delete hash fields only if their value hasn't changed.
                // This prevents deleting a newer answer that was saved while we were writing to the DB.
                $luaScript = <<<LUA
local deleted = 0
for i=1, #ARGV, 2 do
    local current = redis.call("HGET", KEYS[1], ARGV[i])
    if current == ARGV[i+1] then
        redis.call("HDEL", KEYS[1], ARGV[i])
        deleted = deleted + 1
    end
end
return deleted
LUA;
                $evalArgs = [$redisKey];
                foreach ($answers as $k => $v) {
                    $evalArgs[] = (string)$k;
                    $evalArgs[] = (string)$v;
                }
                $redis->eval($luaScript, $evalArgs, 1);

                try {
                    $cache = \Config\Services::cache();
                    $cache->delete("attempt_questions_{$attemptId}");
                    $cache->delete("attempt_answers_{$attemptId}");
                } catch (\Exception $e) {}
                return true;
            }
            return false;
        } catch (\Throwable $e) {
            log_message('error', 'Redis flush failed for attempt ' . $attemptId . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            return false;
        }
    }

    /**
     * Unified anti-cheat warnings, strikes logging, deactivations, and Redis ban signaling.
     */
    public function handleCheat(int $attemptId, int $userId, string $cheatType): array
    {
        $attempt = $this->attemptModel
            ->where('id', $attemptId)
            ->where('user_id', $userId)
            ->whereIn('status', [0, 1, 2])
            ->first();

        if (!$attempt) {
            return ['status' => 'error', 'action' => 'kick', 'message' => 'Sesi ujian tidak valid.'];
        }

        $test = $this->testModel->find($attempt->test_id);
        $isAutoSubmitOnCheat = $test && (int)($test->auto_submit_on_cheat ?? 0) === 1;

        $settingModel = new \App\Models\SettingModel();
        $isAntiCheatEnabled = $settingModel->getValue('anti_cheat_enabled', false);

        // ─── ADMIN BYPASS ───
        $userModel = new \App\Models\UserModel();
        $user = $userModel->find($userId);
        if ($user && $user->role === 'admin') {
            return ['status' => 'success', 'action' => 'none', 'current_strikes' => (int)($attempt->cheat_strikes ?? 0)];
        }

        if (!$isAntiCheatEnabled && !$isAutoSubmitOnCheat) {
            return ['status' => 'success', 'action' => 'none', 'current_strikes' => (int)($attempt->cheat_strikes ?? 0)];
        }

        // Auto-submit is an explicit per-test policy, independent of account bans.
        if ($isAutoSubmitOnCheat) {
            return $this->autoSubmitCheat($attempt, $test, $userId, $cheatType);
        }

        $maxStrikes = max(1, min(255, (int) $settingModel->getValue('max_cheat_strikes', 2)));
        $forceLogout = (bool) $settingModel->getValue('anti_cheat_force_logout', false);
        $db = Database::connect();

        try {
            if (!$db->transBegin()) {
                throw new \RuntimeException('Cannot begin violation transaction');
            }
            // Serialize concurrent reports against the current persisted count.
            $attempt = $db->query('SELECT * FROM test_attempts WHERE id = ? AND user_id = ? FOR UPDATE', [$attemptId, $userId])->getRow();
            $attemptStatus = $attempt ? AttemptStatus::fromRaw($attempt->status) : null;
            if (!$attempt || !$attemptStatus || (!$attemptStatus->canAcceptWork() && !$attemptStatus->blocksResumption())) {
                $db->transRollback();
                return ['status' => 'error', 'action' => 'kick', 'message' => 'Sesi ujian tidak valid.'];
            }
            if ($attemptStatus->blocksResumption()) {
                $db->transRollback();
                // An already paused/locked attempt is not another violation or a new account ban.
                return [
                    'status'               => 'success',
                    'action'               => 'lock',
                    'account_banned'       => !(int) ($user->is_active ?? 0),
                    'attempt_id'           => $attemptId,
                    'access_request_token' => StudentAccessRequestService::issueAccessRequestToken($userId, $attemptId, (int) $attempt->test_id),
                    'message'              => 'Ujian telah dikunci. Hubungi pengawas.',
                    'current_strikes'      => (int) $attempt->cheat_strikes,
                    'max_strikes'          => $maxStrikes,
                ];
            }

            $currentStrikes = min(255, max(0, (int) $attempt->cheat_strikes) + 1);
            $isBanned = $currentStrikes >= $maxStrikes || $forceLogout;
            if ($isBanned && !$db->table('users')
                ->set('auth_version', 'auth_version + 1', false)
                ->set('is_active', 0)->set('cred_grace_until', null)
                ->set('updated_at', date('Y-m-d H:i:s'))->where('id', $userId)->update()) {
                throw new \RuntimeException('Cannot persist account ban');
            }
            $change = ['cheat_strikes' => $currentStrikes, 'updated_at' => date('Y-m-d H:i:s')];
            if ($isBanned) {
                $change['status'] = AttemptStatus::LOCKED->value;
                if (AttemptReasonSchema::hasColumns($db)) {
                    $change['pause_reason'] = 'cheat_ban';
                }
            }
            if (!$db->table('test_attempts')->where('id', $attemptId)->update($change)) {
                throw new \RuntimeException('Cannot persist violation counter');
            }
            $this->commitCheatChange($db);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Violation transaction failed for attempt ' . $attemptId . ': ' . $e->getMessage());
            return $this->cheatWriteError();
        }

        // All externally visible enforcement happens only after a successful commit.
        $this->attemptModel->clearCacheForAttempt($attemptId, $attempt->test_id, $userId);
        if ($isBanned) {
            \App\Libraries\UserAuthState::invalidateCache($userId);
            return $this->notifyCheatBan($userId, $attemptId, (int) $attempt->test_id, $currentStrikes, $maxStrikes, $cheatType, $forceLogout);
        }
        $this->logCheat('exam_suspended', $userId, (int) $attempt->test_id,
            "WARNING: $cheatType (Strike: $currentStrikes/$maxStrikes)");

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->publish('exam_events', json_encode([
                    'event'   => 'proctor_alert',
                    'test_id' => (int) $attempt->test_id,
                    'data'    => [
                        'event'       => 'cheat_strike',
                        'user_id'     => $userId,
                        'attempt_id'  => $attemptId,
                        'test_id'     => (int) $attempt->test_id,
                        'strikes'     => $currentStrikes,
                        'max_strikes' => $maxStrikes,
                        'reason'      => $cheatType,
                    ],
                ], JSON_UNESCAPED_UNICODE));
            }
        } catch (\Throwable $e) {
            log_message('warning', 'ExamService cheat_strike publish failed: ' . $e->getMessage());
        }

        return ['status' => 'success', 'action' => 'suspend',
            'timer' => (int) $settingModel->getValue('suspend_timer_seconds', 30),
            'strike' => $currentStrikes, 'current_strikes' => $currentStrikes, 'max_strikes' => $maxStrikes];
    }

    private function commitCheatChange(\CodeIgniter\Database\BaseConnection $db): void
    {
        if ($db->transStatus() === false || !$db->transCommit()) {
            throw new \RuntimeException('Violation transaction did not commit');
        }
    }

    private function cheatWriteError(): array
    {
        return ['status' => 'error', 'message' => 'Laporan pelanggaran belum dapat disimpan. Hubungi pengawas.'];
    }

    private function logCheat(string $action, int $userId, int $testId, string $message): void
    {
        try {
            $this->activityLog->log($action, $userId, 'test', $testId, $message);
        } catch (\Throwable $e) {
            log_message('error', 'Violation audit failed: ' . $e->getMessage());
        }
    }

    private function autoSubmitCheat(object $attempt, object $test, int $userId, string $cheatType): array
    {
        $attemptId = (int) $attempt->id;
        // Flush commits answers before scoring. Do not delete Redis answers inside
        // an outer transaction that could later roll back the durable answer copy.
        if (!$this->flushRedisAnswersToDb($attemptId)) {
            return $this->cheatWriteError();
        }
        $db = Database::connect();
        try {
            if (!$db->transBegin()) {
                throw new \RuntimeException('Cannot begin auto-submit transaction');
            }
            $fresh = $db->query('SELECT * FROM test_attempts WHERE id = ? AND user_id = ? FOR UPDATE', [$attemptId, $userId])->getRow();
            $freshStatus = $fresh ? AttemptStatus::fromRaw($fresh->status) : null;
            if (!$freshStatus || (!$freshStatus->canAutoSubmitOnCheat() && $freshStatus !== AttemptStatus::COMPLETED)) {
                $db->transRollback();
                return ['status' => 'error', 'action' => 'kick', 'message' => 'Sesi ujian tidak dapat dikumpulkan.'];
            }
            $nextStrikes = min(255, max(0, (int) ($fresh->cheat_strikes ?? 0)) + 1);
            if ($freshStatus !== AttemptStatus::COMPLETED) {
                if (!(new \App\Libraries\ScoringEngine())->calculateAndSaveScore($attemptId, 'auto_submit_cheat')
                    || !$db->table('test_attempts')->where('id', $attemptId)->update([
                        'cheat_strikes' => $nextStrikes,
                    ])) {
                    throw new \RuntimeException('Cannot persist auto-submit score');
                }
            }
            $this->commitCheatChange($db);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Auto-submit transaction failed for attempt ' . $attemptId . ': ' . $e->getMessage());
            return $this->cheatWriteError();
        }
        $this->attemptModel->clearCacheForAttempt($attemptId, $test->id, $userId);
        if ((int) $fresh->status !== 3) {
            $this->logCheat('exam_auto_submit', $userId, (int) $test->id, "AUTO-SUBMIT: $cheatType");
            try {
                $redis = \App\Libraries\RedisClient::getInstance();
                if ($redis) {
                    $redis->publish('exam_events', json_encode(['event' => 'proctor_alert', 'test_id' => (int) $test->id,
                        'data' => [
                            'user_id'           => $userId,
                            'attempt_id'        => $attemptId,
                            'test_id'           => (int) $test->id,
                            'event'             => 'auto_submit',
                            'status'            => AttemptStatus::COMPLETED->value,
                            'completion_reason' => 'auto_submit_cheat',
                            'strikes'           => $nextStrikes,
                            'reason'            => $cheatType,
                        ]]));
                }
            } catch (\Throwable $e) {
                log_message('error', 'Auto-submit notification failed: ' . $e->getMessage());
            }
        }
        return ['status' => 'success', 'action' => 'auto_submitted',
            'message' => 'Ujian Anda telah otomatis dikumpulkan dan dinilai.',
            'redirect' => base_url('/student/results/view/' . $test->id)];
    }

    /** Notify an account ban already committed to the database. */
    private function notifyCheatBan(int $userId, int $attemptId, int $testId, int $serverStrikes, int $maxStrikes, string $violationType, bool $forceLogout): array
    {
        $accessRequestToken = StudentAccessRequestService::issueAccessRequestToken($userId, $attemptId, $testId);

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                \App\Libraries\WebSocketToken::revokeAllForUser((int) $userId, $redis, false);
                $redis->setex("user_login_token:{$userId}", 7200, 'BANNED');
                $redis->setex("ban_signal:{$userId}", 120, '1');

                $reason = $forceLogout
                    ? 'melakukan pelanggaran saat ujian (Auto-Lock)'
                    : 'melewati batas maksimal peringatan (' . $serverStrikes . '/' . $maxStrikes . ')';

                $redis->publish('exam_events', json_encode([
                    'event'                => 'ban',
                    'user_id'              => $userId,
                    'attempt_id'           => $attemptId,
                    'access_request_token' => $accessRequestToken,
                    'message'              => "Akun Anda telah dikunci karena pelanggaran ($violationType: $serverStrikes strikes). $reason",
                ]));

                // Real-time Proctor WebSocket Alert for System Auto-Ban
                $redis->publish('exam_events', json_encode([
                    'event'   => 'proctor_alert',
                    'test_id' => $testId,
                    'data'    => [
                        'user_id'      => $userId,
                        'attempt_id'   => $attemptId,
                        'test_id'      => $testId,
                        'event'        => 'ban',
                        'status'       => AttemptStatus::LOCKED->value,
                        'pause_reason' => 'cheat_ban',
                        'is_active'    => 0,
                        'strikes'      => $serverStrikes,
                        'max_strikes'  => $maxStrikes,
                        'reason'       => $violationType,
                    ],
                ]));

                $currentSessionKey = 'ci_session:' . session_id();
                $iterator = null;
                do {
                    $keys = $redis->scan($iterator, 'ci_session:*', 100);
                    if ($keys === false) break;
                    if ($keys) {
                        foreach ($keys as $key) {
                            // Do not manually delete the current request's session key!
                            // Doing so will crash CodeIgniter's shutdown handler and orphan the lock.
                            if ($key === $currentSessionKey) {
                                continue;
                            }
                            
                            $data = $redis->get($key);
                            if ($data && (strpos($data, "user_id|i:{$userId};") !== false ||
                                          strpos($data, "user_id|s:" . strlen((string)$userId) . ":\"{$userId}\";") !== false)) {
                                $redis->del($key);
                            }
                        }
                    }
                } while ($iterator > 0);
                
                // Gracefully destroy the session if the banned user is the current user
                if (session('user_id') == $userId) {
                    session()->destroy();
                }
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis error on ban: ' . $e->getMessage());
        }

        $this->logCheat('exam_locked', $userId, $testId,
            "AUTO-BAN: System reported $serverStrikes strikes (violation: $violationType)");

        return [
            'status'               => 'success',
            'action'               => 'lock',
            'account_banned'       => true,
            'attempt_id'           => $attemptId,
            'access_request_token' => $accessRequestToken,
            'message'              => 'Ujian dikunci karena pelanggaran berulang.',
            'current_strikes'      => $serverStrikes,
            'max_strikes'          => $maxStrikes,
        ];
    }
}
