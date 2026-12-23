<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\AttemptReasonSchema;
use App\Libraries\AttemptStatus;
use App\Libraries\DeviceFlagService;
use App\Libraries\ResultAnalytics;
use App\Models\TestModel;

/**
 * Dashboard Analitik Hasil Ujian: distribusi nilai, kuartil/box-plot, simulasi KKM,
 * perbandingan kelas/rombel, dan sinyal proctoring.
 *
 * Seluruh jalur pada controller ini hanya membaca (SELECT). Tidak ada penulisan
 * ke database, cache, maupun session.
 */
class ResultAnalyticsController extends BaseController
{
    protected TestModel $testModel;

    public function __construct()
    {
        $this->testModel = new TestModel();
    }

    /** Shell halaman; dataset ringkas diambil lewat data() via AJAX. */
    public function show(int $testId)
    {
        $test = $this->testModel->find($testId);
        if (!$test) {
            return redirect()->to('/admin/results')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/results', 'Anda tidak memiliki akses ke analitik hasil ujian ini.');
        }

        return view('admin/results/analytics', [
            'test' => $test,
        ]);
    }

    /** Endpoint JSON ringkas (compact tuple rows) untuk dashboard analitik. */
    public function data(int $testId)
    {
        $test = $this->testModel->find($testId);
        if (!$test) {
            return $this->response->setStatusCode(404)
                ->setJSON(['status' => 'error', 'message' => 'Ujian tidak ditemukan.']);
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipJson('Anda tidak memiliki akses ke analitik hasil ujian ini.');
        }

        $db = \Config\Database::connect();
        $hasReasonCols = AttemptReasonSchema::hasColumns($db);

        $reasonSelect = $hasReasonCols
            ? 'ta.pause_reason, ta.completion_reason,'
            : "'none' AS pause_reason, 'none' AS completion_reason,";

        $validStatuses = [
            AttemptStatus::ACTIVE->value,
            AttemptStatus::PAUSED->value,
            AttemptStatus::COMPLETED->value,
            AttemptStatus::LOCKED->value,
        ];

        $attemptRows = $db->query("
            SELECT ta.id, ta.user_id, ta.status, ta.score, ta.cheat_strikes,
                   {$reasonSelect}
                   ta.started_at, ta.finished_at,
                   u.firstname, u.lastname, u.username, u.registration_number
            FROM test_attempts ta
            JOIN users u ON u.id = ta.user_id
            WHERE ta.test_id = ? AND ta.status IN ?
            ORDER BY (ta.status = 3) DESC, ta.score DESC, ta.finished_at ASC, ta.id ASC
        ", [$testId, $validStatuses])->getResult();

        $userIds = [];
        foreach ($attemptRows as $row) {
            $uid = (int) ($row->user_id ?? 0);
            if ($uid > 0) {
                $userIds[$uid] = $uid;
            }
        }
        $userIds = array_values($userIds);

        // Kelompok/kelas peserta (1 query batch)
        $userGroupsMap = [];
        if ($userIds !== []) {
            $groupRows = $db->query("
                SELECT ug.user_id, g.id AS group_id, g.name AS group_name
                FROM user_groups ug
                JOIN groups g ON g.id = ug.group_id
                WHERE ug.user_id IN ? AND g.deleted_at IS NULL
                ORDER BY g.name ASC
            ", [$userIds])->getResult();

            foreach ($groupRows as $gr) {
                $uid = (int) $gr->user_id;
                $userGroupsMap[$uid][] = [
                    'id'   => (int) $gr->group_id,
                    'name' => (string) $gr->group_name,
                ];
            }
        }

        // Metadata perangkat & kiosk bypass (batch Redis + fallback DB exam_kiosk_events)
        $deviceFlagsMap = [];
        if ($userIds !== []) {
            try {
                $deviceFlagsMap = DeviceFlagService::hydrateForTest($testId, $userIds, null, $db, true);
            } catch (\Throwable $e) {
                log_message('warning', 'ResultAnalyticsController: gagal memuat device flags: ' . $e->getMessage());
            }
        }

        $payload = ResultAnalytics::buildPayload($test, $attemptRows, $userGroupsMap, $deviceFlagsMap);

        return $this->response->setJSON([
            'status' => 'success',
            'data'   => $payload,
        ]);
    }
}
