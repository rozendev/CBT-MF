<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\TestModel;
use App\Models\TestAttemptModel;
use App\Models\TestLogModel;

class ResultController extends BaseController
{
    protected TestModel $testModel;
    protected TestAttemptModel $attemptModel;
    protected TestLogModel $testLogModel;

    public function __construct()
    {
        $this->testModel = new TestModel();
        $this->attemptModel = new TestAttemptModel();
        $this->testLogModel = new TestLogModel();
    }

    /**
     * List all tests that have attempts
     */
    public function index()
    {
        $db = \Config\Database::connect();
        
        $ownerFilter = '';
        $params      = [];
        if ($this->isGuruRole()) {
            $ownerFilter = 'AND t.user_id = ?';
            $params[]    = $this->actorUserId();
        }

        $sql = "
            SELECT t.id, t.name, t.max_score, 
                   COUNT(ta.id) as total_attempts,
                   AVG(ta.score) as average_score
            FROM tests t
            LEFT JOIN test_attempts ta ON ta.test_id = t.id AND ta.status = 3
            WHERE t.deleted_at IS NULL {$ownerFilter}
            GROUP BY t.id
            ORDER BY t.created_at DESC
        ";
        
        $tests = $db->query($sql, $params)->getResult();

        return view('admin/results/index', [
            'tests' => $tests
        ]);
    }

    /**
     * View all student attempts for a specific test
     */
    public function view($testId)
    {
        $test = $this->testModel->find($testId);
        if (!$test) {
            return redirect()->to('/admin/results')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/results', 'Anda tidak memiliki akses ke hasil ujian ini.');
        }

        $db = \Config\Database::connect();
        
        $sql = "
            SELECT ta.*, u.firstname, u.lastname, u.username, u.registration_number
            FROM test_attempts ta
            JOIN users u ON u.id = ta.user_id
            WHERE ta.test_id = ? AND ta.status = 3
            ORDER BY ta.score DESC, ta.finished_at ASC
        ";
        
        $attempts = $db->query($sql, [$testId])->getResult();

        // Tombol Koreksi Cepat hanya bermakna bila ada jawaban soal esai
        // manual yang sudah masuk lewat attempt selesai.
        $answerModeExpr = \App\Libraries\AttemptReasonSchema::hasLogAnswerModeColumn($db)
            ? "COALESCE(NULLIF(tl.answer_mode, ''), q.answer_mode, 'exact')"
            : "COALESCE(q.answer_mode, 'exact')";
        $hasManualGrading = (bool) $db->query("
            SELECT COUNT(*) AS c
            FROM test_logs tl
            JOIN test_attempts ta ON ta.id = tl.test_attempt_id
            LEFT JOIN questions q ON q.id = tl.question_id
            WHERE ta.test_id = ? AND ta.status = 3 AND tl.question_type = 3 AND {$answerModeExpr} = 'manual'
        ", [$testId])->getRow()->c;

        // Analisis butir baru punya arti kalau sudah ada attempt yang selesai;
        // dengan nol peserta, layarnya hanya akan menampilkan pesan kosong.
        $hasAnalysis = !empty($attempts);

        return view('admin/results/view', [
            'test'             => $test,
            'attempts'         => $attempts,
            'hasManualGrading' => $hasManualGrading,
            'hasAnalysis'      => $hasAnalysis,
        ]);
    }

    /**
     * View detailed answers of a specific attempt
     */
    public function detail($attemptId)
    {
        $attempt = $this->attemptModel->find($attemptId);
        if (!$attempt) return redirect()->back();

        $test = $this->testModel->find($attempt->test_id);
        if (!$test) {
            return redirect()->to('/admin/results')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/results', 'Anda tidak memiliki akses ke detail hasil ujian ini.');
        }
        $userModel = new \App\Models\UserModel();
        $user = $userModel->find($attempt->user_id);

        $db = \Config\Database::connect();
        $sql = "
            SELECT tl.*, tl.question_difficulty as difficulty
            FROM test_logs tl
            WHERE tl.test_attempt_id = ?
            ORDER BY tl.display_order ASC
        ";
        $logs = \App\Libraries\SnapshotHydrator::hydrateTestLogs($db, $db->query($sql, [$attemptId])->getResult());

        $answers = [];
        $logIds = array_column($logs, 'id');
        
        if (!empty($logIds)) {
            $ansSql = "
                SELECT tla.*
                FROM test_log_answers tla
                WHERE tla.test_log_id IN ?
                ORDER BY tla.display_order ASC
            ";
            $rawAnswers = \App\Libraries\SnapshotHydrator::hydrateTestLogAnswers($db, $db->query($ansSql, [$logIds])->getResult());
            
            foreach ($rawAnswers as $ans) {
                $answers[$ans->test_log_id][] = $ans;
            }
        }

        return view('admin/results/detail', [
            'attempt' => $attempt,
            'test' => $test,
            'user' => $user,
            'logs' => $logs,
            'answers' => $answers
        ]);
    }

    /**
     * Manually update question score and recalculate total score
     */
    public function updateManualScore()
    {
        $logId = (int) $this->request->getPost('log_id');
        $rawScore = $this->request->getPost('score');
        if ($logId <= 0 || $rawScore === null || $rawScore === '' || !is_numeric($rawScore)) {
            return redirect()->back()->with('error', 'Data nilai tidak valid.');
        }

        $log = $this->testLogModel->find($logId);
        if (!$log) return redirect()->back()->with('error', 'Data tidak valid.');

        $attempt = $this->attemptModel->find($log->test_attempt_id);
        $test    = $attempt ? $this->testModel->find($attempt->test_id) : null;
        if (!$attempt || !$test || !$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/results', 'Anda tidak memiliki akses untuk mengubah nilai pada ujian ini.');
        }
        if (\App\Libraries\AttemptStatus::fromRaw($attempt->status) !== \App\Libraries\AttemptStatus::COMPLETED) {
            return redirect()->back()->with('error', 'Hanya ujian yang sudah selesai yang nilainya dapat dikoreksi manual.');
        }

        $maxPoints = (float) ($attempt->score_right ?? $test->score_right ?? 0);
        $score = max(0.0, (float) $rawScore);
        if ($maxPoints > 0 && $score > $maxPoints) {
            $score = $maxPoints;
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $this->testLogModel->update($logId, ['score' => $score]);
        $this->recalcAttemptScore((int) $log->test_attempt_id);
        $db->transComplete();

        if ($db->transStatus() === false) {
            return redirect()->back()->with('error', 'Gagal menyimpan nilai koreksi manual.');
        }

        return redirect()->back()->with('success', 'Nilai soal berhasil diperbarui dan skor akhir telah dikalkulasi ulang.');
    }

    /**
     * Hitung ulang dan simpan skor akhir satu attempt dari nilai test_logs.
     * Dipakai bersama oleh updateManualScore() dan gradeSave().
     *
     * Hanya soal yang sudah dinilai yang ikut jadi pembagi. Esai berisi jawaban
     * yang menunggu koreksi bernilai NULL; esai kosong sudah dinilai 0 oleh ScoringEngine.
     */
    private function recalcAttemptScore(int $attemptId): float
    {
        $db = \Config\Database::connect();

        $attempt = $this->attemptModel->find($attemptId);
        if (!$attempt) return 0.0;

        $test = $this->testModel->find($attempt->test_id);
        if (!$test) return 0.0;

        $scoreRight = (float) ($attempt->score_right ?? $test->score_right ?? 0);
        $maxScore   = (float) ($attempt->max_score ?? $test->max_score ?? 0);

        $result = $db->query("SELECT SUM(score) as total FROM test_logs WHERE test_attempt_id = ?", [$attemptId])->getRow();
        $rawScore = $result->total ?? 0;

        $resultMax = $db->query(
            "SELECT COUNT(*) as num_questions FROM test_logs WHERE test_attempt_id = ? AND score IS NOT NULL",
            [$attemptId]
        )->getRow();
        $numQuestions = $resultMax->num_questions ?? 0;

        $maxPossiblePoints = $numQuestions * $scoreRight;

        $finalScore = 0;
        if ($maxPossiblePoints > 0) {
            $finalScore = ($rawScore / $maxPossiblePoints) * $maxScore;
        }
        if ($finalScore < 0) $finalScore = 0;

        $finalScore = round($finalScore, 3);
        $this->attemptModel->update($attemptId, ['score' => $finalScore]);

        return (float) $finalScore;
    }

    /**
     * Delete an exam result (attempt)
     */
    public function deleteAttempt($attemptId)
    {
        $db = \Config\Database::connect();
        $attempt = $db->table('test_attempts')->where('id', $attemptId)->get()->getRow();
        
        if (!$attempt) {
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Data ujian tidak ditemukan.']);
            }
            return redirect()->back()->with('error', 'Data ujian tidak ditemukan.');
        }

        $test = $this->testModel->find($attempt->test_id);
        if (!$test || !$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/results', 'Anda tidak memiliki akses untuk menghapus hasil ujian ini.');
        }

        $db->transStart();
        $this->attemptModel->clearCacheWhereIn('id', $attemptId);

        // Delete log answers
        $logIds = $db->table('test_logs')
            ->where('test_attempt_id', $attemptId)
            ->select('id')
            ->get()->getResultArray();
        $logIds = array_column($logIds, 'id');

        if (!empty($logIds)) {
            $db->table('test_log_answers')->whereIn('test_log_id', $logIds)->delete();
        }
        $db->table('test_logs')->where('test_attempt_id', $attemptId)->delete();

        // Clear Redis cache for this attempt
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->del("exam_answers:{$attemptId}");
                \App\Libraries\WebSocketToken::revokeAttemptToken((int) $attemptId, $redis, false);
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis error on delete attempt: ' . $e->getMessage());
        }


        // Publish a kick event so the student is kicked instantly if they are currently taking the exam
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $kickPayload = json_encode([
                    'event'      => 'kick',
                    'user_id'    => (int) $attempt->user_id,
                    'attempt_id' => (int) $attempt->id,
                    'test_id'    => (int) $attempt->test_id,
                    'message'    => 'Ujian Anda telah di-reset oleh pengawas/admin. Silakan mulai ulang.',
                ]);
                $redis->publish('exam_events', $kickPayload);
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis publish error on delete attempt: ' . $e->getMessage());
        }

        // Delete attempt
        $db->table('test_attempts')->where('id', $attemptId)->delete();

        $db->transComplete();

        if ($db->transStatus() === false) {
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Gagal menghapus hasil ujian.']);
            }
            return redirect()->back()->with('error', 'Gagal menghapus hasil ujian.');
        }

        $this->attemptModel->clearCacheForAttempt($attempt->id, $attempt->test_id, $attempt->user_id);

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->publish('exam_events', json_encode([
                    'event'   => 'proctor_alert',
                    'test_id' => (int) $attempt->test_id,
                    'data'    => [
                        'event'      => 'attempt_removed',
                        'user_id'    => (int) $attempt->user_id,
                        'attempt_id' => (int) $attempt->id,
                        'test_id'    => (int) $attempt->test_id,
                    ],
                ]));
            }
        } catch (\Throwable $e) {
            log_message('warning', 'Redis proctor_alert error on deleteAttempt: ' . $e->getMessage());
        }

        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['status' => 'success', 'message' => 'Hasil ujian berhasil dihapus.']);
        }
        return redirect()->back()->with('success', 'Hasil ujian berhasil dihapus.');
    }

    /**
     * Titik masuk koreksi cepat: arahkan ke soal manual pertama yang masih
     * ada nilai kosong. Kalau semua sudah terkoreksi, tetap masuk ke soal
     * pertama — guru bisa menyesuaikan nilai lama dari layar yang sama.
     */
    public function gradeRedirect(int $testId)
    {
        $test = $this->testModel->find($testId);
        if (!$test) {
            return redirect()->to('/admin/results')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/results', 'Anda tidak memiliki akses ke hasil ujian ini.');
        }

        $db   = \Config\Database::connect();
        $answerModeExpr = \App\Libraries\AttemptReasonSchema::hasLogAnswerModeColumn($db)
            ? "COALESCE(NULLIF(tl.answer_mode, ''), q.answer_mode, 'exact')"
            : "COALESCE(q.answer_mode, 'exact')";
        $base = "
            FROM test_logs tl
            JOIN test_attempts ta ON ta.id = tl.test_attempt_id
            LEFT JOIN questions q ON q.id = tl.question_id
            WHERE ta.test_id = ? AND ta.status = 3 AND tl.question_type = 3 AND {$answerModeExpr} = 'manual'
        ";

        $row = $db->query("
            SELECT tl.question_id
            {$base}
            GROUP BY tl.question_id
            HAVING SUM(tl.score IS NULL) > 0
            ORDER BY MIN(tl.display_order) ASC
            LIMIT 1
        ", [$testId])->getRow();

        if (!$row) {
            $row = $db->query("
                SELECT tl.question_id
                {$base}
                GROUP BY tl.question_id
                ORDER BY MIN(tl.display_order) ASC
                LIMIT 1
            ", [$testId])->getRow();
        }

        if (!$row) {
            return redirect()->to('/admin/results/view/' . $testId)
                ->with('error', 'Belum ada jawaban soal esai untuk dikoreksi pada ujian ini.');
        }

        return redirect()->to('/admin/results/grade/' . $testId . '/' . $row->question_id);
    }

    /**
     * Shell layar koreksi cepat; datanya diambil gradeData() via AJAX.
     */
    public function grade(int $testId, int $questionId)
    {
        $test = $this->testModel->find($testId);
        if (!$test) {
            return redirect()->to('/admin/results')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/results', 'Anda tidak memiliki akses ke hasil ujian ini.');
        }

        $db = \Config\Database::connect();
        $answerModeExpr = \App\Libraries\AttemptReasonSchema::hasLogAnswerModeColumn($db)
            ? "COALESCE(NULLIF(tl.answer_mode, ''), q.answer_mode, 'exact')"
            : "COALESCE(q.answer_mode, 'exact')";
        $hasManualLog = (bool) $db->query("
            SELECT 1
            FROM test_logs tl
            JOIN test_attempts ta ON ta.id = tl.test_attempt_id
            LEFT JOIN questions q ON q.id = tl.question_id
            WHERE ta.test_id = ? AND ta.status = 3 AND tl.question_id = ? AND tl.question_type = 3 AND {$answerModeExpr} = 'manual'
            LIMIT 1
        ", [$testId, $questionId])->getRow();

        $question = (new \App\Models\QuestionModel())->find($questionId);
        if (!$hasManualLog && (!$question || (int) $question->type !== 3 || $question->answer_mode !== 'manual')) {
            return redirect()->to('/admin/results/view/' . $testId)
                ->with('error', 'Soal ini tidak dapat dinilai lewat koreksi cepat.');
        }

        return view('admin/results/grade', ['test' => $test, 'questionId' => (int) $questionId]);
    }

    /**
     * JSON roster: daftar siswa (jawaban + nilai saat ini) untuk satu soal.
     */
    public function gradeData(int $testId, int $questionId)
    {
        $test = $this->testModel->find($testId);
        if ($test && !$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipJson('Anda tidak memiliki akses ke data koreksi ujian ini.');
        }
        $db = \Config\Database::connect();
        $answerModeExpr = \App\Libraries\AttemptReasonSchema::hasLogAnswerModeColumn($db)
            ? "COALESCE(NULLIF(tl.answer_mode, ''), q.answer_mode, 'exact')"
            : "COALESCE(q.answer_mode, 'exact')";
        $hasManualLog = (bool) $db->query("
            SELECT 1
            FROM test_logs tl
            JOIN test_attempts ta ON ta.id = tl.test_attempt_id
            LEFT JOIN questions q ON q.id = tl.question_id
            WHERE ta.test_id = ? AND ta.status = 3 AND tl.question_id = ? AND tl.question_type = 3 AND {$answerModeExpr} = 'manual'
            LIMIT 1
        ", [$testId, $questionId])->getRow();
        $question = (new \App\Models\QuestionModel())->find($questionId);
        if (!$test || (!$hasManualLog && (!$question || (int) $question->type !== 3 || $question->answer_mode !== 'manual'))) {
            return $this->response->setStatusCode(404)->setJSON(['status' => 'error', 'message' => 'Data koreksi tidak ditemukan.']);
        }

        // Roster: attempt selesai yang punya baris log untuk soal ini.
        // Attempt tanpa log (soal ditambah setelah dia selesai) dikeluarkan —
        // tidak ada tempat menaruh nilainya, dan counter tetap jujur.
        $rows = $db->query("
            SELECT tl.id AS log_id, tl.answer_text, tl.score,
                   u.firstname, u.lastname, u.registration_number
            FROM test_logs tl
            JOIN test_attempts ta ON ta.id = tl.test_attempt_id
            JOIN users u ON u.id = ta.user_id
            WHERE ta.test_id = ? AND ta.status = 3 AND tl.question_id = ?
            ORDER BY u.firstname ASC, u.lastname ASC
        ", [$testId, $questionId])->getResult();

        $hasSnapSchema = \App\Libraries\SnapshotHydrator::hasSnapshotSchema($db);
        // Kunci referensi per log (snapshot ikut attempt).
        $keys   = [];
        $logIds = array_column($rows, 'log_id');
        if (!empty($logIds)) {
            $ansSnapCol = $hasSnapSchema ? ', tla.answer_snapshot_id' : '';
            $keyRows = $db->query("
                SELECT tla.test_log_id, tla.answer_text{$ansSnapCol}
                FROM test_log_answers tla
                WHERE tla.test_log_id IN ? AND tla.is_correct = 1
                ORDER BY tla.display_order ASC
            ", [$logIds])->getResult();
            $keyRows = \App\Libraries\SnapshotHydrator::hydrateTestLogAnswers($db, $keyRows);
            foreach ($keyRows as $k) {
                $keys[$k->test_log_id] ??= $k->answer_text;
            }
        }

        $students = [];
        $graded   = 0;
        foreach ($rows as $r) {
            if ($r->score !== null) $graded++;
            $students[] = [
                'log_id' => (int) $r->log_id,
                'name'   => trim($r->firstname . ' ' . $r->lastname),
                'nis'    => (string) $r->registration_number,
                'answer' => (string) ($r->answer_text ?? ''),
                'key'    => (string) ($keys[$r->log_id] ?? ''),
                'score'  => $r->score === null ? null : (float) $r->score,
            ];
        }

        // Dropdown pemilih soal: semua soal manual ujian ini + counter pending.
        $qSnapCol = $hasSnapSchema ? ', MAX(tl.question_snapshot_id) AS question_snapshot_id' : '';
        $qRows = $db->query("
            SELECT tl.question_id AS id,
                   COALESCE(MAX(q.description), MAX(tl.question_text)) AS description{$qSnapCol},
                   COUNT(*) AS total,
                   SUM(tl.score IS NULL) AS pending
            FROM test_logs tl
            JOIN test_attempts ta ON ta.id = tl.test_attempt_id
            LEFT JOIN questions q ON q.id = tl.question_id
            WHERE ta.test_id = ? AND ta.status = 3 AND tl.question_type = 3 AND {$answerModeExpr} = 'manual'
            GROUP BY tl.question_id
            ORDER BY MIN(tl.display_order) ASC
        ", [$testId])->getResult();
        $qRows = \App\Libraries\SnapshotHydrator::hydrateTestLogs($db, $qRows, 'description', 'question_snapshot_id');

        $questions = [];
        foreach ($qRows as $qr) {
            $label = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $qr->description)) ?? '');
            if ($label === '') {
                $label = '(soal tanpa teks)';
            }
            $questions[] = [
                'id'      => (int) $qr->id,
                // Diberi '…' saat dipotong supaya guru tahu labelnya belum utuh,
                // bukan mengira judul soalnya memang berhenti di situ. Batas 120
                // dipilih agar layar lebar terpakai; layar sempit dipangkas lagi
                // oleh ellipsis CSS di .pemilih-soal, jadi tidak pernah meluber.
                'label'   => mb_strlen($label) > 120 ? mb_substr($label, 0, 120) . '…' : $label,
                'pending' => (int) $qr->pending,
                'total'   => (int) $qr->total,
            ];
        }

        return $this->response->setJSON([
            'status'    => 'success',
            'question'  => [
                'id'         => (int) $questionId,
                'max_points' => (float) $test->score_right,
            ],
            'counts'    => ['total' => count($students), 'graded' => $graded],
            'students'  => $students,
            'questions' => $questions,
        ]);
    }

    /**
     * Simpan satu nilai dari layar koreksi cepat. score kosong berarti NULL
     * ("belum dikoreksi") — dipakai tombol undo untuk mengembalikan kondisi.
     */
    public function gradeSave()
    {
        $logId = (int) $this->request->getPost('log_id');
        $raw   = $this->request->getPost('score');
        $score = ($raw === '' || $raw === null) ? null : (float) $raw;

        $db  = \Config\Database::connect();
        $answerModeExpr = \App\Libraries\AttemptReasonSchema::hasLogAnswerModeColumn($db)
            ? "COALESCE(NULLIF(tl.answer_mode, ''), q.answer_mode, 'exact')"
            : "COALESCE(q.answer_mode, 'exact')";
        $scoreRightSelect = \App\Libraries\AttemptReasonSchema::hasAttemptWeightSnapshotColumns($db)
            ? 'COALESCE(ta.score_right, t.score_right) AS effective_score_right'
            : 't.score_right AS effective_score_right';
        $log = $db->query("
            SELECT tl.id, tl.question_id, tl.test_attempt_id, ta.test_id, ta.status AS attempt_status,
                   t.user_id AS test_owner_id, tl.question_type AS type, {$answerModeExpr} AS answer_mode,
                   {$scoreRightSelect}
            FROM test_logs tl
            JOIN test_attempts ta ON ta.id = tl.test_attempt_id
            JOIN tests t ON t.id = ta.test_id
            LEFT JOIN questions q ON q.id = tl.question_id
            WHERE tl.id = ? AND t.deleted_at IS NULL
        ", [$logId])->getRow();

        if (!$log || (int) $log->type !== 3 || $log->answer_mode !== 'manual') {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Soal tidak dapat dinilai lewat koreksi cepat.']);
        }
        if (\App\Libraries\AttemptStatus::fromRaw($log->attempt_status) !== \App\Libraries\AttemptStatus::COMPLETED) {
            return $this->response->setStatusCode(409)->setJSON(['status' => 'error', 'message' => 'Hanya ujian yang sudah selesai yang dapat dikoreksi manual.']);
        }
        if (!$this->canAccessOwnedResource($log->test_owner_id)) {
            return $this->denyOwnershipJson('Anda tidak memiliki akses untuk menilai soal pada ujian ini.');
        }

        if ($score !== null) {
            if ($score < 0) {
                $score = 0.0;
            }
            $maxPoints = (float) ($log->effective_score_right ?? 0);
            if ($maxPoints > 0 && $score > $maxPoints) {
                $score = $maxPoints;
            }
        }

        $db->transStart();
        $this->testLogModel->update($logId, ['score' => $score]);
        $attemptScore = $this->recalcAttemptScore((int) $log->test_attempt_id);
        $db->transComplete();
        if ($db->transStatus() === false) {
            return $this->response->setStatusCode(500)->setJSON(['status' => 'error', 'message' => 'Gagal menyimpan nilai koreksi manual.']);
        }

        $remaining = (int) ($db->query("
            SELECT COUNT(*) AS c
            FROM test_logs tl
            JOIN test_attempts ta ON ta.id = tl.test_attempt_id
            WHERE ta.test_id = ? AND ta.status = 3 AND tl.question_id = ? AND tl.score IS NULL
        ", [$log->test_id, $log->question_id])->getRow()->c ?? 0);

        return $this->response->setJSON([
            'status'        => 'success',
            'log_id'        => $logId,
            'attempt_score' => $attemptScore,
            'remaining'     => $remaining,
        ]);
    }
}
