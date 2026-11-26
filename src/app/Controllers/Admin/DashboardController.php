<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class DashboardController extends BaseController
{
    public function index()
    {
        $db = \Config\Database::connect();
        $cache = \Config\Services::cache();
        
        $redisDown = false;
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->ping();
            } else {
                $redisDown = true;
            }
        } catch (\Exception $e) {
            $redisDown = true;
        }

        // Chart Data (Pie: Sudah / Sedang / Belum Mengerjakan — kategori eksklusif)
        // Isolasi cache & metrik untuk guru berdasarkan kepemilikan tes (A8).
        $isGuru   = $this->isGuruRole();
        $actorId  = $this->actorUserId();
        $cacheKey = $isGuru ? "admin_dashboard_chart_guru_{$actorId}" : 'admin_dashboard_chart';

        $chartData = $cache->get($cacheKey);
        if ($chartData === null) {
            if ($isGuru) {
                $eligibleQuery = $db->query("
                    SELECT COUNT(DISTINCT u.id) as total
                    FROM users u
                    WHERE u.role = 'siswa' AND u.deleted_at IS NULL
                      AND (
                          EXISTS (
                              SELECT 1 FROM user_groups gu
                              JOIN test_groups tg ON tg.group_id = gu.group_id
                              JOIN tests t ON t.id = tg.test_id
                              WHERE gu.user_id = u.id AND t.user_id = ? AND t.deleted_at IS NULL
                          )
                          OR EXISTS (
                              SELECT 1 FROM test_attempts ta
                              JOIN tests t ON t.id = ta.test_id
                              WHERE ta.user_id = u.id AND t.user_id = ? AND t.deleted_at IS NULL
                          )
                      )
                ", [$actorId, $actorId])->getRow();
                $totalStudents = $eligibleQuery ? (int) $eligibleQuery->total : 0;

                $inProgressQuery = $db->query("
                    SELECT COUNT(DISTINCT ta.user_id) as total
                    FROM test_attempts ta
                    JOIN users u ON u.id = ta.user_id
                    JOIN tests t ON t.id = ta.test_id
                    WHERE u.role = 'siswa' AND u.deleted_at IS NULL
                      AND t.user_id = ? AND t.deleted_at IS NULL
                      AND ta.status IN (1, 2, 4)
                ", [$actorId])->getRow();

                $doneQuery = $db->query("
                    SELECT COUNT(DISTINCT ta.user_id) as total
                    FROM test_attempts ta
                    JOIN users u ON u.id = ta.user_id
                    JOIN tests t ON t.id = ta.test_id
                    WHERE u.role = 'siswa' AND u.deleted_at IS NULL
                      AND t.user_id = ? AND t.deleted_at IS NULL
                      AND ta.status = 3
                      AND NOT EXISTS (
                          SELECT 1 FROM test_attempts ta2
                          JOIN tests t2 ON t2.id = ta2.test_id
                          WHERE ta2.user_id = ta.user_id AND ta2.status IN (1, 2, 4)
                            AND t2.user_id = ? AND t2.deleted_at IS NULL
                      )
                ", [$actorId, $actorId])->getRow();
            } else {
                $totalStudents = $db->table('users')
                                    ->where('role', 'siswa')
                                    ->where('deleted_at', null)
                                    ->countAllResults();

                // Sedang mengerjakan: peserta dengan attempt berstatus aktif/paused/locked
                $inProgressQuery = $db->query("
                    SELECT COUNT(DISTINCT ta.user_id) as total
                    FROM test_attempts ta
                    JOIN users u ON u.id = ta.user_id
                    WHERE u.role = 'siswa' AND u.deleted_at IS NULL
                      AND ta.status IN (1, 2, 4)
                ")->getRow();

                // Sudah mengerjakan: peserta dengan attempt selesai yang tidak sedang mengerjakan
                $doneQuery = $db->query("
                    SELECT COUNT(DISTINCT ta.user_id) as total
                    FROM test_attempts ta
                    JOIN users u ON u.id = ta.user_id
                    WHERE u.role = 'siswa' AND u.deleted_at IS NULL
                      AND ta.status = 3
                      AND NOT EXISTS (
                          SELECT 1 FROM test_attempts ta2
                          WHERE ta2.user_id = ta.user_id AND ta2.status IN (1, 2, 4)
                      )
                ")->getRow();
            }

            $studentsInProgress = $inProgressQuery ? (int)$inProgressQuery->total : 0;
            $studentsDone       = $doneQuery ? (int)$doneQuery->total : 0;
            $totalStudents      = max($totalStudents, $studentsDone + $studentsInProgress);
            $studentsNotTaken   = max(0, $totalStudents - $studentsDone - $studentsInProgress);

            $chartData = [
                'labels' => ['Sudah Mengerjakan', 'Sedang Mengerjakan', 'Belum Mengerjakan'],
                'data'   => [$studentsDone, $studentsInProgress, $studentsNotTaken],
            ];
            $cache->save($cacheKey, $chartData, 120);
        }

        $totalStudents = $chartData['data'][0] + $chartData['data'][1] + $chartData['data'][2];
        $participationPercent = $totalStudents > 0
            ? round(($chartData['data'][0] / $totalStudents) * 100)
            : 0;

        $nowSql = date('Y-m-d H:i:s');
        if ($isGuru) {
            $qRow = $db->query("
                SELECT COUNT(q.id) AS total
                FROM questions q
                JOIN subjects s ON s.id = q.subject_id
                JOIN modules m ON m.id = s.module_id
                WHERE q.deleted_at IS NULL
                  AND s.deleted_at IS NULL
                  AND m.deleted_at IS NULL
                  AND s.user_id = ?
            ", [$actorId])->getRow();

            $subRow = $db->query("
                SELECT COUNT(s.id) AS total
                FROM subjects s
                JOIN modules m ON m.id = s.module_id
                WHERE s.deleted_at IS NULL
                  AND m.deleted_at IS NULL
                  AND s.user_id = ?
            ", [$actorId])->getRow();

            $testRow = $db->query("
                SELECT COUNT(id) AS total,
                       COALESCE(SUM(CASE WHEN is_enabled = 1 AND begin_time <= ? AND (end_time IS NULL OR end_time >= ?) THEN 1 ELSE 0 END), 0) AS active_count
                FROM tests
                WHERE deleted_at IS NULL
                  AND user_id = ?
            ", [$nowSql, $nowSql, $actorId])->getRow();

            $stats = [
                'questions_total' => $qRow ? (int) $qRow->total : 0,
                'subjects_total'  => $subRow ? (int) $subRow->total : 0,
                'tests_total'     => $testRow ? (int) $testRow->total : 0,
                'tests_active'    => $testRow ? (int) $testRow->active_count : 0,
                'students_total'  => $totalStudents,
                'groups_total'    => 0,
            ];
        } else {
            $qRow = $db->query("
                SELECT COUNT(q.id) AS total
                FROM questions q
                JOIN subjects s ON s.id = q.subject_id
                JOIN modules m ON m.id = s.module_id
                WHERE q.deleted_at IS NULL
                  AND s.deleted_at IS NULL
                  AND m.deleted_at IS NULL
            ")->getRow();

            $subRow = $db->query("
                SELECT COUNT(s.id) AS total
                FROM subjects s
                JOIN modules m ON m.id = s.module_id
                WHERE s.deleted_at IS NULL
                  AND m.deleted_at IS NULL
            ")->getRow();

            $testRow = $db->query("
                SELECT COUNT(id) AS total,
                       COALESCE(SUM(CASE WHEN is_enabled = 1 AND begin_time <= ? AND (end_time IS NULL OR end_time >= ?) THEN 1 ELSE 0 END), 0) AS active_count
                FROM tests
                WHERE deleted_at IS NULL
            ", [$nowSql, $nowSql])->getRow();

            $liveStudents = (int) $db->table('users')
                ->where('role', 'siswa')
                ->where('deleted_at', null)
                ->countAllResults();

            $liveGroups = (int) $db->table('groups')
                ->where('deleted_at', null)
                ->countAllResults();

            // Keep cached doughnut 'Belum Mengerjakan' bucket synchronized with live student count
            $chartData['data'][2] = max(0, $liveStudents - (int) $chartData['data'][0] - (int) $chartData['data'][1]);
            $totalStudents        = (int) $chartData['data'][0] + (int) $chartData['data'][1] + (int) $chartData['data'][2];
            $participationPercent = $totalStudents > 0
                ? round(((int) $chartData['data'][0] / $totalStudents) * 100)
                : 0;

            $stats = [
                'questions_total' => $qRow ? (int) $qRow->total : 0,
                'subjects_total'  => $subRow ? (int) $subRow->total : 0,
                'tests_total'     => $testRow ? (int) $testRow->total : 0,
                'tests_active'    => $testRow ? (int) $testRow->active_count : 0,
                'students_total'  => $liveStudents,
                'groups_total'    => $liveGroups,
            ];
        }

        return view('admin/dashboard', [
            'chartData'            => json_encode($chartData),
            'participationPercent' => $participationPercent,
            'stats'                => $stats,
            'redis_down'           => $redisDown,
        ]);
    }
}