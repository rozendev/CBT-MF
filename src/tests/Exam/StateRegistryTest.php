<?php

declare(strict_types=1);

namespace Tests\Exam;

use App\Libraries\AttemptStatus;
use App\Libraries\ExamVisibility;
use App\Libraries\FrontendConfig;
use App\Libraries\QuestionScoreState;
use App\Libraries\StateRegistry;
use PHPUnit\Framework\TestCase;

final class StateRegistryTest extends TestCase
{
    public function testDefinitionsContainExpectedMachinesAndValidGraphs(): void
    {
        $defs = StateRegistry::definitions();

        $this->assertArrayHasKey('attempt_lifecycle', $defs);
        $this->assertArrayHasKey('question_score_state', $defs);
        $this->assertArrayHasKey('test_visibility_policy', $defs);
        $this->assertArrayHasKey('cheat_enforcement_mode', $defs);
        $this->assertArrayHasKey('proctor_role_policy', $defs);
        $this->assertArrayHasKey('proctor_connection_state', $defs);
        $this->assertArrayHasKey('proctor_participant_presence', $defs);
        $this->assertArrayHasKey('proctor_report_lifecycle', $defs);
        $this->assertArrayHasKey('kiosk_live_monitoring_state', $defs);
        $this->assertArrayHasKey('kiosk_presence_gate', $defs);
        $this->assertArrayHasKey('seb_client_verification_state', $defs);

        foreach ($defs as $name => $machine) {
            $stateIds = array_keys($machine['states']);
            $this->assertNotEmpty($stateIds, "Machine {$name} must declare states");
            foreach ($machine['transitions'] as $transition) {
                $this->assertContains($transition['from'], $stateIds, "Unknown from-state in {$name}");
                $this->assertContains($transition['to'], $stateIds, "Unknown to-state in {$name}");
                $this->assertNotEmpty($transition['trigger']);
            }
        }
    }

    public function testVerifyConsistencyPassesAcrossPhpCores(): void
    {
        $report = StateRegistry::verifyConsistency();

        $this->assertTrue($report['ok'], implode('; ', $report['errors']));
        $this->assertSame([], $report['errors']);

        $statusCodes = FrontendConfig::statusCodes();
        $this->assertSame(AttemptStatus::PAUSED->value, $statusCodes['banned']);
        $this->assertSame(AttemptStatus::COMPLETED->value, $statusCodes['finished']);
        $this->assertSame(\App\Controllers\Admin\KioskLiveController::PRESENCE_STATES, $statusCodes['kiosk_presence']);
        $this->assertSame(\App\Libraries\KioskPresence::MODES, $statusCodes['kiosk_modes']);
        $this->assertSame(\App\Libraries\SebService::CLIENT_STATES, $statusCodes['seb_states']);
        $this->assertSame(\App\Libraries\DeviceFlagService::ACCESS_MODES, $statusCodes['device_access_modes']);

        $defs = StateRegistry::definitions();
        $attemptTriggers = array_column($defs['attempt_lifecycle']['transitions'], 'trigger');
        $this->assertContains('kiosk_live_resume_kiosk', $attemptTriggers);
        $this->assertContains('extend_time_reopen_expiry_cron_only', $attemptTriggers);
        $this->assertSame(
            AttemptStatus::valuesMap(),
            array_map(static fn (array $s): int => $s['code'], $defs['attempt_lifecycle']['states'])
        );
        $this->assertSame(
            QuestionScoreState::STATES,
            array_keys($defs['question_score_state']['states'])
        );
        $this->assertSame(
            ExamVisibility::DEFAULT_SHOW_SCORE,
            $defs['test_visibility_policy']['defaults']['show_score_after_exam']
        );

        $json = json_encode(StateRegistry::toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('attempt_lifecycle', $json);
    }
}
