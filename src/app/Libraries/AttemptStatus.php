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
     * Statuses eligible for getActiveAttempt() lookups (uncompleted / possibly paused).
     *
     * @return list<int>
     */
    public static function activeQueryValues(): array
    {
        return [self::CREATED->value, self::ACTIVE->value, self::PAUSED->value];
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
        return [self::ACTIVE->value, self::PAUSED->value];
    }

    /**
     * Statuses allowed to transition to COMPLETED inside ScoringEngine CAS guard.
     *
     * @return list<int>
     */
    public static function scoringCompletableRawValues(): array
    {
        return [self::CREATED->value, self::ACTIVE->value, self::PAUSED->value];
    }

    /**
     * Statuses treated as prior finished/locked attempts on retake creation.
     *
     * @return list<int>
     */
    public static function terminatedOrCompletedRawValues(): array
    {
        return [self::COMPLETED->value, self::LOCKED->value];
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
        return $this === self::ACTIVE || $this === self::PAUSED;
    }

    public function canCompleteViaScoring(): bool
    {
        return $this === self::CREATED || $this === self::ACTIVE || $this === self::PAUSED;
    }

    public function blocksResumption(): bool
    {
        return $this === self::PAUSED || $this === self::LOCKED;
    }

    /**
     * Disambiguates overloaded `status = 2` from persisted columns without schema changes.
     */
    public static function classifyPausedSemantics(
        int|string|null $status,
        bool $userIsActive,
        int $cheatStrikes = 0
    ): string {
        $resolved = self::fromRaw($status);

        if ($resolved === self::CREATED || $resolved === self::ACTIVE) {
            return 'active';
        }

        if ($resolved === self::PAUSED) {
            if (!$userIsActive) {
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
