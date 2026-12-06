<?php

namespace Tests\Hardening;

use App\Database\Migrations\CreateSleepLogConsolidationSchema;
use App\Libraries\AttemptStatus;
use App\Libraries\LogSalienceClassifier;
use App\Libraries\SleepLogConsolidator;
use App\Libraries\SnapshotHydrator;
use CodeIgniter\Database\BaseConnection;
use PHPUnit\Framework\TestCase;

/**
 * Pengujian runtime untuk Optimasi & Konsolidasi Log (Journald + Sleep Mechanism):
 * - Salience classifier (high vs low salience)
 * - Sleep window & Glymphatic Sleep Gate (0 ujian aktif)
 * - Tier-1 lossless snapshot deduplication + SnapshotHydrator round-trip
 * - Tier-2 opt-in pruning ujian arsip + orphan snapshot GC
 * - Salience-aware daily roll-up & vacuum untuk activity_logs, exam_kiosk_events, intruder_reports
 * - Indikator catch-up backlog di getStorageMetrics()
 */
final class SleepLogConsolidationTest extends TestCase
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

        SnapshotHydrator::resetSchemaCache();
        $this->createMinimalBaseTables();

        require_once APPPATH . 'Database/Migrations/2026-12-06-000001_CreateSleepLogConsolidationSchema.php';
        $migration = new CreateSleepLogConsolidationSchema(\Config\Database::forge($this->db));
        $migration->up();
        $this->db->resetDataCache();
        SnapshotHydrator::resetSchemaCache();
    }

    private function createMinimalBaseTables(): void
    {
        $this->db->query("
            CREATE TABLE tests (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                archived_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ");

        $this->db->query("
            CREATE TABLE test_attempts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                test_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                status INTEGER NOT NULL DEFAULT 1,
                score REAL NULL,
                started_at DATETIME NULL,
                finished_at DATETIME NULL
            )
        ");

        $this->db->query("
            CREATE TABLE test_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                test_attempt_id INTEGER NOT NULL,
                question_id INTEGER NOT NULL,
                question_text TEXT NULL,
                answer_text TEXT NULL,
                score REAL NULL,
                display_order INTEGER DEFAULT 1
            )
        ");

        $this->db->query("
            CREATE TABLE test_log_answers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                test_log_id INTEGER NOT NULL,
                answer_id INTEGER NOT NULL,
                answer_text TEXT NULL,
                is_correct INTEGER DEFAULT 0,
                is_selected INTEGER DEFAULT 0,
                display_order INTEGER DEFAULT 1
            )
        ");

        $this->db->query("
            CREATE TABLE activity_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NULL,
                action TEXT NOT NULL,
                entity_type TEXT NULL,
                entity_id INTEGER NULL,
                description TEXT NULL,
                ip_address TEXT NULL,
                user_agent TEXT NULL,
                created_at DATETIME NULL
            )
        ");

        $this->db->query("
            CREATE TABLE exam_kiosk_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                exam_session_id INTEGER NULL,
                student_id INTEGER NULL,
                event_type TEXT NOT NULL,
                event_details TEXT NULL,
                created_at DATETIME NULL
            )
        ");

        $this->db->query("
            CREATE TABLE intruder_reports (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ip_address TEXT NULL,
                requested_uri TEXT NULL,
                created_at DATETIME NULL
            )
        ");
    }

    public function testSalienceClassifierSeparatesSecurityFromRoutineEvents(): void
    {
        $this->assertSame(LogSalienceClassifier::SALIENCE_HIGH, LogSalienceClassifier::classifyActivityAction('cheat_detected'));
        $this->assertSame(LogSalienceClassifier::SALIENCE_HIGH, LogSalienceClassifier::classifyActivityAction('proctor_force_finish'));
        $this->assertSame(LogSalienceClassifier::SALIENCE_HIGH, LogSalienceClassifier::classifyActivityAction('device_ban'));
        $this->assertSame(LogSalienceClassifier::SALIENCE_HIGH, LogSalienceClassifier::classifyActivityAction('backup_restore'));

        $this->assertSame(LogSalienceClassifier::SALIENCE_LOW, LogSalienceClassifier::classifyActivityAction('login'));
        $this->assertSame(LogSalienceClassifier::SALIENCE_LOW, LogSalienceClassifier::classifyActivityAction('view_dashboard'));

        $this->assertSame(LogSalienceClassifier::SALIENCE_HIGH, LogSalienceClassifier::classifyKioskEventType('floating_window_detected'));
        $this->assertSame(LogSalienceClassifier::SALIENCE_HIGH, LogSalienceClassifier::classifyKioskEventType('kiosk_bypass'));
        $this->assertSame(LogSalienceClassifier::SALIENCE_LOW, LogSalienceClassifier::classifyKioskEventType('kiosk_offline'));
        $this->assertSame(LogSalienceClassifier::SALIENCE_LOW, LogSalienceClassifier::classifyKioskEventType('heartbeat'));
    }

    public function testSleepWindowSupportsNormalAndOvernightRanges(): void
    {
        $at0200 = strtotime('2026-12-06 02:30:00');
        $at1000 = strtotime('2026-12-06 10:00:00');
        $at2330 = strtotime('2026-12-06 23:30:00');

        $this->assertTrue(SleepLogConsolidator::isWithinSleepWindow('01:00', '05:00', $at0200));
        $this->assertFalse(SleepLogConsolidator::isWithinSleepWindow('01:00', '05:00', $at1000));

        // Lintas tengah malam 23:00 - 05:00
        $this->assertTrue(SleepLogConsolidator::isWithinSleepWindow('23:00', '05:00', $at2330));
        $this->assertTrue(SleepLogConsolidator::isWithinSleepWindow('23:00', '05:00', $at0200));
        $this->assertFalse(SleepLogConsolidator::isWithinSleepWindow('23:00', '05:00', $at1000));
    }

    public function testSleepGateBlocksMutationWhenActiveExamExistsOrOutsideWindow(): void
    {
        $this->db->table('tests')->insert(['name' => 'UAS Matematika']);
        $testId = (int) $this->db->insertID();

        // Di luar jendela tidur (10:00) -> cron skip
        $consolidatorDay = new SleepLogConsolidator($this->db, [], strtotime('2026-12-06 10:00:00'));
        $resWindow = $consolidatorDay->run(['skip_lock' => true]);
        $this->assertSame('skipped', $resWindow['status']);
        $this->assertStringContainsString('Di luar jadwal jam sepi', (string) $resWindow['reason']);

        // Tambah 1 attempt ujian aktif (status = 1)
        $this->db->table('test_attempts')->insert([
            'test_id'    => $testId,
            'user_id'    => 101,
            'status'     => AttemptStatus::ACTIVE->value,
            'started_at' => '2026-12-06 02:00:00',
        ]);

        // Meski jam tidur & force=true, mutasi WAJIB ditolak
        $consolidatorNight = new SleepLogConsolidator($this->db, [], strtotime('2026-12-06 02:30:00'));
        $resActive = $consolidatorNight->run(['force' => true, 'skip_lock' => true]);
        $this->assertSame('skipped', $resActive['status']);
        $this->assertSame(1, $resActive['active_attempts']);
        $this->assertStringContainsString('sedang aktif', (string) $resActive['reason']);

        // Dry-run tetap diperbolehkan meski ada ujian aktif
        $resDry = $consolidatorNight->run(['dry_run' => true, 'skip_lock' => true]);
        $this->assertSame('completed', $resDry['status']);
        $this->assertTrue($resDry['dry_run']);
    }

    public function testTier1DeduplicatesCompressesAndHydratesLosslessly(): void
    {
        $nowTs = strtotime('2026-12-06 02:30:00');
        $oldFinished   = date('Y-m-d H:i:s', $nowTs - (15 * 86400)); // 15 hari lalu (> 7 hari cool)
        $freshFinished = date('Y-m-d H:i:s', $nowTs - (2 * 86400));  // 2 hari lalu (< 7 hari cool)

        $this->db->table('tests')->insert(['name' => 'UTS Fisika']);
        $testId = (int) $this->db->insertID();

        $questionHtml = '<p>Hitung percepatan gravitasi di permukaan bumi jika diketahui R = 6371 km dan M = 5.97e24 kg. ' . str_repeat('Detail konteks soal fisika. ', 20) . '</p>';
        $optionHtml   = '<p>9.81 m/s<sup>2</sup> (standar permukaan laut)</p>';
        $essayAnswer  = 'Jawaban esai unik milik siswa A yang tidak boleh disentuh';

        $oldLogIds = [];
        // 3 siswa selesai lama dengan soal & opsi identik
        for ($u = 1; $u <= 3; $u++) {
            $this->db->table('test_attempts')->insert([
                'test_id'     => $testId,
                'user_id'     => $u,
                'status'      => AttemptStatus::COMPLETED->value,
                'score'       => 85.0,
                'finished_at' => $oldFinished,
            ]);
            $attemptId = (int) $this->db->insertID();

            $this->db->table('test_logs')->insert([
                'test_attempt_id' => $attemptId,
                'question_id'     => 10,
                'question_text'   => $questionHtml,
                'answer_text'     => $u === 1 ? $essayAnswer : null,
                'score'           => 10.0,
            ]);
            $logId = (int) $this->db->insertID();
            $oldLogIds[] = $logId;

            $this->db->table('test_log_answers')->insert([
                'test_log_id' => $logId,
                'answer_id'   => 100,
                'answer_text' => $optionHtml,
                'is_correct'  => 1,
                'is_selected' => 1,
            ]);
        }

        // 1 siswa baru selesai (belum lewat cooling period)
        $this->db->table('test_attempts')->insert([
            'test_id'     => $testId,
            'user_id'     => 99,
            'status'      => AttemptStatus::COMPLETED->value,
            'score'       => 90.0,
            'finished_at' => $freshFinished,
        ]);
        $freshAttemptId = (int) $this->db->insertID();
        $this->db->table('test_logs')->insert([
            'test_attempt_id' => $freshAttemptId,
            'question_id'     => 10,
            'question_text'   => $questionHtml,
        ]);
        $freshLogId = (int) $this->db->insertID();

        $consolidator = new SleepLogConsolidator($this->db, ['log_snapshot_cool_days' => 7], $nowTs);
        $res = $consolidator->run(['skip_lock' => true]);

        $this->assertSame('completed', $res['status']);
        $this->assertSame(3, $res['test_logs_compacted']);
        $this->assertSame(3, $res['test_log_answers_compacted']);
        $this->assertGreaterThan(0, $res['bytes_saved_estimate']);

        // Hanya 2 baris unik di content_snapshots (1 untuk soal, 1 untuk opsi)
        $this->assertSame(2, (int) $this->db->table('content_snapshots')->countAllResults());

        // Baris lama: question_text NULL, question_snapshot_id terisi, essay answer_text UTUH
        $rawOldLogs = $this->db->table('test_logs')->whereIn('id', $oldLogIds)->orderBy('id', 'ASC')->get()->getResult();
        foreach ($rawOldLogs as $idx => $r) {
            $this->assertNull($r->question_text);
            $this->assertNotNull($r->question_snapshot_id);
            if ($idx === 0) {
                $this->assertSame($essayAnswer, $r->answer_text);
            }
        }

        // Baris baru (dalam cooling period) TIDAK tersentuh
        $freshRow = $this->db->table('test_logs')->where('id', $freshLogId)->get()->getRow();
        $this->assertSame($questionHtml, $freshRow->question_text);
        $this->assertNull($freshRow->question_snapshot_id);

        // Hidrasi lossless mengembalikan teks HTML persis seperti aslinya
        $hydratedLogs = SnapshotHydrator::hydrateTestLogs($this->db, $rawOldLogs);
        foreach ($hydratedLogs as $r) {
            $this->assertSame($questionHtml, $r->question_text);
        }

        $rawOldAns = $this->db->table('test_log_answers')->whereIn('test_log_id', $oldLogIds)->get()->getResult();
        foreach ($rawOldAns as $a) {
            $this->assertNull($a->answer_text);
            $this->assertNotNull($a->answer_snapshot_id);
        }
        $hydratedAns = SnapshotHydrator::hydrateTestLogAnswers($this->db, $rawOldAns);
        foreach ($hydratedAns as $a) {
            $this->assertSame($optionHtml, $a->answer_text);
        }

        // Cek metrik backlog: 3 compacted, 1 pending = 75.0%
        $metrics = $consolidator->getStorageMetrics();
        $this->assertSame(3, $metrics['backlog']['test_logs_compacted']);
        $this->assertSame(1, $metrics['backlog']['test_logs_pending']);
        $this->assertSame(75.0, $metrics['backlog']['test_logs_percent']);
        $this->assertCount(1, $metrics['recent_runs']);
    }

    public function testTier2PrunesArchivedOldTestLogsAndGarbageCollectsOrphanSnapshots(): void
    {
        $nowTs = strtotime('2026-12-06 02:30:00');
        $veryOld = date('Y-m-d H:i:s', $nowTs - (220 * 86400));

        // Ujian diarsipkan
        $this->db->table('tests')->insert([
            'name'        => 'UAS Lama 2025',
            'archived_at' => $veryOld,
        ]);
        $archivedTestId = (int) $this->db->insertID();

        // Ujian aktif (tidak diarsipkan) meski sama tuanya
        $this->db->table('tests')->insert([
            'name'        => 'UAS Aktif',
            'archived_at' => null,
        ]);
        $activeTestId = (int) $this->db->insertID();

        foreach ([$archivedTestId, $activeTestId] as $idx => $tid) {
            $this->db->table('test_attempts')->insert([
                'test_id'     => $tid,
                'user_id'     => 10 + $idx,
                'status'      => AttemptStatus::COMPLETED->value,
                'score'       => 88.5,
                'finished_at' => $veryOld,
            ]);
            $aid = (int) $this->db->insertID();
            $this->db->table('test_logs')->insert([
                'test_attempt_id' => $aid,
                'question_id'     => 50 + $idx,
                'question_text'   => 'Soal unik ujian #' . $tid,
            ]);
            $lid = (int) $this->db->insertID();
            $this->db->table('test_log_answers')->insert([
                'test_log_id' => $lid,
                'answer_id'   => 500 + $idx,
                'answer_text' => 'Opsi unik ujian #' . $tid,
            ]);
        }

        // Jalankan dengan Tier-2 ON
        $consolidator = new SleepLogConsolidator($this->db, [
            'log_snapshot_cool_days'       => 7,
            'log_prune_archived_test_logs' => 1,
            'log_prune_archived_days'      => 180,
        ], $nowTs);
        $res = $consolidator->run(['skip_lock' => true]);

        $this->assertSame('completed', $res['status']);
        $this->assertSame(1, $res['archived_attempts_pruned']);
        // Snapshot milik ujian arsip yang tak lagi dirujuk terhapus oleh Orphan GC (2 snapshot: soal + opsi)
        $this->assertSame(2, $res['snapshots_gc_deleted']);

        // Attempt ujian arsip: skor tetap utuh, logs_pruned_at terisi, test_logs kosong
        $archAttempt = $this->db->table('test_attempts')->where('test_id', $archivedTestId)->get()->getRow();
        $this->assertSame(88.5, (float) $archAttempt->score);
        $this->assertNotNull($archAttempt->logs_pruned_at);
        $this->assertSame(0, (int) $this->db->table('test_logs')->where('test_attempt_id', $archAttempt->id)->countAllResults());

        // Attempt ujian non-arsip: tetap utuh (tidak dipangkas)
        $actAttempt = $this->db->table('test_attempts')->where('test_id', $activeTestId)->get()->getRow();
        $this->assertNull($actAttempt->logs_pruned_at);
        $this->assertSame(1, (int) $this->db->table('test_logs')->where('test_attempt_id', $actAttempt->id)->countAllResults());
    }

    public function testSalienceAwareRollupAndVacuumForSystemLogs(): void
    {
        $nowTs = strtotime('2026-12-06 02:30:00');
        $daysAgo45  = date('Y-m-d H:i:s', $nowTs - (45 * 86400));  // > 30 (low), < 180 (high)
        $daysAgo200 = date('Y-m-d H:i:s', $nowTs - (200 * 86400)); // > 180 (high)
        $daysAgo100 = date('Y-m-d H:i:s', $nowTs - (100 * 86400)); // > 90 (intruder)
        $daysAgo5   = date('Y-m-d H:i:s', $nowTs - (5 * 86400));   // masih segar

        // activity_logs: 2 low tua, 1 high 45 hari (harus bertahan), 1 high 200 hari (dipangkas), 1 low segar (bertahan)
        $this->db->table('activity_logs')->insertBatch([
            ['user_id' => 1, 'action' => 'login',          'created_at' => $daysAgo45],
            ['user_id' => 2, 'action' => 'login',          'created_at' => $daysAgo45],
            ['user_id' => 3, 'action' => 'cheat_detected', 'created_at' => $daysAgo45],
            ['user_id' => 4, 'action' => 'device_ban',     'created_at' => $daysAgo200],
            ['user_id' => 5, 'action' => 'login',          'created_at' => $daysAgo5],
        ]);

        // exam_kiosk_events: 1 low tua (kiosk_offline), 1 high 45 hari (floating_window_detected -> bertahan)
        $this->db->table('exam_kiosk_events')->insertBatch([
            ['exam_session_id' => 1, 'student_id' => 10, 'event_type' => 'kiosk_offline',            'created_at' => $daysAgo45],
            ['exam_session_id' => 1, 'student_id' => 11, 'event_type' => 'floating_window_detected', 'created_at' => $daysAgo45],
        ]);

        // intruder_reports: 1 tua (> 90 hari), 1 segar
        $this->db->table('intruder_reports')->insertBatch([
            ['ip_address' => '10.0.0.9', 'requested_uri' => '/.env', 'created_at' => $daysAgo100],
            ['ip_address' => '10.0.0.8', 'requested_uri' => '/wp-admin', 'created_at' => $daysAgo5],
        ]);

        $consolidator = new SleepLogConsolidator($this->db, [], $nowTs);
        $res = $consolidator->run(['skip_lock' => true]);

        $this->assertSame('completed', $res['status']);
        $this->assertSame(3, $res['activity_logs_pruned']);
        $this->assertSame(1, $res['kiosk_events_pruned']);
        $this->assertSame(1, $res['intruder_reports_pruned']);

        // activity_logs tersisa 2: cheat_detected (45 hr) + login (5 hr)
        $remainingAct = $this->db->table('activity_logs')->orderBy('id', 'ASC')->get()->getResult();
        $this->assertCount(2, $remainingAct);
        $this->assertSame('cheat_detected', $remainingAct[0]->action);
        $this->assertSame('login', $remainingAct[1]->action);

        // exam_kiosk_events tersisa 1: floating_window_detected
        $remainingKiosk = $this->db->table('exam_kiosk_events')->get()->getResult();
        $this->assertCount(1, $remainingKiosk);
        $this->assertSame('floating_window_detected', $remainingKiosk[0]->event_type);

        // intruder_reports tersisa 1 (yang segar)
        $this->assertSame(1, (int) $this->db->table('intruder_reports')->countAllResults());

        // Cek log_daily_rollups terisi akurat (login count=2 unique_users=2, device_ban=1, kiosk_offline=1, intruder_403=1)
        $loginRollup = $this->db->table('log_daily_rollups')
            ->where('source_table', 'activity_logs')
            ->where('event_key', 'login')
            ->get()
            ->getRow();
        $this->assertNotNull($loginRollup);
        $this->assertSame(2, (int) $loginRollup->event_count);
        $this->assertSame(2, (int) $loginRollup->unique_users);
    }
}
