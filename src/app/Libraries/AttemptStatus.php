<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Pure domain state model for `test_attempts.status` (`0..4`).
 * Keeps existing MariaDB integer codes unchanged while centralizing guards,
 * availability resolution, and disambiguation of overloaded `status = 2`.
 */
enum AttemptStatus: int
{
    case CREATED   = 0;
    case ACTIVE    = 1;
    case PAUSED    = 2;
    case COMPLETED = 3;
    case LOCKED    = 4;

    public const PAUSE_REASONS = [
        'none',
        'cheat_ban',
        'account_ban',
        'proctor_eject',
        'device_ban_eject',
    ];

    public const COMPLETION_REASONS = [
        'none',
        'manual_submit',
        'auto_submit_cheat',
        'expiry_cron',
    ];

    public static function normalizePauseReason(?string $reason): string
    {
        $val = strtolower(trim((string) $reason));
        return in_array($val, self::PAUSE_REASONS, true) ? $val : 'none';
    }

    public static function normalizeCompletionReason(?string $reason): string
    {
        $val = strtolower(trim((string) $reason));
        return in_array($val, self::COMPLETION_REASONS, true) ? $val : 'none';
    }

    public static function fromRaw(int|string|null $status): ?self
    {
        if ($status === null || $status === '') {
            return null;
        }

        if (!is_numeric($status)) {
            return null;
        }

        return self::tryFrom((int) $status);
    }

    /**
     * @return array<string, int>
     */
    public static function valuesMap(): array
    {
        return [
            'created'   => self::CREATED->value,
            'active'    => self::ACTIVE->value,
            'paused'    => self::PAUSED->value,
            'completed' => self::COMPLETED->value,
            'locked'    => self::LOCKED->value,
        ];
    }

    /**
     * Statuses eligible for getActiveAttempt() lookups (uncompleted / paused / hard-locked).
     *
     * @return list<int>
     */
    public static function activeQueryValues(): array
    {
        return [self::CREATED->value, self::ACTIVE->value, self::PAUSED->value, self::LOCKED->value];
    }

    /**
     * Statuses eligible for student question interaction, autosave, and manual submit.
     *
     * @return list<int>
     */
    public static function workableRawValues(): array
    {
        return [self::CREATED->value, self::ACTIVE->value];
    }

    /**
     * Statuses finalized by the expiry cron command (`FinalizeExams`).
     *
     * @return list<int>
     */
    public static function expirySweepRawValues(): array
    {
        return [self::ACTIVE->value, self::PAUSED->value, self::LOCKED->value];
    }

    /**
     * Statuses allowed to transition to COMPLETED inside ScoringEngine CAS guard.
     *
     * @return list<int>
     */
    public static function scoringCompletableRawValues(): array
    {
        return [self::CREATED->value, self::ACTIVE->value, self::PAUSED->value, self::LOCKED->value];
    }

    /**
     * Statuses treated as prior finished attempts on retake creation.
     *
     * @return list<int>
     */
    public static function terminatedOrCompletedRawValues(): array
    {
        return [self::COMPLETED->value];
    }

    /**
     * Statuses reported as ejected/locked on ExamStatusController polling.
     *
     * @return list<int>
     */
    public static function pausedOrLockedRawValues(): array
    {
        return [self::PAUSED->value, self::LOCKED->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::CREATED   => 'created',
            self::ACTIVE    => 'active',
            self::PAUSED    => 'paused',
            self::COMPLETED => 'completed',
            self::LOCKED    => 'locked',
        };
    }

    public function canAcceptWork(): bool
    {
        return $this === self::CREATED || $this === self::ACTIVE;
    }

    public function canAutoSubmitOnCheat(): bool
    {
        return $this === self::CREATED || $this === self::ACTIVE;
    }

    public function canFinalizeOnExpiry(): bool
    {
        return $this === self::ACTIVE || $this === self::PAUSED || $this === self::LOCKED;
    }

    public function canCompleteViaScoring(): bool
    {
        return $this === self::CREATED || $this === self::ACTIVE || $this === self::PAUSED || $this === self::LOCKED;
    }

    public function blocksResumption(): bool
    {
        return $this === self::PAUSED || $this === self::LOCKED;
    }

    /**
     * Resolves explicit pause reason for PAUSED (2) or LOCKED (4), falling back
     * deterministically for legacy rows where `pause_reason` is 'none'.
     */
    public static function resolveEffectivePauseReason(
        int|string|null $status,
        bool $userIsActive,
        int $cheatStrikes = 0,
        ?string $storedPauseReason = null
    ): string {
        $resolved = self::fromRaw($status);
        if ($resolved !== self::PAUSED && $resolved !== self::LOCKED) {
            return 'none';
        }

        $normalized = self::normalizePauseReason($storedPauseReason);
        if ($normalized !== 'none') {
            return $normalized;
        }

        if ($resolved === self::LOCKED || !$userIsActive) {
            return $cheatStrikes > 0 ? 'cheat_ban' : 'account_ban';
        }

        return $cheatStrikes > 0 ? 'cheat_ban' : 'proctor_eject';
    }

    /**
     * Disambiguates PAUSED (2) / LOCKED (4), preferring persisted `pause_reason`
     * when available and falling back to legacy heuristics when absent.
     */
    public static function classifyPausedSemantics(
        int|string|null $status,
        bool $userIsActive,
        int $cheatStrikes = 0,
        ?string $storedPauseReason = null
    ): string {
        $resolved = self::fromRaw($status);

        if ($resolved === self::CREATED || $resolved === self::ACTIVE) {
            return 'active';
        }

        if ($resolved === self::PAUSED || $resolved === self::LOCKED) {
            $explicit = self::normalizePauseReason($storedPauseReason);
            if ($explicit !== 'none') {
                return $explicit;
            }

            if ($resolved === self::LOCKED || !$userIsActive) {
                return 'banned_locked';
            }

            return $cheatStrikes > 0 ? 'cheat_paused' : 'proctor_paused';
        }

        return 'terminal';
    }

    /**
     * Unified student availability resolver for dashboard and API cards.
     * Preserves existing API wire keys (`open|resume|locked|done|not_yet|closed`).
     *
     * @return array{status: string, message: string}
     */
    public static function resolveStudentAvailability(
        object $test,
        int|string|null $attemptStatus,
        ?int $nowTs = null
    ): array {
        $resolved = self::fromRaw($attemptStatus);

        if ($resolved === self::CREATED || $resolved === self::ACTIVE) {
            return ['status' => 'resume', 'message' => 'Anda punya pengerjaan yang belum selesai.'];
        }

        if ($resolved === self::PAUSED) {
            return ['status' => 'locked', 'message' => 'Ujian dikunci karena pelanggaran. Hubungi pengawas.'];
        }

        if ($resolved === self::LOCKED) {
            return ['status' => 'locked', 'message' => 'Sesi ujian dikunci oleh pengawas. Hubungi pengawas.'];
        }

        if ($resolved === self::COMPLETED && empty($test->is_repeatable)) {
            return ['status' => 'done', 'message' => 'Ujian ini sudah Anda kerjakan.'];
        }

        $now = $nowTs ?? time();
        if (!empty($test->begin_time) && $now < strtotime((string) $test->begin_time)) {
            return ['status' => 'not_yet', 'message' => 'Ujian belum dibuka.'];
        }
        if (!empty($test->end_time) && $now > strtotime((string) $test->end_time)) {
            return ['status' => 'closed', 'message' => 'Waktu ujian sudah berakhir.'];
        }

        return ['status' => 'open', 'message' => ''];
    }
}
