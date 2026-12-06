<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\TestModel;
use App\Models\TestAttemptModel;
use App\Libraries\ExamVisibility;

class StudentApiController extends BaseController
{
    protected TestModel $testModel;
    protected TestAttemptModel $attemptModel;

    public function __construct()
    {
        $this->testModel = new TestModel();
        $this->attemptModel = new TestAttemptModel();
    }

    private function requireUser(): ?int
    {
        $userId = session('user_id');
        if (!$userId) {
            return null;
        }
        return (int) $userId;
    }

    public function exams()
    {
        $userId = $this->requireUser();
        if (!$userId) {
            return $this->protoError(['status' => 'error', 'message' => 'Sesi berakhir. Silakan login kembali.'], 401);
        }

        $db = \Config\Database::connect();
        $now = date('Y-m-d H:i:s');
        $sql = "
            SELECT DISTINCT t.id, t.name, t.description, t.exam_mode, t.duration_minutes,
                   t.begin_time, t.end_time, t.passing_score, t.max_score,
                   t.password, t.is_repeatable, t.show_menu, t.allow_noanswer,
                   t.auto_submit_on_cheat, t.show_score_after_exam, t.allow_review,
                   (SELECT status FROM test_attempts ta WHERE ta.test_id = t.id AND ta.user_id = ? ORDER BY ta.id DESC LIMIT 1) as attempt_status
            FROM tests t
            JOIN test_groups tg ON tg.test_id = t.id
            JOIN user_groups ug ON ug.group_id = tg.group_id
            WHERE ug.user_id = ?
              AND t.is_enabled = 1
              AND t.deleted_at IS NULL
            ORDER BY t.created_at DESC
        ";
        $tests = $db->query($sql, [$userId, $userId])->getResult();

        $globals = ExamVisibility::globals();

        $activeAttempt = null;
        $exams = [];
        foreach ($tests as $t) {
            $vis = ExamVisibility::resolveTest($t, $globals);
            $canShowScore = $vis['show_score'];
            $canAllowReview = $vis['allow_review'];

            $exams[] = [
                'id' => (int) $t->id,
                'name' => $t->name,
                'description' => (string) ($t->description ?? ''),
                'exam_mode' => $t->exam_mode,
                'duration_minutes' => (int) $t->duration_minutes,
                'begin_time' => $t->begin_time,
                'end_time' => $t->end_time,
                'passing_score' => (float) ($t->passing_score ?? 0),
                'max_score' => (float) ($t->max_score ?? 0),
                'password_required' => !empty($t->password),
                'is_repeatable' => (int) $t->is_repeatable,
                'auto_submit_on_cheat' => (int) ($t->auto_submit_on_cheat ?? 0),
                'show_menu' => (int) $t->show_menu,
                'allow_noanswer' => (int) $t->allow_noanswer,
                'attempt_status' => $t->attempt_status !== null ? (int) $t->attempt_status : null,
                'can_show_score' => $canShowScore,
                'can_allow_review' => $canAllowReview,
                // Ketersediaan dihitung SERVER, bukan dari jam perangkat: jam
                // tablet kiosk gampang meleset dan bisa diubah siswa, jadi
                // klien tidak boleh jadi wasit jendela waktu ujian.
                'availability' => $this->availability($t),
            ];

            if ($t->attempt_status !== null && (int) $t->attempt_status === 1 && !$activeAttempt) {
                $activeAttempt = ['test_id' => (int) $t->id, 'attempt_status' => 1];
            }
        }

        // attempt aktif: test_logs sudah dibuat, status 1
        if (!$activeAttempt) {
            $row = $db->table('test_attempts')
                ->select('test_id')
                ->where('user_id', $userId)
                ->where('status', 1)
                ->orderBy('id', 'DESC')
                ->get()->getRow();
            if ($row) {
                $activeAttempt = ['test_id' => (int) $row->test_id, 'attempt_status' => 1];
            }
        }

        $nowMs = (int) round(microtime(true) * 1000);

        return $this->protoResponse('StudentExamsResponse', [
            'status' => 'success',
            'server_time_ms' => $nowMs,
            // Identitas dikirim agar dashboard bisa menampilkan "login sebagai siapa":
            // siswa yang salah akun harus tahu SEBELUM ujian dimulai, karena
            // attempt yang terlanjur dibuat tidak bisa dibatalkan sendiri.
            'user' => [
                'id' => $userId,
                'username' => session('username'),
                'firstname' => session('firstname'),
                'lastname' => session('lastname'),
            ],
            'exams' => $exams,
            'active_attempt' => $activeAttempt,
            'has_pending_attempts' => \App\Libraries\SebService::hasPendingAttempts($userId),
            // Jam server dikirim supaya hitung mundur di kiosk tidak memakai
            // jam perangkat, yang bisa meleset jauh atau sengaja diubah.
            'server_now_ms' => $nowMs,
        ]);
    }

    public function results()
    {
        $userId = $this->requireUser();
        if (!$userId) {
            return $this->protoError(['status' => 'error'], 401);
        }

        $db = \Config\Database::connect();
        $rows = $db->query("
            SELECT ta.id as attempt_id, ta.test_id, t.name as test_name, ta.score, t.max_score,
                   ta.status, ta.finished_at,
                   t.show_score_after_exam, t.show_correct_answers, t.allow_review, t.results_visible
            FROM test_attempts ta
            JOIN tests t ON t.id = ta.test_id
            WHERE ta.user_id = ? AND ta.status = 3
            ORDER BY ta.finished_at DESC
        ", [$userId])->getResult();

        $globals = ExamVisibility::globals();
        $results = [];
        foreach ($rows as $r) {
            $vis = ExamVisibility::resolveTest($r, $globals);
            $canShowScore = !empty($vis['show_score']);
            $results[] = [
                'attempt_id' => (int) $r->attempt_id,
                'test_id' => (int) $r->test_id,
                'test_name' => $r->test_name,
                'score' => $canShowScore && $r->score !== null ? (float) $r->score : null,
                'max_score' => $canShowScore && $r->max_score !== null ? (float) $r->max_score : null,
                'can_show_score' => $canShowScore,
                'status' => (int) $r->status,
                'finished_at' => $r->finished_at,
            ];
        }

        return $this->protoResponse('StudentResultsResponse', ['status' => 'success', 'results' => $results]);
    }

    /**
     * Status ketersediaan satu ujian bagi siswa ini.
     *
     * @return array{status:string, message:string}
     */
    private function availability($t): array
    {
        return \App\Libraries\AttemptStatus::resolveStudentAvailability($t, $t->attempt_status ?? null);
    }

    public function review()
    {
        $userId = $this->requireUser();
        if (!$userId) {
            return $this->protoError(['status' => 'error'], 401);
        }

        $testId = (int) $this->request->getGet('test_id');
        if ($testId <= 0) {
            return $this->protoError(['status' => 'error', 'message' => 'test_id diperlukan.'], 400);
        }

        $test = $this->testModel->find($testId);
        if (!$test) {
            return $this->protoError(['status' => 'error', 'message' => 'Ujian tidak ditemukan.'], 404);
        }

        $attempt = $this->attemptModel->where('test_id', $testId)->where('user_id', $userId)->orderBy('id', 'DESC')->first();
        if (!$attempt) {
            return $this->protoError(['status' => 'error', 'message' => 'Anda belum mengerjakan ujian ini.'], 404);
        }
        if (\App\Libraries\AttemptStatus::fromRaw($attempt->status) !== \App\Libraries\AttemptStatus::COMPLETED) {
            return $this->protoError(['status' => 'error', 'message' => 'Ujian ini belum selesai.'], 409);
        }

        $globals     = ExamVisibility::globals();
        $visibility  = ExamVisibility::resolveTest($test, $globals);
        $showScore   = $visibility['show_score'];
        $showCorrect = $visibility['show_correct'];
        $allowReview = $visibility['allow_review'];

        // Tegakkan di server, bukan di klien. Sebelum ini $allowReview hanya ikut
        // terkirim sebagai field lalu diperiksa review.php setelah fetch selesai —
        // artinya seluruh isi jawaban sudah telanjur sampai ke pemanggil. Cocokkan
        // dengan ResultController::review() yang memang memblokir lebih dulu.
        if (!$allowReview) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Review tidak diizinkan untuk ujian ini.',
            ], 403);
        }

        $db = \Config\Database::connect();
        $logs = \App\Libraries\SnapshotHydrator::hydrateTestLogs(
            $db,
            $db->table('test_logs')->where('test_attempt_id', $attempt->id)->orderBy('display_order', 'ASC')->get()->getResult()
        );

        $answersByLogId = [];
        $logIds = array_map(static fn (object $row): int => (int) $row->id, $logs);
        if (!empty($logIds)) {
            $rawAnswers = \App\Libraries\SnapshotHydrator::hydrateTestLogAnswers(
                $db,
                $db->table('test_log_answers')
                    ->whereIn('test_log_id', $logIds)
                    ->orderBy('display_order', 'ASC')
                    ->get()->getResult()
            );
            foreach ($rawAnswers as $ansRow) {
                $answersByLogId[$ansRow->test_log_id][] = $ansRow;
            }
        }

        $summary = [
            'total'      => count($logs),
            'correct'    => $showScore ? 0 : null,
            'wrong'      => $showScore ? 0 : null,
            'pending'    => 0,
            'unanswered' => 0,
            'score'      => $showScore ? (float) ($attempt->score ?? 0) : null,
            'max_score'  => $showScore ? (float) ($test->max_score ?? 0) : null,
        ];
        $questions = [];
        foreach ($logs as $log) {
            $raw        = $answersByLogId[$log->id] ?? [];
            $scoreState = \App\Libraries\QuestionScoreState::classify($log, $raw);
            if ($showScore) {
                $summary[$scoreState]++;
            } elseif ($scoreState === 'pending' || $scoreState === 'unanswered') {
                $summary[$scoreState]++;
            }

            $q = [
                'question_id'     => (int) $log->question_id,
                'question_text'   => $log->question_text,
                'question_type'   => (int) $log->question_type,
                'is_unsure'       => (int) ($log->is_unsure ?? 0),
                'score'           => $showScore ? ($log->score === null ? null : (float) $log->score) : null,
                'score_state'     => $showScore
                    ? $scoreState
                    : ($scoreState === 'unanswered' ? 'unanswered' : 'answered'),
                'user_answers'    => [],
                'correct_answers' => [],
            ];
            if ((int) $log->question_type === 3) {
                $q['user_answers'] = trim((string) ($log->answer_text ?? '')) === '' ? [] : [['answer_text' => $log->answer_text]];
            } elseif ((int) $log->question_type === 4 || (int) $log->question_type === 5) {
                $picked = json_decode((string) ($log->answer_text ?? ''), true);
                if (!is_array($picked)) {
                    $picked = [];
                }

                $pairs = [];
                foreach ($raw as $a) {
                    $parts = explode('|::|', (string) $a->answer_text);
                    if (count($parts) !== 2) {
                        continue;
                    }
                    $left  = trim($parts[0]);
                    $right = trim($parts[1]);
                    $mine  = trim((string) ($picked[$left] ?? ''));
                    $pairs[] = [
                        'left'       => $left,
                        'user'       => $mine,
                        'correct'    => $showCorrect ? $right : null,
                        'is_correct' => $showCorrect ? ($mine !== '' && $mine === $right) : null,
                    ];
                }

                $q['matching'] = $pairs;
                foreach ($pairs as $pair) {
                    if ($pair['user'] !== '') {
                        $q['user_answers'][] = ['answer_text' => $pair['left'] . ' → ' . $pair['user']];
                    }
                    if ($showCorrect) {
                        $q['correct_answers'][] = ['answer_text' => $pair['left'] . ' → ' . $pair['correct']];
                    }
                }
            } else {
                $userSel = [];
                $correctSet = [];
                foreach ($raw as $a) {
                    if ($showCorrect && (int) $a->is_correct === 1) {
                        $correctSet[] = ['answer_id' => (int) $a->answer_id, 'answer_text' => $a->answer_text];
                    }
                    if ((int) $a->is_selected === 1) {
                        $userSel[] = ['answer_id' => (int) $a->answer_id, 'answer_text' => $a->answer_text];
                    }
                }
                $q['user_answers'] = $userSel;
                $q['correct_answers'] = $correctSet;
            }
            $questions[] = $q;
        }

        return $this->protoResponse('StudentReviewResponse', [
            'status' => 'success',
            'test' => ['id' => (int) $test->id, 'name' => $test->name, 'max_score' => (float) ($test->max_score ?? 0)],
            'show_score' => (bool) $showScore,
            'show_correct' => (bool) $showCorrect,
            'allow_review' => (bool) $allowReview,
            'summary' => $summary,
            'questions' => $questions,
        ]);
    }
}