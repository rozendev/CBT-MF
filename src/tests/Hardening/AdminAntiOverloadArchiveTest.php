<?php

declare(strict_types=1);

namespace Tests\Hardening;

use App\Controllers\Admin\ModuleController;
use App\Controllers\Admin\QuestionController;
use App\Controllers\Admin\ReportController;
use App\Controllers\Admin\ResultController;
use App\Controllers\Admin\SubjectController;
use App\Controllers\Admin\TestController;
use App\Controllers\Admin\WordImportController;
use App\Database\Migrations\AddArchiveAndScaleIndexes;
use App\Libraries\QuestionSearchHelper;
use CodeIgniter\Cache\Handlers\DummyHandler;
use CodeIgniter\Database\Config as DatabaseConfig;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use Config\Services;
use PHPUnit\Framework\TestCase;

final class AdminAntiOverloadArchiveTest extends TestCase
{
    private $db;
    private ?string $prevDefaultGroup = null;
    private InMemoryTrackingCache $cache;
    private int $origObLevel = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->origObLevel = ob_get_level();
        QuestionSearchHelper::resetCache();

        $dbConfig               = config('Database');
        $this->prevDefaultGroup = $dbConfig->defaultGroup;
        $dbConfig->tests        = [
            'DSN'         => '',
            'hostname'    => '',
            'username'    => '',
            'password'    => '',
            'database'    => ':memory:',
            'DBDriver'    => 'SQLite3',
            'DBPrefix'    => '',
            'pConnect'    => false,
            'DBDebug'     => true,
            'charset'     => 'utf8',
            'DBCollat'    => '',
            'swapPre'     => '',
            'encrypt'     => false,
            'compress'    => false,
            'strictOn'    => false,
            'failover'    => [],
            'port'        => 3306,
            'foreignKeys' => false,
            'busyTimeout' => 1000,
            'dateFormat'  => [
                'date'     => 'Y-m-d',
                'datetime' => 'Y-m-d H:i:s',
                'time'     => 'H:i:s',
            ],
        ];
        $dbConfig->defaultGroup = 'tests';

        DatabaseConfig::reset();
        $this->db = DatabaseConfig::connect('tests', false);
        $ref      = new \ReflectionClass(DatabaseConfig::class);
        $prop     = $ref->getProperty('instances');
        $prop->setAccessible(true);
        $instances          = $prop->getValue();
        $instances['tests'] = $this->db;
        $prop->setValue(null, $instances);

        $this->createBaseSchema();

        $this->cache = new InMemoryTrackingCache(config('Cache'));
        Services::injectMock('cache', $this->cache);
        require_once __DIR__ . '/HardeningDbTestCase.php';
        Services::injectMock('session', new InMemoryTestSession());
    }

    protected function tearDown(): void
    {
        while (ob_get_level() > $this->origObLevel) {
            ob_end_clean();
        }
        if ($this->prevDefaultGroup !== null) {
            config('Database')->defaultGroup = $this->prevDefaultGroup;
        }
        QuestionSearchHelper::resetCache();
        DatabaseConfig::reset();
        Services::reset(true);
        parent::tearDown();
    }

    private function createBaseSchema(): void
    {
        $this->db->query('CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL,
            email TEXT NULL,
            password TEXT NULL,
            role TEXT NOT NULL,
            firstname TEXT NULL,
            lastname TEXT NULL,
            registration_number TEXT NULL,
            is_active INTEGER DEFAULT 1,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE groups (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            description TEXT NULL,
            is_active INTEGER DEFAULT 1,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE user_groups (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            group_id INTEGER NOT NULL,
            created_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE modules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            is_enabled INTEGER DEFAULT 1,
            user_id INTEGER NULL,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE subjects (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            module_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            description TEXT NULL,
            is_enabled INTEGER DEFAULT 1,
            user_id INTEGER NULL,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE topics (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            subject_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            description TEXT NULL,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE questions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            subject_id INTEGER NOT NULL,
            topic_id INTEGER NULL,
            description TEXT NOT NULL,
            explanation TEXT NULL,
            type INTEGER DEFAULT 1,
            answer_mode TEXT DEFAULT "exact",
            difficulty INTEGER DEFAULT 1,
            is_enabled INTEGER DEFAULT 1,
            position INTEGER NULL,
            timer INTEGER NULL,
            is_fullscreen INTEGER DEFAULT 0,
            inline_answers INTEGER DEFAULT 0,
            auto_next INTEGER DEFAULT 0,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE answers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            question_id INTEGER NOT NULL,
            description TEXT NOT NULL,
            is_correct INTEGER DEFAULT 0,
            is_enabled INTEGER DEFAULT 1,
            position INTEGER DEFAULT 1,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE tests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            description TEXT NULL,
            begin_time TEXT NULL,
            end_time TEXT NULL,
            duration_minutes INTEGER DEFAULT 90,
            ip_range TEXT DEFAULT "*",
            password TEXT NULL,
            results_visible INTEGER DEFAULT 1,
            report_visible INTEGER DEFAULT 1,
            show_score_after_exam INTEGER NULL,
            show_correct_answers INTEGER NULL,
            allow_review INTEGER NULL,
            score_right REAL DEFAULT 1,
            score_wrong REAL DEFAULT 0,
            score_unanswered REAL DEFAULT 0,
            max_score REAL DEFAULT 100,
            passing_score REAL DEFAULT 0,
            random_questions INTEGER DEFAULT 1,
            random_answers INTEGER DEFAULT 1,
            show_menu INTEGER DEFAULT 1,
            allow_noanswer INTEGER DEFAULT 1,
            mcma_partial_score INTEGER DEFAULT 1,
            is_repeatable INTEGER DEFAULT 0,
            auto_logout_on_timeout INTEGER DEFAULT 0,
            auto_submit_on_cheat INTEGER DEFAULT 0,
            require_kiosk INTEGER DEFAULT 0,
            is_enabled INTEGER DEFAULT 1,
            user_id INTEGER NULL,
            exam_mode TEXT DEFAULT "dynamic",
            static_page_path TEXT NULL,
            static_generated_at TEXT NULL,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE test_groups (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            test_id INTEGER NOT NULL,
            group_id INTEGER NOT NULL
        )');

        $this->db->query('CREATE TABLE test_subject_sets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            test_id INTEGER NOT NULL,
            topic_id INTEGER NULL,
            question_type INTEGER DEFAULT 1,
            difficulty INTEGER DEFAULT 1,
            quantity INTEGER DEFAULT 1,
            num_answers INTEGER DEFAULT 0,
            created_at TEXT NULL,
            updated_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE test_subjects (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            test_subject_set_id INTEGER NOT NULL,
            subject_id INTEGER NOT NULL
        )');

        $this->db->query('CREATE TABLE test_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            test_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            attempt_number INTEGER DEFAULT 1,
            status INTEGER DEFAULT 3,
            score REAL DEFAULT 85,
            started_at TEXT NULL,
            finished_at TEXT NULL,
            created_at TEXT NULL,
            updated_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE test_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            test_attempt_id INTEGER NOT NULL,
            question_id INTEGER NOT NULL,
            question_text TEXT NULL,
            question_type INTEGER DEFAULT 1,
            answer_mode TEXT DEFAULT "exact",
            answer_text TEXT NULL,
            score REAL DEFAULT 1,
            created_at TEXT NULL,
            updated_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            key TEXT UNIQUE NOT NULL,
            value TEXT,
            type TEXT DEFAULT "string",
            "group" TEXT DEFAULT "general",
            description TEXT,
            created_at TEXT,
            updated_at TEXT
        )');

        $this->db->query('CREATE TABLE activity_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL,
            action TEXT NOT NULL,
            entity_type TEXT NULL,
            entity_id INTEGER NULL,
            description TEXT NULL,
            ip_address TEXT NULL,
            user_agent TEXT NULL,
            created_at TEXT NULL
        )');

        // Jalankan migrasi AddArchiveAndScaleIndexes untuk membentuk kolom archived_at & index
        require_once APPPATH . 'Database/Migrations/2026-12-02-000002_AddArchiveAndScaleIndexes.php';
        $migration = new AddArchiveAndScaleIndexes(DatabaseConfig::forge('tests'));
        $migration->up();
    }

    private function setActor(int $userId, string $role): void
    {
        session()->set([
            'user_id'    => $userId,
            'role'       => $role,
            'isLoggedIn' => true,
            'logged_in'  => true,
            'username'   => "user_{$userId}",
            'firstname'  => "User{$userId}",
        ]);
    }

    private function dispatch(
        string $controllerClass,
        string $method,
        array $args = [],
        string $httpMethod = 'GET',
        array $get = [],
        array $post = [],
        string $path = '/',
        bool $ajax = false
    ): ResponseInterface {
        $_GET     = $get;
        $_POST    = $post;
        $_REQUEST = array_merge($get, $post);
        $_SERVER['REQUEST_METHOD'] = strtoupper($httpMethod);
        $_SERVER['REQUEST_URI']    = $path . ($get !== [] ? '?' . http_build_query($get) : '');
        if ($ajax) {
            $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        } else {
            unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        }

        Services::injectMock('superglobals', new \CodeIgniter\Superglobals($_SERVER, $_GET, $_POST));
        Services::resetSingle('validation');
        Services::resetSingle('pager');

        $uri = new SiteURI(config('App'), ltrim($path, '/'));
        if ($get !== []) {
            $uri->setQueryArray($get);
        }
        $request = new IncomingRequest(config('App'), $uri, null, new UserAgent());
        $request->setMethod(strtolower($httpMethod));
        $request->setGlobal('get', $get);
        $request->setGlobal('post', $post);
        $request->setGlobal('request', $_REQUEST);
        if ($ajax) {
            $request->setHeader('X-Requested-With', 'XMLHttpRequest');
        }
        Services::injectMock('request', $request);
        Services::injectMock('incomingrequest', $request);

        $response = new Response(config('App'));
        Services::injectMock('response', $response);

        if (strtoupper($httpMethod) === 'GET') {
            $sess = session();
            if ($sess instanceof InMemoryTestSession) {
                $sess->flash = [];
            }
        }

        $ctrl = new $controllerClass();
        $ctrl->initController($request, $response, Services::logger());
        $result = $ctrl->{$method}(...$args);

        if ($result instanceof ResponseInterface) {
            return $result;
        }
        $response->setBody((string) $result);
        return $response;
    }

    private function seedFixture(): array
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->insertBatch([
            ['id' => 1, 'username' => 'admin1', 'role' => 'admin', 'firstname' => 'Admin', 'lastname' => 'Utama', 'is_active' => 1, 'created_at' => $now],
            ['id' => 10, 'username' => 'guru_a', 'role' => 'guru', 'firstname' => 'Budi', 'lastname' => 'Santoso', 'is_active' => 1, 'created_at' => $now],
            ['id' => 20, 'username' => 'guru_b', 'role' => 'guru', 'firstname' => 'Siti', 'lastname' => 'Rahma', 'is_active' => 1, 'created_at' => $now],
            ['id' => 30, 'username' => 'siswa1', 'role' => 'siswa', 'firstname' => 'Ani', 'lastname' => 'Pelajar', 'is_active' => 1, 'created_at' => $now],
        ]);

        $this->db->table('groups')->insert([
            'id' => 1, 'name' => 'XII IPA 1', 'is_active' => 1, 'created_at' => $now,
        ]);
        $this->db->table('user_groups')->insert([
            'user_id' => 30, 'group_id' => 1, 'created_at' => $now,
        ]);

        // Modules
        $this->db->table('modules')->insertBatch([
            ['id' => 1, 'name' => 'MOD_ADMIN_ONLY', 'is_enabled' => 1, 'user_id' => 1, 'archived_at' => null, 'created_at' => $now],
            ['id' => 2, 'name' => 'MOD_GURU_A', 'is_enabled' => 1, 'user_id' => 10, 'archived_at' => null, 'created_at' => $now],
            ['id' => 3, 'name' => 'MOD_GURU_B', 'is_enabled' => 1, 'user_id' => 20, 'archived_at' => null, 'created_at' => $now],
        ]);

        // Subjects
        $this->db->table('subjects')->insertBatch([
            ['id' => 1, 'module_id' => 1, 'name' => 'SUBJ_ADMIN_ONLY', 'description' => 'Desc admin', 'is_enabled' => 1, 'user_id' => 1, 'created_at' => $now],
            ['id' => 2, 'module_id' => 2, 'name' => 'SUBJ_GURU_A', 'description' => 'Desc guru A', 'is_enabled' => 1, 'user_id' => 10, 'created_at' => $now],
            ['id' => 3, 'module_id' => 3, 'name' => 'SUBJ_GURU_B', 'description' => 'Desc guru B', 'is_enabled' => 1, 'user_id' => 20, 'created_at' => $now],
        ]);

        // Questions
        $this->db->table('questions')->insertBatch([
            ['id' => 1, 'subject_id' => 1, 'description' => 'SOAL_ADMIN Fotosintesis klorofil tumbuhan', 'type' => 1, 'difficulty' => 1, 'is_enabled' => 1, 'created_at' => $now],
            ['id' => 2, 'subject_id' => 2, 'description' => 'SOAL_GURU_A Hukum Newton gravitasi pH 7', 'type' => 1, 'difficulty' => 2, 'is_enabled' => 1, 'created_at' => $now],
            ['id' => 3, 'subject_id' => 3, 'description' => 'SOAL_GURU_B Sejarah Kemerdekaan Nusantara', 'type' => 1, 'difficulty' => 1, 'is_enabled' => 1, 'created_at' => $now],
        ]);

        // Tests
        $this->db->table('tests')->insertBatch([
            ['id' => 1, 'name' => 'TEST_ADMIN_ONLY', 'begin_time' => $now, 'duration_minutes' => 60, 'max_score' => 100, 'is_enabled' => 1, 'user_id' => 1, 'archived_at' => null, 'created_at' => $now],
            ['id' => 2, 'name' => 'TEST_GURU_A', 'begin_time' => $now, 'duration_minutes' => 60, 'max_score' => 100, 'is_enabled' => 1, 'user_id' => 10, 'archived_at' => null, 'created_at' => $now],
            ['id' => 3, 'name' => 'TEST_GURU_B', 'begin_time' => $now, 'duration_minutes' => 60, 'max_score' => 100, 'is_enabled' => 1, 'user_id' => 20, 'archived_at' => null, 'created_at' => $now],
        ]);

        $this->db->table('test_groups')->insert(['test_id' => 2, 'group_id' => 1]);
        $this->db->table('test_attempts')->insert([
            'id' => 100, 'test_id' => 2, 'user_id' => 30, 'attempt_number' => 1, 'status' => 3, 'score' => 92.5,
            'started_at' => $now, 'finished_at' => $now, 'created_at' => $now,
        ]);

        return ['admin' => 1, 'guruA' => 10, 'guruB' => 20, 'siswa' => 30];
    }

    public function testMigrationIsIdempotentAndReversible(): void
    {
        $migration = new AddArchiveAndScaleIndexes(DatabaseConfig::forge('tests'));

        // up() sudah dijalankan di setUp(); jalankan ulang harus tetap idempoten tanpa error
        $migration->up();

        $this->assertTrue($this->db->fieldExists('archived_at', 'tests'));
        $this->assertTrue($this->db->fieldExists('archived_at', 'modules'));

        $expectedIndexes = [
            'tests'     => 'idx_tests_owner_active_archived',
            'modules'   => 'idx_modules_owner_active_archived',
            'subjects'  => 'idx_subjects_owner_deleted',
            'questions' => 'idx_questions_subject_deleted',
        ];
        foreach ($expectedIndexes as $table => $idxName) {
            $rows  = $this->db->query("PRAGMA index_list(`{$table}`)")->getResultArray();
            $names = array_column($rows, 'name');
            $this->assertContains($idxName, $names, "Index {$idxName} harus ada di {$table}");
        }

        // down() lalu up() kembali
        $migration->down();
        $this->db->resetDataCache();
        $this->assertFalse($this->db->fieldExists('archived_at', 'tests'));
        $this->assertFalse($this->db->fieldExists('archived_at', 'modules'));

        $migration->up();
        $this->db->resetDataCache();
        $this->assertTrue($this->db->fieldExists('archived_at', 'tests'));
        $this->assertTrue($this->db->fieldExists('archived_at', 'modules'));
    }

    public function testAdminScopeSwitcherAndGuruStrictIsolationAcrossAllFourMenus(): void
    {
        $this->seedFixture();

        // 1. Admin default (tanpa query string) -> scope=mine (hanya milik Admin)
        $this->setActor(1, 'admin');

        $modMine = $this->dispatch(ModuleController::class, 'index', [], 'GET', [], [], '/admin/modules')->getBody();
        $this->assertStringContainsString('MOD_ADMIN_ONLY', $modMine);
        $this->assertStringNotContainsString('MOD_GURU_A', $modMine);
        $this->assertStringNotContainsString('MOD_GURU_B', $modMine);

        $subMine = $this->dispatch(SubjectController::class, 'index', [], 'GET', [], [], '/admin/subjects')->getBody();
        $this->assertStringContainsString('SUBJ_ADMIN_ONLY', $subMine);
        $this->assertStringNotContainsString('SUBJ_GURU_A', $subMine);

        $qMine = $this->dispatch(QuestionController::class, 'index', [], 'GET', [], [], '/admin/questions')->getBody();
        $this->assertStringContainsString('SOAL_ADMIN', $qMine);
        $this->assertStringNotContainsString('SOAL_GURU_A', $qMine);

        $tMine = $this->dispatch(TestController::class, 'index', [], 'GET', [], [], '/admin/tests')->getBody();
        $this->assertStringContainsString('TEST_ADMIN_ONLY', $tMine);
        $this->assertStringNotContainsString('TEST_GURU_A', $tMine);

        // 2. Admin scope=all -> melihat semua pembuat
        $modAll = $this->dispatch(ModuleController::class, 'index', [], 'GET', ['scope' => 'all'], [], '/admin/modules')->getBody();
        $this->assertStringContainsString('MOD_ADMIN_ONLY', $modAll);
        $this->assertStringContainsString('MOD_GURU_A', $modAll);
        $this->assertStringContainsString('MOD_GURU_B', $modAll);

        $subAll = $this->dispatch(SubjectController::class, 'index', [], 'GET', ['scope' => 'all'], [], '/admin/subjects')->getBody();
        $this->assertStringContainsString('SUBJ_ADMIN_ONLY', $subAll);
        $this->assertStringContainsString('SUBJ_GURU_A', $subAll);
        $this->assertStringContainsString('SUBJ_GURU_B', $subAll);

        $qAll = $this->dispatch(QuestionController::class, 'index', [], 'GET', ['scope' => 'all'], [], '/admin/questions')->getBody();
        $this->assertStringContainsString('SOAL_ADMIN', $qAll);
        $this->assertStringContainsString('SOAL_GURU_A', $qAll);
        $this->assertStringContainsString('SOAL_GURU_B', $qAll);

        $tAll = $this->dispatch(TestController::class, 'index', [], 'GET', ['scope' => 'all'], [], '/admin/tests')->getBody();
        $this->assertStringContainsString('TEST_ADMIN_ONLY', $tAll);
        $this->assertStringContainsString('TEST_GURU_A', $tAll);
        $this->assertStringContainsString('TEST_GURU_B', $tAll);

        // 3. Admin memilih owner_id=10 secara eksplisit tanpa scope=all -> otomatis scope=all untuk Guru A
        $modOwner = $this->dispatch(ModuleController::class, 'index', [], 'GET', ['owner_id' => '10'], [], '/admin/modules')->getBody();
        $this->assertStringContainsString('MOD_GURU_A', $modOwner);
        $this->assertStringNotContainsString('MOD_ADMIN_ONLY', $modOwner);
        $this->assertStringNotContainsString('MOD_GURU_B', $modOwner);

        $subOwner = $this->dispatch(SubjectController::class, 'index', [], 'GET', ['owner_id' => '10'], [], '/admin/subjects')->getBody();
        $this->assertStringContainsString('SUBJ_GURU_A', $subOwner);
        $this->assertStringNotContainsString('SUBJ_ADMIN_ONLY', $subOwner);
        $this->assertStringNotContainsString('SUBJ_GURU_B', $subOwner);

        $qOwner = $this->dispatch(QuestionController::class, 'index', [], 'GET', ['owner_id' => '10'], [], '/admin/questions')->getBody();
        $this->assertStringContainsString('SOAL_GURU_A', $qOwner);
        $this->assertStringNotContainsString('SOAL_ADMIN', $qOwner);
        $this->assertStringNotContainsString('SOAL_GURU_B', $qOwner);

        $tOwner = $this->dispatch(TestController::class, 'index', [], 'GET', ['owner_id' => '10'], [], '/admin/tests')->getBody();
        $this->assertStringContainsString('TEST_GURU_A', $tOwner);
        $this->assertStringNotContainsString('TEST_ADMIN_ONLY', $tOwner);
        $this->assertStringNotContainsString('TEST_GURU_B', $tOwner);

        // 4. Guru B mencoba bypass pakai scope=all & owner_id=10 -> tetap terkunci ke milik Guru B
        $this->setActor(20, 'guru');

        $gMod = $this->dispatch(ModuleController::class, 'index', [], 'GET', ['scope' => 'all', 'owner_id' => '10'], [], '/admin/modules')->getBody();
        $this->assertStringContainsString('MOD_GURU_B', $gMod);
        $this->assertStringNotContainsString('MOD_GURU_A', $gMod);
        $this->assertStringNotContainsString('MOD_ADMIN_ONLY', $gMod);

        $gSub = $this->dispatch(SubjectController::class, 'index', [], 'GET', ['scope' => 'all', 'owner_id' => '10'], [], '/admin/subjects')->getBody();
        $this->assertStringContainsString('SUBJ_GURU_B', $gSub);
        $this->assertStringNotContainsString('SUBJ_GURU_A', $gSub);

        $gQ = $this->dispatch(QuestionController::class, 'index', [], 'GET', ['scope' => 'all', 'owner_id' => '10'], [], '/admin/questions')->getBody();
        $this->assertStringContainsString('SOAL_GURU_B', $gQ);
        $this->assertStringNotContainsString('SOAL_GURU_A', $gQ);

        $gT = $this->dispatch(TestController::class, 'index', [], 'GET', ['scope' => 'all', 'owner_id' => '10'], [], '/admin/tests')->getBody();
        $this->assertStringContainsString('TEST_GURU_B', $gT);
        $this->assertStringNotContainsString('TEST_GURU_A', $gT);
    }

    public function testQuestionSearchBooleanBuilderAndSafeLikeFallback(): void
    {
        // Token >= 3 karakter valid untuk BOOLEAN MODE
        $this->assertSame('+fotosintesis*', QuestionSearchHelper::buildBooleanQuery('fotosintesis'));
        $this->assertSame('+hukum* +newton*', QuestionSearchHelper::buildBooleanQuery('  hukum   newton '));
        $this->assertSame('+non* +logam*', QuestionSearchHelper::buildBooleanQuery('non-logam'));

        // Kata < 3 karakter atau simbol khusus wajib fallback (return null)
        $this->assertNull(QuestionSearchHelper::buildBooleanQuery('pH'));
        $this->assertNull(QuestionSearchHelper::buildBooleanQuery('pH 7'));
        $this->assertNull(QuestionSearchHelper::buildBooleanQuery('a + b'));
        $this->assertNull(QuestionSearchHelper::buildBooleanQuery('x^2 + 3x'));
        $this->assertNull(QuestionSearchHelper::buildBooleanQuery('   '));

        // Pada SQLite3 in-memory, applyTextSearch wajib jatuh aman ke LIKE bahkan untuk kata panjang
        $this->seedFixture();
        $this->setActor(1, 'admin');

        $longMatch = $this->dispatch(QuestionController::class, 'index', [], 'GET', ['scope' => 'all', 'q' => 'Fotosintesis'], [], '/admin/questions')->getBody();
        $this->assertStringContainsString('SOAL_ADMIN', $longMatch);
        $this->assertStringNotContainsString('SOAL_GURU_A', $longMatch);

        // Kata pendek (< 3 karakter) juga cocok via fallback LIKE
        $shortMatch = $this->dispatch(QuestionController::class, 'index', [], 'GET', ['scope' => 'all', 'q' => 'pH'], [], '/admin/questions')->getBody();
        $this->assertStringContainsString('SOAL_GURU_A', $shortMatch);
        $this->assertStringNotContainsString('SOAL_ADMIN', $shortMatch);

        // Pencarian q konsisten pada Modul, Subjek, dan Ujian
        $modSearch = $this->dispatch(ModuleController::class, 'index', [], 'GET', ['scope' => 'all', 'q' => 'MOD_GURU_B'], [], '/admin/modules')->getBody();
        $this->assertStringContainsString('MOD_GURU_B', $modSearch);
        $this->assertStringNotContainsString('MOD_GURU_A', $modSearch);

        $subSearch = $this->dispatch(SubjectController::class, 'index', [], 'GET', ['scope' => 'all', 'q' => 'SUBJ_GURU_A'], [], '/admin/subjects')->getBody();
        $this->assertStringContainsString('SUBJ_GURU_A', $subSearch);
        $this->assertStringNotContainsString('SUBJ_GURU_B', $subSearch);

        $testSearch = $this->dispatch(TestController::class, 'index', [], 'GET', ['scope' => 'all', 'q' => 'TEST_GURU_B'], [], '/admin/tests')->getBody();
        $this->assertStringContainsString('TEST_GURU_B', $testSearch);
        $this->assertStringNotContainsString('TEST_GURU_A', $testSearch);
    }

    public function testTestArchiveUnarchiveInvalidatesCachesLogsAuditAndPreservesReports(): void
    {
        $this->seedFixture();

        // Guru B dilarang mengarsipkan ujian milik Guru A
        $this->setActor(20, 'guru');
        $this->dispatch(TestController::class, 'archive', [2], 'POST', [], [], '/admin/tests/archive/2');
        $afterDenied = $this->db->table('tests')->where('id', 2)->get()->getRow();
        $this->assertNull($afterDenied->archived_at);
        $this->assertSame(1, (int) $afterDenied->is_enabled);

        // Isi cache sebelum arsip agar invalidasi dapat diverifikasi
        $this->cache->save('test_details_2', ['id' => 2], 300);
        $this->cache->save('student_dashboard_tests_30', [['id' => 2]], 60);

        // Guru A mengarsipkan ujiannya (id=2)
        $this->setActor(10, 'guru');
        $this->dispatch(TestController::class, 'archive', [2], 'POST', [], [], '/admin/tests/archive/2');

        $archivedRow = $this->db->table('tests')->where('id', 2)->get()->getRow();
        $this->assertNotNull($archivedRow->archived_at);
        $this->assertSame(0, (int) $archivedRow->is_enabled, 'Arsip ujian wajib otomatis set is_enabled = 0');

        // Verifikasi invalidasi cache test_details_* & student_dashboard_tests_*
        $this->assertContains('test_details_2', $this->cache->deletedKeys);
        $this->assertContains('student_dashboard_tests_30', $this->cache->deletedKeys);

        // Verifikasi audit log archive_test
        $archLog = $this->db->table('activity_logs')
            ->where('action', 'archive_test')
            ->where('entity_type', 'test')
            ->where('entity_id', 2)
            ->get()
            ->getRow();
        $this->assertNotNull($archLog);

        // Tab Aktif tidak menampilkan ujian terarsip; Tab Arsip menampilkannya
        $activeTab = $this->dispatch(TestController::class, 'index', [], 'GET', [], [], '/admin/tests')->getBody();
        $this->assertStringNotContainsString('TEST_GURU_A', $activeTab);

        $archiveTab = $this->dispatch(TestController::class, 'index', [], 'GET', ['archived' => '1'], [], '/admin/tests')->getBody();
        $this->assertStringContainsString('TEST_GURU_A', $archiveTab);

        // Guardrail: mengedit ujian terarsip dengan is_enabled=1 tetap menjaga is_enabled=0
        $this->dispatch(TestController::class, 'update', [2], 'POST', [], [
            'name'             => 'TEST_GURU_A',
            'begin_time'       => date('Y-m-d H:i:s'),
            'duration_minutes' => '60',
            'max_score'        => '100',
            'is_enabled'       => '1',
        ], '/admin/tests/update/2');
        $stillDisabled = $this->db->table('tests')->where('id', 2)->get()->getRow();
        $this->assertSame(0, (int) $stillDisabled->is_enabled);
        $this->assertNotNull($stillDisabled->archived_at);

        // Riwayat nilai & laporan (ResultController & ReportController) tetap utuh untuk ujian terarsip
        $resIndex = $this->dispatch(ResultController::class, 'index', [], 'GET', [], [], '/admin/results')->getBody();
        $this->assertStringContainsString('TEST_GURU_A', $resIndex);

        $resView = $this->dispatch(ResultController::class, 'view', [2], 'GET', [], [], '/admin/results/view/2')->getBody();
        $this->assertStringContainsString('TEST_GURU_A', $resView);
        $this->assertStringContainsString('92.5', $resView);

        $repIndex = $this->dispatch(ReportController::class, 'index', [], 'GET', [], [], '/admin/reports')->getBody();
        $this->assertStringContainsString('TEST_GURU_A', $repIndex);

        // Unarchive: pulihkan dari arsip + invalidasi cache + audit log
        $this->cache->deletedKeys = [];
        $this->dispatch(TestController::class, 'unarchive', [2], 'POST', [], [], '/admin/tests/unarchive/2');

        $restoredRow = $this->db->table('tests')->where('id', 2)->get()->getRow();
        $this->assertNull($restoredRow->archived_at);
        $this->assertSame(0, (int) $restoredRow->is_enabled, 'Unarchive tidak mengaktifkan ujian secara otomatis');
        $this->assertContains('test_details_2', $this->cache->deletedKeys);
        $this->assertContains('student_dashboard_tests_30', $this->cache->deletedKeys);

        $unarchLog = $this->db->table('activity_logs')
            ->where('action', 'unarchive_test')
            ->where('entity_type', 'test')
            ->where('entity_id', 2)
            ->get()
            ->getRow();
        $this->assertNotNull($unarchLog);

        $activeAfter = $this->dispatch(TestController::class, 'index', [], 'GET', [], [], '/admin/tests')->getBody();
        $this->assertStringContainsString('TEST_GURU_A', $activeAfter);
    }

    public function testModuleArchiveHidesFromCreateDropdownsWhilePreservingExistingData(): void
    {
        $this->seedFixture();

        // Guru B dilarang mengarsipkan modul milik Guru A (id=2)
        $this->setActor(20, 'guru');
        $this->dispatch(ModuleController::class, 'archive', [2], 'POST', [], [], '/admin/modules/archive/2');
        $this->assertNull($this->db->table('modules')->where('id', 2)->get()->getRow()->archived_at);

        // Guru A mengarsipkan modulnya (id=2)
        $this->setActor(10, 'guru');
        $this->dispatch(ModuleController::class, 'archive', [2], 'POST', [], [], '/admin/modules/archive/2');

        $archivedMod = $this->db->table('modules')->where('id', 2)->get()->getRow();
        $this->assertNotNull($archivedMod->archived_at);

        $modLog = $this->db->table('activity_logs')
            ->where('action', 'archive_module')
            ->where('entity_type', 'module')
            ->where('entity_id', 2)
            ->get()
            ->getRow();
        $this->assertNotNull($modLog);

        // Tab Aktif menyembunyikan modul terarsip; Tab Arsip menampilkannya
        $modActiveTab = $this->dispatch(ModuleController::class, 'index', [], 'GET', [], [], '/admin/modules')->getBody();
        $this->assertStringNotContainsString('MOD_GURU_A', $modActiveTab);

        $modArchiveTab = $this->dispatch(ModuleController::class, 'index', [], 'GET', ['archived' => '1'], [], '/admin/modules')->getBody();
        $this->assertStringContainsString('MOD_GURU_A', $modArchiveTab);

        // Guardrail 1: Dropdown SubjectController::create menyembunyikan modul terarsip & store() menolak
        $subjCreateHtml = $this->dispatch(SubjectController::class, 'create', [], 'GET', [], [], '/admin/subjects/create')->getBody();
        $this->assertStringNotContainsString('MOD_GURU_A', $subjCreateHtml);

        $this->dispatch(SubjectController::class, 'store', [], 'POST', [], [
            'module_id'  => '2',
            'name'       => 'SUBJ_BARU_DITOLAK',
            'is_enabled' => '1',
        ], '/admin/subjects/store');
        $this->assertNull($this->db->table('subjects')->where('name', 'SUBJ_BARU_DITOLAK')->get()->getRow());

        // Guardrail 2: Dropdown TestController::config & addSubjectSet menolak subjek dari modul terarsip
        $testConfigHtml = $this->dispatch(TestController::class, 'config', [2], 'GET', [], [], '/admin/tests/config/2')->getBody();
        $this->assertStringNotContainsString('SUBJ_GURU_A', $testConfigHtml);

        $this->dispatch(TestController::class, 'addSubjectSet', [2], 'POST', [], [
            'subjects'      => ['2'],
            'question_type' => '1',
            'difficulty'    => '1',
            'quantity'      => '1',
        ], '/admin/tests/config/2/subjects');
        $this->assertSame(0, (int) $this->db->table('test_subject_sets')->where('test_id', 2)->countAllResults());

        // Guardrail 3: QuestionController::create menyembunyikan subjek modul terarsip & store() menolak
        $qCreateHtml = $this->dispatch(QuestionController::class, 'create', [], 'GET', [], [], '/admin/questions/create')->getBody();
        $this->assertStringNotContainsString('SUBJ_GURU_A', $qCreateHtml);

        $this->dispatch(QuestionController::class, 'store', [], 'POST', [], [
            'subject_id'  => '2',
            'type'        => '1',
            'description' => 'SOAL_BARU_DITOLAK',
            'difficulty'  => '1',
        ], '/admin/questions/store');
        $this->assertNull($this->db->table('questions')->where('description', 'SOAL_BARU_DITOLAK')->get()->getRow());

        // Guardrail 4: WordImportController menyembunyikan modul terarsip & menolak proses impor ke modul terarsip
        $wordHtml = $this->dispatch(WordImportController::class, 'index', [], 'GET', [], [], '/admin/questions/word-import')->getBody();
        $this->assertStringNotContainsString('MOD_GURU_A', $wordHtml);

        $wordResp = $this->dispatch(WordImportController::class, 'process', [], 'POST', [], [
            'module_id'    => '2',
            'subject_name' => 'Mapel Baru',
        ], '/admin/questions/word-import/process', true);
        $this->assertSame(422, $wordResp->getStatusCode());

        // Data lama (subjek & soal existing) tetap utuh dan dapat dibuka
        $existingQuestions = $this->dispatch(QuestionController::class, 'index', [], 'GET', [], [], '/admin/questions')->getBody();
        $this->assertStringContainsString('SOAL_GURU_A', $existingQuestions);

        $existingSubjectEdit = $this->dispatch(SubjectController::class, 'edit', [2], 'GET', [], [], '/admin/subjects/edit/2')->getBody();
        $this->assertStringContainsString('MOD_GURU_A (Arsip)', $existingSubjectEdit);

        // Pulihkan modul dari arsip -> kembali tersedia di dropdown & audit log tercatat
        $this->dispatch(ModuleController::class, 'unarchive', [2], 'POST', [], [], '/admin/modules/unarchive/2');
        $this->assertNull($this->db->table('modules')->where('id', 2)->get()->getRow()->archived_at);

        $unarchLog = $this->db->table('activity_logs')
            ->where('action', 'unarchive_module')
            ->where('entity_type', 'module')
            ->where('entity_id', 2)
            ->get()
            ->getRow();
        $this->assertNotNull($unarchLog);

        $subjCreateAfter = $this->dispatch(SubjectController::class, 'create', [], 'GET', [], [], '/admin/subjects/create')->getBody();
        $this->assertStringContainsString('MOD_GURU_A', $subjCreateAfter);
    }
}

final class InMemoryTrackingCache extends DummyHandler
{
    /** @var array<string, mixed> */
    public array $store = [];
    /** @var list<string> */
    public array $deletedKeys = [];

    public function get(string $key): mixed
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
        $this->deletedKeys[] = $key;
        unset($this->store[$key]);
        return true;
    }
}
