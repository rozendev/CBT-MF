<?php
declare(strict_types=1);
// Run locally: docker compose exec -T php php tests/Exam/cheat-flow.integration.php
// Uses connection-local TEMPORARY tables and a Redis spy; no real student rows.
namespace App\Libraries {
    // Deliberately no network Redis: capture terminal events in memory.
    final class RedisClient {
        public static ?object $spy = null;
        public static function getInstance(): ?object { return self::$spy; }
    }
}
namespace {
    define('ENVIRONMENT', 'production');
    define('FCPATH', '/var/www/html/public/');
    require '/var/www/html/app/Config/Paths.php';
    $paths = new Config\Paths();
    require $paths->systemDirectory . '/Boot.php';
    CodeIgniter\Boot::bootConsole($paths);
    // Optional source overlay lets a dev container test an isolated worktree.
    $source = getenv('CBT_TEST_SOURCE') ?: '/var/www/html';
    require_once $source . '/app/Libraries/ExamService.php';
    Config\Services::injectMock('cache', new CodeIgniter\Cache\Handlers\DummyHandler(new Config\Cache()));
    $testSession = new class extends CodeIgniter\Session\Session {
        public bool $destroyed = false;
        public array $data = [];
        public function __construct() {}
        public function start() { return $this; }
        public function close() {}
        public function get(?string $key = null) {
            if ($key === null) return $this->data;
            return array_key_exists($key, $this->data) ? $this->data[$key] : ($key === 'user_id' ? 900001 : null);
        }
        public function has(string $key): bool { return $this->get($key) !== null; }
        public function set($key, $val = null) {
            if (is_array($key)) { foreach ($key as $k => $v) $this->data[$k] = $v; }
            else { $this->data[(string)$key] = $val; }
        }
        public function remove($key) { foreach ((array) $key as $k) unset($this->data[$k]); }
        public function setFlashdata($data, $val = null) {}
        public function destroy() { $this->destroyed = true; $this->data = ['user_id' => null]; }
    };
    Config\Services::injectMock('session', $testSession);
    $redis = new class {
        public array $kv = [], $events = [], $sets = [], $zsets = [];
        public function get($key) { return $this->kv[$key] ?? false; }
        public function setex($key, $ttl, $value) { $this->kv[$key] = $value; return true; }
        public function incr($key) { $this->kv[$key] = ((int) ($this->kv[$key] ?? 0)) + 1; return $this->kv[$key]; }
        public function expire($key, $ttl) { return true; }
        public function del(...$keys) { foreach ($keys as $key) { unset($this->kv[$key], $this->sets[$key]); } return 1; }
        public function sAdd($key, $member) { $this->sets[$key][(string) $member] = true; return 1; }
        public function sMembers($key) { return array_keys($this->sets[$key] ?? []); }
        public function zAdd($key, $score, $member) { $this->zsets[$key][(string) $member] = $score; return 1; }
        public function zRem($key, $member) { $had = isset($this->zsets[$key][(string) $member]); unset($this->zsets[$key][(string) $member]); return $had ? 1 : 0; }
        public function hGetAll($key) { return []; }
        public function scan(&$iterator, ...$args) { $iterator = 0; return false; }
        public function publish($channel, $value) { $this->events[] = json_decode($value, true); return 1; }
    };
    App\Libraries\RedisClient::$spy = $redis;
    $db = Config\Database::connect();
    (new ReflectionProperty($db, 'DBDebug'))->setValue($db, false);
    // Connection-local TEMPORARY tables shadow real tables. No real rows touched.
    foreach (['users','tests','test_attempts','test_logs','test_log_answers','activity_logs','exam_kiosk_events','student_access_requests','settings'] as $table) {
        $showRes = $db->query("SHOW CREATE TABLE `$table`");
        $showRow = $showRes ? $showRes->getRowArray() : null;
        if (!$showRow && $table === 'student_access_requests') {
            $schema = "CREATE TEMPORARY TABLE `student_access_requests` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT(11) UNSIGNED NOT NULL,
                `attempt_id` INT(11) UNSIGNED NULL,
                `test_id` INT(11) UNSIGNED NULL,
                `request_type` VARCHAR(32) NOT NULL DEFAULT 'unban',
                `strike_count` INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `max_strikes` INT(11) UNSIGNED NOT NULL DEFAULT 2,
                `last_violation` VARCHAR(255) NULL,
                `student_note` VARCHAR(255) NULL,
                `status` VARCHAR(24) NOT NULL DEFAULT 'pending',
                `resolved_action` VARCHAR(48) NULL,
                `resolved_by` INT(11) UNSIGNED NULL,
                `resolved_by_name` VARCHAR(120) NULL,
                `created_at` DATETIME NOT NULL,
                `resolved_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                KEY `idx_student_request_user_status` (`user_id`, `status`),
                KEY `idx_student_request_status_created` (`status`, `created_at`),
                KEY `idx_student_request_resolved_at` (`resolved_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            if ($db->query($schema) === false) throw new RuntimeException('Cannot isolate '.$table.': '.json_encode($db->error()));
            continue;
        }
        $schema = $showRow['Create Table'] ?? '';
        if ($schema === '') throw new RuntimeException('Cannot isolate '.$table.': missing schema');
        $schema = preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $schema);
        $schema = preg_replace('/^  CONSTRAINT .*FOREIGN KEY.*\R/m', '', $schema);
        $schema = preg_replace('/,\R\)/', "\n)", $schema);
        if ($db->query($schema) === false) throw new RuntimeException('Cannot isolate '.$table.': '.json_encode($db->error()));
    }
    $uid = 900001; $tid = 900001; $aid = 900001;
    $db->table('users')->insert(['id'=>$uid,'username'=>'diagnosis_fixture','password'=>password_hash('fixture-only-not-a-real-password', PASSWORD_BCRYPT, ['cost'=>4]),'firstname'=>'Fixture','role'=>'siswa','is_active'=>1]);
    $db->table('tests')->insert(['id'=>$tid,'name'=>'Diagnosis fixture','user_id'=>$uid,'duration_minutes'=>60,'begin_time'=>date('Y-m-d H:i:s'),'is_enabled'=>1,'auto_submit_on_cheat'=>0]);
    $db->table('test_attempts')->insert(['id'=>$aid,'test_id'=>$tid,'user_id'=>$uid,'status'=>1,'cheat_strikes'=>0,'started_at'=>date('Y-m-d H:i:s',time()-60)]);
    foreach (['anti_cheat_enabled'=>1,'anti_cheat_force_logout'=>0,'max_cheat_strikes'=>3,'suspend_timer_seconds'=>30] as $key=>$value) {
        $db->table('settings')->insert(['key'=>$key,'value'=>(string)$value,'type'=>in_array($key,['anti_cheat_enabled','anti_cheat_force_logout'])?'boolean':'integer','group'=>'security']);
    }
    $failures = 0; $checks = 0;
    $requestFor = function(array $post) {
        $request = new CodeIgniter\HTTP\IncomingRequest(new Config\App(), new CodeIgniter\HTTP\SiteURI(new Config\App(), 'login'), null, new CodeIgniter\HTTP\UserAgent());
        $request->setMethod('POST');
        $request->setHeader('Accept','application/json');
        $request->setGlobal('post',$post);
        // CI Controller::validate() reads getVar()/REQUEST, while login reads POST.
        $request->setGlobal('request',$post);
        Config\Services::injectMock('request',$request);
        return $request;
    };
    $expect = function($actual, $expected, string $label) use (&$checks): void {
        $checks++;
        if ($actual !== $expected) throw new RuntimeException($label . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual));
    };
    $run = function(string $label,string $type,int $age,int $strikes,callable $verify) use ($db,$redis,$aid,$uid,$testSession,&$failures): void {
        $db->resetTransStatus();
        $testSession->destroyed = false;
        $testSession->data = [];
        $db->table('users')->where('id',$uid)->update(['is_active'=>1]);
        $db->table('test_attempts')->where('id',$aid)->update(['status'=>1,'score'=>null,'cheat_strikes'=>$strikes,'started_at'=>date('Y-m-d H:i:s',time()-$age)]);
        $redis->kv=[]; $redis->events=[];
        $result=(new App\Libraries\ExamService())->handleCheat($aid,$uid,$type);
        $state=$db->query('SELECT u.is_active,ta.status,ta.cheat_strikes FROM users u JOIN test_attempts ta ON ta.user_id=u.id WHERE ta.id=?',[$aid])->getRowArray();
        $state = array_map('intval', $state);
        try { $verify($result, $state, $redis, $testSession); echo "PASS $label\n"; }
        catch (Throwable $e) { $failures++; echo "FAIL $label: {$e->getMessage()}\n"; }
    };
    $warning = function($r,$s,$redis,$session) use ($expect) {
        $expect($r['action']??null,'suspend','warning action');
        $expect($s,['is_active'=>1,'status'=>1,'cheat_strikes'=>1],'warning state');
        $expect(count($redis->events),1,'emits single cheat_strike proctor_alert event');
        $expect($redis->events[0]['data']['event']??null,'cheat_strike','non-terminal cheat_strike event only');
        $expect($session->destroyed,false,'session retained');
    };
    $run('warning after 60 seconds','tab_switch',60,0,$warning);
    $run('early tab switch follows counter','tab_switch',10,0,$warning);
    $run('integrity heuristic follows counter','modified_browser',10,0,$warning);
    $db->table('settings')->where('key','anti_cheat_enabled')->update(['value'=>'0']);
    foreach (['fullscreen_exit','modified_browser'] as $type) $run('anticheat disabled '.$type,$type,10,0,function($r,$s,$redis) use($expect) {
        $expect($r['action']??null,'none','disabled action');
        $expect($s,['is_active'=>1,'status'=>1,'cheat_strikes'=>0],'disabled state');
        $expect($redis->events,[],'disabled events');
    });
    $db->table('settings')->where('key','anti_cheat_enabled')->update(['value'=>'1']);
    $ban = function($r,$s,$redis,$session) use ($expect,$uid,$requestFor) {
        $expect($r['action']??null,'lock','ban action');
        $expect($s['is_active'],0,'ban persists inactive account');
        $expect($s['status'],4,'attempt locked');
        $expect($redis->kv['user_login_token:'.$uid]??null,'BANNED','ban sentinel');
        $expect($redis->events[0]['event']??null,'ban','ban notification');
        $expect($session->destroyed,true,'ban ends session');
        $auth = new App\Controllers\Auth\AuthController();
        $auth->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password']),new CodeIgniter\HTTP\Response(new Config\App()),service('logger'));
        $login = $auth->attemptLogin();
        $expect($login->getStatusCode(),401,'login denied after committed ban');
        $expect(json_decode($login->getBody(),true)['message']??null,'Username atau password salah, atau akun Anda terblokir.','inactive guard denies valid credentials with uniform error');
    };
    $run('threshold commits ban','tab_switch',60,2,$ban);
    $db->table('settings')->where('key','anti_cheat_force_logout')->update(['value'=>'1']);
    $run('explicit force logout bans on first strike','tab_switch',60,0,$ban);
    $db->table('settings')->where('key','anti_cheat_force_logout')->update(['value'=>'0']);
    $db->table('tests')->where('id',$tid)->update(['auto_submit_on_cheat'=>1]);
    $run('auto-submit precedes integrity counter','modified_browser',10,0,function($r,$s,$redis)use($expect){
        $expect($r['action']??null,'auto_submitted','auto-submit action');
        $expect($s['is_active'],1,'auto-submit retains account');
        $expect($s['status'],3,'auto-submit finishes attempt');
        $expect($redis->kv['user_login_token:900001']??null,null,'no ban sentinel');
    });
    $db->table('tests')->where('id',$tid)->update(['auto_submit_on_cheat'=>0]);
    $db->table('users')->where('id',$uid)->update(['role'=>'admin']);
    $run('admin bypass','modified_browser',10,0,function($r,$s,$redis)use($expect){
        $expect($r['action']??null,'none','admin bypass action');
        $expect($s['cheat_strikes'],0,'admin count unchanged');
        $expect($redis->events,[],'admin has no ban events');
    });
    $db->table('users')->where('id',$uid)->update(['role'=>'siswa']);
    $db->table('test_attempts')->where('id',$aid)->update(['cheat_strikes'=>0]);
    $db->query('ALTER TABLE test_attempts ADD CONSTRAINT diagnosis_counter_check CHECK (cheat_strikes = 0)');
    $run('failed warning write is not reported as suspend','tab_switch',60,0,function($r,$s,$redis)use($expect){
        $expect($r['status']??null,'error','counter error response');
        $expect($s['cheat_strikes'],0,'failed count not persisted');
        $expect($redis->events,[],'failed warning no events');
    });
    $db->query('ALTER TABLE test_attempts DROP CONSTRAINT diagnosis_counter_check');
    $db->resetTransStatus();
    $failedBan = function($r,$s,$redis,$session)use($expect){
        $expect($r['status']??null,'error','failed write reports error');
        $expect($s,['is_active'=>1,'status'=>1,'cheat_strikes'=>2],'rollback state');
        $expect($redis->events,[],'no ghost ban events');
        $expect($redis->kv['user_login_token:900001']??null,null,'no ghost sentinel');
        $expect($session->destroyed,false,'failure retains session');
    };
    // Simulated storage failure: real SQL CHECK, confined to this temporary table.
    $db->table('users')->where('id',$uid)->update(['is_active'=>1]);
    if ($db->query('ALTER TABLE users ADD CONSTRAINT diagnosis_active_check CHECK (is_active = 1)') === false) throw new RuntimeException('Cannot inject SQL failure');
    $run('failed SQL does not publish ghost ban','tab_switch',60,2,$failedBan);
    $db->query('ALTER TABLE users DROP CONSTRAINT diagnosis_active_check');
    $db->resetTransStatus();
    $db->query('ALTER TABLE users DROP COLUMN auth_version, DROP COLUMN cred_version, DROP COLUMN cred_grace_until');
    $run('missing auth columns do not publish ghost ban','tab_switch',60,2,$failedBan);
    $expect(App\Libraries\SessionTakeover::decide('BANNED',null,''),'clear_banned','active account can replace stale sentinel');
    foreach (['Student/ExamController'=>'App\\Controllers\\Student\\ExamController','Api/ExamApiController'=>'App\\Controllers\\Api\\ExamApiController'] as $path=>$class) {
        require_once $source.'/app/Controllers/'.$path.'.php';
        $db->resetTransStatus(); $redis->events=[];
        $controller = new $class();
        $controller->initController($requestFor(['attempt_id'=>$aid,'type'=>'tab_switch']),new CodeIgniter\HTTP\Response(new Config\App()),service('logger'));
        $response = $controller->reportCheat();
        try {
            $expect($response->getStatusCode(),503,$class.' failed-write HTTP status');
            $expect($redis->events,[],$class.' no ghost event');
            echo "PASS $class returns HTTP 503 on storage failure\n";
        } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }
    }
    $db->resetTransStatus();
    require_once $source.'/app/Libraries/ProctorAction.php';
    $redis->kv = []; $redis->events = [];
    $db->table('users')->where('id',$uid)->update(['is_active'=>1]);
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>1,'cheat_strikes'=>0]);
    $proctor = new App\Libraries\ProctorAction();
    $failedLock = $proctor->lockAccount($uid, 1);
    $afterFailedLock = array_map('intval', $db->query('SELECT u.is_active,ta.status FROM users u JOIN test_attempts ta ON ta.user_id=u.id WHERE ta.id=?',[$aid])->getRowArray());
    try {
        $expect($failedLock['ok']??null,false,'ProctorAction::lockAccount reports false on SQL failure');
        $expect($afterFailedLock,['is_active'=>1,'status'=>1],'ProctorAction::lockAccount rollback keeps account & attempt active');
        $expect($redis->events,[],'ProctorAction::lockAccount rollback emits no ghost ban');
        $expect($redis->kv['user_login_token:'.$uid]??null,null,'ProctorAction::lockAccount rollback writes no BANNED sentinel');
        echo "PASS ProctorAction::lockAccount SQL failure publishes no ghost ban\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    $db->query('ALTER TABLE users ADD COLUMN auth_version INT NOT NULL DEFAULT 1, ADD COLUMN cred_version INT NOT NULL DEFAULT 1, ADD COLUMN cred_grace_until DATETIME NULL');
    $db->resetTransStatus(); $redis->kv = []; $redis->events = [];
    $committedLock = $proctor->lockAccount($uid, 1);
    $afterCommittedLock = array_map('intval', $db->query('SELECT u.is_active,ta.status FROM users u JOIN test_attempts ta ON ta.user_id=u.id WHERE ta.id=?',[$aid])->getRowArray());
    try {
        $expect($committedLock['ok']??null,true,'ProctorAction::lockAccount succeeds when transaction commits');
        $expect($afterCommittedLock,['is_active'=>0,'status'=>4],'ProctorAction::lockAccount persists inactive account and status=4');
        $expect($redis->events[0]['event']??null,'ban','ProctorAction::lockAccount publishes ban after commit');
        $expect($redis->kv['ban_signal:'.$uid]??null,'1','ProctorAction::lockAccount writes ban_signal after commit');
        echo "PASS ProctorAction::lockAccount commits ban and realtime notifications\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // auto_submit_on_cheat must never finalize an already-locked status=2 attempt (2 -> 3)
    $db->table('users')->where('id',$uid)->update(['is_active'=>1]);
    $db->table('tests')->where('id',$tid)->update(['auto_submit_on_cheat'=>1]);
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'score'=>null,'cheat_strikes'=>1]);
    $redis->kv = []; $redis->events = [];
    $lockedAutoSubmit = (new App\Libraries\ExamService())->handleCheat($aid, $uid, 'tab_switch');
    $afterLockedAutoSubmit = $db->query('SELECT status FROM test_attempts WHERE id=?',[$aid])->getRowArray();
    try {
        $expect($lockedAutoSubmit['action']??null,'kick','auto_submit_on_cheat rejects locked status=2 attempt');
        $expect((int)($afterLockedAutoSubmit['status']??0),2,'locked status=2 attempt remains status=2');
        echo "PASS auto_submit_on_cheat rejects already-locked status=2 attempt\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }
    $db->table('tests')->where('id',$tid)->update(['auto_submit_on_cheat'=>0]);

    $db->table('users')->where('id',$uid)->update(['is_active'=>0]);
    $auth = new App\Controllers\Auth\AuthController();
    $auth->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password']),new CodeIgniter\HTTP\Response(new Config\App()),service('logger'));
    $login = $auth->attemptLogin();
    try { $expect($login->getStatusCode(),401,'inactive account login denied'); echo "PASS inactive account rejected by AuthController\n"; }
    catch(Throwable $e){ $failures++;echo 'FAIL '.$e->getMessage()."\n"; }

    // Verify SuspendController::release unlocks strangled status=2 attempt and clears strikes
    require_once $source.'/app/Controllers/Admin/SuspendController.php';
    $db->table('users')->where('id',$uid)->update(['is_active'=>0]);
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'cheat_strikes'=>3]);
    $suspendCtrl = new App\Controllers\Admin\SuspendController();
    $suspendCtrl->initController($requestFor([]),new CodeIgniter\HTTP\Response(new Config\App()),service('logger'));
    $suspendCtrl->release($uid);
    $afterRelease = array_map('intval', $db->query('SELECT u.is_active,ta.status,ta.cheat_strikes FROM users u JOIN test_attempts ta ON ta.user_id=u.id WHERE ta.id=?',[$aid])->getRowArray());
    try {
        $expect($afterRelease,['is_active'=>1,'status'=>1,'cheat_strikes'=>0],'release restores active status and clears strikes');
        echo "PASS SuspendController::release unlocks status=2 attempt\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // Verify SuspendController::resetStrikes and resetAttemptStrikes
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'cheat_strikes'=>2]);
    $suspendCtrl->resetStrikes($uid);
    $afterResetStrikes = array_map('intval', $db->query('SELECT u.is_active,ta.status,ta.cheat_strikes FROM users u JOIN test_attempts ta ON ta.user_id=u.id WHERE ta.id=?',[$aid])->getRowArray());
    try {
        $expect($afterResetStrikes,['is_active'=>1,'status'=>1,'cheat_strikes'=>0],'resetStrikes clears strikes and unlocks active user attempt');
        echo "PASS SuspendController::resetStrikes clears strikes and unlocks paused attempt\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'cheat_strikes'=>1]);
    $ajaxRes = $suspendCtrl->resetAttemptStrikes($aid);
    $afterResetAttemptStrikes = array_map('intval', $db->query('SELECT ta.status,ta.cheat_strikes FROM test_attempts ta WHERE ta.id=?',[$aid])->getRowArray());
    try {
        $expect(json_decode($ajaxRes->getBody(),true)['status']??null,'success','resetAttemptStrikes JSON status');
        $expect($afterResetAttemptStrikes,['status'=>1,'cheat_strikes'=>0],'resetAttemptStrikes state');
        echo "PASS SuspendController::resetAttemptStrikes clears attempt strikes via AJAX\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // Verify FinalizeExams auto-submits expired status=2 attempt and skips soft-deleted tests
    require_once $source.'/app/Commands/FinalizeExams.php';
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'score'=>null,'started_at'=>date('Y-m-d H:i:s',time()-7200)]);
    $db->table('tests')->insert(['id'=>900002,'name'=>'Deleted Test','user_id'=>$uid,'duration_minutes'=>60,'begin_time'=>date('Y-m-d H:i:s'),'is_enabled'=>1,'deleted_at'=>date('Y-m-d H:i:s')]);
    $db->table('test_attempts')->insert(['id'=>900002,'test_id'=>900002,'user_id'=>$uid,'status'=>1,'cheat_strikes'=>0,'started_at'=>date('Y-m-d H:i:s',time()-7200)]);
    $finalizeCmd = new App\Commands\FinalizeExams(service('logger'), service('commands'));
    $finalizeCmd->run(['grace-seconds'=>120]);
    $afterFinalize = $db->query('SELECT status FROM test_attempts WHERE id=?',[$aid])->getRowArray();
    $afterDeletedTestFinalize = $db->query('SELECT status FROM test_attempts WHERE id=?',[900002])->getRowArray();
    try {
        $expect((int)($afterFinalize['status']??0),3,'FinalizeExams finalizes expired status=2 attempt');
        $expect((int)($afterDeletedTestFinalize['status']??0),1,'FinalizeExams skips attempts for soft-deleted tests');
        echo "PASS FinalizeExams finalizes expired status=2 and skips soft-deleted tests\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // Verify TestController::resetAttempts purges test_log_answers, test_logs, and test_attempts while keeping the test
    require_once $source.'/app/Controllers/Admin/TestController.php';
    $db->table('test_logs')->insert(['id'=>900001,'test_attempt_id'=>$aid,'question_id'=>900001,'question_text'=>'Q','question_type'=>1,'question_difficulty'=>1,'display_order'=>1,'num_answers'=>1,'is_unsure'=>0]);
    $db->table('test_log_answers')->insert(['id'=>900001,'test_log_id'=>900001,'answer_id'=>900001,'answer_text'=>'A','is_correct'=>1,'display_order'=>1,'position'=>1,'is_selected'=>1]);
    $testCtrl = new App\Controllers\Admin\TestController();
    $testCtrl->initController($requestFor([]),new CodeIgniter\HTTP\Response(new Config\App()),service('logger'));
    $testCtrl->resetAttempts($tid);
    try {
        $expect((int)$db->table('test_log_answers')->countAllResults(),0,'resetAttempts clears test_log_answers');
        $expect((int)$db->table('test_logs')->countAllResults(),0,'resetAttempts clears test_logs');
        $expect((int)$db->table('test_attempts')->where('test_id',$tid)->countAllResults(),0,'resetAttempts clears test_attempts');
        $expect((int)$db->table('tests')->where('id',$tid)->countAllResults(),1,'resetAttempts retains test row');
        echo "PASS TestController::resetAttempts purges logs and attempts while keeping test\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // Verify Student Access Request security gates, tokens, CSRF bypass, and guru/admin resolution
    require_once $source.'/app/Libraries/StudentAccessRequestService.php';
    require_once $source.'/app/Libraries/StudentIdleSession.php';
    require_once $source.'/app/Libraries/WebSocketToken.php';
    require_once $source.'/app/Libraries/LoginThrottle.php';
    require_once $source.'/app/Filters/KioskOriginCsrfFilter.php';
    require_once $source.'/app/Controllers/Admin/NotificationController.php';

    $db->table('test_attempts')->insert(['id'=>$aid,'test_id'=>$tid,'user_id'=>$uid,'status'=>2,'cheat_strikes'=>2,'started_at'=>date('Y-m-d H:i:s',time()-60)]);
    $db->table('users')->where('id',$uid)->update(['is_active'=>0]);
    $db->table('activity_logs')->insert([
        'user_id'     => $uid,
        'action'      => 'cheat_violation',
        'entity_type' => 'test_attempt',
        'entity_id'   => $aid,
        'description' => 'Pelanggaran: tab_switch pada attempt #' . $aid . ' (Strike 2/3)',
        'created_at'  => date('Y-m-d H:i:s'),
    ]);

    // 1. Unauthenticated submitAccessRequest (logged out) MUST reject 401 without password/session/token for BOTH unban & reset_session
    $testSession->set(['user_id' => null, 'pending_access_request_user' => null]);
    $redis->kv = []; $redis->events = [];

    $unauthUnbanCtrl = new App\Controllers\Auth\AuthController();
    $unauthUnbanCtrl->initController($requestFor(['username'=>'diagnosis_fixture','request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $unauthUnbanRes = $unauthUnbanCtrl->submitAccessRequest();
    $unauthUnbanBody = json_decode($unauthUnbanRes->getBody(), true);

    $unauthResetCtrl = new App\Controllers\Auth\AuthController();
    $unauthResetCtrl->initController($requestFor(['attempt_id'=>$aid,'request_type'=>'reset_session']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $unauthResetRes = $unauthResetCtrl->submitAccessRequest();
    $unauthResetBody = json_decode($unauthResetRes->getBody(), true);

    // Wrong password on active/banned user returns identical uniform 401 message (no A6 ban status oracle)
    $wrongPwCtrl = new App\Controllers\Auth\AuthController();
    $wrongPwCtrl->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'wrong-pass','request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $wrongPwRes = $wrongPwCtrl->submitAccessRequest();
    $wrongPwBody = json_decode($wrongPwRes->getBody(), true);

    try {
        $expect($unauthUnbanRes->getStatusCode(), 401, 'unauthenticated unban without password/token returns HTTP 401');
        $expect($unauthResetRes->getStatusCode(), 401, 'unauthenticated reset_session with raw attempt_id only returns HTTP 401');
        $expect($wrongPwRes->getStatusCode(), 401, 'wrong password returns HTTP 401');
        $expect($unauthUnbanBody['message'] ?? null, $wrongPwBody['message'] ?? null, 'no A6 oracle between empty password and wrong password on banned user');
        $expect((int)$db->table('student_access_requests')->countAllResults(), 0, 'unauthenticated probe inserts zero rows');
        echo "PASS submitAccessRequest rejects unauthenticated / raw attempt_id / bad password with uniform 401\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // 2. Per-(IP, username) throttle returns HTTP 429 after pairMaxAttempts() wrong passwords
    $pairMax = App\Libraries\LoginThrottle::pairMaxAttempts();
    $redis->kv = [];
    for ($i = 0; $i < $pairMax; $i++) {
        $c = new App\Controllers\Auth\AuthController();
        $c->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'wrong-'.$i,'request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $c->submitAccessRequest();
    }
    $throttledCtrl = new App\Controllers\Auth\AuthController();
    $throttledCtrl->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'wrong-final','request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $throttledRes = $throttledCtrl->submitAccessRequest();
    App\Libraries\LoginThrottle::clearForPair('0.0.0.0', 'diagnosis_fixture');
    $redis->kv = [];
    try {
        $expect($throttledRes->getStatusCode(), 429, 'exceeding pairMaxAttempts returns HTTP 429');
        echo "PASS submitAccessRequest enforces per-(IP, username) throttle (HTTP 429)\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // 3. Valid password when NOT banned / prevent_multi_login=0 / no Redis session returns 'not_required' (NOT green already_resolved)
    $db->table('users')->where('id',$uid)->update(['is_active'=>1]);
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>1,'cheat_strikes'=>0]);
    $db->table('settings')->insert(['key'=>'prevent_multi_login','value'=>'0','type'=>'boolean','group'=>'security']);

    $notBannedCtrl = new App\Controllers\Auth\AuthController();
    $notBannedCtrl->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password','request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $notBannedBody = json_decode($notBannedCtrl->submitAccessRequest()->getBody(), true);

    $noMultiLoginCtrl = new App\Controllers\Auth\AuthController();
    $noMultiLoginCtrl->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password','request_type'=>'reset_session']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $noMultiLoginBody = json_decode($noMultiLoginCtrl->submitAccessRequest()->getBody(), true);

    $db->table('settings')->where('key','prevent_multi_login')->update(['value'=>'1']);
    $noSessionCtrl = new App\Controllers\Auth\AuthController();
    $noSessionCtrl->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password','request_type'=>'reset_session']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $noSessionBody = json_decode($noSessionCtrl->submitAccessRequest()->getBody(), true);

    try {
        $expect($notBannedBody['status'] ?? null, 'not_required', 'unban on active non-paused account returns not_required');
        $expect($noMultiLoginBody['status'] ?? null, 'not_required', 'reset_session with prevent_multi_login=0 returns not_required');
        $expect($noSessionBody['status'] ?? null, 'not_required', 'reset_session with no active Redis session returns not_required');
        $expect((int)$db->table('student_access_requests')->countAllResults(), 0, 'not_required creates zero rows');
        echo "PASS submitAccessRequest returns not_required (never already_resolved) on login path when unblocked\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // 4. Post-ban access_request_token issuance, KioskOriginCsrfFilter, deduplication, and poll_token enforcement
    $testSession->set(['user_id' => $uid, 'role' => 'siswa']);
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>1,'cheat_strikes'=>2]);
    $banResult = (new App\Libraries\ExamService())->handleCheat($aid, $uid, 'tab_switch');
    $postBanToken = (string) ($banResult['access_request_token'] ?? '');
    $testSession->set(['user_id' => null]); // simulate destroyed session after ban

    // KioskOriginCsrfFilter tests on POST auth/access-request (web Origin, no session CSRF)
    $makeFilterReq = function(array $post, string $origin = 'https://cbt.example.test') {
        $req = new CodeIgniter\HTTP\IncomingRequest(new Config\App(), new CodeIgniter\HTTP\SiteURI(new Config\App(), 'auth/access-request'), null, new CodeIgniter\HTTP\UserAgent());
        $req->setMethod('POST');
        $req->setHeader('Origin', $origin);
        $req->setHeader('Accept', 'application/json');
        $req->setHeader('X-Requested-With', 'XMLHttpRequest');
        $req->setGlobal('post', $post);
        $req->setGlobal('request', $post);
        return $req;
    };
    $csrfFilter = new App\Filters\KioskOriginCsrfFilter();
    Config\Services::injectMock('security', new CodeIgniter\Security\Security(new Config\Security()));
    $filterNoTokenRes = $csrfFilter->before($makeFilterReq(['username'=>'diagnosis_fixture','request_type'=>'unban']));
    $filterBadTokenRes = $csrfFilter->before($makeFilterReq(['attempt_id'=>$aid,'request_type'=>'unban','access_request_token'=>'tampered-token']));
    $filterGoodTokenRes = $csrfFilter->before($makeFilterReq(['attempt_id'=>$aid,'request_type'=>'unban','access_request_token'=>$postBanToken]));

    // Mismatched attempt_id with valid token must fail 401
    $mismatchAttCtrl = new App\Controllers\Auth\AuthController();
    $mismatchAttCtrl->initController($requestFor(['attempt_id'=>999999,'request_type'=>'unban','access_request_token'=>$postBanToken]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $mismatchAttRes = $mismatchAttCtrl->submitAccessRequest();

    // Valid access_request_token submits request & deduplicates
    $redis->events = [];
    $authReqCtrl = new App\Controllers\Auth\AuthController();
    $authReqCtrl->initController($requestFor(['attempt_id'=>$aid,'request_type'=>'unban','access_request_token'=>$postBanToken]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $subRes1 = json_decode($authReqCtrl->submitAccessRequest()->getBody(), true);
    $reqId1 = (int) ($subRes1['request']['id'] ?? 0);
    $pollToken1 = (string) ($subRes1['request']['poll_token'] ?? '');

    $authReqCtrl2 = new App\Controllers\Auth\AuthController();
    $authReqCtrl2->initController($requestFor(['attempt_id'=>$aid,'request_type'=>'unban','access_request_token'=>$postBanToken]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $subRes2 = json_decode($authReqCtrl2->submitAccessRequest()->getBody(), true);

    // checkAccessRequestStatus poll_token check
    $makeGetReq = function(array $get) {
        $req = new CodeIgniter\HTTP\IncomingRequest(new Config\App(), new CodeIgniter\HTTP\SiteURI(new Config\App(), 'auth/access-request-status'), null, new CodeIgniter\HTTP\UserAgent());
        $req->setMethod('GET');
        $req->setHeader('Accept', 'application/json');
        $req->setGlobal('get', $get);
        return $req;
    };
    $statusNoTokCtrl = new App\Controllers\Auth\AuthController();
    $statusNoTokCtrl->initController($makeGetReq(['request_id'=>$reqId1]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $statusNoTokRes = $statusNoTokCtrl->checkAccessRequestStatus();

    $statusBadTokCtrl = new App\Controllers\Auth\AuthController();
    $statusBadTokCtrl->initController($makeGetReq(['request_id'=>$reqId1,'poll_token'=>'invalid-poll-token']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $statusBadTokRes = $statusBadTokCtrl->checkAccessRequestStatus();

    $statusOkCtrl = new App\Controllers\Auth\AuthController();
    $statusOkCtrl->initController($makeGetReq(['request_id'=>$reqId1,'poll_token'=>$pollToken1]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $statusOkRes = $statusOkCtrl->checkAccessRequestStatus();
    $statusOkBody = json_decode($statusOkRes->getBody(), true);

    try {
        $expect(strlen($postBanToken) >= 64, true, 'notifyCheatBan issues 32+ byte access_request_token');
        $expect($filterNoTokenRes !== null ? $filterNoTokenRes->getStatusCode() : 200, 403, 'KioskOriginCsrfFilter blocks web POST without CSRF or token (403)');
        $expect($filterBadTokenRes !== null ? $filterBadTokenRes->getStatusCode() : 200, 403, 'KioskOriginCsrfFilter blocks web POST with invalid access_request_token (403)');
        $expect($filterGoodTokenRes, null, 'KioskOriginCsrfFilter allows web POST with valid access_request_token');
        $expect($mismatchAttRes->getStatusCode(), 401, 'mismatched attempt_id rejected 401');
        $expect($subRes1['status'] ?? null, 'success', 'post-ban access_request_token request succeeds');
        $expect($subRes1['is_new'] ?? null, true, 'first unban request is_new=true');
        $expect($subRes1['request']['strike_count'] ?? null, 3, 'strike_count populated from attempt');
        $expect($subRes1['request']['last_violation'] ?? null, 'Pindah Tab / Aplikasi Lain', 'last_violation translated accurately');
        $expect($subRes2['is_new'] ?? null, false, 'duplicate click deduplicated');
        $expect((int) ($subRes2['request']['id'] ?? 0), $reqId1, 'duplicate click returns same request ID');
        $expect(count($redis->events), 1, 'only 1 realtime broadcast sent despite multiple student clicks');
        $expect($statusNoTokRes->getStatusCode(), 403, 'checkAccessRequestStatus rejects missing poll_token (403)');
        $expect($statusBadTokRes->getStatusCode(), 403, 'checkAccessRequestStatus rejects wrong poll_token (403)');
        $expect($statusOkRes->getStatusCode(), 200, 'checkAccessRequestStatus accepts valid poll_token (200)');
        $expect($statusOkBody['request_status'] ?? null, 'pending', 'poll status reports pending');
        echo "PASS Post-ban access_request_token, KioskOriginCsrfFilter, deduplication, and poll_token gate verified\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // 5. Verify ExamApiController::init ejected & ExamController::nonWorkableAttemptResponse locked emit access_request_token
    require_once $source.'/app/Controllers/Api/ExamApiController.php';
    require_once $source.'/app/Controllers/Student/ExamController.php';
    $testSession->set(['user_id' => $uid, 'role' => 'siswa']);
    $apiInitCtrl = new App\Controllers\Api\ExamApiController();
    $apiInitCtrl->initController($requestFor(['test_id'=>$tid]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $ejectedInitBody = json_decode($apiInitCtrl->init()->getBody(), true);
    $testSession->set(['user_id' => null]);
    $ejectedSubmitCtrl = new App\Controllers\Auth\AuthController();
    $ejectedSubmitCtrl->initController($requestFor([
        'attempt_id' => $ejectedInitBody['attempt_id'] ?? 0,
        'request_type' => 'unban',
        'access_request_token' => $ejectedInitBody['access_request_token'] ?? '',
    ]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $ejectedSubmitBody = json_decode($ejectedSubmitCtrl->submitAccessRequest()->getBody(), true);
    try {
        $expect($ejectedInitBody['reason'] ?? null, 'ejected', 'ExamApiController::init returns ejected on paused attempt');
        $expect((int)($ejectedInitBody['attempt_id'] ?? 0), $aid, 'ExamApiController::init ejected includes attempt_id');
        $expect(!empty($ejectedInitBody['access_request_token']), true, 'ExamApiController::init ejected includes access_request_token');
        $expect($ejectedSubmitBody['status'] ?? null, 'success', 'ejected access_request_token accepted by submitAccessRequest');
        echo "PASS ExamApiController::init ejected emits attempt_id + valid access_request_token\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // Admin 1 resolves the request -> unbans student, unlocks attempt, clears strikes
    $testSession->set(['role'=>'admin','user_id'=>1,'username'=>'admin_fixture']);
    $notifCtrl1 = new App\Controllers\Admin\NotificationController();
    $notifCtrl1->initController($requestFor(['request_id'=>$reqId1,'decision'=>'approve_unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $resolveRes1 = $notifCtrl1->resolveRequest();
    $resolveBody1 = json_decode($resolveRes1->getBody(), true);

    // Admin/Guru 2 clicks late on the same request -> receives HTTP 409 invalidated
    $notifCtrl2 = new App\Controllers\Admin\NotificationController();
    $notifCtrl2->initController($requestFor(['request_id'=>$reqId1,'decision'=>'approve_unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $resolveRes2 = $notifCtrl2->resolveRequest();
    $resolveBody2 = json_decode($resolveRes2->getBody(), true);

    // Polling after resolution must return 0 pending access_requests (zero push notifications after answered)
    $pollReq = new CodeIgniter\HTTP\IncomingRequest(new Config\App(), new CodeIgniter\HTTP\SiteURI(new Config\App(), 'admin/notifications/proctor-reports'), null, new CodeIgniter\HTTP\UserAgent());
    $pollReq->setMethod('GET');
    $pollReq->setHeader('X-Requested-With', 'XMLHttpRequest');
    Config\Services::injectMock('request', $pollReq);
    $notifPollCtrl = new App\Controllers\Admin\NotificationController();
    $notifPollCtrl->initController($pollReq, new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $pollBody = json_decode($notifPollCtrl->proctorReports()->getBody(), true);

    // Post-ban token after manual/admin release returns already_resolved so student exam modal reloads
    $testSession->set(['user_id' => null]);
    $afterReleaseCtrl = new App\Controllers\Auth\AuthController();
    $afterReleaseCtrl->initController($requestFor(['attempt_id'=>$aid,'request_type'=>'unban','access_request_token'=>$postBanToken]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $afterReleaseBody = json_decode($afterReleaseCtrl->submitAccessRequest()->getBody(), true);
    $testSession->set(['role'=>'admin','user_id'=>1,'username'=>'admin_fixture']);

    $stateAfterApprove = array_map('intval', $db->query('SELECT u.is_active,ta.status,ta.cheat_strikes FROM users u JOIN test_attempts ta ON ta.user_id=u.id WHERE ta.id=?',[$aid])->getRowArray());
    try {
        $expect($resolveRes1->getStatusCode(), 200, 'first responder HTTP 200');
        $expect($resolveBody1['status'] ?? null, 'success', 'first responder status=success');
        $expect($stateAfterApprove, ['is_active'=>1,'status'=>1,'cheat_strikes'=>0], 'student unbanned and attempt unlocked');
        $expect($resolveRes2->getStatusCode(), 409, 'late responder HTTP 409');
        $expect($resolveBody2['status'] ?? null, 'invalidated', 'late responder marked invalidated');
        $expect($pollBody['access_requests'] ?? null, [], 'zero pending push notifications after request answered');
        $expect($afterReleaseBody['status'] ?? null, 'already_resolved', 'post-ban access_request_token after admin release returns already_resolved');
        echo "PASS Atomic resolution unbans student, invalidates late responder (HTTP 409), and stops push notifications\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // Manual release in SuspendController supersedes pending student request and invalidates late popup clicks
    $db->table('users')->where('id',$uid)->update(['is_active'=>0,'login_attempts'=>5,'locked_until'=>date('Y-m-d H:i:s',time()+1800)]);
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'cheat_strikes'=>1]);
    $testSession->set(['user_id'=>null]);
    $authReqCtrl3 = new App\Controllers\Auth\AuthController();
    $authReqCtrl3->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password','request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $subRes3 = json_decode($authReqCtrl3->submitAccessRequest()->getBody(), true);
    $reqId3 = (int) ($subRes3['request']['id'] ?? 0);

    $testSession->set(['role'=>'admin','user_id'=>1]);
    $suspendCtrl->release($uid);
    $afterManualReleaseUser = $db->query('SELECT is_active, login_attempts, locked_until FROM users WHERE id=?',[$uid])->getRowArray();

    $notifCtrl3 = new App\Controllers\Admin\NotificationController();
    $notifCtrl3->initController($requestFor(['request_id'=>$reqId3,'decision'=>'approve_unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $resolveRes3 = $notifCtrl3->resolveRequest();
    $resolveBody3 = json_decode($resolveRes3->getBody(), true);
    try {
        $expect((int)($afterManualReleaseUser['is_active'] ?? 0), 1, 'release reactivates user');
        $expect((int)($afterManualReleaseUser['login_attempts'] ?? -1), 0, 'release resets login_attempts');
        $expect(array_key_exists('locked_until', $afterManualReleaseUser) ? $afterManualReleaseUser['locked_until'] : 'missing', null, 'release clears locked_until');
        $expect($resolveRes3->getStatusCode(), 409, 'late click after manual release returns HTTP 409');
        $expect($resolveBody3['status'] ?? null, 'invalidated', 'late click after manual release marked invalidated');
        $expect($resolveBody3['resolved_status'] ?? null, 'superseded', 'manual release marks request superseded');
        echo "PASS Manual SuspendController::release resets lockout, supersedes pending request, and invalidates late responders\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // resetAttemptStrikes must supersede pending requests for the attempt's student
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'cheat_strikes'=>2]);
    $testSession->set(['user_id'=>null]);
    $authReqCtrl4 = new App\Controllers\Auth\AuthController();
    $authReqCtrl4->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password','request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $subRes4 = json_decode($authReqCtrl4->submitAccessRequest()->getBody(), true);
    $reqId4 = (int) ($subRes4['request']['id'] ?? 0);
    $testSession->set(['role'=>'admin','user_id'=>1]);
    $suspendCtrl->resetAttemptStrikes($aid);
    $req4Row = $db->table('student_access_requests')->where('id',$reqId4)->get()->getRowArray();
    try {
        $expect($req4Row['status'] ?? null, 'superseded', 'resetAttemptStrikes supersedes pending request');
        echo "PASS SuspendController::resetAttemptStrikes supersedes pending access request\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // Guru role ownership + isolation + reset_session Redis cleanup + atomic rollback on Redis failure
    $db->table('users')->insert(['id'=>900098,'username'=>'guru_owner','password'=>'x','firstname'=>'Owner','role'=>'guru','is_active'=>1]);
    $db->table('users')->insert(['id'=>900099,'username'=>'guru_other','password'=>'x','firstname'=>'Guru','role'=>'guru','is_active'=>1]);
    $db->table('tests')->where('id',$tid)->update(['user_id'=>900098]);
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'cheat_strikes'=>2]);
    $testSession->set(['user_id'=>null]);
    $authReqCtrl5 = new App\Controllers\Auth\AuthController();
    $authReqCtrl5->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password','request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $subRes5 = json_decode($authReqCtrl5->submitAccessRequest()->getBody(), true);
    $reqId5 = (int) ($subRes5['request']['id'] ?? 0);

    // Foreign guru_other -> empty polling & 403 resolve
    $testSession->set(['role'=>'guru','user_id'=>900099]);
    $guruPollReq = new CodeIgniter\HTTP\IncomingRequest(new Config\App(), new CodeIgniter\HTTP\SiteURI(new Config\App(), 'admin/notifications/proctor-reports'), null, new CodeIgniter\HTTP\UserAgent());
    $guruPollReq->setMethod('GET');
    $guruPollReq->setHeader('X-Requested-With', 'XMLHttpRequest');
    Config\Services::injectMock('request', $guruPollReq);
    $guruPollCtrl = new App\Controllers\Admin\NotificationController();
    $guruPollCtrl->initController($guruPollReq, new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $guruPollBody = json_decode($guruPollCtrl->proctorReports()->getBody(), true);

    $guruResolveCtrl = new App\Controllers\Admin\NotificationController();
    $guruResolveCtrl->initController($requestFor(['request_id'=>$reqId5,'decision'=>'approve_unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $guruResolveRes = $guruResolveCtrl->resolveRequest();
    $req5AfterForeign = $db->table('student_access_requests')->where('id',$reqId5)->get()->getRowArray();

    // Owner guru_owner -> sees reqId5 in proctorReports AND mismatch decision returns 422 AND approve_unban succeeds
    $testSession->set(['role'=>'guru','user_id'=>900098,'username'=>'guru_owner']);
    Config\Services::injectMock('request', $guruPollReq);
    $ownerPollCtrl = new App\Controllers\Admin\NotificationController();
    $ownerPollCtrl->initController($guruPollReq, new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $ownerPollBody = json_decode($ownerPollCtrl->proctorReports()->getBody(), true);

    $mismatchDecisionCtrl = new App\Controllers\Admin\NotificationController();
    $mismatchDecisionCtrl->initController($requestFor(['request_id'=>$reqId5,'decision'=>'approve_reset_session']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $mismatchDecisionRes = $mismatchDecisionCtrl->resolveRequest();

    $ownerResolveCtrl = new App\Controllers\Admin\NotificationController();
    $ownerResolveCtrl->initController($requestFor(['request_id'=>$reqId5,'decision'=>'approve_unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $ownerResolveRes = $ownerResolveCtrl->resolveRequest();
    $req5AfterOwner = $db->table('student_access_requests')->where('id',$reqId5)->get()->getRowArray();

    // Reset session request: owner guru resolves when Redis UP (clears idleKey, wsToken, session_expired) AND rolls back when Redis DOWN
    $redis->kv["user_login_token:{$uid}"] = 'tok-live-1';
    $redis->kv[App\Libraries\SessionTakeover::deviceKey($uid)] = 'dev-1';
    $redis->kv[App\Libraries\StudentIdleSession::idleKey($uid)] = json_encode(['login_token'=>'tok-live-1']);
    $redis->kv[App\Libraries\WebSocketToken::userAttemptsKey($uid)] = '1';
    $redis->sAdd(App\Libraries\WebSocketToken::userAttemptsKey($uid), (string) $aid);
    $redis->kv[App\Libraries\WebSocketToken::attemptTokenKey($aid)] = 'ws-hex-1';
    $redis->kv[App\Libraries\WebSocketToken::studentTokenKey('ws-hex-1')] = '{}';
    $redis->zAdd('active_sessions', time(), $uid);

    $testSession->set(['user_id'=>null]);
    $resetReqCtrl = new App\Controllers\Auth\AuthController();
    $resetReqCtrl->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password','request_type'=>'reset_session']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $resetReqBody = json_decode($resetReqCtrl->submitAccessRequest()->getBody(), true);
    $reqId6 = (int) ($resetReqBody['request']['id'] ?? 0);

    // Simulate Redis down during resolveRequest(approve_reset_session) -> must rollback to pending & return 500
    $testSession->set(['role'=>'guru','user_id'=>900098,'username'=>'guru_owner']);
    App\Libraries\RedisClient::$spy = null;
    $failedResetCtrl = new App\Controllers\Admin\NotificationController();
    $failedResetCtrl->initController($requestFor(['request_id'=>$reqId6,'decision'=>'approve_reset_session']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $failedResetRes = $failedResetCtrl->resolveRequest();
    $req6AfterFail = $db->table('student_access_requests')->where('id',$reqId6)->get()->getRowArray();

    // Restore Redis and resolve approve_reset_session -> succeeds & cleans idle + WS + publishes session_expired
    App\Libraries\RedisClient::$spy = $redis;
    $redis->events = [];
    $okResetCtrl = new App\Controllers\Admin\NotificationController();
    $okResetCtrl->initController($requestFor(['request_id'=>$reqId6,'decision'=>'approve_reset_session']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $okResetRes = $okResetCtrl->resolveRequest();
    $req6AfterOk = $db->table('student_access_requests')->where('id',$reqId6)->get()->getRowArray();
    $sessionExpiredEvents = array_values(array_filter($redis->events, static fn($e) => ($e['event'] ?? '') === 'session_expired'));

    $testSession->set(['role'=>'admin','user_id'=>900001]);
    try {
        $expect($guruPollBody['access_requests'] ?? null, [], 'guru poll excludes foreign-test pending request');
        $expect($guruResolveRes->getStatusCode(), 403, 'guru resolving foreign-test request returns HTTP 403');
        $expect($req5AfterForeign['status'] ?? null, 'pending', 'rejected foreign guru did not mutate request status');
        $expect(count($ownerPollBody['access_requests'] ?? []), 1, 'owner guru poll sees own test pending request');
        $expect($mismatchDecisionRes->getStatusCode(), 422, 'mismatched decision for unban returns HTTP 422');
        $expect($ownerResolveRes->getStatusCode(), 200, 'owner guru resolves own test unban request (HTTP 200)');
        $expect($req5AfterOwner['status'] ?? null, 'approved', 'owner guru approval persisted');
        $expect($resetReqBody['status'] ?? null, 'success', 'valid reset_session with multi-login & active Redis token creates pending request');
        $expect($failedResetRes->getStatusCode(), 500, 'approve_reset_session returns 500 when Redis down');
        $expect($req6AfterFail['status'] ?? null, 'pending', 'failed approve_reset_session rolls back status to pending');
        $expect($okResetRes->getStatusCode(), 200, 'owner guru resolves reset_session when Redis UP');
        $expect($req6AfterOk['status'] ?? null, 'approved', 'reset_session approval persisted');
        $expect($redis->kv["user_login_token:{$uid}"] ?? null, null, 'reset_session clears user_login_token');
        $expect($redis->kv[App\Libraries\StudentIdleSession::idleKey($uid)] ?? null, null, 'reset_session clears StudentIdleSession idleKey');
        $expect($redis->kv[App\Libraries\WebSocketToken::studentTokenKey('ws-hex-1')] ?? null, null, 'reset_session revokes WebSocket student token');
        $expect(count($sessionExpiredEvents), 1, 'reset_session publishes session_expired event');
        $expect($sessionExpiredEvents[0]['login_token'] ?? null, 'tok-live-1', 'session_expired targets previous login_token');
        echo "PASS NotificationController enforces guru isolation, owner resolution, and atomic reset_session cleanup/rollback\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // 6. Proof (b): pending_access_request_user from BUSY attemptLogin(), cross-user spoof blocked, and autoSync/ExamStatusController locked tokens
    $db->table('users')->where('id',$uid)->update(['is_active'=>1,'login_attempts'=>0,'locked_until'=>null]);
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'cheat_strikes'=>2]);
    $db->table('users')->insert(['id'=>900105,'username'=>'siswa_other','password'=>'x','firstname'=>'Other','role'=>'siswa','is_active'=>1]);
    $redis->kv["user_login_token:{$uid}"] = 'busy-other-device-tok';
    $testSession->set(['user_id'=>null,'role'=>null,'pending_access_request_user'=>null]);

    $busyLoginCtrl = new App\Controllers\Auth\AuthController();
    $busyLoginCtrl->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $busyLoginRes = $busyLoginCtrl->attemptLogin();
    $busyLoginBody = json_decode($busyLoginRes->getBody(), true);

    // Cross-user spoof with pending_access_request_user for diagnosis_fixture -> MUST return 401
    $spoofReqCtrl = new App\Controllers\Auth\AuthController();
    $spoofReqCtrl->initController($requestFor(['username'=>'siswa_other','request_type'=>'reset_session']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $spoofReqRes = $spoofReqCtrl->submitAccessRequest();

    // Legitimate Proof (b) submit without re-typing password
    $proofBCtrl = new App\Controllers\Auth\AuthController();
    $proofBCtrl->initController($requestFor(['username'=>'diagnosis_fixture','request_type'=>'reset_session']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $proofBRes = $proofBCtrl->submitAccessRequest();
    $proofBBody = json_decode($proofBRes->getBody(), true);

    // Reject & verify ExamController::autoSync + ExamStatusController emit access_request_token
    $reqId7 = (int) ($proofBBody['request']['id'] ?? 0);
    $testSession->set(['role'=>'guru','user_id'=>900098,'username'=>'guru_owner']);
    $rejectCtrl = new App\Controllers\Admin\NotificationController();
    $rejectCtrl->initController($requestFor(['request_id'=>$reqId7,'decision'=>'reject']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $rejectRes = $rejectCtrl->resolveRequest();

    $testSession->set(['user_id'=>$uid,'role'=>'siswa']);
    $autoSyncCtrl = new App\Controllers\Student\ExamController();
    $autoSyncCtrl->initController($requestFor(['attempt_id'=>$aid]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $autoSyncBody = json_decode($autoSyncCtrl->autoSync()->getBody(), true);

    require_once $source.'/app/Controllers/Api/ExamStatusController.php';
    $statusCtrl = new App\Controllers\Api\ExamStatusController();
    $statusCtrl->initController($requestFor([]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $statusBody = json_decode($statusCtrl->show($aid)->getBody(), true);

    // Redis-down fail-closed when secret empty vs HMAC fallback when Encryption key set
    App\Libraries\RedisClient::$spy = null;
    $origEncKey = config('Encryption')->key;
    config('Encryption')->key = '';
    $failClosedToken = App\Libraries\StudentAccessRequestService::issueAccessRequestToken($uid, $aid, $tid);
    config('Encryption')->key = 'hex2bin:' . str_repeat('ab', 32);
    $hmacToken = App\Libraries\StudentAccessRequestService::issueAccessRequestToken($uid, $aid, $tid);
    $hmacVerified = App\Libraries\StudentAccessRequestService::verifyAccessRequestToken($hmacToken, $aid);
    config('Encryption')->key = $origEncKey;
    App\Libraries\RedisClient::$spy = $redis;

    try {
        $expect($busyLoginRes->getStatusCode(), 401, 'BUSY attemptLogin returns 401');
        $expect($busyLoginBody['can_request_access'] ?? null, true, 'BUSY attemptLogin sets can_request_access');
        $expect($spoofReqRes->getStatusCode(), 401, 'pending_access_request_user cannot be spoofed for another username');
        $expect($proofBRes->getStatusCode(), 200, 'Proof (b) pending_access_request_user succeeds without password');
        $expect($proofBBody['status'] ?? null, 'success', 'Proof (b) creates pending request');
        $expect($rejectRes->getStatusCode(), 200, 'owner guru can reject request');
        $expect($autoSyncBody['reason'] ?? null, 'locked', 'ExamController::autoSync returns locked on paused attempt');
        $expect(!empty($autoSyncBody['access_request_token']), true, 'ExamController::autoSync locked includes access_request_token');
        $expect($statusBody['status'] ?? null, 'ejected', 'ExamStatusController returns ejected on paused attempt');
        $expect(!empty($statusBody['access_request_token']), true, 'ExamStatusController ejected includes access_request_token');
        $expect($failClosedToken, '', 'issueAccessRequestToken is fail-closed when Redis down and secret empty');
        $expect(str_starts_with($hmacToken, 'hmac1.'), true, 'issueAccessRequestToken falls back to hmac1 when Encryption key present');
        $expect($hmacVerified['user_id'] ?? null, $uid, 'HMAC fallback token verifies user_id');
        echo "PASS Proof (b), locked/status tokens, and Redis-down fail-closed vs HMAC fallback verified\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    echo "Checks: $checks; failed scenarios: $failures\n";
    exit($failures > 0 ? 1 : 0);
}
