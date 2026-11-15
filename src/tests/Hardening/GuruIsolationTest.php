<?php

namespace Tests\Hardening;

use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\ItemAnalysisController;
use App\Controllers\Admin\ModuleController;
use App\Controllers\Admin\NotificationController;
use App\Controllers\Admin\QuestionController;
use App\Controllers\Admin\ReportController;
use App\Controllers\Admin\ResultController;
use App\Controllers\Admin\StaticExamController;
use App\Controllers\Admin\SubjectController;
use App\Controllers\Admin\TestController;
use App\Controllers\Admin\WordImportController;
use App\Controllers\Proctor\DashboardController as ProctorDashboardController;
use App\Controllers\Proctor\LiveController;
use App\Libraries\Import\WordImporter;
use Config\Services;
use Tests\Support\WordFixtureBuilder;

require_once __DIR__ . '/HardeningDbTestCase.php';
require_once dirname(__DIR__) . '/_support/WordFixtureBuilder.php';

final class GuruIsolationTest extends HardeningDbTestCase
{
    public function testContentBankModulesSubjectsQuestionsAndWordImportAreIsolatedBetweenGurus(): void
    {
        $admin = $this->createUser('admin');
        $guruA = $this->createUser('guru');
        $guruB = $this->createUser('guru');

        $modA   = $this->createModule($guruA, ['name' => 'MOD_RAHASIA_A']);
        $modB   = $this->createModule($guruB, ['name' => 'MOD_MILIK_B']);
        $subjA  = $this->createSubject($guruA, $modA, ['name' => 'SUBJ_A']);
        $subjB  = $this->createSubject($guruB, $modB, ['name' => 'SUBJ_B']);
        $topicA = $this->createTopic($subjA, ['name' => 'TOP_A']);
        $qA     = $this->createQuestion($subjA, $topicA, ['description' => 'SOAL_GURU_A_SECRET']);
        $qB     = $this->createQuestion($subjB, null, ['description' => 'SOAL_GURU_B']);

        // --- Login sebagai guruB ---
        $this->actingAs($guruB, 'guru');

        // ModuleController: index hanya lihat miliknya; edit/update/delete milik guruA ditolak
        $modIndex = $this->dispatchController(ModuleController::class, 'index');
        $this->assertStringContainsString('MOD_MILIK_B', $modIndex->getBody());
        $this->assertStringNotContainsString('MOD_RAHASIA_A', $modIndex->getBody());

        $this->assertSame(302, $this->dispatchController(ModuleController::class, 'edit', [$modA])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(ModuleController::class, 'update', [$modA], [
            'method' => 'POST',
            'post'   => ['name' => 'HIJACKED'],
        ])->getStatusCode());
        $this->assertSame('MOD_RAHASIA_A', $this->db->table('modules')->where('id', $modA)->get()->getRow()->name);

        $this->assertSame(302, $this->dispatchController(ModuleController::class, 'delete', [$modA], ['method' => 'POST'])->getStatusCode());
        $this->assertNull($this->db->table('modules')->where('id', $modA)->get()->getRow()->deleted_at);

        // SubjectController: store/update ke modA ditolak, edit/delete subjA ditolak
        $subjIndex = $this->dispatchController(SubjectController::class, 'index');
        $this->assertStringContainsString('SUBJ_B', $subjIndex->getBody());
        $this->assertStringNotContainsString('SUBJ_A', $subjIndex->getBody());

        $this->assertSame(302, $this->dispatchController(SubjectController::class, 'store', [], [
            'method' => 'POST',
            'post'   => ['module_id' => $modA, 'name' => 'InjectedSubj'],
        ])->getStatusCode());
        $this->assertNull($this->db->table('subjects')->where('name', 'InjectedSubj')->get()->getRow());

        $this->assertSame(302, $this->dispatchController(SubjectController::class, 'edit', [$subjA])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(SubjectController::class, 'update', [$subjA], [
            'method' => 'POST',
            'post'   => ['module_id' => $modA, 'name' => 'HIJACK_SUBJ'],
        ])->getStatusCode());
        $this->assertSame('SUBJ_A', $this->db->table('subjects')->where('id', $subjA)->get()->getRow()->name);

        $this->assertSame(302, $this->dispatchController(SubjectController::class, 'delete', [$subjA], ['method' => 'POST'])->getStatusCode());
        $this->assertNull($this->db->table('subjects')->where('id', $subjA)->get()->getRow()->deleted_at);

        // QuestionController: index, topicsBySubject, preview, store, edit, update, delete, bulkDelete
        $qIndex = $this->dispatchController(QuestionController::class, 'index');
        $this->assertStringContainsString('SOAL_GURU_B', $qIndex->getBody());
        $this->assertStringNotContainsString('SOAL_GURU_A_SECRET', $qIndex->getBody());

        $topicsRes = $this->dispatchController(QuestionController::class, 'topicsBySubject', [], [
            'get' => ['subject_id' => $subjA],
        ]);
        $this->assertSame(403, $topicsRes->getStatusCode());

        $prevRes = $this->dispatchController(QuestionController::class, 'preview', [$qA]);
        $this->assertSame(403, $prevRes->getStatusCode());

        $this->assertSame(302, $this->dispatchController(QuestionController::class, 'store', [], [
            'method' => 'POST',
            'post'   => ['subject_id' => $subjA, 'description' => 'InjectedQ', 'type' => 1, 'difficulty' => 1],
        ])->getStatusCode());
        $this->assertNull($this->db->table('questions')->where('description', 'InjectedQ')->get()->getRow());

        $this->assertSame(302, $this->dispatchController(QuestionController::class, 'edit', [$qA])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(QuestionController::class, 'update', [$qA], [
            'method' => 'POST',
            'post'   => ['subject_id' => $subjA, 'description' => 'HIJACK_Q', 'type' => 1, 'difficulty' => 1],
        ])->getStatusCode());
        $this->assertSame('SOAL_GURU_A_SECRET', $this->db->table('questions')->where('id', $qA)->get()->getRow()->description);

        $this->assertSame(302, $this->dispatchController(QuestionController::class, 'delete', [$qA], ['method' => 'POST'])->getStatusCode());
        $this->assertNull($this->db->table('questions')->where('id', $qA)->get()->getRow()->deleted_at);

        // bulkDelete berisi campuran qA dan qB -> ditolak penuh (qA maupun qB tidak terhapus)
        $bulkRes = $this->dispatchController(QuestionController::class, 'bulkDelete', [], [
            'method' => 'POST',
            'post'   => ['question_ids' => [$qA, $qB]],
        ]);
        $this->assertSame(302, $bulkRes->getStatusCode());
        $this->assertNull($this->db->table('questions')->where('id', $qA)->get()->getRow()->deleted_at);
        $this->assertNull($this->db->table('questions')->where('id', $qB)->get()->getRow()->deleted_at);

        // WordImportController & WordImporter
        $wordHttpDeny = $this->dispatchController(WordImportController::class, 'process', [], [
            'method' => 'POST',
            'ajax'   => true,
            'post'   => [
                'module_id'    => $modA,
                'subject_name' => 'Mapel-Hijack',
                'temp_file'    => 'dummy.docx',
            ],
        ]);
        $this->assertSame(403, $wordHttpDeny->getStatusCode());

        $docxPath = WordFixtureBuilder::buildDocx(function ($section): void {
            $section->addText('1. Berapa 1 + 1?');
            $section->addText('*A. 2');
            $section->addText('B. 3');
        });
        try {
            $importer = new WordImporter();
            $resCross = $importer->process([
                'id'      => 'job-cross-guru',
                'owner'   => $guruB,
                'source'  => $docxPath,
                'options' => [
                    'module_id'       => $modA,
                    'new_module_name' => '',
                    'subject_name'    => 'Curi-Modul',
                    'owner_role'      => 'guru',
                ],
            ], static function (): void {});
            $this->assertSame('validation_error', $resCross['status'] ?? null);
            $this->assertNull($this->db->table('subjects')->where('name', 'Curi-Modul')->get()->getRow());

            // WordImporter ke modul baru oleh guruB: user_id modul & subjek terikat ke guruB
            $resOwn = $importer->process([
                'id'      => 'job-own-guru',
                'owner'   => $guruB,
                'source'  => $docxPath,
                'options' => [
                    'module_id'       => 'new',
                    'new_module_name' => 'MODUL_BARU_GURU_B',
                    'subject_name'    => 'MAPEL_BARU_GURU_B',
                    'owner_role'      => 'guru',
                ],
            ], static function (): void {});
            $this->assertSame('success', $resOwn['status'] ?? null);
            $createdMod  = $this->db->table('modules')->where('name', 'MODUL_BARU_GURU_B')->get()->getRow();
            $createdSubj = $this->db->table('subjects')->where('name', 'MAPEL_BARU_GURU_B')->get()->getRow();
            $this->assertSame($guruB, (int) $createdMod->user_id);
            $this->assertSame($guruB, (int) $createdSubj->user_id);
        } finally {
            @unlink($docxPath);
        }

        // Admin tetap bisa mengakses preview & edit modul/soal guruA
        $this->actingAs($admin, 'admin');
        $adminPrev = $this->dispatchController(QuestionController::class, 'preview', [$qA]);
        $this->assertSame(200, $adminPrev->getStatusCode());
        $this->assertStringContainsString('SOAL_GURU_A_SECRET', $adminPrev->getBody());
    }

    public function testTestsStaticExamsResultsAnalysisReportsDashboardNotificationsAndProctorAreIsolated(): void
    {
        $admin  = $this->createUser('admin');
        $guruA  = $this->createUser('guru');
        $guruB  = $this->createUser('guru');
        $siswaA = $this->createUser('siswa', ['firstname' => 'SiswaMilikA']);
        $siswaB = $this->createUser('siswa', ['firstname' => 'SiswaMilikB']);
        $grpA   = $this->createGroup('GRP_A');
        $grpB   = $this->createGroup('GRP_B');
        $this->addUserToGroup($siswaA, $grpA);
        $this->addUserToGroup($siswaB, $grpB);

        $modA   = $this->createModule($guruA);
        $subjA  = $this->createSubject($guruA, $modA);
        $topicA = $this->createTopic($subjA);
        $qA     = $this->createQuestion($subjA, $topicA, ['type' => 3]);

        $modB   = $this->createModule($guruB);
        $subjB  = $this->createSubject($guruB, $modB);

        $testA = $this->createTest($guruA, ['name' => 'UJIAN_RAHASIA_GURU_A']);
        $testB = $this->createTest($guruB, ['name' => 'UJIAN_MILIK_GURU_B']);
        $setA  = $this->attachSubjectToTest($testA, $subjA, 1, 3, 1, $topicA);
        $this->assignGroupToTest($testA, $grpA);
        $this->assignGroupToTest($testB, $grpB);

        $attA = $this->createAttempt($testA, $siswaA, ['status' => 3, 'score' => 80]);
        $logA = $this->createTestLog($attA, $qA, ['question_type' => 3, 'answer_text' => 'Jawaban esai']);

        // GuruA membuat laporan proctor di testA; pastikan hanya muncul bagi guruA/admin, bukan guruB
        $this->actingAs($guruA, 'guru');
        $repOk = $this->dispatchController(LiveController::class, 'reportStudent', [], [
            'method' => 'POST',
            'post'   => ['test_id' => $testA, 'user_id' => $siswaA, 'action' => 'warning', 'reason' => 'Tercatat A'],
        ]);
        $this->assertSame(200, $repOk->getStatusCode());
        $this->assertSame('success', json_decode($repOk->getBody(), true)['status'] ?? null);

        // --- Bertindak sebagai guruB: seluruh mutasi/baca lintas milik guruA harus ditolak ---
        $this->actingAs($guruB, 'guru');

        // TestController index/edit/update/resetAttempts/delete/extendTime/config/updateGroups/addSubjectSet/deleteSubjectSet
        $tIdx = $this->dispatchController(TestController::class, 'index');
        $this->assertStringContainsString('UJIAN_MILIK_GURU_B', $tIdx->getBody());
        $this->assertStringNotContainsString('UJIAN_RAHASIA_GURU_A', $tIdx->getBody());

        $this->assertSame(302, $this->dispatchController(TestController::class, 'edit', [$testA])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(TestController::class, 'update', [$testA], [
            'method' => 'POST',
            'post'   => ['name' => 'HIJACK_TEST', 'user_id' => $guruB],
        ])->getStatusCode());
        $rowA = $this->db->table('tests')->where('id', $testA)->get()->getRow();
        $this->assertSame('UJIAN_RAHASIA_GURU_A', $rowA->name);
        $this->assertSame($guruA, (int) $rowA->user_id);

        // GuruA sendiri mencoba spoof user_id ke guruB saat update -> ditimpa tetap $guruA
        $this->actingAs($guruA, 'guru');
        $this->dispatchController(TestController::class, 'update', [$testA], [
            'method' => 'POST',
            'post'   => [
                'name'             => 'UJIAN_RAHASIA_GURU_A',
                'begin_time'       => date('Y-m-d H:i:s', time() - 3600),
                'duration_minutes' => 60,
                'max_score'        => 100,
                'user_id'          => $guruB,
            ],
        ]);
        $this->assertSame($guruA, (int) $this->db->table('tests')->where('id', $testA)->get()->getRow()->user_id);

        // Kembali sebagai guruB
        $this->actingAs($guruB, 'guru');
        $this->assertSame(302, $this->dispatchController(TestController::class, 'resetAttempts', [$testA], ['method' => 'POST'])->getStatusCode());
        $this->assertNotNull($this->db->table('test_attempts')->where('id', $attA)->get()->getRow());

        $this->assertSame(302, $this->dispatchController(TestController::class, 'delete', [$testA], ['method' => 'POST'])->getStatusCode());
        $this->assertNull($this->db->table('tests')->where('id', $testA)->get()->getRow()->deleted_at);

        $this->assertSame(302, $this->dispatchController(TestController::class, 'extendTime', [$testA], [
            'method' => 'POST',
            'post'   => ['minutes' => 30],
        ])->getStatusCode());
        $this->assertSame(60, (int) $this->db->table('tests')->where('id', $testA)->get()->getRow()->duration_minutes);

        $this->assertSame(302, $this->dispatchController(TestController::class, 'config', [$testA])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(TestController::class, 'updateGroups', [$testA], [
            'method' => 'POST',
            'post'   => ['groups' => [$grpB]],
        ])->getStatusCode());
        $this->assertNull($this->db->table('test_groups')->where('test_id', $testA)->where('group_id', $grpB)->get()->getRow());

        // addSubjectSet: guruB menambah subject guruA ke testB -> ditolak
        $this->assertSame(302, $this->dispatchController(TestController::class, 'addSubjectSet', [$testB], [
            'method' => 'POST',
            'post'   => ['subjects' => [$subjA], 'question_type' => 1, 'difficulty' => 1, 'quantity' => 1],
        ])->getStatusCode());
        $this->assertNull($this->db->table('test_subject_sets')->where('test_id', $testB)->get()->getRow());

        // addSubjectSet: guruB menambah topik milik guruA ke testB pakai subjectB -> ditolak
        $this->assertSame(302, $this->dispatchController(TestController::class, 'addSubjectSet', [$testB], [
            'method' => 'POST',
            'post'   => ['subjects' => [$subjB], 'topic_id' => $topicA, 'question_type' => 1, 'difficulty' => 1, 'quantity' => 1],
        ])->getStatusCode());
        $this->assertNull($this->db->table('test_subject_sets')->where('test_id', $testB)->get()->getRow());

        // deleteSubjectSet pada set milik testA -> ditolak
        $this->assertSame(302, $this->dispatchController(TestController::class, 'deleteSubjectSet', [$setA], ['method' => 'POST'])->getStatusCode());
        $this->assertNotNull($this->db->table('test_subject_sets')->where('id', $setA)->get()->getRow());

        // StaticExamController::generate & delete milik testA -> ditolak AJAX 403 / redirect
        $genDeny = $this->dispatchController(StaticExamController::class, 'generate', [$testA], [
            'method' => 'POST',
            'ajax'   => true,
        ]);
        $this->assertSame(403, $genDeny->getStatusCode());
        $this->assertSame(302, $this->dispatchController(StaticExamController::class, 'delete', [$testA], ['method' => 'POST'])->getStatusCode());

        // ResultController: view/detail/updateManualScore/deleteAttempt/grade*/gradeData/gradeSave
        $this->assertSame(302, $this->dispatchController(ResultController::class, 'view', [$testA])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(ResultController::class, 'detail', [$attA])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(ResultController::class, 'updateManualScore', [], [
            'method' => 'POST',
            'post'   => ['log_id' => $logA, 'score' => 99],
        ])->getStatusCode());
        $this->assertSame(0.0, (float) $this->db->table('test_logs')->where('id', $logA)->get()->getRow()->score);

        $this->assertSame(302, $this->dispatchController(ResultController::class, 'deleteAttempt', [$attA], ['method' => 'POST'])->getStatusCode());
        $this->assertNotNull($this->db->table('test_attempts')->where('id', $attA)->get()->getRow());

        $this->assertSame(302, $this->dispatchController(ResultController::class, 'gradeRedirect', [$testA])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(ResultController::class, 'grade', [$testA, $qA])->getStatusCode());
        $this->assertSame(403, $this->dispatchController(ResultController::class, 'gradeData', [$testA, $qA])->getStatusCode());
        $this->assertSame(403, $this->dispatchController(ResultController::class, 'gradeSave', [], [
            'method' => 'POST',
            'post'   => ['log_id' => $logA, 'score' => 50],
        ])->getStatusCode());

        // ItemAnalysisController: show, data, export
        $this->assertSame(302, $this->dispatchController(ItemAnalysisController::class, 'show', [$testA])->getStatusCode());
        $this->assertSame(403, $this->dispatchController(ItemAnalysisController::class, 'data', [$testA])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(ItemAnalysisController::class, 'export', [$testA])->getStatusCode());

        // ReportController: index & seluruh export milik test/student/group lain
        $repIdx = $this->dispatchController(ReportController::class, 'index');
        $this->assertStringContainsString('UJIAN_MILIK_GURU_B', $repIdx->getBody());
        $this->assertStringNotContainsString('UJIAN_RAHASIA_GURU_A', $repIdx->getBody());

        $this->assertSame(302, $this->dispatchController(ReportController::class, 'export', [], ['method' => 'POST', 'post' => ['report_type' => 'student', 'user_id' => $siswaA]])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(ReportController::class, 'export', [], ['method' => 'POST', 'post' => ['report_type' => 'group', 'group_id' => $grpA]])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(ReportController::class, 'export', [], ['method' => 'POST', 'post' => ['report_type' => 'test', 'test_id' => $testA]])->getStatusCode());
        $this->assertSame(302, $this->dispatchController(ReportController::class, 'export', [], ['method' => 'POST', 'post' => ['report_type' => 'test_detail', 'test_id' => $testA]])->getStatusCode());

        // Admin\DashboardController tidak mencampur cache key antar guru dan tidak membocorkan test/aktivitas guruA
        Services::cache()->delete("admin_dashboard_chart_guru_{$guruB}");
        Services::cache()->delete("admin_dashboard_chart_guru_{$guruA}");
        $dashB = $this->dispatchController(DashboardController::class, 'index');
        $this->assertSame(200, $dashB->getStatusCode());
        $this->assertStringNotContainsString('UJIAN_RAHASIA_GURU_A', $dashB->getBody());

        // NotificationController::proctorReports milik guruB kosong terhadap testA
        $notifBRes = $this->dispatchController(NotificationController::class, 'proctorReports', [], ['ajax' => true]);
        $this->assertSame(200, $notifBRes->getStatusCode());
        $notifB = json_decode($notifBRes->getBody(), true);
        $this->assertSame([], $notifB['reports'] ?? null);

        // Proctor\DashboardController & LiveController milik guruB tidak melihat testA dan ditolak reportStudent ke testA
        $procB = $this->dispatchController(ProctorDashboardController::class, 'index');
        $this->assertStringContainsString('UJIAN_MILIK_GURU_B', $procB->getBody());
        $this->assertStringNotContainsString('UJIAN_RAHASIA_GURU_A', $procB->getBody());
        $this->assertSame(302, $this->dispatchController(LiveController::class, 'monitor', [$testA])->getStatusCode());
        $this->assertSame(403, $this->dispatchController(LiveController::class, 'reportStudent', [], [
            'method' => 'POST',
            'post'   => ['test_id' => $testA, 'user_id' => $siswaA, 'action' => 'terminate', 'reason' => 'Spoof'],
        ])->getStatusCode());

        // Positif: guruA & admin dapat mengakses hasil, proctor, dan notifikasi testA
        $this->actingAs($guruA, 'guru');
        $notifARes = $this->dispatchController(NotificationController::class, 'proctorReports', [], ['ajax' => true]);
        $this->assertSame(200, $notifARes->getStatusCode());
        $notifA = json_decode($notifARes->getBody(), true);
        $this->assertCount(1, $notifA['reports'] ?? []);
        $this->assertSame(200, $this->dispatchController(LiveController::class, 'monitor', [$testA])->getStatusCode());

        $this->actingAs($admin, 'admin');
        $this->assertSame(200, $this->dispatchController(ResultController::class, 'view', [$testA])->getStatusCode());
    }
}
