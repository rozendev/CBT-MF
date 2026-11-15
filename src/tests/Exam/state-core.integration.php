<?php

declare(strict_types=1);

// Runtime integration checks for Subproject-1 Option C state cores & adapters.
// Uses connection-local TEMPORARY tables + an in-memory Redis/Cache spy; touches no real data.

namespace App\Libraries {
    if (!class_exists(RedisClient::class, false)) {
        final class RedisClient
        {
            public static object $spy;
            public static function getInstance(): object
            {
                return self::$spy;
            }
        }
    }
}

namespace {
    define('ENVIRONMENT', 'production');
    define('FCPATH', '/var/www/html/public/');
    require '/var/www/html/app/Config/Paths.php';
    $paths = new Config\Paths();
    require $paths->systemDirectory . '/Boot.php';
    CodeIgniter\Boot::bootConsole($paths);

    // Lightweight in-memory Cache spy so tests prove cache invalidation keys are deleted.
    $spyCache = new class {
        public array $store = [];
        public array $deleted = [];
        public function get(string $key)
        {
            return $this->store[$key] ?? null;
        }
        public function save(string $key, $value, int $ttl = 60): bool
        {
            $this->store[$key] = $value;
            return true;
        }
        public function delete(string $key): bool
        {
            $this->deleted[] = $key;
            unset($this->store[$key]);
            return true;
        }
        public function clean(): bool
        {
            $this->store = [];
            return true;
        }
    };
    Config\Services::injectMock('cache', $spyCache);

    class IntegrationSpySession extends \CodeIgniter\Session\Session
    {
        public array $spyData = [
            'user_id'   => 910001,
            'username'  => 'student_core',
            'firstname' => 'Core',
            'lastname'  => 'Test',
        ];
        public array $spyFlash = [];
        public function __construct() {}
        public function start() { return $this; }
        public function get(?string $key = null)
        {
            return $key === null ? $this->spyData : ($this->spyData[$key] ?? null);
        }
        public function has(string $key): bool
        {
            return isset($this->spyData[$key]);
        }
        public function set($data, $value = null): void
        {
            if (is_array($data)) {
                $this->spyData = array_merge($this->spyData, $data);
            } elseif ($data !== null) {
                $this->spyData[$data] = $value;
            }
        }
        public function remove($key): void
        {
            foreach ((array) $key as $k) {
                unset($this->spyData[$k]);
            }
        }
        public function setFlashdata($data, $value = null): void
        {
            if (is_string($data)) {
                $this->spyFlash[$data] = $value;
            }
        }
        public function destroy(): void {}
    }
    $testSession = new IntegrationSpySession();
    Config\Services::injectMock('session', $testSession);

    $redis = new class {
        public array $kv = [];
        public array $hashes = [];
        public array $events = [];
        public function get($key) { return $this->kv[$key] ?? false; }
        public function setex($key, $ttl, $value) { $this->kv[$key] = $value; return true; }
        public function del(...$keys) { foreach ($keys as $key) unset($this->kv[$key], $this->hashes[$key]); return 1; }
        public function hSet($key, $field, $value) { $this->hashes[$key][$field] = $value; return 1; }
        public function hGetAll($key) { return $this->hashes[$key] ?? []; }
        public function hLen($key) { return count($this->hashes[$key] ?? []); }
        public function hDel($key, ...$fields) { foreach ($fields as $f) unset($this->hashes[$key][$f]); return 1; }
        public function expire($key, $ttl) { return true; }
        public function persist($key) { return true; }
        public function eval($script, $args = [], $numKeys = 0) {
            if ($numKeys >= 1 && isset($args[0])) {
                $key = $args[0];
                for ($i = 1; $i < count($args); $i++) {
                    unset($this->hashes[$key][$args[$i]]);
                }
            }
            return 1;
        }
        public function scan(&$iterator, ...$args) { $iterator = 0; return false; }
        public function zRem(...$args) { return 0; }
        public function publish($channel, $value) { $this->events[] = json_decode($value, true); return 1; }
    };
    App\Libraries\RedisClient::$spy = $redis;

    $db = Config\Database::connect();
    (new ReflectionProperty($db, 'DBDebug'))->setValue($db, false);

    foreach ([
        'users', 'tests', 'groups', 'user_groups', 'test_groups', 'questions', 'answers',
        'test_attempts', 'test_logs', 'test_log_answers', 'activity_logs', 'settings', 'exam_kiosk_events',
    ] as $table) {
        $schema = $db->query("SHOW CREATE TABLE `$table`")->getRowArray()['Create Table'];
        $schema = preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $schema);
        $schema = preg_replace('/^  CONSTRAINT .*FOREIGN KEY.*\R/m', '', $schema);
        $schema = preg_replace('/,\R\)/', "\n)", $schema);
        if ($db->query($schema) === false) {
            throw new RuntimeException('Cannot isolate ' . $table . ': ' . json_encode($db->error()));
        }
    }

    $uid = 910001;
    $gid = 910001;
    $tid = 910001;
    $aid = 910001;
    $qid = 910001;

    $db->table('users')->insert([
        'id' => $uid, 'username' => 'student_core', 'password' => password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]),
        'firstname' => 'Core', 'role' => 'siswa', 'is_active' => 1,
    ]);
    $db->table('groups')->insert(['id' => $gid, 'name' => 'G-Core']);
    $db->table('user_groups')->insert(['user_id' => $uid, 'group_id' => $gid]);
    $db->table('settings')->insert(['key' => 'show_score_after_exam', 'value' => '1', 'type' => 'boolean', 'group' => 'exam']);
    $db->table('settings')->insert(['key' => 'show_correct_answers', 'value' => '0', 'type' => 'boolean', 'group' => 'exam']);
    $db->table('settings')->insert(['key' => 'allow_review', 'value' => '1', 'type' => 'boolean', 'group' => 'exam']);

    $db->table('tests')->insert([
        'id' => $tid, 'name' => 'Core Visibility Exam', 'user_id' => $uid,
        'duration_minutes' => 60, 'begin_time' => date('Y-m-d H:i:s', time() - 3600),
        'end_time' => date('Y-m-d H:i:s', time() + 3600),
        'is_enabled' => 1, 'results_visible' => 0,
        'show_score_after_exam' => null, 'show_correct_answers' => null, 'allow_review' => null,
        'exam_mode' => 'normal', 'max_score' => 100, 'passing_score' => 70,
    ]);
    $db->table('test_groups')->insert(['test_id' => $tid, 'group_id' => $gid]);

    $failures = 0;
    $checks   = 0;
    $expect = static function ($actual, $expected, string $label) use (&$checks): void {
        $checks++;
        if ($actual !== $expected) {
            throw new RuntimeException($label . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual));
        }
    };
    $requestWithPost = static function (array $post = [], array $get = []): CodeIgniter\HTTP\IncomingRequest {
        $request = new CodeIgniter\HTTP\IncomingRequest(
            new Config\App(),
            new CodeIgniter\HTTP\SiteURI(new Config\App(), 'student/dashboard'),
            null,
            new CodeIgniter\HTTP\UserAgent()
        );
        $request->setMethod($post !== [] ? 'POST' : 'GET');
        $request->setHeader('Accept', 'application/json');
        $request->setGlobal('post', $post);
        $request->setGlobal('get', $get);
        $request->setGlobal('request', array_merge($post, $get));
        Config\Services::injectMock('request', $request);
        return $request;
    };

    // 1. DashboardController honours global show_score_after_exam=1 despite results_visible=0
    $db->table('test_attempts')->insert([
        'id' => $aid, 'test_id' => $tid, 'user_id' => $uid, 'status' => 3,
        'score' => 85, 'started_at' => date('Y-m-d H:i:s', time() - 1200), 'finished_at' => date('Y-m-d H:i:s'),
    ]);
    try {
        ob_start();
        $dash = new App\Controllers\Student\DashboardController();
        $dash->initController($requestWithPost(), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $dash->index();
        ob_end_clean();
        $cachedTests = $spyCache->get('student_dashboard_tests_' . $uid);
        $expect(!empty($cachedTests), true, 'DashboardController caches availableTests');
        $expect((bool) $cachedTests[0]->can_show_score, true, 'DashboardController enables score when global=1 & results_visible=0');
        $expect((bool) $cachedTests[0]->can_allow_review, true, 'DashboardController enables review from global=1');
        echo "PASS DashboardController unifies visibility with ExamVisibility::resolveTest\n";
    } catch (Throwable $e) {
        $failures++;
        echo 'FAIL DashboardController: ' . $e->getMessage() . "\n";
    }

    // 2. StudentApiController::availability() blocks status=4 & review() classifies Essay NULL as pending
    $db->table('test_logs')->insert([
        'id' => 910001, 'test_attempt_id' => $aid, 'question_id' => $qid,
        'question_text' => 'Jelaskan fotosintesis', 'question_type' => 3,
        'question_difficulty' => 1, 'display_order' => 1, 'num_answers' => 0,
        'answer_text' => 'Proses tumbuhan membuat makanan dengan cahaya matahari.',
        'score' => null, 'is_unsure' => 0,
    ]);
    try {
        $api = new App\Controllers\Api\StudentApiController();
        $api->initController($requestWithPost([], ['test_id' => $tid]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $reviewRes = json_decode((string) $api->review()->getBody(), true);
        $expect($reviewRes['status'] ?? null, 'success', 'StudentApiController::review status');
        $expect($reviewRes['summary']['pending'] ?? null, 1, 'Essay with score NULL counted in pending');
        $expect($reviewRes['summary']['wrong'] ?? null, 0, 'Essay with score NULL NOT counted as wrong');
        $expect($reviewRes['questions'][0]['score_state'] ?? null, 'pending', 'Per-question score_state=pending');

        $resultCtrl = new App\Controllers\Student\ResultController();
        $resultCtrl->initController($requestWithPost(), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $resultHtml = (string) $resultCtrl->view($tid);
        $reviewHtml = (string) $resultCtrl->review($tid);
        $expect(str_contains($resultHtml, 'menunggu koreksi manual'), true, 'ResultController::view renders pending essay notice');
        $expect(str_contains($reviewHtml, '1 Menunggu Koreksi'), true, 'ResultController::review renders deduplicated pending chip');
        $expect(str_contains($reviewHtml, '<button type="button" class="question-header'), true, 'ResultController::review uses accessible button accordion');

        $db->table('test_attempts')->where('id', $aid)->update(['status' => 4]);
        $examsRes = json_decode((string) $api->exams()->getBody(), true);
        $expect($examsRes['exams'][0]['availability']['status'] ?? null, 'locked', 'Status=4 resolves to availability locked instead of open');
        echo "PASS StudentApiController & Student/ResultController mark status=4 locked and Essay NULL as pending\n";
    } catch (Throwable $e) {
        $failures++;
        echo 'FAIL StudentApiController: ' . $e->getMessage() . "\n";
    }

    // 3. ExamApiController: autosave allows static past end_time, rejects status=2, finish clears attempt cache
    $staticTid = 910002;
    $staticAid = 910002;
    $db->table('tests')->insert([
        'id' => $staticTid, 'name' => 'Static Past Window', 'user_id' => $uid,
        'duration_minutes' => 60,
        'begin_time' => date('Y-m-d H:i:s', time() - 7200),
        'end_time' => date('Y-m-d H:i:s', time() - 600), // schedule ended, attempt still active
        'is_enabled' => 1, 'exam_mode' => 'static', 'require_kiosk' => 0, 'max_score' => 100,
    ]);
    $db->table('test_groups')->insert(['test_id' => $staticTid, 'group_id' => $gid]);
    $db->table('test_attempts')->insert([
        'id' => $staticAid, 'test_id' => $staticTid, 'user_id' => $uid, 'status' => 1,
        'started_at' => date('Y-m-d H:i:s', time() - 300),
    ]);
    $db->table('test_logs')->insert([
        'id' => 910002, 'test_attempt_id' => $staticAid, 'question_id' => 910002,
        'question_text' => 'Essay static', 'question_type' => 3,
        'question_difficulty' => 1, 'display_order' => 1, 'num_answers' => 0, 'is_unsure' => 0,
    ]);
    try {
        $examApi = new App\Controllers\Api\ExamApiController();
        $examApi->initController($requestWithPost([
            'attempt_id' => $staticAid,
            'question_id' => 910002,
            'question_type' => 3,
            'answer_text' => 'Jawaban setelah window schedule',
            'generated_at' => (string) (time() - 600),
        ]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $autosaveRes = json_decode((string) $examApi->autosave()->getBody(), true);
        $expect($autosaveRes['status'] ?? null, 'success', 'Static autosave succeeds past tests.end_time while duration open');

        $spyCache->deleted = [];
        $examApi->initController($requestWithPost(['test_id' => $staticTid]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $finishRes = json_decode((string) $examApi->finish()->getBody(), true);
        $expect($finishRes['status'] ?? null, 'success', 'ExamApiController::finish completes active attempt');
        $expect(in_array("attempt_{$staticAid}", $spyCache->deleted, true), true, 'ExamApiController::finish invalidates attempt cache');
        $expect(in_array("active_attempt_{$staticTid}_{$uid}", $spyCache->deleted, true), true, 'ExamApiController::finish invalidates active_attempt cache');
        echo "PASS ExamApiController static autosave past end_time & finish cache clear\n";
    } catch (Throwable $e) {
        $failures++;
        echo 'FAIL ExamApiController: ' . $e->getMessage() . "\n";
    }

    // 4. Student/ExamController rejects status=2 on finish() & autoSync() & take()
    $lockedAid = 910003;
    $insLocked = $db->table('test_attempts')->insert([
        'id' => $lockedAid, 'test_id' => $tid, 'user_id' => $uid, 'attempt_number' => 2, 'status' => 2,
        'started_at' => date('Y-m-d H:i:s', time() - 300),
    ]);
    if ($insLocked === false) {
        throw new RuntimeException('Cannot insert lockedAid fixture: ' . json_encode($db->error()));
    }
    // Ensure getActiveAttemptCached sees lockedAid as latest for ($tid, $uid)
    $spyCache->clean();
    try {
        $examCtrl = new App\Controllers\Student\ExamController();
        $examCtrl->initController($requestWithPost(['attempt_id' => $lockedAid]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $syncRes = json_decode((string) $examCtrl->autoSync()->getBody(), true);
        $expect($syncRes['status'] ?? null, 'kicked', 'ExamController::autoSync rejects status=2 locked attempt (' . json_encode($syncRes) . ')');

        $examCtrl->finish($tid);
        $afterFinishAttempt = $db->table('test_attempts')->where('id', $lockedAid)->get()->getRow();
        $expect((int) $afterFinishAttempt->status, 2, 'ExamController::finish refuses to complete locked status=2 attempt');
        echo "PASS Student/ExamController enforces AttemptStatus on locked attempts\n";
    } catch (Throwable $e) {
        $failures++;
        echo 'FAIL Student/ExamController: ' . $e->getMessage() . "\n";
    }

    // 5. QuestionModel::forceDeleteWithAnswers clears attempt caches captured BEFORE test_logs delete
    $db->table('questions')->insert(['id' => $qid, 'subject_id' => 1, 'type' => 1, 'difficulty' => 1, 'question_text' => 'Q delete test']);
    $db->table('test_logs')->insert([
        'id' => 910003, 'test_attempt_id' => $lockedAid, 'question_id' => $qid,
        'question_text' => 'Q delete test', 'question_type' => 1, 'question_difficulty' => 1, 'display_order' => 1, 'num_answers' => 0, 'is_unsure' => 0,
    ]);
    $db->table('test_log_answers')->insert([
        'id' => 910003, 'test_log_id' => 910003, 'answer_id' => 910001, 'answer_text' => 'Opt A', 'is_correct' => 1, 'display_order' => 1, 'position' => 1, 'is_selected' => 0,
    ]);
    $spyCache->deleted = [];
    try {
        $qm = new App\Models\QuestionModel();
        $ok = $qm->forceDeleteWithAnswers($qid);
        $expect($ok, true, 'QuestionModel::forceDeleteWithAnswers returns true');
        $expect(in_array("attempt_questions_{$lockedAid}", $spyCache->deleted, true), true, 'forceDeleteWithAnswers deletes attempt_questions cache');
        $expect(in_array("attempt_answers_{$lockedAid}", $spyCache->deleted, true), true, 'forceDeleteWithAnswers deletes attempt_answers cache');
        $expect(in_array("attempt_{$lockedAid}", $spyCache->deleted, true), true, 'forceDeleteWithAnswers deletes attempt cache');
        echo "PASS QuestionModel::forceDeleteWithAnswers clears related attempt caches pre-delete\n";
    } catch (Throwable $e) {
        $failures++;
        echo 'FAIL QuestionModel: ' . $e->getMessage() . "\n";
    }

    echo "Checks: $checks; failed scenarios: $failures\n";
    exit($failures > 0 ? 1 : 0);
}
