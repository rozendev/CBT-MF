<?php

declare(strict_types=1);

namespace Tests\Hardening;

use App\Controllers\Admin\GroupController;
use App\Controllers\Admin\UserController;
use App\Models\GroupModel;
use CodeIgniter\Cache\Handlers\DummyHandler;
use CodeIgniter\Database\Config as DatabaseConfig;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use Config\Services;
use PHPUnit\Framework\TestCase;

final class InlineGroupAndBulkAssignTest extends TestCase
{
    private $db;
    private ?string $prevDefaultGroup = null;
    private TrackingCacheStub $cache;
    private int $origObLevel = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->origObLevel = ob_get_level();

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

        $this->db->query('CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL,
            email TEXT NULL,
            password TEXT NULL,
            role TEXT NOT NULL,
            firstname TEXT NULL,
            lastname TEXT NULL,
            is_active INTEGER DEFAULT 1,
            login_attempts INTEGER DEFAULT 0,
            locked_until TEXT NULL,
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

        $this->cache = new TrackingCacheStub(config('Cache'));
        Services::injectMock('cache', $this->cache);
        require_once __DIR__ . '/HardeningDbTestCase.php';
        $session = new InMemoryTestSession();
        $session->set([
            'user_id'    => 1,
            'role'       => 'admin',
            'isLoggedIn' => true,
            'logged_in'  => true,
            'username'   => 'admin',
            'firstname'  => 'Admin',
        ]);
        Services::injectMock('session', $session);
    }

    protected function tearDown(): void
    {
        while (ob_get_level() > $this->origObLevel) {
            ob_end_clean();
        }
        if ($this->prevDefaultGroup !== null) {
            config('Database')->defaultGroup = $this->prevDefaultGroup;
        }
        DatabaseConfig::reset();
        Services::reset(true);
        parent::tearDown();
    }

    private function dispatch(
        string $controllerClass,
        string $method,
        string $httpMethod = 'GET',
        array $get = [],
        array $post = [],
        string $path = '/'
    ): ResponseInterface {
        $_GET     = $get;
        $_POST    = $post;
        $_REQUEST = array_merge($get, $post);
        $_SERVER['REQUEST_METHOD'] = strtoupper($httpMethod);
        $_SERVER['REQUEST_URI']    = $path;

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
        $request->setHeader('X-Requested-With', 'XMLHttpRequest');
        Services::injectMock('request', $request);
        Services::injectMock('incomingrequest', $request);

        $response = new Response(config('App'));
        Services::injectMock('response', $response);

        $ctrl = new $controllerClass();
        $ctrl->initController($request, $response, Services::logger());
        $result = $ctrl->{$method}();
        if ($result instanceof ResponseInterface) {
            return $result;
        }
        $response->setBody((string) $result);
        return $response;
    }

    public function testFindOrCreateByNameNormalizesDeduplicatesAndReactivates(): void
    {
        $model = new GroupModel();

        $first = $model->findOrCreateByName('  XII   IPA 1  ');
        $this->assertTrue($first['created']);
        $this->assertSame('XII IPA 1', $first['name']);

        // Case-insensitive match reuses existing ID
        $second = $model->findOrCreateByName('xii ipa 1');
        $this->assertFalse($second['created']);
        $this->assertFalse($second['reactivated']);
        $this->assertSame($first['id'], $second['id']);

        // Soft-deleted group gets reactivated
        $model->delete($first['id']);
        $third = $model->findOrCreateByName('XII IPA 1');
        $this->assertFalse($third['created']);
        $this->assertTrue($third['reactivated']);
        $this->assertSame($first['id'], $third['id']);
        $row = $this->db->table('groups')->where('id', $first['id'])->get()->getRow();
        $this->assertNull($row->deleted_at);
        $this->assertSame(1, (int) $row->is_active);

        $this->expectException(\InvalidArgumentException::class);
        $model->findOrCreateByName('   ');
    }

    public function testQuickStoreEndpointCreatesGroupAndLogsAudit(): void
    {
        $bad = $this->dispatch(GroupController::class, 'quickStore', 'POST', [], ['name' => '   '], '/admin/groups/quick-store');
        $this->assertSame(422, $bad->getStatusCode());

        $ok = $this->dispatch(GroupController::class, 'quickStore', 'POST', [], ['name' => 'X RPL 2'], '/admin/groups/quick-store');
        $this->assertSame(200, $ok->getStatusCode());
        $payload = json_decode((string) $ok->getBody(), true);
        $this->assertSame('success', $payload['status'] ?? null);
        $this->assertTrue($payload['created'] ?? false);
        $this->assertSame('X RPL 2', $payload['group']['name'] ?? null);

        $log = $this->db->table('activity_logs')->where('entity_type', 'group')->where('entity_id', (int) $payload['group']['id'])->get()->getRow();
        $this->assertNotNull($log);
    }

    public function testUserIndexFiltersNoGroupAndSpecificGroup(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('groups')->insert(['id' => 10, 'name' => 'XII IPA 1', 'is_active' => 1, 'created_at' => $now]);
        $this->db->table('users')->insertBatch([
            ['id' => 1, 'username' => 'admin', 'role' => 'admin', 'firstname' => 'Admin', 'is_active' => 1, 'created_at' => $now],
            ['id' => 2, 'username' => 'siswa_berkelompok', 'role' => 'siswa', 'firstname' => 'Budi', 'is_active' => 1, 'created_at' => $now],
            ['id' => 3, 'username' => 'siswa_tanpa_grup', 'role' => 'siswa', 'firstname' => 'Siti', 'is_active' => 1, 'created_at' => $now],
        ]);
        $this->db->table('user_groups')->insert(['user_id' => 2, 'group_id' => 10, 'created_at' => $now]);

        // Filter Tanpa Grup (group_filter=none) + role=siswa
        $noneHtml = $this->dispatch(UserController::class, 'index', 'GET', ['role' => 'siswa', 'group_filter' => 'none'], [], '/admin/users')->getBody();
        $this->assertStringContainsString('siswa_tanpa_grup', $noneHtml);
        $this->assertStringNotContainsString('siswa_berkelompok', $noneHtml);

        // Filter grup spesifik (group_filter=10)
        $grpHtml = $this->dispatch(UserController::class, 'index', 'GET', ['group_filter' => '10'], [], '/admin/users')->getBody();
        $this->assertStringContainsString('siswa_berkelompok', $grpHtml);
        $this->assertStringNotContainsString('siswa_tanpa_grup', $grpHtml);
    }

    public function testBulkAssignGroupSupportsInlineNewGroupAddAndReplaceModes(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('groups')->insert(['id' => 10, 'name' => 'Grup Lama', 'is_active' => 1, 'created_at' => $now]);
        $this->db->table('users')->insertBatch([
            ['id' => 2, 'username' => 's1', 'role' => 'siswa', 'firstname' => 'Siswa 1', 'is_active' => 1, 'created_at' => $now],
            ['id' => 3, 'username' => 's2', 'role' => 'siswa', 'firstname' => 'Siswa 2', 'is_active' => 1, 'created_at' => $now],
        ]);
        $this->db->table('user_groups')->insert(['user_id' => 2, 'group_id' => 10, 'created_at' => $now]);

        // 1. Mode `add` + buat grup baru inline (`group_id = 'new'`)
        $resAdd = $this->dispatch(UserController::class, 'bulkAssignGroup', 'POST', [], [
            'user_ids'       => ['2', '3'],
            'group_id'       => 'new',
            'new_group_name' => 'XII IPA 3',
            'mode'           => 'add',
        ], '/admin/users/bulk-assign-group');

        $this->assertSame(200, $resAdd->getStatusCode());
        $dataAdd = json_decode((string) $resAdd->getBody(), true);
        $this->assertSame('success', $dataAdd['status'] ?? null);
        $this->assertTrue($dataAdd['created_group'] ?? false);
        $newGroupId = (int) ($dataAdd['group']['id'] ?? 0);
        $this->assertGreaterThan(0, $newGroupId);

        // User 2 harus punya 2 grup (Grup Lama + XII IPA 3); User 3 punya XII IPA 3
        $u2Groups = array_column($this->db->table('user_groups')->where('user_id', 2)->get()->getResultArray(), 'group_id');
        $this->assertContains(10, array_map('intval', $u2Groups));
        $this->assertContains($newGroupId, array_map('intval', $u2Groups));
        $this->assertSame(1, (int) $this->db->table('user_groups')->where('user_id', 3)->where('group_id', $newGroupId)->countAllResults());

        // Cache dashboard siswa diinvalidasi
        $this->assertContains('student_dashboard_tests_2', $this->cache->deletedKeys);
        $this->assertContains('student_dashboard_tests_3', $this->cache->deletedKeys);

        // Audit log tercatat
        $log = $this->db->table('activity_logs')->where('action', 'bulk_assign_group')->get()->getRow();
        $this->assertNotNull($log);

        // 2. Mode `replace` mengganti seluruh grup lama User 2 ke Grup Lama saja
        $resRep = $this->dispatch(UserController::class, 'bulkAssignGroup', 'POST', [], [
            'user_ids' => ['2'],
            'group_id' => '10',
            'mode'     => 'replace',
        ], '/admin/users/bulk-assign-group');
        $this->assertSame(200, $resRep->getStatusCode());
        $u2After = array_map('intval', array_column($this->db->table('user_groups')->where('user_id', 2)->get()->getResultArray(), 'group_id'));
        $this->assertSame([10], $u2After);

        // 3. Validasi error saat new_group_name kosong
        $resBad = $this->dispatch(UserController::class, 'bulkAssignGroup', 'POST', [], [
            'user_ids'       => ['2'],
            'group_id'       => 'new',
            'new_group_name' => '   ',
        ], '/admin/users/bulk-assign-group');
        $this->assertSame(422, $resBad->getStatusCode());
    }

    public function testImportValidatesEmptyNewGroupNameAndCreatesInlineGroup(): void
    {
        // group_id=new tanpa new_group_name ditolak
        $resEmpty = $this->dispatch(UserController::class, 'import', 'POST', [], [
            'group_id'       => 'new',
            'new_group_name' => '',
        ], '/admin/users/import');
        $this->assertSame(400, $resEmpty->getStatusCode());
        $this->assertStringContainsString('Nama grup baru wajib diisi', (string) $resEmpty->getBody());

        // group_id=new dengan new_group_name valid -> grup dibuat di DB sebelum pengecekan file
        $this->dispatch(UserController::class, 'import', 'POST', [], [
            'group_id'       => 'new',
            'new_group_name' => 'Kelas Impor Inline',
        ], '/admin/users/import');

        $created = $this->db->table('groups')->where('name', 'Kelas Impor Inline')->get()->getRow();
        $this->assertNotNull($created);
        $this->assertSame(1, (int) $created->is_active);
    }
}

final class TrackingCacheStub extends DummyHandler
{
    /** @var list<string> */
    public array $deletedKeys = [];

    public function delete(string $key): bool
    {
        $this->deletedKeys[] = $key;
        return true;
    }
}
