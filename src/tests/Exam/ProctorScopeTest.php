<?php

declare(strict_types=1);

namespace Tests\Exam;

use App\Controllers\Proctor\LiveController;
use App\Libraries\ProctorScope;
use CodeIgniter\Database\BaseConnection;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class ProctorScopeTest extends TestCase
{
    private BaseConnection $db;

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('sqlite3')) {
            $this->markTestSkipped('Ekstensi PHP sqlite3 tidak tersedia.');
        }

        $root = realpath(__DIR__ . '/../..');
        if (!defined('ENVIRONMENT')) {
            define('ENVIRONMENT', 'testing');
        }
        if (!defined('APP_NAMESPACE')) {
            define('APP_NAMESPACE', 'App');
        }
        if (!defined('ROOTPATH')) {
            define('ROOTPATH', $root . DIRECTORY_SEPARATOR);
        }
        if (!defined('APPPATH')) {
            define('APPPATH', $root . '/app' . DIRECTORY_SEPARATOR);
        }
        if (!defined('FCPATH')) {
            define('FCPATH', $root . '/public' . DIRECTORY_SEPARATOR);
        }
        if (!defined('SYSTEMPATH')) {
            define('SYSTEMPATH', $root . '/vendor/codeigniter4/framework/system' . DIRECTORY_SEPARATOR);
        }
        if (!defined('COMPOSER_PATH')) {
            define('COMPOSER_PATH', $root . '/vendor/autoload.php');
        }
        if (!defined('WRITEPATH')) {
            define('WRITEPATH', $root . '/writable' . DIRECTORY_SEPARATOR);
        }
        if (!function_exists('config')) {
            require_once SYSTEMPATH . 'Common.php';
        }
        if (!defined('CI_DEBUG')) {
            define('CI_DEBUG', false);
        }
        $refProp = new \ReflectionProperty(\CodeIgniter\Events\Events::class, 'initialized');
        $refProp->setValue(null, true);
        \CodeIgniter\Events\Events::simulate(true);
        \Config\Services::autoloader()->initialize(new \Config\Autoload(), new \Config\Modules());

        $this->db = new \CodeIgniter\Database\SQLite3\Connection([
            'DBDriver' => 'SQLite3',
            'database' => ':memory:',
            'DBPrefix' => '',
            'DBDebug'  => true,
        ]);
        $this->db->initialize();

        $this->db->query('CREATE TABLE groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL, is_active INTEGER DEFAULT 1)');
        $this->db->query('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT NOT NULL, firstname TEXT, lastname TEXT, role TEXT NOT NULL, is_active INTEGER DEFAULT 1, last_active_at TEXT, deleted_at TEXT)');
        $this->db->query('CREATE TABLE user_groups (user_id INTEGER NOT NULL, group_id INTEGER NOT NULL)');
        $this->db->query('CREATE TABLE test_groups (test_id INTEGER NOT NULL, group_id INTEGER NOT NULL)');
        $this->db->query('CREATE TABLE test_attempts (id INTEGER PRIMARY KEY, test_id INTEGER NOT NULL, user_id INTEGER NOT NULL, status INTEGER DEFAULT 1, cheat_strikes INTEGER DEFAULT 0, pause_reason TEXT, completion_reason TEXT, started_at TEXT, finished_at TEXT, updated_at TEXT)');

        // 2 ruang/grup: 6A (10) dan 6B (20)
        $this->db->table('groups')->insertBatch([
            ['id' => 10, 'name' => '6A', 'is_active' => 1],
            ['id' => 20, 'name' => '6B', 'is_active' => 1],
        ]);

        // Users: Admin (1), Proctor 6A (2), Proctor Umum tanpa grup (3), Siswa 6A (101), Siswa 6B (102)
        $this->db->table('users')->insertBatch([
            ['id' => 1, 'username' => 'admin1', 'firstname' => 'Admin', 'lastname' => 'Satu', 'role' => 'admin', 'is_active' => 1, 'deleted_at' => null],
            ['id' => 2, 'username' => 'pengawas_6a', 'firstname' => 'Pengawas', 'lastname' => '6A', 'role' => 'proctor', 'is_active' => 1, 'deleted_at' => null],
            ['id' => 3, 'username' => 'pengawas_umum', 'firstname' => 'Pengawas', 'lastname' => 'Umum', 'role' => 'proctor', 'is_active' => 1, 'deleted_at' => null],
            ['id' => 101, 'username' => 'siswa_6a', 'firstname' => 'Budi', 'lastname' => '6A', 'role' => 'siswa', 'is_active' => 1, 'deleted_at' => null],
            ['id' => 102, 'username' => 'siswa_6b', 'firstname' => 'Siti', 'lastname' => '6B', 'role' => 'siswa', 'is_active' => 1, 'deleted_at' => null],
        ]);

        // Penugasan grup: Pengawas 6A & Siswa 6A di grup 10; Siswa 6B di grup 20
        $this->db->table('user_groups')->insertBatch([
            ['user_id' => 2, 'group_id' => 10],
            ['user_id' => 101, 'group_id' => 10],
            ['user_id' => 102, 'group_id' => 20],
        ]);

        // Ujian 500 untuk 6A & 6B bersama; Ujian 600 khusus 6B saja
        $this->db->table('test_groups')->insertBatch([
            ['test_id' => 500, 'group_id' => 10],
            ['test_id' => 500, 'group_id' => 20],
            ['test_id' => 600, 'group_id' => 20],
        ]);

        // Kedua siswa (6A & 6B) sama-sama ikut Ujian 500
        $this->db->table('test_attempts')->insertBatch([
            ['id' => 1001, 'test_id' => 500, 'user_id' => 101, 'status' => 1, 'cheat_strikes' => 0],
            ['id' => 1002, 'test_id' => 500, 'user_id' => 102, 'status' => 1, 'cheat_strikes' => 1],
        ]);
    }

    public function testProctorAssignedToRoom6ASeesOnly6AStudentsAndTests(): void
    {
        // Pengawas 6A (user_id=2) hanya punya grup 10 ("6A")
        $this->assertSame([10], ProctorScope::assignedGroupIds('proctor', 2, $this->db));
        $this->assertSame(['6A'], ProctorScope::assignedGroupNames('proctor', 2, $this->db));

        // Boleh akses ujian 500 (ada 6A), DITOLAK pada ujian 600 (khusus 6B)
        $this->assertTrue(ProctorScope::canAccessTest('proctor', 2, 500, $this->db));
        $this->assertFalse(ProctorScope::canAccessTest('proctor', 2, 600, $this->db));
        $this->assertSame([500], ProctorScope::filterTestIds('proctor', 2, [500, 600], $this->db));

        // Boleh menindak siswa 6A (101), DITOLAK terhadap siswa 6B (102)
        $this->assertTrue(ProctorScope::canAccessStudent('proctor', 2, 101, $this->db));
        $this->assertFalse(ProctorScope::canAccessStudent('proctor', 2, 102, $this->db));

        // Snapshot Live Proctor untuk Pengawas 6A di Ujian 500 HANYA memuat siswa 6A (101), BUKAN siswa 6B (102)!
        $liveCtrl = new LiveController(
            $this->createStub(\App\Models\TestModel::class),
            $this->createStub(\App\Models\TestAttemptModel::class),
            $this->createStub(\App\Models\SettingModel::class)
        );
        $scoped   = $liveCtrl->buildParticipantsSnapshot(500, null, $this->db, time(), [10]);
        $uids     = array_column($scoped, 'user_id');
        $this->assertSame([101], $uids, 'Siswa 6B tidak boleh muncul di layar Pengawas 6A');
    }

    public function testUnassignedProctorAndAdminRemainGlobalAcrossAllRooms(): void
    {
        // Pengawas umum (user_id=3, tanpa grup) -> null (semua ruang)
        $this->assertNull(ProctorScope::assignedGroupIds('proctor', 3, $this->db));
        $this->assertTrue(ProctorScope::canAccessTest('proctor', 3, 600, $this->db));
        $this->assertTrue(ProctorScope::canAccessStudent('proctor', 3, 102, $this->db));
        $this->assertNull(ProctorScope::filterTestIds('proctor', 3, [500, 600], $this->db));

        // Admin -> null (semua ruang)
        $this->assertNull(ProctorScope::assignedGroupIds('admin', 1, $this->db));

        // Snapshot tanpa filter grup memuat kedua siswa (6A & 6B)
        $liveCtrl = new LiveController(
            $this->createStub(\App\Models\TestModel::class),
            $this->createStub(\App\Models\TestAttemptModel::class),
            $this->createStub(\App\Models\SettingModel::class)
        );
        $all      = $liveCtrl->buildParticipantsSnapshot(500, null, $this->db, time(), null);
        $this->assertSame([101, 102], array_column($all, 'user_id'));
    }
}
