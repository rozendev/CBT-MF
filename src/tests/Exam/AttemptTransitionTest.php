<?php

declare(strict_types=1);

namespace Tests\Exam;

use App\Libraries\AttemptStatus;
use App\Libraries\AttemptTransition;
use PHPUnit\Framework\TestCase;

final class AttemptTransitionTest extends TestCase
{
    public function testRunInTransactionExecutesSideEffectsOnlyAfterSuccessfulCommit(): void
    {
        $events = [];
        $fakeDb = new class ($events, true) {
            public array $events;
            private bool $commitOk;
            public function __construct(array &$events, bool $commitOk)
            {
                $this->events   = &$events;
                $this->commitOk = $commitOk;
            }
            public function transStart(): void { $this->events[] = 'transStart'; }
            public function transComplete(): void { $this->events[] = 'transComplete'; }
            public function transStatus(): bool { return $this->commitOk; }
        };

        $resOk = AttemptTransition::runWithPostCommit(
            $fakeDb,
            function () use (&$events): array {
                $events[] = 'dbWrite';
                return ['attempt_ids' => [7]];
            },
            function (array $payload) use (&$events): void {
                $events[] = 'postCommit:' . implode(',', $payload['attempt_ids']);
            }
        );

        $this->assertTrue($resOk['ok']);
        $this->assertSame(['transStart', 'dbWrite', 'transComplete', 'postCommit:7'], $events);

        $failEvents = [];
        $failingDb  = new class ($failEvents, false) {
            public array $events;
            private bool $commitOk;
            public function __construct(array &$events, bool $commitOk)
            {
                $this->events   = &$events;
                $this->commitOk = $commitOk;
            }
            public function transStart(): void { $this->events[] = 'transStart'; }
            public function transComplete(): void { $this->events[] = 'transComplete'; }
            public function transStatus(): bool { return $this->commitOk; }
        };

        $resFail = AttemptTransition::runWithPostCommit(
            $failingDb,
            function () use (&$failEvents): array {
                $failEvents[] = 'dbWrite';
                return ['attempt_ids' => [7]];
            },
            function () use (&$failEvents): void {
                $failEvents[] = 'postCommitShouldNotRun';
            }
        );

        $this->assertFalse($resFail['ok']);
        $this->assertSame(['transStart', 'dbWrite', 'transComplete'], $failEvents);
    }

    public function testBuildStrikeResetUpdateUnlocksOnlyPausedAndLockedWhenUserActive(): void
    {
        $now = '2026-11-13 12:00:00';

        $pausedActiveUser = AttemptTransition::buildStrikeResetUpdate(AttemptStatus::PAUSED->value, true, $now, true);
        $this->assertSame(AttemptStatus::ACTIVE->value, $pausedActiveUser['status']);
        $this->assertSame(0, $pausedActiveUser['cheat_strikes']);
        $this->assertSame('none', $pausedActiveUser['pause_reason']);

        $lockedActiveUser = AttemptTransition::buildStrikeResetUpdate(AttemptStatus::LOCKED->value, true, $now, true);
        $this->assertSame(AttemptStatus::ACTIVE->value, $lockedActiveUser['status']);
        $this->assertSame(0, $lockedActiveUser['cheat_strikes']);
        $this->assertSame('none', $lockedActiveUser['pause_reason']);

        $lockedBannedUser = AttemptTransition::buildStrikeResetUpdate(AttemptStatus::LOCKED->value, false, $now, false);
        $this->assertArrayNotHasKey('status', $lockedBannedUser);
        $this->assertArrayNotHasKey('pause_reason', $lockedBannedUser);
        $this->assertSame(0, $lockedBannedUser['cheat_strikes']);

        $completedAttempt = AttemptTransition::buildStrikeResetUpdate(AttemptStatus::COMPLETED->value, true, $now, true);
        $this->assertArrayNotHasKey('status', $completedAttempt);
        $this->assertArrayNotHasKey('cheat_strikes', $completedAttempt);
    }
}
