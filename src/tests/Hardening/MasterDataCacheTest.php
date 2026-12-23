<?php

declare(strict_types=1);

namespace Tests\Hardening;

use App\Models\GroupModel;
use App\Models\ModuleModel;
use App\Models\SettingModel;
use App\Models\SubjectModel;
use App\Models\TestModel;
use App\Models\TopicModel;
use CodeIgniter\Cache\CacheInterface;
use CodeIgniter\Database\Config as DatabaseConfig;
use Config\Services;
use PHPUnit\Framework\TestCase;

final class MasterDataCacheTest extends TestCase
{
    private $db;
    private ?string $prevDefaultGroup = null;
    private InMemorySpyCache $cache;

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
            'foreignKeys' => true,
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
        $ref  = new \ReflectionClass(DatabaseConfig::class);
        $prop = $ref->getProperty('instances');
        $prop->setAccessible(true);
        $instances = $prop->getValue();
        $instances['tests'] = $this->db;
        $prop->setValue(null, $instances);

        $this->createSchema();

        $this->cache = new InMemorySpyCache();
        Services::injectMock('cache', $this->cache);
        SettingModel::setLocalCacheOverride(null);
    }

    protected function tearDown(): void
    {
        SettingModel::setLocalCacheOverride(null);
        Services::reset(true);

        if ($this->prevDefaultGroup !== null) {
            config('Database')->defaultGroup = $this->prevDefaultGroup;
        }
        DatabaseConfig::reset();

        parent::tearDown();
    }

    private function createSchema(): void
    {
        $this->db->query('CREATE TABLE modules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            is_enabled INTEGER DEFAULT 1,
            user_id INTEGER NULL,
            archived_at TEXT NULL,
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

        $this->db->query('CREATE TABLE groups (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            description TEXT NULL,
            is_active INTEGER DEFAULT 1,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            key TEXT UNIQUE NOT NULL,
            value TEXT NULL,
            type TEXT DEFAULT "string",
            "group" TEXT DEFAULT "general",
            description TEXT NULL,
            created_at TEXT NULL,
            updated_at TEXT NULL
        )');

        $this->db->query('CREATE TABLE tests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            description TEXT NULL,
            begin_time TEXT NOT NULL,
            end_time TEXT NULL,
            duration_minutes INTEGER DEFAULT 60,
            max_score REAL DEFAULT 100,
            is_enabled INTEGER DEFAULT 1,
            user_id INTEGER NULL,
            created_at TEXT NULL,
            updated_at TEXT NULL,
            deleted_at TEXT NULL
        )');
    }

    public function testModuleSubjectTopicCacheUses24hTtlAndCascadesInvalidation(): void
    {
        $moduleModel  = new ModuleModel();
        $subjectModel = new SubjectModel();
        $topicModel   = new TopicModel();

        $modId = (int) $moduleModel->skipValidation(true)->insert([
            'name'       => 'Matematika',
            'is_enabled' => 1,
            'user_id'    => 10,
        ], true);

        $subId = (int) $subjectModel->skipValidation(true)->insert([
            'module_id'  => $modId,
            'name'       => 'Aljabar',
            'is_enabled' => 1,
            'user_id'    => 10,
        ], true);

        $topId = (int) $topicModel->skipValidation(true)->insert([
            'subject_id' => $subId,
            'name'       => 'Persamaan Linear',
        ], true);

        // Warm all 3 caches
        $modules  = $moduleModel->getAllCached();
        $subjects = $subjectModel->getAllWithModuleCached();
        $topics   = $topicModel->getTopicsBySubject($subId);

        $this->assertCount(1, $modules);
        $this->assertCount(1, $subjects);
        $this->assertSame('Matematika', $subjects[0]->module_name);
        $this->assertCount(1, $topics);
        $this->assertSame('Persamaan Linear', $topics[0]->name);

        // Verify 24h TTL (86400s)
        $this->assertSame(86400, $this->cache->ttls[ModuleModel::CACHE_KEY_ALL] ?? null);
        $this->assertSame(86400, $this->cache->ttls[SubjectModel::CACHE_KEY_ALL] ?? null);
        $this->assertSame(86400, $this->cache->ttls[TopicModel::CACHE_KEY_ALL] ?? null);

        // Second reads hit cache (no extra save)
        $savesBefore = $this->cache->saveCount;
        $this->assertCount(1, $moduleModel->getAllCached());
        $this->assertCount(1, $subjectModel->getAllWithModuleCached());
        $this->assertCount(1, $topicModel->getTopicsBySubject($subId));
        $this->assertSame($savesBefore, $this->cache->saveCount);

        // Updating module cascades invalidation to module, subject, and topic caches
        $moduleModel->skipValidation(true)->update($modId, ['name' => 'Matematika Lanjut']);
        $this->assertArrayNotHasKey(ModuleModel::CACHE_KEY_ALL, $this->cache->store);
        $this->assertArrayNotHasKey(SubjectModel::CACHE_KEY_ALL, $this->cache->store);
        $this->assertArrayNotHasKey(TopicModel::CACHE_KEY_ALL, $this->cache->store);

        // Fresh read reflects updated module_name inside SubjectModel cache
        $refreshedSubjects = $subjectModel->getAllWithModuleCached();
        $this->assertSame('Matematika Lanjut', $refreshedSubjects[0]->module_name);

        // Soft-delete + reuseDeletedTopic invalidates TopicModel cache
        $topicModel->getTopicsBySubject($subId);
        $this->assertArrayHasKey(TopicModel::CACHE_KEY_ALL, $this->cache->store);
        $topicModel->delete($topId);
        $this->assertArrayNotHasKey(TopicModel::CACHE_KEY_ALL, $this->cache->store);
        $this->assertCount(0, $topicModel->getTopicsBySubject($subId));

        $topicModel->reuseDeletedTopic($topId, ['name' => 'Persamaan Kuadrat']);
        $this->assertArrayNotHasKey(TopicModel::CACHE_KEY_ALL, $this->cache->store);
        $restoredTopics = $topicModel->getTopicsBySubject($subId);
        $this->assertCount(1, $restoredTopics);
        $this->assertSame('Persamaan Kuadrat', $restoredTopics[0]->name);
    }

    public function testGroupCacheInvalidatesOnCrudAndReactivation(): void
    {
        $groupModel = new GroupModel();

        $gid = (int) $groupModel->skipValidation(true)->insert([
            'name'      => 'Kelas 10A',
            'is_active' => 1,
        ], true);

        $all = $groupModel->getAllCached();
        $this->assertCount(1, $all);
        $this->assertSame(86400, $this->cache->ttls[GroupModel::CACHE_KEY_ALL] ?? null);

        // Delete invalidates cache
        $groupModel->delete($gid);
        $this->assertArrayNotHasKey(GroupModel::CACHE_KEY_ALL, $this->cache->store);
        $this->assertCount(0, $groupModel->getActiveCached());

        // findOrCreateByName reactivates soft-deleted row via query builder AND invalidates cache
        $resolved = $groupModel->findOrCreateByName('kelas 10a');
        $this->assertTrue($resolved['reactivated']);
        $this->assertArrayNotHasKey(GroupModel::CACHE_KEY_ALL, $this->cache->store);
        $this->assertCount(1, $groupModel->getActiveCached());
    }

    public function testSettingModelUses24hTtlAndInProcessLocalCache(): void
    {
        $settingModel = new SettingModel();
        $settingModel->setValue('app_name', 'CBT Sekolah', 'string', 'general');

        SettingModel::setLocalCacheOverride(true);

        // First call reads DB & saves to cache with 86400s TTL
        $this->assertSame('CBT Sekolah', $settingModel->getValue('app_name'));
        $this->assertSame(86400, $this->cache->ttls['setting_app_name'] ?? null);

        // Second call hits in-process static cache (zero extra cache->get calls!)
        $getsBefore = $this->cache->getCount;
        $this->assertSame('CBT Sekolah', $settingModel->getValue('app_name'));
        $this->assertSame($getsBefore, $this->cache->getCount);

        // Mutating via setValue invalidates both localCache and Redis/cache store
        $settingModel->setValue('app_name', 'CBT Baru', 'string', 'general');
        $this->assertSame('CBT Baru', $settingModel->getValue('app_name'));
    }

    public function testTestModelFindCachedUses24hTtlAndInvalidatesOnUpdate(): void
    {
        $testModel = new TestModel();
        $testId = (int) $testModel->skipValidation(true)->insert([
            'name'             => 'UTS Ganjil',
            'begin_time'       => '2026-12-01 08:00:00',
            'duration_minutes' => 90,
            'max_score'        => 100,
            'is_enabled'       => 1,
        ], true);

        $cached = $testModel->findCached($testId);
        $this->assertNotNull($cached);
        $this->assertSame('UTS Ganjil', $cached->name);
        $this->assertSame(86400, $this->cache->ttls["test_details_{$testId}"] ?? null);

        $testModel->skipValidation(true)->update($testId, ['name' => 'UAS Ganjil']);
        $this->assertArrayNotHasKey("test_details_{$testId}", $this->cache->store);

        $updated = $testModel->findCached($testId);
        $this->assertSame('UAS Ganjil', $updated->name);
    }
}

final class InMemorySpyCache extends \CodeIgniter\Cache\Handlers\DummyHandler
{
    /** @var array<string, mixed> */
    public array $store = [];
    /** @var array<string, int> */
    public array $ttls = [];
    public int $getCount = 0;
    public int $saveCount = 0;

    public function get(string $key): mixed
    {
        $this->getCount++;
        return $this->store[$key] ?? null;
    }

    public function save(string $key, $value, int $ttl = 60): bool
    {
        $this->saveCount++;
        $this->store[$key] = $value;
        $this->ttls[$key]  = $ttl;
        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->store[$key], $this->ttls[$key]);
        return true;
    }

    public function clean(): bool
    {
        $this->store = [];
        $this->ttls  = [];
        return true;
    }
}
