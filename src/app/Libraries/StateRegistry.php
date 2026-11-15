<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Declarative machine-readable registry of Subproject-1 state machines.
 * Enables DX introspection (`php spark states:check`), CI contract checks, and AX queries.
 */
final class StateRegistry
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'attempt_lifecycle' => [
                'table'  => 'test_attempts',
                'column' => 'status',
                'states' => [
                    'created' => [
                        'code'        => 0,
                        'workable'    => true,
                        'terminal'    => false,
                        'description' => 'Attempt initialized before first autosave or take interaction.',
                    ],
                    'active' => [
                        'code'        => 1,
                        'workable'    => true,
                        'terminal'    => false,
                        'description' => 'Student actively taking the exam.',
                    ],
                    'paused' => [
                        'code'        => 2,
                        'workable'    => false,
                        'terminal'    => false,
                        'description' => 'Overloaded lock/pause state disambiguated by users.is_active and test_attempts.cheat_strikes.',
                    ],
                    'completed' => [
                        'code'        => 3,
                        'workable'    => false,
                        'terminal'    => true,
                        'description' => 'Submitted and scored attempt.',
                    ],
                    'locked' => [
                        'code'        => 4,
                        'workable'    => false,
                        'terminal'    => true,
                        'description' => 'Hard-locked session blocked from resumption.',
                    ],
                ],
                'transitions' => [
                    ['from' => 'created', 'to' => 'active',    'trigger' => 'student_take_or_autosave', 'actor' => 'student'],
                    ['from' => 'active',  'to' => 'paused',    'trigger' => 'cheat_lock_or_proctor_eject', 'actor' => 'system_or_proctor'],
                    ['from' => 'created', 'to' => 'paused',    'trigger' => 'cheat_lock_or_proctor_ban', 'actor' => 'system_or_proctor'],
                    ['from' => 'paused',  'to' => 'active',    'trigger' => 'proctor_release', 'actor' => 'proctor'],
                    ['from' => 'created', 'to' => 'completed', 'trigger' => 'manual_finish_or_cheat_autosubmit', 'actor' => 'student_or_system'],
                    ['from' => 'active',  'to' => 'completed', 'trigger' => 'finish_autosubmit_or_expiry_finalize', 'actor' => 'student_or_cron'],
                    ['from' => 'paused',  'to' => 'completed', 'trigger' => 'expiry_finalize_only', 'actor' => 'cron'],
                    ['from' => 'paused',  'to' => 'locked',    'trigger' => 'administrative_hard_lock', 'actor' => 'proctor'],
                    ['from' => 'active',  'to' => 'locked',    'trigger' => 'administrative_hard_lock', 'actor' => 'proctor'],
                ],
                'paused_semantics' => [
                    'banned_locked'  => 'status=2 AND users.is_active=0',
                    'cheat_paused'   => 'status=2 AND users.is_active=1 AND test_attempts.cheat_strikes>0',
                    'proctor_paused' => 'status=2 AND users.is_active=1 AND test_attempts.cheat_strikes=0',
                ],
            ],
            'question_score_state' => [
                'table'  => 'test_logs',
                'column' => 'score + answer fields',
                'states' => [
                    'unanswered' => ['description' => 'No non-blank answer across types 1..5.'],
                    'pending'    => ['description' => 'Non-blank answer exists and score IS NULL (awaiting manual grading).'],
                    'correct'    => ['description' => 'score > 0.'],
                    'wrong'      => ['description' => 'Non-blank answer exists and score <= 0.'],
                ],
                'transitions' => [
                    ['from' => 'unanswered', 'to' => 'pending', 'trigger' => 'autosubmit_essay_or_unkeyed_type', 'actor' => 'scorer'],
                    ['from' => 'unanswered', 'to' => 'correct', 'trigger' => 'objective_grading_positive', 'actor' => 'scorer'],
                    ['from' => 'unanswered', 'to' => 'wrong',   'trigger' => 'objective_grading_zero', 'actor' => 'scorer'],
                    ['from' => 'pending',    'to' => 'correct', 'trigger' => 'manual_grade_positive', 'actor' => 'proctor'],
                    ['from' => 'pending',    'to' => 'wrong',   'trigger' => 'manual_grade_zero', 'actor' => 'proctor'],
                ],
            ],
            'test_visibility_policy' => [
                'table'    => 'tests + settings',
                'defaults' => [
                    'show_score_after_exam' => ExamVisibility::DEFAULT_SHOW_SCORE,
                    'show_correct_answers'  => ExamVisibility::DEFAULT_SHOW_CORRECT,
                    'allow_review'          => ExamVisibility::DEFAULT_ALLOW_REVIEW,
                ],
                'states' => [
                    'inherit_global' => ['db_value' => null],
                    'forced_hidden'  => ['db_value' => 0],
                    'forced_visible' => ['db_value' => 1],
                ],
                'transitions' => [
                    ['from' => 'inherit_global', 'to' => 'forced_hidden',  'trigger' => 'test_override_0', 'actor' => 'admin'],
                    ['from' => 'inherit_global', 'to' => 'forced_visible', 'trigger' => 'test_override_1', 'actor' => 'admin'],
                    ['from' => 'forced_hidden',  'to' => 'inherit_global', 'trigger' => 'test_reset_null', 'actor' => 'admin'],
                    ['from' => 'forced_visible', 'to' => 'inherit_global', 'trigger' => 'test_reset_null', 'actor' => 'admin'],
                ],
            ],
            'cheat_enforcement_mode' => [
                'table'  => 'tests',
                'states' => [
                    'disabled'     => ['priority' => 4, 'description' => 'anti_cheat_enabled=0 and auto_submit_on_cheat=0 -> action none'],
                    'auto_submit'  => ['priority' => 1, 'description' => 'auto_submit_on_cheat=1 -> scores and completes attempt without ban'],
                    'force_logout' => ['priority' => 2, 'description' => 'anti_cheat_enabled=1 and force_logout=1 -> immediate lock+ban'],
                    'strike_quota' => ['priority' => 3, 'description' => 'anti_cheat_enabled=1 -> suspend under max_violations, ban at limit'],
                ],
                'transitions' => [
                    ['from' => 'strike_quota', 'to' => 'auto_submit',  'trigger' => 'enable_auto_submit_on_cheat', 'actor' => 'admin'],
                    ['from' => 'auto_submit',  'to' => 'strike_quota', 'trigger' => 'disable_auto_submit_on_cheat', 'actor' => 'admin'],
                    ['from' => 'strike_quota', 'to' => 'force_logout', 'trigger' => 'enable_force_logout', 'actor' => 'admin'],
                    ['from' => 'force_logout', 'to' => 'strike_quota', 'trigger' => 'disable_force_logout', 'actor' => 'admin'],
                    ['from' => 'strike_quota', 'to' => 'disabled',     'trigger' => 'disable_anti_cheat', 'actor' => 'admin'],
                    ['from' => 'disabled',     'to' => 'strike_quota', 'trigger' => 'enable_anti_cheat', 'actor' => 'admin'],
                ],
            ],
        ];
    }

    /**
     * @return array{ok: bool, errors: list<string>}
     */
    public static function verifyConsistency(): array
    {
        $errors = [];
        $defs   = self::definitions();

        $expectedAttempts = AttemptStatus::valuesMap();
        $declaredAttempts = [];
        foreach ($defs['attempt_lifecycle']['states'] as $key => $meta) {
            $declaredAttempts[$key] = $meta['code'] ?? null;
        }
        if ($declaredAttempts !== $expectedAttempts) {
            $errors[] = 'attempt_lifecycle states diverge from AttemptStatus enum values';
        }

        $statusCodes = FrontendConfig::statusCodes();
        if (($statusCodes['banned'] ?? null) !== AttemptStatus::PAUSED->value) {
            $errors[] = 'FrontendConfig banned status code diverges from AttemptStatus::PAUSED';
        }
        if (($statusCodes['finished'] ?? null) !== AttemptStatus::COMPLETED->value) {
            $errors[] = 'FrontendConfig finished status code diverges from AttemptStatus::COMPLETED';
        }

        if (array_keys($defs['question_score_state']['states']) !== QuestionScoreState::STATES) {
            $errors[] = 'question_score_state keys diverge from QuestionScoreState::STATES';
        }

        foreach ($defs as $machineName => $machine) {
            $stateNames = array_keys($machine['states'] ?? []);
            foreach ($machine['transitions'] ?? [] as $edge) {
                if (!in_array($edge['from'] ?? null, $stateNames, true)) {
                    $errors[] = "{$machineName}: unknown from-state '{$edge['from']}'";
                }
                if (!in_array($edge['to'] ?? null, $stateNames, true)) {
                    $errors[] = "{$machineName}: unknown to-state '{$edge['to']}'";
                }
            }
        }

        return [
            'ok'     => $errors === [],
            'errors' => $errors,
        ];
    }

    /**
     * @return array{consistency: array{ok: bool, errors: list<string>}, machines: array<string, array<string, mixed>>}
     */
    public static function toArray(): array
    {
        return [
            'consistency' => self::verifyConsistency(),
            'machines'    => self::definitions(),
        ];
    }
}
