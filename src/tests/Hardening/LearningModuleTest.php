<?php

namespace Tests\Hardening;

use App\Database\Migrations\CreateLearningModuleTables;
use App\Libraries\LearningAttachmentGuard;
use App\Libraries\LearningModule;
use App\Models\AnnouncementModel;
use App\Models\AssignmentModel;
use App\Models\AssignmentSubmissionModel;
use App\Models\LearningMaterialModel;
use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use PHPUnit\Framework\TestCase;

final class LearningModuleTest extends TestCase
{
    private BaseConnection $db;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = \Config\Database::connect([
            'DBDriver' => 'SQLite3',
            'database' => ':memory:',
            'DBPrefix' => '',
        ], false);

        $this->createMinimalBaseTables();

        require_once APPPATH . 'Database/Migrations/2026-12-06-000002_CreateLearningModuleTables.php';
        $migration = new CreateLearningModuleTables(\Config\Database::forge($this->db));
        $migration->up();
        $this->db->resetDataCache();
        SettingModel::clearLocalCache();
        try {
            service('cache')->delete('setting_' . LearningModule::SETTING_KEY);
        } catch (\Throwable $e) {}
    }

    private function createMinimalBaseTables(): void
    {
        $this->db->query("CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, `key` TEXT UNIQUE, `value` TEXT, `type` TEXT DEFAULT 'string', `group` TEXT DEFAULT 'system', created_at DATETIME NULL, updated_at DATETIME NULL)");
        $this->db->query("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, firstname TEXT, lastname TEXT, registration_number TEXT, role TEXT)");
        $this->db->query("CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)");
        $this->db->query("CREATE TABLE user_groups (user_id INTEGER, group_id INTEGER)");
        $this->db->query("CREATE TABLE subjects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)");
        $this->db->query("CREATE TABLE tests (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, deleted_at DATETIME NULL)");
    }

    public function testFeatureToggleDefaultsOffAndRespondsToSetting(): void
    {
        $this->assertTrue(LearningModule::hasSchema($this->db));
        $this->assertFalse(LearningModule::isEnabled($this->db));

        (new SettingModel($this->db))->setValue(LearningModule::SETTING_KEY, '1', 'boolean', 'system');

        $this->assertTrue(LearningModule::isEnabled($this->db));
    }

    public function testExternalUrlSanitizerBlocksDangerousSchemes(): void
    {
        $this->assertNull(LearningModule::sanitizeExternalUrl('   '));
        $this->assertSame('https://drive.google.com/file/d/abc', LearningModule::sanitizeExternalUrl(' https://drive.google.com/file/d/abc '));
        $this->assertSame('http://example.sch.id/materi', LearningModule::sanitizeExternalUrl('http://example.sch.id/materi'));

        $this->assertFalse(LearningModule::sanitizeExternalUrl('javascript:alert(1)'));
        $this->assertFalse(LearningModule::sanitizeExternalUrl('data:text/html,<script>alert(1)</script>'));
        $this->assertFalse(LearningModule::sanitizeExternalUrl('ftp://files.example.com/a.pdf'));
        $this->assertFalse(LearningModule::sanitizeExternalUrl('not-a-url'));
    }

    public function testAttachmentGuardBlocksPathTraversalAndMimeSpoofing(): void
    {
        $tmpBase = sys_get_temp_dir() . '/cbt_learning_test_' . bin2hex(random_bytes(4));
        @mkdir($tmpBase . '/2026/12', 0750, true);
        $validFile = $tmpBase . '/2026/12/sample.pdf';
        file_put_contents($validFile, "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF\n");

        // Path valid
        $resolved = LearningAttachmentGuard::resolveAbsolutePath('2026/12/sample.pdf', $tmpBase);
        $this->assertNotNull($resolved);

        // Path traversal diblokir
        $this->assertNull(LearningAttachmentGuard::resolveAbsolutePath('../etc/passwd', $tmpBase));
        $this->assertNull(LearningAttachmentGuard::resolveAbsolutePath('/etc/passwd', $tmpBase));

        // Deteksi MIME nyata: file PHP yang dinamai .pdf tetap terdeteksi text/x-php, bukan application/pdf
        $spoofed = $tmpBase . '/spoof.pdf';
        file_put_contents($spoofed, "<?php echo 'evil'; ?>");
        $detected = LearningAttachmentGuard::detectMime($spoofed);
        $this->assertNotSame('application/pdf', $detected);

        @unlink($validFile);
        @unlink($spoofed);
        @rmdir($tmpBase . '/2026/12');
        @rmdir($tmpBase . '/2026');
        @rmdir($tmpBase);
    }

    public function testAnnouncementsRespectGroupScopingPinAndExpiry(): void
    {
        $this->db->table('users')->insert(['id' => 1, 'username' => 'admin', 'firstname' => 'Admin', 'lastname' => 'Sekolah', 'role' => 'admin']);

        $annModel = new AnnouncementModel($this->db);

        // 1. Global (semua kelas), tidak di-pin
        $idGlobal = (int) $annModel->insert([
            'user_id' => 1, 'title' => 'Info Umum', 'content' => 'Semua siswa', 'is_pinned' => 0, 'is_published' => 1,
        ]);

        // 2. Khusus kelas 10 (group_id = 10), di-pin -> harus muncul paling atas untuk siswa kelas 10
        $idG10 = (int) $annModel->insert([
            'user_id' => 1, 'title' => 'Info Kelas 10', 'content' => 'Khusus 10A', 'is_pinned' => 1, 'is_published' => 1,
        ]);
        $annModel->syncGroups($idG10, [10]);

        // 3. Sudah kadaluarsa -> tidak boleh muncul
        $annModel->insert([
            'user_id' => 1, 'title' => 'Info Lama', 'content' => 'Expired', 'is_pinned' => 1, 'is_published' => 1,
            'expires_at' => '2020-01-01 00:00:00',
        ]);

        $forGroup10 = $annModel->getVisibleForStudent([10], 10);
        $this->assertCount(2, $forGroup10);
        $this->assertSame('Info Kelas 10', $forGroup10[0]->title); // pinned first
        $this->assertSame('Info Umum', $forGroup10[1]->title);

        $forGroup20 = $annModel->getVisibleForStudent([20], 10);
        $this->assertCount(1, $forGroup20);
        $this->assertSame($idGlobal, (int) $forGroup20[0]->id);
    }

    public function testMaterialsAssignmentsVisibilityAndGradingFlow(): void
    {
        $this->db->table('users')->insertBatch([
            ['id' => 1, 'username' => 'guru1', 'firstname' => 'Budi', 'lastname' => 'Guru', 'role' => 'guru'],
            ['id' => 2, 'username' => 'siswa1', 'firstname' => 'Ani', 'lastname' => 'Siswa', 'role' => 'siswa'],
        ]);
        $this->db->table('subjects')->insert(['id' => 5, 'name' => 'Matematika']);

        $matModel = new LearningMaterialModel($this->db);
        $matId = (int) $matModel->insert([
            'user_id' => 1, 'subject_id' => 5, 'title' => 'Bab 1 Aljabar', 'content' => 'Ringkasan', 'is_published' => 1,
        ]);
        $matModel->syncGroups($matId, [10]);

        $this->assertTrue($matModel->isVisibleToStudent($matId, [10]));
        $this->assertFalse($matModel->isVisibleToStudent($matId, [20]));

        $asgModel = new AssignmentModel($this->db);
        $asgId = (int) $asgModel->insert([
            'user_id' => 1, 'subject_id' => 5, 'title' => 'Tugas Aljabar 1', 'description' => 'Kerjakan soal 1-5',
            'max_score' => 100, 'due_at' => '2026-12-10 23:59:00', 'is_published' => 1,
        ]);
        $asgModel->syncGroups($asgId, [10]);

        $visibleBefore = $asgModel->getVisibleForStudent(2, [10]);
        $this->assertCount(1, $visibleBefore);
        $this->assertNull($visibleBefore[0]->submission_id);

        // Siswa mengumpulkan
        $subModel = new AssignmentSubmissionModel($this->db);
        $subId = (int) $subModel->insert([
            'assignment_id' => $asgId,
            'user_id'       => 2,
            'answer_text'   => 'Jawaban saya',
            'status'        => AssignmentSubmissionModel::STATUS_SUBMITTED,
            'is_late'       => 0,
            'submitted_at'  => '2026-12-06 12:00:00',
        ]);

        // Guru memberi nilai
        $subModel->update($subId, [
            'score'     => 92.5,
            'feedback'  => 'Sangat baik!',
            'status'    => AssignmentSubmissionModel::STATUS_GRADED,
            'graded_by' => 1,
            'graded_at' => '2026-12-06 12:15:00',
        ]);

        $visibleAfter = $asgModel->getVisibleForStudent(2, [10]);
        $this->assertSame(2, (int) $visibleAfter[0]->submission_status);
        $this->assertSame(92.5, (float) $visibleAfter[0]->submission_score);

        // Siswa kelas 20 tidak melihat tugas kelas 10
        $this->assertCount(0, $asgModel->getVisibleForStudent(2, [20]));
    }
}
