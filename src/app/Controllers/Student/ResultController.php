<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Models\TestModel;
use App\Models\TestAttemptModel;
use App\Libraries\ExamVisibility;

class ResultController extends BaseController
{
    protected TestModel $testModel;
    protected TestAttemptModel $attemptModel;

    public function __construct()
    {
        $this->testModel = new TestModel();
        $this->attemptModel = new TestAttemptModel();
    }

    /**
     * @return array{show_score: bool, show_correct: bool, allow_review: bool}
     */
    private function visibilityGlobals(): array
    {
        return ExamVisibility::globals();
    }

    public function view($testId)
    {
        $userId = session('user_id');
        $test = $this->testModel->find($testId);

        if (!$test) {
            return redirect()->to('/student/dashboard')->with('error', 'Ujian tidak ditemukan.');
        }

        $attempt = $this->attemptModel->where('test_id', $testId)
                                      ->where('user_id', $userId)
                                      ->orderBy('id', 'DESC')
                                      ->first();

        if (!$attempt) {
            return redirect()->to('/student/dashboard')->with('error', 'Anda belum mengerjakan ujian ini.');
        }

        $attemptStatus = \App\Libraries\AttemptStatus::fromRaw($attempt->status);
        if ($attemptStatus !== \App\Libraries\AttemptStatus::COMPLETED) {
            if ($attemptStatus && $attemptStatus->blocksResumption()) {
                return redirect()->to('/student/dashboard')->with('error', 'Ujian ini sedang dikunci oleh pengawas.');
            }
            return redirect()->to('/student/exam/take/' . $testId)->with('info', 'Ujian ini belum selesai.');
        }

        $globals     = $this->visibilityGlobals();
        $visibility  = ExamVisibility::resolveTest($test, $globals);
        $showScore   = $visibility['show_score'];
        $showCorrect = $visibility['show_correct'];
        $allowReview = $visibility['allow_review'];

        $totalQuestions  = 0;
        $correctCount    = 0;
        $wrongCount      = 0;
        $pendingCount    = 0;
        $unansweredCount = 0;

        if ($showScore) {
            $db = \Config\Database::connect();
            $logs = $db->table('test_logs')
                        ->where('test_attempt_id', $attempt->id)
                        ->get()->getResult();
            $answersByLogId = [];
            $logIds = array_map(static fn (object $row): int => (int) $row->id, $logs);
            if (!empty($logIds)) {
                $rawAnswers = $db->table('test_log_answers')
                    ->select('test_log_id, is_selected')
                    ->whereIn('test_log_id', $logIds)
                    ->get()->getResult();
                foreach ($rawAnswers as $ansRow) {
                    $answersByLogId[$ansRow->test_log_id][] = $ansRow;
                }
            }

            $summary         = \App\Libraries\QuestionScoreState::summarize($logs, $answersByLogId);
            $totalQuestions  = $summary['total'];
            $correctCount    = $summary['correct'];
            $wrongCount      = $summary['wrong'];
            $pendingCount    = $summary['pending'];
            $unansweredCount = $summary['unanswered'];
        }

        $passingScore = $test->passing_score ?: 0;
        $score = $attempt->score ?? 0;
        $isPassed = $score >= $passingScore;

        return view('student/exam/result', [
            'test'            => $test,
            'attempt'         => $attempt,
            'showScore'       => $showScore,
            'showCorrect'     => $showCorrect,
            'allowReview'     => $allowReview,
            'totalQuestions'  => $totalQuestions,
            'correctCount'    => $correctCount,
            'wrongCount'      => $wrongCount,
            'pendingCount'    => $pendingCount,
            'unansweredCount' => $unansweredCount,
            'passingScore'    => $passingScore,
            'isPassed'        => $isPassed,
        ]);
    }

    public function review($testId)
    {
        $userId = session('user_id');
        $test = $this->testModel->find($testId);

        if (!$test) {
            return redirect()->to('/student/dashboard')->with('error', 'Ujian tidak ditemukan.');
        }

        $globals     = $this->visibilityGlobals();
        $visibility  = ExamVisibility::resolveTest($test, $globals);
        $allowReview = $visibility['allow_review'];
        if (!$allowReview) {
            return redirect()->to('/student/results/view/' . $testId)->with('error', 'Review tidak diizinkan untuk ujian ini.');
        }

        $showScore   = $visibility['show_score'];
        $showCorrect = $visibility['show_correct'];

        $attempt = $this->attemptModel->where('test_id', $testId)
                                      ->where('user_id', $userId)
                                      ->where('status', \App\Libraries\AttemptStatus::COMPLETED->value)
                                      ->orderBy('id', 'DESC')
                                      ->first();

        if (!$attempt) {
            return redirect()->to('/student/dashboard')->with('error', 'Anda belum menyelesaikan ujian ini.');
        }

        $db = \Config\Database::connect();
        $sql = "
            SELECT tl.*, tl.id as log_id
            FROM test_logs tl
            WHERE tl.test_attempt_id = ?
            ORDER BY tl.display_order ASC
        ";
        $logs = \App\Libraries\SnapshotHydrator::hydrateTestLogs($db, $db->query($sql, [$attempt->id])->getResult());

        $logIds = array_column($logs, 'log_id');
        $answers = [];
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

        return view('student/exam/review', [
            'test'        => $test,
            'attempt'     => $attempt,
            'logs'        => $logs,
            'answers'     => $answers,
            'showScore'   => $showScore,
            'showCorrect' => $showCorrect,
        ]);
    }
}
