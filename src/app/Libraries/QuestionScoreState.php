<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Pure per-question evaluation state classifier across all 5 question types.
 * Distinguishes `pending` (answered with `score === null`) from `wrong`.
 */
final class QuestionScoreState
{
    public const STATES = ['unanswered', 'pending', 'correct', 'wrong'];

    public const TYPE_LABELS = [
        1 => 'Pilihan Ganda',
        2 => 'Pilihan Ganda Kompleks',
        3 => 'Essay',
        4 => 'Menjodohkan',
        5 => 'Benar/Salah',
    ];

    public static function questionTypeLabel(int $type): string
    {
        return self::TYPE_LABELS[$type] ?? 'Soal';
    }

    /**
     * @param iterable<object> $logAnswers Optional rows from `test_log_answers` for this log.
     */
    public static function hasStudentAnswer(object $log, iterable $logAnswers = []): bool
    {
        $type = (int) ($log->question_type ?? $log->type ?? 1);

        if ($type === 3) {
            return trim((string) ($log->answer_text ?? '')) !== '';
        }

        if ($type === 4 || $type === 5) {
            $trimmed = trim((string) ($log->answer_text ?? ''));
            if ($trimmed === '') {
                return false;
            }
            $decoded = json_decode($trimmed, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return self::containsNonEmptyValue($decoded);
            }

            return true;
        }

        foreach ($logAnswers as $answerRow) {
            if ((int) ($answerRow->is_selected ?? 0) === 1) {
                return true;
            }
        }

        if (!empty($log->selected_answer_id)) {
            return true;
        }

        if (isset($log->selected_answer_ids) && $log->selected_answer_ids !== null && $log->selected_answer_ids !== '') {
            $decodedIds = json_decode((string) $log->selected_answer_ids, true);
            if (is_array($decodedIds)) {
                return count($decodedIds) > 0;
            }

            return trim((string) $log->selected_answer_ids) !== '';
        }

        return false;
    }

    /**
     * @param iterable<object> $logAnswers Optional rows from `test_log_answers` for this log.
     */
    public static function classify(object $log, iterable $logAnswers = []): string
    {
        if (!self::hasStudentAnswer($log, $logAnswers)) {
            return 'unanswered';
        }

        if (!property_exists($log, 'score') || $log->score === null || $log->score === '') {
            return 'pending';
        }

        return ((float) $log->score) > 0.0 ? 'correct' : 'wrong';
    }

    /**
     * @param iterable<object>               $logs
     * @param array<int|string, list<object>> $answersByLogId
     * @return array{total: int, correct: int, wrong: int, pending: int, unanswered: int, needs_manual_grading: bool}
     */
    public static function summarize(iterable $logs, array $answersByLogId = []): array
    {
        $summary = [
            'total'                => 0,
            'correct'              => 0,
            'wrong'                => 0,
            'pending'              => 0,
            'unanswered'           => 0,
            'needs_manual_grading' => false,
        ];

        foreach ($logs as $log) {
            $summary['total']++;
            $logId      = $log->log_id ?? $log->id ?? null;
            $logAnswers = ($logId !== null && isset($answersByLogId[$logId])) ? $answersByLogId[$logId] : [];
            $state      = self::classify($log, $logAnswers);
            $summary[$state]++;
        }

        $summary['needs_manual_grading'] = $summary['pending'] > 0;

        return $summary;
    }

    /**
     * @param array<mixed> $values
     */
    private static function containsNonEmptyValue(array $values): bool
    {
        foreach ($values as $value) {
            if (is_array($value)) {
                if (self::containsNonEmptyValue($value)) {
                    return true;
                }
                continue;
            }
            if (trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
    }
}
