<?php

namespace App\Libraries;

use App\Models\TestModel;
use App\Models\TestAttemptModel;
use App\Models\TestLogModel;

class ScoringEngine
{
    /**
     * Calculates and saves the score for a test attempt.
     * Implements optimistic locking and batch-updates logs.
     */
    public function calculateAndSaveScore(int $attemptId, string $completionReason = 'manual_submit')
    {
        $db = \Config\Database::connect();
        $testAttemptModel = new TestAttemptModel($db);
        $testModel = new TestModel($db);
        $testLogModel = new TestLogModel($db);
        $normalizedCompletion = AttemptStatus::normalizeCompletionReason($completionReason);
        if ($normalizedCompletion === 'none') {
            $normalizedCompletion = 'manual_submit';
        }

        if ($db->transDepth === 0) {
            $db->resetTransStatus();
        }
        if (!$db->transBegin()) {
            return false;
        }

        try {
            // Optimistic locking check: only score if attempt is in created/active/paused/locked state (0, 1, 2, 4)
            $completeUpdate = [
                'status'      => AttemptStatus::COMPLETED->value,
                'finished_at' => date('Y-m-d H:i:s'),
            ];
            if (AttemptReasonSchema::hasColumns($db)) {
                $completeUpdate['completion_reason'] = $normalizedCompletion;
                $completeUpdate['pause_reason']      = 'none';
            }

            $updated = $db->table('test_attempts')
                ->where('id', $attemptId)
                ->whereIn('status', AttemptStatus::scoringCompletableRawValues())
                ->update($completeUpdate);

            if ($updated === false || $db->affectedRows() == 0) {
                // Already scored, locked, or completed by another concurrent request
                $db->transRollback();
                return false;
            }

            $attempt = $testAttemptModel->find($attemptId);
            if (!$attempt) {
                throw new \RuntimeException("ScoringEngine: attempt {$attemptId} not found during scoring");
            }

            $test = $testModel->find($attempt->test_id);
            if (!$test) {
                throw new \RuntimeException("ScoringEngine: test {$attempt->test_id} not found for attempt {$attemptId}");
            }

            $effectiveTest = clone $test;
            if (property_exists($attempt, 'score_right') && $attempt->score_right !== null) {
                $effectiveTest->score_right = $attempt->score_right;
            }
            if (property_exists($attempt, 'score_wrong') && $attempt->score_wrong !== null) {
                $effectiveTest->score_wrong = $attempt->score_wrong;
            }
            if (property_exists($attempt, 'score_unanswered') && $attempt->score_unanswered !== null) {
                $effectiveTest->score_unanswered = $attempt->score_unanswered;
            }
            if (property_exists($attempt, 'max_score') && $attempt->max_score !== null) {
                $effectiveTest->max_score = $attempt->max_score;
            }

            $answerModeExpr = AttemptReasonSchema::hasLogAnswerModeColumn($db)
                ? "COALESCE(NULLIF(tl.answer_mode, ''), q.answer_mode, 'exact')"
                : "COALESCE(q.answer_mode, 'exact')";

            // Fetch all test logs for this attempt in a single query
            $sqlLogs = "
                SELECT tl.id as log_id, tl.question_id, tl.answer_text, tl.question_type,
                       {$answerModeExpr} AS answer_mode
                FROM test_logs tl
                LEFT JOIN questions q ON q.id = tl.question_id
                WHERE tl.test_attempt_id = ?
            ";
            $logs = $db->query($sqlLogs, [$attemptId])->getResult();

            // Pre-fetch all answers for the entire attempt in a single query (resolves N+1 queries)
            $sqlAnswers = "
                SELECT tla.*
                FROM test_log_answers tla
                JOIN test_logs tl ON tl.id = tla.test_log_id
                WHERE tl.test_attempt_id = ?
                ORDER BY tla.display_order ASC
            ";
            $rawAnswers = $db->query($sqlAnswers, [$attemptId])->getResult();

            $answersByLogId = [];
            foreach ($rawAnswers as $ans) {
                $answersByLogId[$ans->test_log_id][] = $ans;
            }

            $totalScorePoints = 0;
            $maxPossiblePoints = 0;
            $logsUpdateBatch = [];

            foreach ($logs as $log) {
                $questionScore = 0;
                $logAnswers = $answersByLogId[$log->log_id] ?? [];

                if ($log->question_type == 1) {
                    // Single Choice
                    $questionScore = $this->evaluateSingleChoice($logAnswers, $effectiveTest);
                    $maxPossiblePoints += $effectiveTest->score_right;

                } elseif ($log->question_type == 2) {
                    // Multiple Choice (Multiple Correct)
                    $questionScore = $this->evaluateMultipleChoice($logAnswers, $effectiveTest);
                    $maxPossiblePoints += $effectiveTest->score_right;

                } elseif ($log->question_type == 3) {
                    if ($log->answer_mode === 'manual' || !$this->hasUsableKey($logAnswers)) {
                        if (trim((string) ($log->answer_text ?? '')) === '') {
                            // Esai kosong langsung diberi skor tidak menjawab (bukan NULL),
                            // supaya tidak menggelembungkan nilai sementara.
                            $questionScore = (float) ($effectiveTest->score_unanswered ?? 0);
                            $maxPossiblePoints += $effectiveTest->score_right;
                            $logsUpdateBatch[] = ['id' => $log->log_id, 'score' => $questionScore];
                            $totalScorePoints += $questionScore;
                            continue;
                        }
                        // Esai berisi jawaban: menunggu koreksi guru (NULL).
                        $logsUpdateBatch[] = ['id' => $log->log_id, 'score' => null];
                        continue;
                    }

                    // Isian singkat: dicocokkan persis.
                    $questionScore = $this->evaluateEssay($logAnswers, $log->answer_text, $effectiveTest);
                    $maxPossiblePoints += $effectiveTest->score_right;

                } elseif ($log->question_type == 4 || $log->question_type == 5) {
                    // Menjodohkan (Matching) or Pilihan Ganda Kompleks (True/False)
                    $correctPairs = 0;
                    $totalPairs = 0;

                    $studentAnswers = [];
                    if ($log->answer_text) {
                        $studentAnswers = json_decode($log->answer_text, true) ?: [];
                    }

                    foreach ($logAnswers as $ans) {
                        $parts = explode('|::|', $ans->answer_text);
                        if (count($parts) >= 2) {
                            $left = $parts[0];
                            $right = $parts[1];
                            $totalPairs++;

                            if (isset($studentAnswers[$left]) && $studentAnswers[$left] === $right) {
                                $correctPairs++;
                            }
                        }
                    }

                    if ($totalPairs > 0) {
                        $questionScore = ($correctPairs / $totalPairs) * $effectiveTest->score_right;
                    } else {
                        $questionScore = 0;
                    }
                    $maxPossiblePoints += $effectiveTest->score_right;
                }

                // Collect score for batch update of test_logs
                $logsUpdateBatch[] = [
                    'id' => $log->log_id,
                    'score' => $questionScore,
                ];

                $totalScorePoints += $questionScore;
            }

            // Perform batch update to save question scores (highly optimized DB write)
            if (!empty($logsUpdateBatch)) {
                $batchOk = $testLogModel->updateBatch($logsUpdateBatch, 'id');
                if ($batchOk === false || $db->transStatus() === false) {
                    throw new \RuntimeException("ScoringEngine: failed to update test_logs batch for attempt {$attemptId}");
                }
            }

            // Calculate Final Scaled Score
            $finalScore = 0;
            if ($maxPossiblePoints > 0) {
                $finalScore = ($totalScorePoints / $maxPossiblePoints) * $effectiveTest->max_score;
            }

            if ($finalScore < 0) {
                $finalScore = 0;
            }

            // Update attempt record with score
            $attemptOk = $testAttemptModel->update($attemptId, [
                'score' => round($finalScore, 3),
            ]);
            if ($attemptOk === false || $db->transStatus() === false) {
                throw new \RuntimeException("ScoringEngine: failed to save score for attempt {$attemptId}");
            }

            if (!$db->transCommit()) {
                throw new \RuntimeException("ScoringEngine: commit failed for attempt {$attemptId}");
            }

            if ($db->transDepth === 0 && $normalizedCompletion !== 'auto_submit_cheat') {
                try {
                    $redis = RedisClient::getInstance();
                    if ($redis) {
                        $redis->publish('exam_events', json_encode([
                            'event'   => 'proctor_alert',
                            'test_id' => (int) $attempt->test_id,
                            'data'    => [
                                'event'             => 'student_finished',
                                'user_id'           => (int) $attempt->user_id,
                                'attempt_id'        => $attemptId,
                                'test_id'           => (int) $attempt->test_id,
                                'status'            => AttemptStatus::COMPLETED->value,
                                'completion_reason' => $normalizedCompletion,
                            ],
                        ], JSON_UNESCAPED_UNICODE));
                    }
                } catch (\Throwable $pubEx) {
                    log_message('warning', 'ScoringEngine student_finished publish failed: ' . $pubEx->getMessage());
                }
            }

            return true;
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'ScoringEngine::calculateAndSaveScore failed for attempt ' . $attemptId . ': ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Calculates the current score without saving to the database or finishing the attempt.
     */
    public function calculateScorePreview(int $attemptId)
    {
        $db = \Config\Database::connect();
        $testAttemptModel = new TestAttemptModel();
        $testModel = new TestModel();
        
        $attempt = $testAttemptModel->find($attemptId);
        if (!$attempt) return 0;

        $test = $testModel->find($attempt->test_id);
        if (!$test) return 0;

        $effectiveTest = clone $test;
        if (property_exists($attempt, 'score_right') && $attempt->score_right !== null) {
            $effectiveTest->score_right = $attempt->score_right;
        }
        if (property_exists($attempt, 'score_wrong') && $attempt->score_wrong !== null) {
            $effectiveTest->score_wrong = $attempt->score_wrong;
        }
        if (property_exists($attempt, 'score_unanswered') && $attempt->score_unanswered !== null) {
            $effectiveTest->score_unanswered = $attempt->score_unanswered;
        }
        if (property_exists($attempt, 'max_score') && $attempt->max_score !== null) {
            $effectiveTest->max_score = $attempt->max_score;
        }

        $answerModeExpr = AttemptReasonSchema::hasLogAnswerModeColumn($db)
            ? "COALESCE(NULLIF(tl.answer_mode, ''), q.answer_mode, 'exact')"
            : "COALESCE(q.answer_mode, 'exact')";

        $sqlLogs = "
            SELECT tl.id as log_id, tl.question_id, tl.answer_text, tl.question_type,
                   {$answerModeExpr} AS answer_mode
            FROM test_logs tl
            LEFT JOIN questions q ON q.id = tl.question_id
            WHERE tl.test_attempt_id = ?
        ";
        $logs = $db->query($sqlLogs, [$attemptId])->getResult();

        // Pre-fetch all answers for the entire attempt in a single query (resolves N+1 queries)
        $sqlAnswers = "
            SELECT tla.*
            FROM test_log_answers tla
            JOIN test_logs tl ON tl.id = tla.test_log_id
            WHERE tl.test_attempt_id = ?
            ORDER BY tla.display_order ASC
        ";
        $rawAnswers = $db->query($sqlAnswers, [$attemptId])->getResult();

        $answersByLogId = [];
        foreach ($rawAnswers as $ans) {
            $answersByLogId[$ans->test_log_id][] = $ans;
        }

        $totalScorePoints = 0;
        $maxPossiblePoints = 0;

        foreach ($logs as $log) {
            $questionScore = 0;
            $logAnswers = $answersByLogId[$log->log_id] ?? [];

            if ($log->question_type == 1) {
                $questionScore = $this->evaluateSingleChoice($logAnswers, $effectiveTest);
                $maxPossiblePoints += $effectiveTest->score_right;
                
            } elseif ($log->question_type == 2) {
                $questionScore = $this->evaluateMultipleChoice($logAnswers, $effectiveTest);
                $maxPossiblePoints += $effectiveTest->score_right;

            } elseif ($log->question_type == 3) {
                if ($log->answer_mode === 'manual' || !$this->hasUsableKey($logAnswers)) {
                    if (trim((string) ($log->answer_text ?? '')) === '') {
                        $questionScore = (float) ($effectiveTest->score_unanswered ?? 0);
                        $maxPossiblePoints += $effectiveTest->score_right;
                        $totalScorePoints += $questionScore;
                    }
                    continue; // Esai berisi jawaban menunggu koreksi guru.
                }
                $questionScore = $this->evaluateEssay($logAnswers, $log->answer_text, $effectiveTest);
                $maxPossiblePoints += $effectiveTest->score_right;

            } elseif ($log->question_type == 4 || $log->question_type == 5) {
                $correctPairs = 0;
                $totalPairs = 0;
                
                $studentAnswers = [];
                if ($log->answer_text) {
                    $studentAnswers = json_decode($log->answer_text, true) ?: [];
                }

                foreach ($logAnswers as $ans) {
                    $parts = explode('|::|', $ans->answer_text);
                    if (count($parts) >= 2) {
                        $left = $parts[0];
                        $right = $parts[1];
                        $totalPairs++;
                        if (isset($studentAnswers[$left]) && $studentAnswers[$left] === $right) {
                            $correctPairs++;
                        }
                    }
                }
                
                if ($totalPairs > 0) {
                    $questionScore = ($correctPairs / $totalPairs) * $effectiveTest->score_right;
                }
                $maxPossiblePoints += $effectiveTest->score_right;
            }
            $totalScorePoints += $questionScore;
        }

        $finalScore = 0;
        if ($maxPossiblePoints > 0) {
            $finalScore = ($totalScorePoints / $maxPossiblePoints) * $effectiveTest->max_score;
        }

        if ($finalScore < 0) $finalScore = 0;

        return round($finalScore, 3);
    }

    /**
     * Evaluate single choice.
     */
    private function evaluateSingleChoice(array $answers, $test)
    {
        $answered = false;
        foreach ($answers as $ans) {
            if ($ans->is_selected == 1) {
                $answered = true;
                if ($ans->is_correct == 1) {
                    return $test->score_right;
                }
            }
        }
        return $answered ? $test->score_wrong : $test->score_unanswered;
    }

    /**
     * Evaluate multiple choice.
     */
    private function evaluateMultipleChoice(array $answers, $test)
    {
        $totalCorrectOptions = 0;
        $totalSelected = 0;
        $selectedCorrect = 0;
        $selectedWrong = 0;

        foreach ($answers as $ans) {
            if ($ans->is_correct == 1) $totalCorrectOptions++;
            
            if ($ans->is_selected == 1) {
                $totalSelected++;
                if ($ans->is_correct == 1) {
                    $selectedCorrect++;
                } else {
                    $selectedWrong++;
                }
            }
        }

        if ($totalSelected == 0) {
            return $test->score_unanswered;
        }

        if (!$test->mcma_partial_score) {
            if ($selectedCorrect == $totalCorrectOptions && $selectedWrong == 0) {
                return $test->score_right;
            } else {
                return $test->score_wrong;
            }
        }

        if ($totalCorrectOptions > 0) {
            $scorePerCorrect = $test->score_right / $totalCorrectOptions;
            $points = ($selectedCorrect * $scorePerCorrect) - ($selectedWrong * $scorePerCorrect);
            
            if ($points < $test->score_wrong) {
                $points = $test->score_wrong;
            }
            return $points;
        }

        return $test->score_wrong;
    }

    /**
     * Kunci jawaban tipe 3 layak dinilai mesin hanya bila benar-benar berisi.
     * Dua jejak data harus tertangani: form manual tidak menyimpan baris
     * jawaban sama sekali (reset() == false), impor Word menyimpan baris
     * ber-teks kosong (trim()). `exact` tanpa kunci adalah keadaan yang tidak
     * masuk akal — mesin diminta mencocokkan persis dengan "tidak ada apa-apa".
     */
    private function hasUsableKey(array $answers): bool
    {
        $key = reset($answers);

        return $key && trim((string) ($key->answer_text ?? '')) !== '';
    }

    /**
     * Evaluate essay.
     */
    private function evaluateEssay(array $answers, $studentAnswer, $test)
    {
        if (empty(trim($studentAnswer ?? ''))) return 0;
        
        $correctAnswer = reset($answers);
        if (!$correctAnswer || empty(trim($correctAnswer->answer_text ?? ''))) return 0;

        $correctStr = preg_replace('/\s+/u', ' ', strtolower(trim(html_entity_decode($correctAnswer->answer_text ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
        $studentStr = preg_replace('/\s+/u', ' ', strtolower(trim(html_entity_decode($studentAnswer ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'))));

        return ($correctStr === $studentStr) ? $test->score_right : 0;
    }
}
