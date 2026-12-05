<?php

declare(strict_types=1);

namespace Tests\Analytics;

use App\Libraries\AttemptStatus;
use App\Libraries\ResultAnalytics;
use PHPUnit\Framework\TestCase;

final class ResultAnalyticsTest extends TestCase
{
    public function testBuildPayloadCompactsRowsAndSeparatesCompletedVsUnfinished(): void
    {
        $test = (object) [
            'id'                   => 12,
            'name'                 => 'UAS Matematika',
            'description'          => 'Semester Ganjil',
            'begin_time'           => '2026-12-05 08:00:00',
            'end_time'             => '2026-12-05 10:00:00',
            'duration_minutes'     => 90,
            'max_score'            => 100,
            'passing_score'        => 75,
            'score_right'          => 2.5,
            'score_wrong'          => 0,
            'score_unanswered'     => 0,
            'exam_mode'            => 'dynamic',
            'require_kiosk'        => 1,
            'auto_submit_on_cheat' => 1,
            'random_questions'     => 1,
            'random_answers'       => 1,
            'is_repeatable'        => 0,
        ];

        $nowTs = strtotime('2026-12-05 08:45:00');
        $attempts = [
            // Completed manual submit
            (object) [
                'id'                  => 101,
                'user_id'             => 1,
                'status'              => AttemptStatus::COMPLETED->value,
                'score'               => 88.5,
                'cheat_strikes'       => 0,
                'completion_reason'   => 'manual_submit',
                'pause_reason'        => 'none',
                'started_at'          => '2026-12-05 08:00:00',
                'finished_at'         => '2026-12-05 08:30:00',
                'firstname'           => 'Budi',
                'lastname'            => 'Santoso',
                'username'            => 'siswa01',
                'registration_number' => 'NIS001',
            ],
            // Completed with cheat strikes + kiosk bypass
            (object) [
                'id'                  => 102,
                'user_id'             => 2,
                'status'              => AttemptStatus::COMPLETED->value,
                'score'               => 45.0,
                'cheat_strikes'       => 3,
                'completion_reason'   => 'auto_submit_cheat',
                'pause_reason'        => 'none',
                'started_at'          => '2026-12-05 08:05:00',
                'finished_at'         => '2026-12-05 08:11:00',
                'firstname'           => 'Ani',
                'lastname'            => '',
                'username'            => 'siswa02',
                'registration_number' => '',
            ],
            // Active (unfinished) — score MUST be null so averages are not distorted
            (object) [
                'id'                  => 103,
                'user_id'             => 3,
                'status'              => AttemptStatus::ACTIVE->value,
                'score'               => 0.0,
                'cheat_strikes'       => 1,
                'completion_reason'   => 'none',
                'pause_reason'        => 'none',
                'started_at'          => '2026-12-05 08:20:00',
                'finished_at'         => null,
                'firstname'           => 'Citra',
                'lastname'            => 'Dewi',
                'username'            => 'siswa03',
                'registration_number' => 'NIS003',
            ],
            // Retired CREATED (0) must be ignored
            (object) [
                'id'        => 104,
                'user_id'   => 4,
                'status'    => AttemptStatus::CREATED->value,
                'score'     => 0.0,
                'firstname' => 'Ghost',
                'username'  => 'ghost',
            ],
        ];

        $userGroups = [
            1 => [['id' => 20, 'name' => 'X-10']],
            2 => [['id' => 10, 'name' => 'X-2']],
            // user 3 has no group -> virtual group 0 ("Tanpa Kelas")
        ];

        $deviceFlags = [
            1 => ['device_class' => 'kiosk', 'kiosk_bypass' => false],
            2 => ['device_class' => 'desktop', 'kiosk_bypass' => true],
        ];

        $payload = ResultAnalytics::buildPayload($test, $attempts, $userGroups, $deviceFlags, $nowTs);

        // Summary counts
        $this->assertSame(3, $payload['server_summary']['total_attempts']);
        $this->assertSame(2, $payload['server_summary']['completed_count']);
        $this->assertSame(1, $payload['server_summary']['unfinished_count']);
        $this->assertSame(ResultAnalytics::SCATTER_DECIMATION_THRESHOLD, $payload['server_summary']['scatter_decimation_threshold']);

        // Natural sort of groups: X-2 before X-10, then Tanpa Kelas (id=0)
        $this->assertSame([
            ['id' => 10, 'name' => 'X-2'],
            ['id' => 20, 'name' => 'X-10'],
            ['id' => 0, 'name' => 'Tanpa Kelas'],
        ], $payload['groups']);

        // Compact tuple rows verification
        $this->assertSame(ResultAnalytics::TUPLE_COLUMNS, $payload['columns']);
        $this->assertCount(3, $payload['rows']);

        // Row 0: Budi (completed, 30 min = 1800s, kiosk, no bypass)
        $r0 = $payload['rows'][0];
        $this->assertSame(101, $r0[0]);
        $this->assertSame('Budi Santoso', $r0[2]);
        $this->assertSame([20], $r0[5]);
        $this->assertSame(88.5, $r0[6]);
        $this->assertSame(1800, $r0[7]);
        $this->assertSame(3, $r0[10]);
        $this->assertSame('manual_submit', $r0[11]);
        $this->assertSame(0, $r0[13]);
        $this->assertSame('kiosk', $r0[14]);
        $this->assertSame(0, $r0[15]);

        // Row 1: Ani (completed, 6 min = 360s, cheat strikes 3, bypass 1)
        $r1 = $payload['rows'][1];
        $this->assertSame(45.0, $r1[6]);
        $this->assertSame(360, $r1[7]);
        $this->assertSame('auto_submit_cheat', $r1[11]);
        $this->assertSame(3, $r1[13]);
        $this->assertSame('desktop', $r1[14]);
        $this->assertSame(1, $r1[15]);

        // Row 2: Citra (active -> score must be null, duration from nowTs = 25 min = 1500s, group [0])
        $r2 = $payload['rows'][2];
        $this->assertSame([0], $r2[5]);
        $this->assertNull($r2[6]);
        $this->assertSame(1500, $r2[7]);
        $this->assertSame(1, $r2[10]);
    }

    public function testBuildPayloadHandlesNon100ScaleAndClampsInvalidValues(): void
    {
        $test = (object) [
            'id'            => 5,
            'name'          => 'Kuis Singkat',
            'max_score'     => 40,
            'passing_score' => 55, // exceeds max_score -> clamped to 40
            'duration_minutes' => 20,
        ];

        $payload = ResultAnalytics::buildPayload($test, [
            (object) [
                'id'            => 1,
                'user_id'       => 9,
                'status'        => 3,
                'score'         => 32,
                'cheat_strikes' => -4,
                'started_at'    => '2026-12-05 09:00:00',
                'finished_at'   => '2026-12-05 08:55:00', // clock skew -> clamped to 0
                'firstname'     => '',
                'username'      => 'user9',
            ],
        ]);

        $this->assertSame(40.0, $payload['meta']['max_score']);
        $this->assertSame(40.0, $payload['meta']['passing_score']);
        $this->assertSame('user9', $payload['rows'][0][2]);
        $this->assertSame(0, $payload['rows'][0][7]);
        $this->assertSame(0, $payload['rows'][0][13]);
    }

    public function testRoutesOwnershipAndZeroExternalCdnContract(): void
    {
        $srcRoot   = dirname(__DIR__, 2);
        $routesSrc = file_get_contents($srcRoot . '/app/Config/Routes.php');
        $this->assertIsString($routesSrc);
        $this->assertStringContainsString("results/analytics/(:num)', 'Admin\\ResultAnalyticsController::show/\$1'", $routesSrc);
        $this->assertStringContainsString("results/analytics-data/(:num)', 'Admin\\ResultAnalyticsController::data/\$1'", $routesSrc);

        $ctrlSrc = file_get_contents($srcRoot . '/app/Controllers/Admin/ResultAnalyticsController.php');
        $this->assertIsString($ctrlSrc);
        $this->assertStringContainsString('canAccessOwnedResource($test->user_id)', $ctrlSrc);
        $this->assertStringContainsString('AttemptReasonSchema::hasColumns($db)', $ctrlSrc);
        $this->assertStringContainsString('DeviceFlagService::hydrateForTest(', $ctrlSrc);
        $this->assertDoesNotMatchRegularExpression('/->(insert|update|delete|save)\s*\(/', $ctrlSrc, 'Controller harus murni read-only (SELECT)');

        $viewListSrc = file_get_contents($srcRoot . '/app/Views/admin/results/view.php');
        $this->assertIsString($viewListSrc);
        $this->assertStringContainsString("/admin/results/analytics/' . \$test->id", $viewListSrc);

        $viewSrc = file_get_contents($srcRoot . '/app/Views/admin/results/analytics.php');
        $jsSrc   = file_get_contents($srcRoot . '/public/assets/result-analytics.js');
        $this->assertIsString($viewSrc);
        $this->assertIsString($jsSrc);

        // 0% external CDN
        foreach (['cdn.tailwindcss.com', 'cdn.jsdelivr.net', 'unpkg.com', 'fonts.googleapis.com', 'cdnjs.cloudflare.com'] as $cdn) {
            $this->assertStringNotContainsString($cdn, $viewSrc);
            $this->assertStringNotContainsString($cdn, $jsSrc);
        }

        // Local Chart.js & print CSS & no blocking native dialogs
        $this->assertStringContainsString('vendor/chartjs/chart.umd.min.js', $viewSrc);
        $this->assertStringContainsString('assets/result-analytics.js', $viewSrc);
        $this->assertStringContainsString('@media print', $viewSrc);
        $this->assertDoesNotMatchRegularExpression('/\b(alert|confirm|prompt)\s*\(/', $jsSrc);
    }
}
