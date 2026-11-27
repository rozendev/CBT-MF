<?php

declare(strict_types=1);

namespace Tests\Exam;

use App\Libraries\AttemptStatus;
use PHPUnit\Framework\TestCase;

final class AttemptStatusTest extends TestCase
{
    public function testEnumValuesPreserveDatabaseIntegers(): void
    {
        $this->assertSame(0, AttemptStatus::CREATED->value);
        $this->assertSame(1, AttemptStatus::ACTIVE->value);
        $this->assertSame(2, AttemptStatus::PAUSED->value);
        $this->assertSame(3, AttemptStatus::COMPLETED->value);
        $this->assertSame(4, AttemptStatus::LOCKED->value);

        $this->assertSame(AttemptStatus::PAUSED, AttemptStatus::fromRaw('2'));
        $this->assertSame(AttemptStatus::LOCKED, AttemptStatus::fromRaw(4));
        $this->assertNull(AttemptStatus::fromRaw(null));
        $this->assertNull(AttemptStatus::fromRaw(''));
        $this->assertNull(AttemptStatus::fromRaw(99));
    }

    public function testWorkAndTransitionPredicatesRejectLockedAndCompletedAttempts(): void
    {
        $this->assertFalse(AttemptStatus::CREATED->canAcceptWork());
        $this->assertTrue(AttemptStatus::ACTIVE->canAcceptWork());
        $this->assertFalse(AttemptStatus::PAUSED->canAcceptWork());
        $this->assertFalse(AttemptStatus::COMPLETED->canAcceptWork());
        $this->assertFalse(AttemptStatus::LOCKED->canAcceptWork());

        $this->assertFalse(AttemptStatus::CREATED->canAutoSubmitOnCheat());
        $this->assertTrue(AttemptStatus::ACTIVE->canAutoSubmitOnCheat());
        $this->assertFalse(AttemptStatus::PAUSED->canAutoSubmitOnCheat());
        $this->assertFalse(AttemptStatus::COMPLETED->canAutoSubmitOnCheat());
        $this->assertFalse(AttemptStatus::LOCKED->canAutoSubmitOnCheat());

        $this->assertFalse(AttemptStatus::CREATED->canFinalizeOnExpiry());
        $this->assertTrue(AttemptStatus::ACTIVE->canFinalizeOnExpiry());
        $this->assertTrue(AttemptStatus::PAUSED->canFinalizeOnExpiry());
        $this->assertFalse(AttemptStatus::COMPLETED->canFinalizeOnExpiry());
        $this->assertTrue(AttemptStatus::LOCKED->canFinalizeOnExpiry());

        $this->assertFalse(AttemptStatus::ACTIVE->blocksResumption());
        $this->assertTrue(AttemptStatus::PAUSED->blocksResumption());
        $this->assertTrue(AttemptStatus::LOCKED->blocksResumption());

        $this->assertSame([2, 4], AttemptStatus::pausedOrLockedRawValues());
        $this->assertSame([1, 2, 4], AttemptStatus::expirySweepRawValues());
        $this->assertSame([1, 2, 4], AttemptStatus::activeQueryValues());
        $this->assertSame([1], AttemptStatus::workableRawValues());
    }

    public function testClassifyPausedSemanticsDistinguishesProctorPauseCheatPauseAndBanLock(): void
    {
        $this->assertSame('retired_created', AttemptStatus::classifyPausedSemantics(0, true, 0));
        $this->assertSame('active', AttemptStatus::classifyPausedSemantics(1, true, 1));
        $this->assertSame('banned_locked', AttemptStatus::classifyPausedSemantics(2, false, 0));
        $this->assertSame('banned_locked', AttemptStatus::classifyPausedSemantics(2, false, 3));
        $this->assertSame('banned_locked', AttemptStatus::classifyPausedSemantics(4, true, 0));
        $this->assertSame('proctor_paused', AttemptStatus::classifyPausedSemantics(2, true, 2));
        $this->assertSame('proctor_paused', AttemptStatus::classifyPausedSemantics(2, true, 0));
        $this->assertSame('cheat_ban', AttemptStatus::classifyPausedSemantics(4, false, 2, 'cheat_ban'));
        $this->assertSame('account_ban', AttemptStatus::classifyPausedSemantics(4, false, 0, 'account_ban'));
        $this->assertSame('proctor_eject', AttemptStatus::classifyPausedSemantics(2, true, 0, 'proctor_eject'));
        $this->assertSame('device_ban_eject', AttemptStatus::classifyPausedSemantics(2, true, 0, 'device_ban_eject'));
        $this->assertSame('terminal', AttemptStatus::classifyPausedSemantics(3, true, 0));

        $this->assertSame('account_ban', AttemptStatus::resolveEffectivePauseReason(4, false, 0, null));
        $this->assertSame('cheat_ban', AttemptStatus::resolveEffectivePauseReason(4, true, 2, null));
        $this->assertSame('proctor_eject', AttemptStatus::resolveEffectivePauseReason(2, true, 2, null));
        $this->assertSame('proctor_eject', AttemptStatus::resolveEffectivePauseReason(2, true, 0, null));
        $this->assertSame('device_ban_eject', AttemptStatus::resolveEffectivePauseReason(2, true, 0, 'device_ban_eject'));
        $this->assertSame('none', AttemptStatus::resolveEffectivePauseReason(3, true, 0, 'cheat_ban'));
    }

    public function testResolveStudentAvailabilityHandlesAllStatusesConsistently(): void
    {
        $now = strtotime('2026-11-13 10:00:00');
        $openTest = (object) [
            'begin_time'    => '2026-11-13 09:00:00',
            'end_time'      => '2026-11-13 12:00:00',
            'is_repeatable' => 0,
        ];

        $this->assertSame('open', AttemptStatus::resolveStudentAvailability($openTest, null, $now)['status']);
        $this->assertSame('open', AttemptStatus::resolveStudentAvailability($openTest, 0, $now)['status']);
        $this->assertSame('resume', AttemptStatus::resolveStudentAvailability($openTest, 1, $now)['status']);
        $this->assertSame('locked', AttemptStatus::resolveStudentAvailability($openTest, 2, $now)['status']);
        $this->assertStringContainsString('dijeda', AttemptStatus::resolveStudentAvailability($openTest, 2, $now)['message']);
        $this->assertSame('done', AttemptStatus::resolveStudentAvailability($openTest, 3, $now)['status']);
        // Status 4 previously fell through to 'open'; must be locked.
        $this->assertSame('locked', AttemptStatus::resolveStudentAvailability($openTest, 4, $now)['status']);
        $this->assertStringContainsString('dikunci', AttemptStatus::resolveStudentAvailability($openTest, 4, $now)['message']);

        $repeatableTest = (object) [
            'begin_time'    => '2026-11-13 09:00:00',
            'end_time'      => '2026-11-13 12:00:00',
            'is_repeatable' => 1,
        ];
        $this->assertSame('open', AttemptStatus::resolveStudentAvailability($repeatableTest, 3, $now)['status']);
        $this->assertSame('locked', AttemptStatus::resolveStudentAvailability($repeatableTest, 4, $now)['status']);

        $upcomingTest = (object) ['begin_time' => '2026-11-13 11:00:00', 'end_time' => null, 'is_repeatable' => 0];
        $this->assertSame('not_yet', AttemptStatus::resolveStudentAvailability($upcomingTest, null, $now)['status']);

        $expiredTest = (object) ['begin_time' => '2026-11-13 08:00:00', 'end_time' => '2026-11-13 09:30:00', 'is_repeatable' => 0];
        $this->assertSame('closed', AttemptStatus::resolveStudentAvailability($expiredTest, null, $now)['status']);
        $this->assertSame('locked', AttemptStatus::resolveStudentAvailability($expiredTest, 2, $now)['status']);
        $this->assertSame('done', AttemptStatus::resolveStudentAvailability($expiredTest, 3, $now)['status']);
    }
}
