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
        'force_finish',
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
     * Statuses eligible for getActiveAttempt() lookups (active / paused / hard-locked).
     * Retired CREATED (0) is excluded so all active queries use [1, 2, 4] uniformly.
     *
     * @return list<int>
     */
    public static function activeQueryValues(): array
    {
        return [self::ACTIVE->value, self::PAUSED->value, self::LOCKED->value];
    }

    /**
     * Statuses eligible for student question interaction, autosave, and manual submit.
     *
     * @return list<int>
     */
    public static function workableRawValues(): array
    {
        return [self::ACTIVE->value];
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
        return [self::ACTIVE->value, self::PAUSED->value, self::LOCKED->value];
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
        return $this === self::ACTIVE;
    }

    public function canAutoSubmitOnCheat(): bool
    {
        return $this === self::ACTIVE;
    }

    public function canFinalizeOnExpiry(): bool
    {
        return $this === self::ACTIVE || $this === self::PAUSED || $this === self::LOCKED;
    }

    public function canCompleteViaScoring(): bool
    {
        return $this === self::ACTIVE || $this === self::PAUSED || $this === self::LOCKED;
    }

    public function blocksResumption(): bool
    {
        return $this === self::PAUSED || $this === self::LOCKED;
    }

    public static function messageForPauseReason(string $pauseReason, self $status): string
    {
        return match (self::normalizePauseReason($pauseReason)) {
            'proctor_eject'    => 'Ujian Anda dijeda sementara oleh pengawas. Hubungi pengawas.',
            'device_ban_eject' => 'Perangkat ini diblokir sementara atau ujian dijeda oleh pengawas. Hubungi pengawas.',
            'cheat_ban'        => 'Sesi ujian dikunci karena pelanggaran aturan ujian. Hubungi pengawas.',
            'account_ban'      => 'Akun atau sesi ujian Anda sedang dikunci oleh pengawas/admin. Hubungi pengawas.',
            default            => $status === self::LOCKED
                ? 'Sesi ujian dikunci karena pelanggaran atau tindakan pengawas. Hubungi pengawas.'
                : 'Ujian Anda dijeda sementara oleh pengawas. Hubungi pengawas.',
        };
    }

    /**
     * Resolves explicit pause reason for PAUSED (2) or LOCKED (4).
     * PAUSED (2) defaults to `proctor_eject` even if `cheat_strikes > 0`,
     * avoiding misclassifying manual proctor ejects as cheat bans.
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

        if ($resolved === self::PAUSED && $userIsActive) {
            return 'proctor_eject';
        }

        if ($resolved === self::LOCKED || !$userIsActive) {
            return $cheatStrikes > 0 ? 'cheat_ban' : 'account_ban';
        }

        return 'proctor_eject';
    }

    /**
     * Disambiguates PAUSED (2) / LOCKED (4), preferring persisted `pause_reason`.
     */
    public static function classifyPausedSemantics(
        int|string|null $status,
        bool $userIsActive,
        int $cheatStrikes = 0,
        ?string $storedPauseReason = null
    ): string {
        $resolved = self::fromRaw($status);

        if ($resolved === self::ACTIVE) {
            return 'active';
        }

        if ($resolved === self::CREATED) {
            return 'retired_created';
        }

        if ($resolved === self::PAUSED || $resolved === self::LOCKED) {
            $explicit = self::normalizePauseReason($storedPauseReason);
            if ($explicit !== 'none') {
                return $explicit;
            }

            if ($resolved === self::LOCKED || !$userIsActive) {
                return 'banned_locked';
            }

            return 'proctor_paused';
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

        if ($resolved === self::ACTIVE) {
            return ['status' => 'resume', 'message' => 'Anda punya pengerjaan yang belum selesai.'];
        }

        if ($resolved === self::PAUSED) {
            return ['status' => 'locked', 'message' => 'Ujian dijeda sementara oleh pengawas. Hubungi pengawas.'];
        }

        if ($resolved === self::LOCKED) {
            return ['status' => 'locked', 'message' => 'Sesi ujian dikunci karena pelanggaran atau tindakan pengawas. Hubungi pengawas.'];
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
