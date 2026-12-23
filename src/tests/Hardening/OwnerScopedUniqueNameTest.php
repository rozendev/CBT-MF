<?php

declare(strict_types=1);

namespace Tests\Hardening;

use App\Controllers\Admin\ModuleController;
use App\Controllers\Admin\TestController;
use CodeIgniter\Cache\Handlers\DummyHandler;
use CodeIgniter\Database\Config as DatabaseConfig;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use Config\Services;
use PHPUnit\Framework\TestCase;

final class OwnerScopedUniqueNameTest extends TestCase
{
    private $db;
    private ?string $prevDefaultGroup = null;

    protected function setUp(): void
    {
        parent::setUp();

        $dbConfig = config('Database');
        $this->prevDefaultGroup = $dbConfig->defaultGroup;
        $dbConfig->tests = [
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
        $ref = new \ReflectionClass(DatabaseConfig::class);
        $prop = $ref->getProperty('instances');
        $prop->setAccessible(true);
        $instances = $prop->getValue();
        $instances['tests'] = $this->db;
        $prop->setValue(null, $instances);

        $this->db->query('CREATE TABLE modules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            is_enabled INTEGER DEFAULT 1,
            user_id INTEGER NULL,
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
            is_enabled INTEGER DEFAULT 0,
            user_id INTEGER NULL,
            exam_mode TEXT DEFAULT "dynamic",
            static_page_path TEXT NULL,
            static_generated_at TEXT NULL,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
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

        Services::injectMock('cache', new DummyHandler(config('Cache')));
        require_once __DIR__ . '/HardeningDbTestCase.php';
        Services::injectMock('session', new InMemoryTestSession());
    }

    protected function tearDown(): void
    {
        if ($this->prevDefaultGroup !== null) {
            config('Database')->defaultGroup = $this->prevDefaultGroup;
        }
        DatabaseConfig::reset();
        Services::reset(true);
        parent::tearDown();
    }

    private function setActor(int $userId, string $role = 'guru'): void
    {
        session()->set([
            'user_id'    => $userId,
            'role'       => $role,
            'isLoggedIn' => true,
        ]);
    }

    private function dispatch(string $controllerClass, string $method, array $args, array $post, string $path): Response
    {
        $_POST = $post;
        $_REQUEST = $post;
        Services::resetSingle('validation');
        $uri = new SiteURI(config('App'), $path);
        $request = new IncomingRequest(config('App'), $uri, null, new UserAgent());
        $request->setMethod('post');
        $request->setGlobal('post', $post);
        $request->setGlobal('request', $post);
        Services::injectMock('request', $request);
        $response = new Response(config('App'));

        $ctrl = new $controllerClass();
        $ctrl->initController($request, $response, Services::logger());
        $result = $ctrl->{$method}(...$args);
        return $result instanceof Response ? $result : $response;
    }

    public function testDifferentOwnersCanCreateSameTestNameWhileSameOwnerCannot(): void
    {
        $payload = [
            'name'             => 'UTS Matematika',
            'begin_time'       => '2026-12-10 08:00:00',
            'duration_minutes' => '90',
            'max_score'        => '100',
        ];

        // Guru 10 creates "UTS Matematika" -> OK
        $this->setActor(10, 'guru');
        $this->dispatch(TestController::class, 'store', [], $payload, '/admin/tests/store');
        $this->assertSame(1, (int) $this->db->table('tests')->where('user_id', 10)->where('name', 'UTS Matematika')->countAllResults());

        // Guru 10 tries again -> blocked (still 1 row)
        $this->dispatch(TestController::class, 'store', [], $payload, '/admin/tests/store');
        $this->assertSame(1, (int) $this->db->table('tests')->where('user_id', 10)->where('name', 'UTS Matematika')->countAllResults());

        // Guru 20 creates "UTS Matematika" -> ALLOWED
        $this->setActor(20, 'guru');
        $this->dispatch(TestController::class, 'store', [], $payload, '/admin/tests/store');
        $this->assertSame(1, (int) $this->db->table('tests')->where('user_id', 20)->where('name', 'UTS Matematika')->countAllResults());
        $this->assertSame(2, (int) $this->db->table('tests')->where('name', 'UTS Matematika')->countAllResults());
    }

    public function testDifferentOwnersCanCreateSameModuleNameWhileSameOwnerCannot(): void
    {
        // Guru 10 creates "Matematika" -> OK
        $this->setActor(10, 'guru');
        $this->dispatch(ModuleController::class, 'store', [], ['name' => 'Matematika', 'is_enabled' => '1'], '/admin/modules/store');
        $this->assertSame(1, (int) $this->db->table('modules')->where('user_id', 10)->where('name', 'Matematika')->countAllResults());

        // Guru 10 tries again -> blocked
        $this->dispatch(ModuleController::class, 'store', [], ['name' => 'Matematika', 'is_enabled' => '1'], '/admin/modules/store');
        $this->assertSame(1, (int) $this->db->table('modules')->where('user_id', 10)->where('name', 'Matematika')->countAllResults());

        // Guru 20 creates "Matematika" -> ALLOWED
        $this->setActor(20, 'guru');
        $this->dispatch(ModuleController::class, 'store', [], ['name' => 'Matematika', 'is_enabled' => '1'], '/admin/modules/store');
        $this->assertSame(1, (int) $this->db->table('modules')->where('user_id', 20)->where('name', 'Matematika')->countAllResults());

        // Guru 20 creates "Fisika", then tries to rename "Fisika" -> "Matematika" -> blocked
        $this->dispatch(ModuleController::class, 'store', [], ['name' => 'Fisika', 'is_enabled' => '1'], '/admin/modules/store');
        $fisikaRow = $this->db->table('modules')->where('user_id', 20)->where('name', 'Fisika')->get()->getRow();
        $this->assertNotNull($fisikaRow);

        $this->dispatch(ModuleController::class, 'update', [(int) $fisikaRow->id], ['name' => 'Matematika', 'is_enabled' => '1'], '/admin/modules/update/' . $fisikaRow->id);
        $after = $this->db->table('modules')->where('id', (int) $fisikaRow->id)->get()->getRow();
        $this->assertSame('Fisika', $after->name);
    }
}
