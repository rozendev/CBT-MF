<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Penyusun payload ringkas (*compact tuple rows*) untuk Dashboard Analitik Hasil Ujian.
 *
 * Murni logika domain tanpa ketergantungan database/Redis agar dapat diuji unit
 * secara terisolasi. Statistik nilai (Mean, Median, IQR, Pass Rate, dll.) dihitung
 * di sisi client dari baris attempt selesai (`status = 3`), sementara attempt belum
 * selesai (`status IN (1, 2, 4)`) disertakan terpisah agar sinyal proctoring akurat
 * tanpa mendistorsi rata-rata nilai.
 */
final class ResultAnalytics
{
    public const SCATTER_DECIMATION_THRESHOLD = 1500;

    /** @var list<string> Urutan kolom tuple tiap baris pada `rows`. */
    public const TUPLE_COLUMNS = [
        'attempt_id',        // 0: int
        'user_id',           // 1: int
        'name',              // 2: string
        'username',          // 3: string
        'reg_no',            // 4: string
        'group_ids',         // 5: list<int>
        'score',             // 6: float|null (null jika belum selesai)
        'duration_sec',      // 7: int
        'started_at',        // 8: string
        'finished_at',       // 9: string
        'status',            // 10: int (AttemptStatus)
        'completion_reason', // 11: string
        'pause_reason',      // 12: string
        'cheat_strikes',     // 13: int
        'device_class',      // 14: string
        'kiosk_bypass',      // 15: int (0|1)
    ];

    /**
     * Susun payload JSON siap kirim untuk `/admin/results/analytics-data/{id}`.
     *
     * @param object                         $test           Baris `tests`
     * @param list<object|array<string,mixed>> $attemptRows  Baris `test_attempts` + `users`
     * @param array<int, list<array{id:int,name:string}>> $userGroupsMap Peta `user_id => daftar kelas`
     * @param array<int, array<string,mixed>> $deviceFlagsMap Peta `user_id => DeviceFlagService record`
     * @param int|null                       $nowTs          Timestamp referensi (untuk uji deterministik)
     * @return array<string, mixed>
     */
    public static function buildPayload(
        object $test,
        array $attemptRows,
        array $userGroupsMap = [],
        array $deviceFlagsMap = [],
        ?int $nowTs = null
    ): array {
        $refNow = $nowTs ?? time();

        $maxScore = (float) ($test->max_score ?? 100.0);
        if ($maxScore <= 0.0) {
            $maxScore = 100.0;
        }
        $passingScore = (float) ($test->passing_score ?? 0.0);
        if ($passingScore < 0.0) {
            $passingScore = 0.0;
        }
        if ($passingScore > $maxScore) {
            $passingScore = $maxScore;
        }

        $meta = [
            'id'                   => (int) ($test->id ?? 0),
            'name'                 => trim((string) ($test->name ?? '')),
            'description'          => trim((string) ($test->description ?? '')),
            'begin_time'           => (string) ($test->begin_time ?? ''),
            'end_time'             => (string) ($test->end_time ?? ''),
            'duration_minutes'     => max(0, (int) ($test->duration_minutes ?? 0)),
            'max_score'            => round($maxScore, 3),
            'passing_score'        => round($passingScore, 3),
            'score_right'          => round((float) ($test->score_right ?? 0.0), 3),
            'score_wrong'          => round((float) ($test->score_wrong ?? 0.0), 3),
            'score_unanswered'     => round((float) ($test->score_unanswered ?? 0.0), 3),
            'exam_mode'            => (string) ($test->exam_mode ?? 'dynamic'),
            'require_kiosk'        => !empty($test->require_kiosk),
            'auto_submit_on_cheat' => !empty($test->auto_submit_on_cheat),
            'random_questions'     => !empty($test->random_questions),
            'random_answers'       => !empty($test->random_answers),
            'is_repeatable'        => !empty($test->is_repeatable),
        ];

        /** @var array<int, string> $groupCatalog */
        $groupCatalog = [];
        $hasUngrouped = false;

        $rows            = [];
        $completedCount  = 0;
        $unfinishedCount = 0;

        foreach ($attemptRows as $rawRow) {
            $row = is_array($rawRow) ? (object) $rawRow : $rawRow;

            $statusEnum = AttemptStatus::fromRaw($row->status ?? null) ?? AttemptStatus::ACTIVE;
            if ($statusEnum === AttemptStatus::CREATED) {
                continue;
            }

            $isCompleted = ($statusEnum === AttemptStatus::COMPLETED);
            if ($isCompleted) {
                $completedCount++;
            } else {
                $unfinishedCount++;
            }

            $attemptId = (int) ($row->id ?? $row->attempt_id ?? 0);
            $userId    = (int) ($row->user_id ?? 0);

            $first = trim((string) ($row->firstname ?? ''));
            $last  = trim((string) ($row->lastname ?? ''));
            $name  = trim($first . ' ' . $last);
            $username = trim((string) ($row->username ?? ''));
            if ($name === '') {
                $name = $username !== '' ? $username : ('Peserta #' . $userId);
            }
            $regNo = trim((string) ($row->registration_number ?? ''));

            // Kelompok / kelas siswa
            $studentGroups = $userGroupsMap[$userId] ?? [];
            $groupIds      = [];
            foreach ($studentGroups as $g) {
                $gid   = (int) ($g['id'] ?? 0);
                $gname = trim((string) ($g['name'] ?? ''));
                if ($gid > 0 && $gname !== '') {
                    $groupIds[$gid]     = $gid;
                    $groupCatalog[$gid] = $gname;
                }
            }
            $groupIds = array_values($groupIds);
            if ($groupIds === []) {
                $hasUngrouped = true;
                $groupIds     = [0];
            }

            $score = $isCompleted ? round((float) ($row->score ?? 0.0), 3) : null;

            $startedAt  = trim((string) ($row->started_at ?? ''));
            $finishedAt = trim((string) ($row->finished_at ?? ''));
            $durationSec = self::computeDurationSeconds($startedAt, $finishedAt, $isCompleted, $refNow);

            $completionReason = AttemptStatus::normalizeCompletionReason(
                isset($row->completion_reason) ? (string) $row->completion_reason : null
            );
            $pauseReason = AttemptStatus::normalizePauseReason(
                isset($row->pause_reason) ? (string) $row->pause_reason : null
            );
            $cheatStrikes = max(0, (int) ($row->cheat_strikes ?? 0));

            $deviceRec   = $deviceFlagsMap[$userId] ?? null;
            $deviceClass = '';
            $kioskBypass = 0;
            if (is_array($deviceRec)) {
                $dc = strtolower(trim((string) ($deviceRec['device_class'] ?? '')));
                if ($dc !== '') {
                    $deviceClass = $dc;
                }
                $kioskBypass = !empty($deviceRec['kiosk_bypass']) ? 1 : 0;
            }

            $rows[] = [
                $attemptId,
                $userId,
                $name,
                $username,
                $regNo,
                $groupIds,
                $score,
                $durationSec,
                $startedAt,
                $finishedAt,
                $statusEnum->value,
                $completionReason,
                $pauseReason,
                $cheatStrikes,
                $deviceClass,
                $kioskBypass,
            ];
        }

        // Susun katalog kelas terurut natural (mis. X-1, X-2, X-10)
        $groups = [];
        foreach ($groupCatalog as $gid => $gname) {
            $groups[] = ['id' => (int) $gid, 'name' => $gname];
        }
        usort($groups, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        if ($hasUngrouped) {
            $groups[] = ['id' => 0, 'name' => 'Tanpa Kelas'];
        }

        return [
            'meta'           => $meta,
            'groups'         => $groups,
            'columns'        => self::TUPLE_COLUMNS,
            'rows'           => $rows,
            'server_summary' => [
                'total_attempts'               => $completedCount + $unfinishedCount,
                'completed_count'              => $completedCount,
                'unfinished_count'             => $unfinishedCount,
                'generated_at'                 => date('Y-m-d H:i:s', $refNow),
                'scatter_decimation_threshold' => self::SCATTER_DECIMATION_THRESHOLD,
            ],
        ];
    }

    /**
     * Hitung durasi pengerjaan dalam detik dengan pengaman timestamp kosong/invalid.
     */
    public static function computeDurationSeconds(
        string $startedAt,
        string $finishedAt,
        bool $isCompleted,
        int $nowTs
    ): int {
        $startTs = $startedAt !== '' ? strtotime($startedAt) : false;
        if ($startTs === false) {
            return 0;
        }

        if ($finishedAt !== '') {
            $endTs = strtotime($finishedAt);
            if ($endTs !== false) {
                return max(0, $endTs - $startTs);
            }
        }

        if (!$isCompleted) {
            return max(0, $nowTs - $startTs);
        }

        return 0;
    }
}
