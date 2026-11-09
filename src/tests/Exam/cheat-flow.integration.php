<?php
declare(strict_types=1);
// Run locally: docker compose exec -T php php tests/Exam/cheat-flow.integration.php
// Uses connection-local TEMPORARY tables and a Redis spy; no real student rows.
namespace App\Libraries {
    // Deliberately no network Redis: capture terminal events in memory.
    final class RedisClient {
        public static object $spy;
        public static function getInstance(): object { return self::$spy; }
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
    $testSession = new class {
        public bool $destroyed = false;
        public array $data = [];
        public function get($key) { return $key === 'user_id' ? 900001 : ($this->data[$key] ?? null); }
        public function set($key, $val = null): void {
            if (is_array($key)) { foreach ($key as $k => $v) $this->data[$k] = $v; }
            else { $this->data[$key] = $val; }
        }
        public function setFlashdata(...$args): void {}
        public function destroy(): void { $this->destroyed = true; }
    };
    Config\Services::injectMock('session', $testSession);
    $redis = new class {
        public array $kv = [], $events = [];
        public function get($key) { return $this->kv[$key] ?? false; }
        public function setex($key, $ttl, $value) { $this->kv[$key] = $value; return true; }
        public function del(...$keys) { foreach ($keys as $key) unset($this->kv[$key]); return 1; }
        public function hGetAll($key) { return []; }
        public function scan(&$iterator, ...$args) { $iterator = 0; return false; }
        public function publish($channel, $value) { $this->events[] = json_decode($value, true); return 1; }
    };
    App\Libraries\RedisClient::$spy = $redis;
    $db = Config\Database::connect();
    (new ReflectionProperty($db, 'DBDebug'))->setValue($db, false);
    // Connection-local TEMPORARY tables shadow real tables. No real rows touched.
    foreach (['users','tests','test_attempts','test_logs','test_log_answers','activity_logs','exam_kiosk_events','student_access_requests','settings'] as $table) {
        $schema = $db->query("SHOW CREATE TABLE `$table`")->getRowArray()['Create Table'];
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
        $expect($redis->events,[],'no terminal event');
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
        $expect($s['status'],2,'attempt locked');
        $expect($redis->kv['user_login_token:'.$uid]??null,'BANNED','ban sentinel');
        $expect($redis->events[0]['event']??null,'ban','ban notification');
        $expect($session->destroyed,true,'ban ends session');
        $auth = new App\Controllers\Auth\AuthController();
        $auth->initController($requestFor(['username'=>'diagnosis_fixture','password'=>'fixture-only-not-a-real-password']),new CodeIgniter\HTTP\Response(new Config\App()),service('logger'));
        $login = $auth->attemptLogin();
        $expect($login->getStatusCode(),401,'login denied after committed ban');
        $expect(json_decode($login->getBody(),true)['message']??null,'Akun Anda telah dinonaktifkan. Hubungi administrator.','inactive guard denies valid credentials');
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

    // Verify FinalizeExams auto-submits expired status=2 attempt
    require_once $source.'/app/Commands/FinalizeExams.php';
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'score'=>null,'started_at'=>date('Y-m-d H:i:s',time()-7200)]);
    $finalizeCmd = new App\Commands\FinalizeExams(service('logger'), service('commands'));
    $finalizeCmd->run(['grace-seconds'=>120]);
    $afterFinalize = $db->query('SELECT status FROM test_attempts WHERE id=?',[$aid])->getRowArray();
    try {
        $expect((int)($afterFinalize['status']??0),3,'FinalizeExams finalizes expired status=2 attempt');
        echo "PASS FinalizeExams finalizes expired status=2 attempt\n";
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

    // Verify Student Access Request flow: submit, deduplication, strike/violation inspection, atomic resolution, late-responder invalidation, and zero post-resolution push notifications
    require_once $source.'/app/Libraries/StudentAccessRequestService.php';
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

    $redis->events = [];
    $authReqCtrl = new App\Controllers\Auth\AuthController();
    $authReqCtrl->initController($requestFor(['username'=>'diagnosis_fixture','request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $subRes1 = json_decode($authReqCtrl->submitAccessRequest()->getBody(), true);
    $reqId1 = (int) ($subRes1['request']['id'] ?? 0);

    // Duplicate click while pending must NOT broadcast again or create a second row
    $authReqCtrl2 = new App\Controllers\Auth\AuthController();
    $authReqCtrl2->initController($requestFor(['username'=>'diagnosis_fixture','request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $subRes2 = json_decode($authReqCtrl2->submitAccessRequest()->getBody(), true);

    try {
        $expect($subRes1['status'] ?? null, 'success', 'first unban request succeeds');
        $expect($subRes1['is_new'] ?? null, true, 'first unban request is_new=true');
        $expect($subRes1['request']['strike_count'] ?? null, 2, 'strike_count populated from attempt');
        $expect($subRes1['request']['last_violation'] ?? null, 'Pindah Tab / Aplikasi Lain', 'last_violation translated accurately');
        $expect($subRes2['is_new'] ?? null, false, 'duplicate click deduplicated');
        $expect((int) ($subRes2['request']['id'] ?? 0), $reqId1, 'duplicate click returns same request ID');
        $expect(count($redis->events), 1, 'only 1 realtime broadcast sent despite multiple student clicks');
        echo "PASS StudentAccessRequestService populates strike/violation and deduplicates repeated clicks\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // Admin 1 resolves the request -> unbans student, unlocks attempt, clears strikes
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

    $stateAfterApprove = array_map('intval', $db->query('SELECT u.is_active,ta.status,ta.cheat_strikes FROM users u JOIN test_attempts ta ON ta.user_id=u.id WHERE ta.id=?',[$aid])->getRowArray());
    try {
        $expect($resolveRes1->getStatusCode(), 200, 'first responder HTTP 200');
        $expect($resolveBody1['status'] ?? null, 'success', 'first responder status=success');
        $expect($stateAfterApprove, ['is_active'=>1,'status'=>1,'cheat_strikes'=>0], 'student unbanned and attempt unlocked');
        $expect($resolveRes2->getStatusCode(), 409, 'late responder HTTP 409');
        $expect($resolveBody2['status'] ?? null, 'invalidated', 'late responder marked invalidated');
        $expect($pollBody['access_requests'] ?? null, [], 'zero pending push notifications after request answered');
        echo "PASS Atomic resolution unbans student, invalidates late responder (HTTP 409), and stops push notifications\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    // Manual release in SuspendController supersedes pending student request and invalidates late popup clicks
    $db->table('users')->where('id',$uid)->update(['is_active'=>0]);
    $db->table('test_attempts')->where('id',$aid)->update(['status'=>2,'cheat_strikes'=>1]);
    $authReqCtrl3 = new App\Controllers\Auth\AuthController();
    $authReqCtrl3->initController($requestFor(['username'=>'diagnosis_fixture','request_type'=>'unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $subRes3 = json_decode($authReqCtrl3->submitAccessRequest()->getBody(), true);
    $reqId3 = (int) ($subRes3['request']['id'] ?? 0);

    $suspendCtrl->release($uid);

    $notifCtrl3 = new App\Controllers\Admin\NotificationController();
    $notifCtrl3->initController($requestFor(['request_id'=>$reqId3,'decision'=>'approve_unban']), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
    $resolveRes3 = $notifCtrl3->resolveRequest();
    $resolveBody3 = json_decode($resolveRes3->getBody(), true);
    try {
        $expect($resolveRes3->getStatusCode(), 409, 'late click after manual release returns HTTP 409');
        $expect($resolveBody3['status'] ?? null, 'invalidated', 'late click after manual release marked invalidated');
        $expect($resolveBody3['resolved_status'] ?? null, 'superseded', 'manual release marks request superseded');
        echo "PASS Manual SuspendController::release supersedes pending request and invalidates late responders\n";
    } catch (Throwable $e) { $failures++; echo 'FAIL '.$e->getMessage()."\n"; }

    echo "Checks: $checks; failed scenarios: $failures\n";
    exit($failures > 0 ? 1 : 0);
}
