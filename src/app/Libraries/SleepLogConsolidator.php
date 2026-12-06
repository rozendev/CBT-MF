<?php

namespace App\Libraries;

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;

/**
 * Engine Optimasi & Konsolidasi Log (Journald + Sleep Mechanism).
 *
 * 1. Glymphatic Sleep Gate: otomatis hanya berjalan saat 0 attempt ujian aktif
 *    (status = 1) DAN di dalam jendela jam tidur (default 01:00–05:00).
 * 2. Tier-1 Lossless Snapshot Deduplication (`test_logs.question_text` &
 *    `test_log_answers.answer_text`) -> `content_snapshots` (SHA-256 + gzip).
 * 3. Tier-2 Opt-In Raw Pruning untuk ujian yang sudah diarsipkan/dihapus & tua.
 * 4. Salience-Aware Roll-up + Journald Dual-Bound Vacuum (umur + ukuran MB)
 *    untuk `activity_logs`, `exam_kiosk_events`, dan `intruder_reports`.
 * 5. Orphan GC pada `content_snapshots` & opt-in InnoDB `OPTIMIZE TABLE`
 *    dengan pemeriksaan free disk space.
 */
class SleepLogConsolidator
{
    private const LOCK_KEY = 'cbt:sleep_consolidate_lock';
    private const LOCK_TTL = 900;

    /** @var array<string, string|int> */
    public const DEFAULTS = [
        'log_sleep_enabled'                => 1,
        'log_sleep_window_start'           => '01:00',
        'log_sleep_window_end'             => '05:00',
        'log_snapshot_cool_days'           => 7,
        'log_prune_archived_test_logs'     => 0,
        'log_prune_archived_days'          => 180,
        'log_retention_activity_low_days'  => 30,
        'log_retention_activity_high_days' => 180,
        'log_retention_kiosk_low_days'     => 30,
        'log_retention_kiosk_high_days'    => 180,
        'log_retention_intruder_days'      => 90,
        'log_max_mb_activity'              => 128,
        'log_max_mb_kiosk'                 => 128,
        'log_max_mb_intruder'              => 64,
        'log_auto_optimize_tables'         => 0,
        'log_batch_size'                   => 500,
        'log_max_batches_per_run'          => 20,
    ];

    private BaseConnection $db;
    /** @var array<string, mixed> */
    private array $config;
    private int $nowTs;

    /**
     * @param array<string, mixed>|null $configOverride
     */
    public function __construct(?BaseConnection $db = null, ?array $configOverride = null, ?int $nowTs = null)
    {
        $this->db     = $db ?? \Config\Database::connect();
        $this->nowTs  = $nowTs ?? time();
        $this->config = $this->loadConfig($configOverride);
    }

    /**
     * @param array<string, mixed>|null $override
     * @return array<string, mixed>
     */
    public function loadConfig(?array $override = null): array
    {
        $cfg = self::DEFAULTS;

        if ($this->db->tableExists('settings')) {
            try {
                $settingModel = new SettingModel($this->db);
                foreach (array_keys(self::DEFAULTS) as $key) {
                    $val = $settingModel->getValue($key);
                    if ($val !== null && $val !== '') {
                        $cfg[$key] = is_int(self::DEFAULTS[$key]) ? (int) $val : (string) $val;
                    }
                }
            } catch (\Throwable $e) {
                // Fallback ke defaults bila settings belum siap
            }
        }

        if ($override !== null) {
            foreach ($override as $k => $v) {
                if (array_key_exists($k, self::DEFAULTS)) {
                    $cfg[$k] = is_int(self::DEFAULTS[$k]) ? (int) $v : (string) $v;
                }
            }
        }

        // Clamp batas aman
        $cfg['log_snapshot_cool_days']           = max(0, min(3650, (int) $cfg['log_snapshot_cool_days']));
        $cfg['log_prune_archived_days']          = max(7, min(3650, (int) $cfg['log_prune_archived_days']));
        $cfg['log_retention_activity_low_days']  = max(1, min(3650, (int) $cfg['log_retention_activity_low_days']));
        $cfg['log_retention_activity_high_days'] = max((int) $cfg['log_retention_activity_low_days'], min(3650, (int) $cfg['log_retention_activity_high_days']));
        $cfg['log_retention_kiosk_low_days']     = max(1, min(3650, (int) $cfg['log_retention_kiosk_low_days']));
        $cfg['log_retention_kiosk_high_days']    = max((int) $cfg['log_retention_kiosk_low_days'], min(3650, (int) $cfg['log_retention_kiosk_high_days']));
        $cfg['log_retention_intruder_days']      = max(1, min(3650, (int) $cfg['log_retention_intruder_days']));
        $cfg['log_max_mb_activity']              = max(8, min(10240, (int) $cfg['log_max_mb_activity']));
        $cfg['log_max_mb_kiosk']                 = max(8, min(10240, (int) $cfg['log_max_mb_kiosk']));
        $cfg['log_max_mb_intruder']              = max(4, min(10240, (int) $cfg['log_max_mb_intruder']));
        $cfg['log_batch_size']                   = max(50, min(2000, (int) $cfg['log_batch_size']));
        $cfg['log_max_batches_per_run']          = max(1, min(500, (int) $cfg['log_max_batches_per_run']));

        return $cfg;
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * Cek apakah timestamp berada dalam jendela tidur (mendukung lintasi tengah malam, mis. 23:00–05:00).
     */
    public static function isWithinSleepWindow(string $startHm, string $endHm, ?int $timestamp = null): bool
    {
        $ts = $timestamp ?? time();
        $startMin = self::parseHmToMinutes($startHm, 60);  // 01:00
        $endMin   = self::parseHmToMinutes($endHm, 300);   // 05:00
        $nowMin   = ((int) date('H', $ts)) * 60 + (int) date('i', $ts);

        if ($startMin === $endMin) {
            return true; // 24 jam
        }
        if ($startMin < $endMin) {
            return $nowMin >= $startMin && $nowMin < $endMin;
        }
        // Lintas tengah malam (mis. 23:00 - 05:00)
        return $nowMin >= $startMin || $nowMin < $endMin;
    }

    private static function parseHmToMinutes(string $hm, int $fallback): int
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})$/', trim($hm), $m)) {
            return $fallback;
        }
        $h = (int) $m[1];
        $i = (int) $m[2];
        if ($h < 0 || $h > 23 || $i < 0 || $i > 59) {
            return $fallback;
        }
        return $h * 60 + $i;
    }

    public function countActiveExamAttempts(): int
    {
        if (! $this->db->tableExists('test_attempts')) {
            return 0;
        }
        return (int) $this->db->table('test_attempts')
            ->where('status', AttemptStatus::ACTIVE->value)
            ->countAllResults();
    }

    /**
     * Jalankan satu siklus konsolidasi tidur.
     *
     * @param array{
     *   dry_run?: bool,
     *   force?: bool,
     *   trigger_mode?: string,
     *   max_batches?: int|null,
     *   optimize?: bool,
     *   skip_lock?: bool
     * } $options
     * @return array<string, mixed>
     */
    public function run(array $options = []): array
    {
        $startedMicro = microtime(true);
        $startedAt    = date('Y-m-d H:i:s', $this->nowTs);
        $dryRun       = (bool) ($options['dry_run'] ?? false);
        $force        = (bool) ($options['force'] ?? false);
        $triggerMode  = (string) ($options['trigger_mode'] ?? ($force ? 'manual' : 'cron'));
        $maxBatches   = isset($options['max_batches']) && (int) $options['max_batches'] > 0
            ? min(500, (int) $options['max_batches'])
            : (int) $this->config['log_max_batches_per_run'];
        $wantOptimize = (bool) ($options['optimize'] ?? ((int) $this->config['log_auto_optimize_tables'] === 1));
        $skipLock     = (bool) ($options['skip_lock'] ?? false);

        $summary = [
            'status'                     => 'completed',
            'reason'                     => null,
            'dry_run'                    => $dryRun,
            'trigger_mode'               => $triggerMode,
            'active_attempts'            => 0,
            'in_sleep_window'            => self::isWithinSleepWindow(
                (string) $this->config['log_sleep_window_start'],
                (string) $this->config['log_sleep_window_end'],
                $this->nowTs
            ),
            'test_logs_compacted'        => 0,
            'test_log_answers_compacted' => 0,
            'archived_attempts_pruned'   => 0,
            'activity_logs_pruned'       => 0,
            'kiosk_events_pruned'        => 0,
            'intruder_reports_pruned'    => 0,
            'snapshots_gc_deleted'       => 0,
            'bytes_saved_estimate'       => 0,
            'optimized_tables'           => [],
            'duration_ms'                => 0,
            'started_at'                 => $startedAt,
            'finished_at'                => $startedAt,
        ];

        // 1. Cek schema tersedia
        if (! SnapshotHydrator::hasSnapshotSchema($this->db)) {
            $summary['status'] = 'skipped';
            $summary['reason'] = 'Skema optimasi log belum dimigrasi.';
            return $this->finalizeRun($summary, $startedMicro, false);
        }

        // 2. Cek toggle global saat cron
        if (! $force && ! $dryRun && (int) $this->config['log_sleep_enabled'] !== 1) {
            $summary['status'] = 'skipped';
            $summary['reason'] = 'Optimasi log otomatis nonaktif.';
            return $this->finalizeRun($summary, $startedMicro, false);
        }

        // 3. Cek ujian aktif (selalu blokir mutasi bila ada siswa sedang ujian!)
        $activeCount = $this->countActiveExamAttempts();
        $summary['active_attempts'] = $activeCount;
        if (! $dryRun && $activeCount > 0) {
            $summary['status'] = 'skipped';
            $summary['reason'] = "Ada {$activeCount} peserta ujian sedang aktif (ditunda sementara).";
            return $this->finalizeRun($summary, $startedMicro, $force);
        }

        // 4. Cek jadwal jam sepi (hanya berlaku untuk cron otomatis)
        if (! $force && ! $dryRun && ! $summary['in_sleep_window']) {
            $summary['status'] = 'skipped';
            $summary['reason'] = sprintf(
                'Di luar jadwal jam sepi (%s–%s).',
                $this->config['log_sleep_window_start'],
                $this->config['log_sleep_window_end']
            );
            return $this->finalizeRun($summary, $startedMicro, false);
        }

        // 5. Distributed lock Redis agar cron tidak bertumpuk
        $lockToken = null;
        if (! $dryRun && ! $skipLock) {
            $lockToken = $this->acquireLock();
            if ($lockToken === false) {
                $summary['status'] = 'skipped';
                $summary['reason'] = 'Siklus konsolidasi lain sedang berjalan (lock aktif).';
                return $this->finalizeRun($summary, $startedMicro, false);
            }
        }

        try {
            $batchSize = (int) $this->config['log_batch_size'];

            // A. Tier-1: Lossless snapshot deduplication (test_logs & test_log_answers)
            $t1Logs = $this->compactTestLogs($batchSize, $maxBatches, $dryRun);
            $summary['test_logs_compacted']  = $t1Logs['count'];
            $summary['bytes_saved_estimate'] += $t1Logs['bytes_saved'];

            $t1Ans = $this->compactTestLogAnswers($batchSize, $maxBatches, $dryRun);
            $summary['test_log_answers_compacted'] = $t1Ans['count'];
            $summary['bytes_saved_estimate']       += $t1Ans['bytes_saved'];

            // B. Tier-2: Opt-in raw pruning untuk ujian arsip/dihapus yang sudah tua
            if ((int) $this->config['log_prune_archived_test_logs'] === 1) {
                $t2 = $this->pruneArchivedAttemptLogs($batchSize, max(1, (int) ceil($maxBatches / 4)), $dryRun);
                $summary['archived_attempts_pruned'] = $t2['attempts'];
                $summary['bytes_saved_estimate']     += $t2['bytes_saved'];
            }

            // C. Salience-aware roll-up & journald vacuum: activity_logs, exam_kiosk_events, intruder_reports
            $act = $this->vacuumActivityLogs($batchSize, $maxBatches, $dryRun);
            $summary['activity_logs_pruned'] = $act['count'];
            $summary['bytes_saved_estimate'] += $act['bytes_saved'];

            $kiosk = $this->vacuumKioskEvents($batchSize, $maxBatches, $dryRun);
            $summary['kiosk_events_pruned']  = $kiosk['count'];
            $summary['bytes_saved_estimate'] += $kiosk['bytes_saved'];

            $intr = $this->vacuumIntruderReports($batchSize, $maxBatches, $dryRun);
            $summary['intruder_reports_pruned'] = $intr['count'];
            $summary['bytes_saved_estimate']    += $intr['bytes_saved'];

            // D. Orphan GC untuk content_snapshots
            $gc = $this->gcOrphanSnapshots($batchSize, $dryRun);
            $summary['snapshots_gc_deleted'] = $gc['count'];
            $summary['bytes_saved_estimate'] += $gc['bytes_saved'];

            // E. Opt-in InnoDB space reclaim (OPTIMIZE TABLE dengan cek free disk space)
            if ($wantOptimize && ! $dryRun && $this->isMySqlDriver()) {
                $summary['optimized_tables'] = $this->optimizeFragmentedTables();
            }
        } catch (\Throwable $e) {
            $summary['status'] = 'failed';
            $summary['reason'] = mb_substr($e->getMessage(), 0, 190);
            log_message('error', 'SleepLogConsolidator failed: ' . $e->getMessage());
        } finally {
            if (is_string($lockToken)) {
                $this->releaseLock($lockToken);
            }
        }

        return $this->finalizeRun($summary, $startedMicro, ! $dryRun);
    }

    /**
     * Tier-1: Deduplikasi + gzip `test_logs.question_text` untuk attempt selesai yang melewati masa dingin.
     *
     * @return array{count:int, bytes_saved:int}
     */
    private function compactTestLogs(int $batchSize, int $maxBatches, bool $dryRun): array
    {
        $cutoff = date('Y-m-d H:i:s', $this->nowTs - ((int) $this->config['log_snapshot_cool_days'] * 86400));
        $totalCount = 0;
        $totalSaved = 0;

        $limit = max(1, (int) $batchSize);
        for ($b = 0; $b < $maxBatches; $b++) {
            $query = $this->db->query(
                "SELECT tl.id, tl.question_text
                 FROM test_logs tl
                 INNER JOIN test_attempts ta ON ta.id = tl.test_attempt_id
                 WHERE ta.status = ?
                   AND (ta.finished_at IS NOT NULL AND ta.finished_at <= ?)
                   AND tl.question_snapshot_id IS NULL
                   AND tl.question_text IS NOT NULL
                   AND tl.question_text <> ''
                 ORDER BY tl.id ASC
                 LIMIT {$limit}",
                [AttemptStatus::COMPLETED->value, $cutoff]
            );
            $rows = $this->resultOrThrow($query, 'compactTestLogs');

            if ($rows === []) {
                break;
            }

            if ($dryRun) {
                $seen = [];
                foreach ($rows as $row) {
                    $txt = (string) $row->question_text;
                    $raw = strlen($txt);
                    $hash = hash('sha256', $txt);
                    if (! isset($seen[$hash])) {
                        $seen[$hash] = true;
                        $gz = gzencode($txt, 6);
                        $gzLen = $gz === false ? $raw : strlen($gz);
                        $totalSaved += max(0, $raw - $gzLen);
                    } else {
                        $totalSaved += $raw;
                    }
                    $totalCount++;
                }
                // Dry-run tidak mengubah DB -> stop setelah 1 batch sample atau lanjut via offset id
                break;
            }

            $this->db->transStart();
            foreach ($rows as $row) {
                $txt = (string) $row->question_text;
                $stored = SnapshotHydrator::storeOrFind($this->db, $txt);
                $this->db->table('test_logs')
                    ->where('id', (int) $row->id)
                    ->update([
                        'question_snapshot_id' => $stored['id'],
                        'question_text'        => null,
                    ]);

                $raw = strlen($txt);
                $totalSaved += $stored['created'] ? max(0, $raw - $stored['gz_bytes']) : $raw;
                $totalCount++;
            }
            $this->db->transComplete();

            if (count($rows) < $batchSize) {
                break;
            }
        }

        return ['count' => $totalCount, 'bytes_saved' => $totalSaved];
    }

    /**
     * Tier-1: Deduplikasi + gzip `test_log_answers.answer_text` untuk attempt selesai yang melewati masa dingin.
     *
     * @return array{count:int, bytes_saved:int}
     */
    private function compactTestLogAnswers(int $batchSize, int $maxBatches, bool $dryRun): array
    {
        $cutoff = date('Y-m-d H:i:s', $this->nowTs - ((int) $this->config['log_snapshot_cool_days'] * 86400));
        $totalCount = 0;
        $totalSaved = 0;

        $limit = max(1, (int) $batchSize);
        for ($b = 0; $b < $maxBatches; $b++) {
            $query = $this->db->query(
                "SELECT tla.id, tla.answer_text
                 FROM test_log_answers tla
                 INNER JOIN test_logs tl ON tl.id = tla.test_log_id
                 INNER JOIN test_attempts ta ON ta.id = tl.test_attempt_id
                 WHERE ta.status = ?
                   AND (ta.finished_at IS NOT NULL AND ta.finished_at <= ?)
                   AND tla.answer_snapshot_id IS NULL
                   AND tla.answer_text IS NOT NULL
                   AND tla.answer_text <> ''
                 ORDER BY tla.id ASC
                 LIMIT {$limit}",
                [AttemptStatus::COMPLETED->value, $cutoff]
            );
            $rows = $this->resultOrThrow($query, 'compactTestLogAnswers');

            if ($rows === []) {
                break;
            }

            if ($dryRun) {
                $seen = [];
                foreach ($rows as $row) {
                    $txt = (string) $row->answer_text;
                    $raw = strlen($txt);
                    $hash = hash('sha256', $txt);
                    if (! isset($seen[$hash])) {
                        $seen[$hash] = true;
                        $gz = gzencode($txt, 6);
                        $gzLen = $gz === false ? $raw : strlen($gz);
                        $totalSaved += max(0, $raw - $gzLen);
                    } else {
                        $totalSaved += $raw;
                    }
                    $totalCount++;
                }
                break;
            }

            $this->db->transStart();
            foreach ($rows as $row) {
                $txt = (string) $row->answer_text;
                $stored = SnapshotHydrator::storeOrFind($this->db, $txt);
                $this->db->table('test_log_answers')
                    ->where('id', (int) $row->id)
                    ->update([
                        'answer_snapshot_id' => $stored['id'],
                        'answer_text'        => null,
                    ]);

                $raw = strlen($txt);
                $totalSaved += $stored['created'] ? max(0, $raw - $stored['gz_bytes']) : $raw;
                $totalCount++;
            }
            $this->db->transComplete();

            if (count($rows) < $batchSize) {
                break;
            }
        }

        return ['count' => $totalCount, 'bytes_saved' => $totalSaved];
    }

    /**
     * Tier-2 (Opt-In): Pangkas baris mentah `test_log_answers` & `test_logs`
     * khusus untuk attempt selesai dari ujian yang sudah diarsipkan/dihapus dan tua.
     *
     * @return array{attempts:int, bytes_saved:int}
     */
    private function pruneArchivedAttemptLogs(int $batchSize, int $maxBatches, bool $dryRun): array
    {
        if (! $this->db->fieldExists('logs_pruned_at', 'test_attempts')) {
            return ['attempts' => 0, 'bytes_saved' => 0];
        }

        $hasArchivedAt = $this->db->fieldExists('archived_at', 'tests');
        $archiveCond   = $hasArchivedAt
            ? '(t.archived_at IS NOT NULL OR t.deleted_at IS NOT NULL)'
            : '(t.deleted_at IS NOT NULL)';

        $cutoff = date('Y-m-d H:i:s', $this->nowTs - ((int) $this->config['log_prune_archived_days'] * 86400));
        $attemptBatchLimit = max(10, (int) floor($batchSize / 10));
        $prunedAttempts = 0;
        $bytesSaved = 0;

        for ($b = 0; $b < $maxBatches; $b++) {
            $query = $this->db->query(
                "SELECT ta.id
                 FROM test_attempts ta
                 INNER JOIN tests t ON t.id = ta.test_id
                 WHERE ta.status = ?
                   AND ta.logs_pruned_at IS NULL
                   AND ta.finished_at IS NOT NULL
                   AND ta.finished_at <= ?
                   AND {$archiveCond}
                 ORDER BY ta.id ASC
                 LIMIT {$attemptBatchLimit}",
                [AttemptStatus::COMPLETED->value, $cutoff]
            );
            $attempts = $this->resultOrThrow($query, 'pruneArchivedAttemptLogs');

            if ($attempts === []) {
                break;
            }

            $attemptIds = array_map(static fn ($r): int => (int) $r->id, $attempts);
            $logCount = (int) $this->db->table('test_logs')->whereIn('test_attempt_id', $attemptIds)->countAllResults();

            if ($dryRun) {
                $prunedAttempts += count($attemptIds);
                $bytesSaved += $logCount * 512;
                break;
            }

            $this->db->transStart();
            $logRows = $this->resultOrThrow(
                $this->db->table('test_logs')->select('id')->whereIn('test_attempt_id', $attemptIds)->get(),
                'pruneArchivedAttemptLogs:test_logs'
            );
            $logIds  = array_map(static fn ($r): int => (int) $r->id, $logRows);
            if ($logIds !== []) {
                foreach (array_chunk($logIds, 500) as $chunk) {
                    $this->db->table('test_log_answers')->whereIn('test_log_id', $chunk)->delete();
                }
            }
            $this->db->table('test_logs')->whereIn('test_attempt_id', $attemptIds)->delete();
            $this->db->table('test_attempts')
                ->whereIn('id', $attemptIds)
                ->update(['logs_pruned_at' => date('Y-m-d H:i:s', $this->nowTs)]);
            $this->db->transComplete();

            $prunedAttempts += count($attemptIds);
            $bytesSaved += $logCount * 512;

            if (count($attempts) < $attemptBatchLimit) {
                break;
            }
        }

        return ['attempts' => $prunedAttempts, 'bytes_saved' => $bytesSaved];
    }

    /**
     * Salience-aware roll-up + time/size vacuum untuk `activity_logs`.
     *
     * @return array{count:int, bytes_saved:int}
     */
    private function vacuumActivityLogs(int $batchSize, int $maxBatches, bool $dryRun): array
    {
        if (! $this->db->tableExists('activity_logs')) {
            return ['count' => 0, 'bytes_saved' => 0];
        }

        $lowCutoff  = date('Y-m-d H:i:s', $this->nowTs - ((int) $this->config['log_retention_activity_low_days'] * 86400));
        $highCutoff = date('Y-m-d H:i:s', $this->nowTs - ((int) $this->config['log_retention_activity_high_days'] * 86400));
        $maxBytes   = ((int) $this->config['log_max_mb_activity']) * 1024 * 1024;

        $pruned = 0;
        $bytesSaved = 0;
        $overSizeCap = $this->getTableSizeBytes('activity_logs') > $maxBytes;

        for ($b = 0; $b < $maxBatches; $b++) {
            $query = $overSizeCap
                ? $this->db->table('activity_logs')
                    ->select('id, user_id, action, created_at, description, user_agent')
                    ->orderBy('id', 'ASC')
                    ->limit($batchSize)
                    ->get()
                : $this->db->table('activity_logs')
                    ->select('id, user_id, action, created_at, description, user_agent')
                    ->where('created_at <=', $lowCutoff)
                    ->orderBy('id', 'ASC')
                    ->limit($batchSize)
                    ->get();
            $rows = $this->resultOrThrow($query, 'vacuumActivityLogs');

            if ($rows === []) {
                break;
            }

            $toDelete = [];
            $rollupBuckets = [];
            foreach ($rows as $row) {
                $action   = (string) ($row->action ?? 'unknown');
                $salience = LogSalienceClassifier::classifyActivityAction($action);
                $created  = (string) ($row->created_at ?? date('Y-m-d H:i:s', $this->nowTs));

                $eligible = false;
                if ($salience === LogSalienceClassifier::SALIENCE_LOW) {
                    $eligible = $overSizeCap || ($created <= $lowCutoff);
                } else {
                    // High-salience hanya dipangkas bila melewati retensi panjang
                    $eligible = ($created <= $highCutoff);
                }

                if (! $eligible) {
                    continue;
                }

                $toDelete[] = (int) $row->id;
                $bytesSaved += 256 + strlen((string) ($row->description ?? '')) + strlen((string) ($row->user_agent ?? ''));

                $day = substr($created, 0, 10);
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                    $day = date('Y-m-d', $this->nowTs);
                }
                $bKey = "{$day}|{$action}|{$salience}";
                if (! isset($rollupBuckets[$bKey])) {
                    $rollupBuckets[$bKey] = [
                        'date'     => $day,
                        'event'    => mb_substr($action, 0, 64),
                        'salience' => $salience,
                        'count'    => 0,
                        'users'    => [],
                    ];
                }
                $rollupBuckets[$bKey]['count']++;
                if (! empty($row->user_id)) {
                    $rollupBuckets[$bKey]['users'][(int) $row->user_id] = true;
                }
            }

            if ($toDelete === []) {
                break;
            }

            $pruned += count($toDelete);
            if ($dryRun) {
                break;
            }

            $this->db->transStart();
            foreach ($rollupBuckets as $bucket) {
                $this->upsertDailyRollup(
                    $bucket['date'],
                    'activity_logs',
                    $bucket['event'],
                    $bucket['salience'],
                    $bucket['count'],
                    count($bucket['users'])
                );
            }
            $this->db->table('activity_logs')->whereIn('id', $toDelete)->delete();
            $this->db->transComplete();

            if ($overSizeCap) {
                $overSizeCap = $this->getTableSizeBytes('activity_logs') > $maxBytes;
            }
            if (count($rows) < $batchSize) {
                break;
            }
        }

        return ['count' => $pruned, 'bytes_saved' => $bytesSaved];
    }

    /**
     * Salience-aware roll-up + time/size vacuum untuk `exam_kiosk_events`.
     *
     * @return array{count:int, bytes_saved:int}
     */
    private function vacuumKioskEvents(int $batchSize, int $maxBatches, bool $dryRun): array
    {
        if (! $this->db->tableExists('exam_kiosk_events')) {
            return ['count' => 0, 'bytes_saved' => 0];
        }

        $lowCutoff  = date('Y-m-d H:i:s', $this->nowTs - ((int) $this->config['log_retention_kiosk_low_days'] * 86400));
        $highCutoff = date('Y-m-d H:i:s', $this->nowTs - ((int) $this->config['log_retention_kiosk_high_days'] * 86400));
        $maxBytes   = ((int) $this->config['log_max_mb_kiosk']) * 1024 * 1024;

        $pruned = 0;
        $bytesSaved = 0;
        $overSizeCap = $this->getTableSizeBytes('exam_kiosk_events') > $maxBytes;

        for ($b = 0; $b < $maxBatches; $b++) {
            $query = $overSizeCap
                ? $this->db->table('exam_kiosk_events')
                    ->select('id, student_id, event_type, event_details, created_at')
                    ->orderBy('id', 'ASC')
                    ->limit($batchSize)
                    ->get()
                : $this->db->table('exam_kiosk_events')
                    ->select('id, student_id, event_type, event_details, created_at')
                    ->where('created_at <=', $lowCutoff)
                    ->orderBy('id', 'ASC')
                    ->limit($batchSize)
                    ->get();
            $rows = $this->resultOrThrow($query, 'vacuumKioskEvents');

            if ($rows === []) {
                break;
            }

            $toDelete = [];
            $rollupBuckets = [];
            foreach ($rows as $row) {
                $eventType = (string) ($row->event_type ?? 'unknown');
                $salience  = LogSalienceClassifier::classifyKioskEventType($eventType);
                $created   = (string) ($row->created_at ?? date('Y-m-d H:i:s', $this->nowTs));

                $eligible = $salience === LogSalienceClassifier::SALIENCE_LOW
                    ? ($overSizeCap || ($created <= $lowCutoff))
                    : ($created <= $highCutoff);

                if (! $eligible) {
                    continue;
                }

                $toDelete[] = (int) $row->id;
                $bytesSaved += 200 + strlen((string) ($row->event_details ?? ''));

                $day = substr($created, 0, 10);
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                    $day = date('Y-m-d', $this->nowTs);
                }
                $bKey = "{$day}|{$eventType}|{$salience}";
                if (! isset($rollupBuckets[$bKey])) {
                    $rollupBuckets[$bKey] = [
                        'date'     => $day,
                        'event'    => mb_substr($eventType, 0, 64),
                        'salience' => $salience,
                        'count'    => 0,
                        'users'    => [],
                    ];
                }
                $rollupBuckets[$bKey]['count']++;
                if (! empty($row->student_id)) {
                    $rollupBuckets[$bKey]['users'][(int) $row->student_id] = true;
                }
            }

            if ($toDelete === []) {
                break;
            }

            $pruned += count($toDelete);
            if ($dryRun) {
                break;
            }

            $this->db->transStart();
            foreach ($rollupBuckets as $bucket) {
                $this->upsertDailyRollup(
                    $bucket['date'],
                    'exam_kiosk_events',
                    $bucket['event'],
                    $bucket['salience'],
                    $bucket['count'],
                    count($bucket['users'])
                );
            }
            $this->db->table('exam_kiosk_events')->whereIn('id', $toDelete)->delete();
            $this->db->transComplete();

            if ($overSizeCap) {
                $overSizeCap = $this->getTableSizeBytes('exam_kiosk_events') > $maxBytes;
            }
            if (count($rows) < $batchSize) {
                break;
            }
        }

        return ['count' => $pruned, 'bytes_saved' => $bytesSaved];
    }

    /**
     * Roll-up + time/size vacuum untuk `intruder_reports`.
     *
     * @return array{count:int, bytes_saved:int}
     */
    private function vacuumIntruderReports(int $batchSize, int $maxBatches, bool $dryRun): array
    {
        if (! $this->db->tableExists('intruder_reports')) {
            return ['count' => 0, 'bytes_saved' => 0];
        }

        $cutoff   = date('Y-m-d H:i:s', $this->nowTs - ((int) $this->config['log_retention_intruder_days'] * 86400));
        $maxBytes = ((int) $this->config['log_max_mb_intruder']) * 1024 * 1024;
        $pruned   = 0;
        $bytesSaved = 0;
        $overSizeCap = $this->getTableSizeBytes('intruder_reports') > $maxBytes;

        for ($b = 0; $b < $maxBatches; $b++) {
            $query = $overSizeCap
                ? $this->db->table('intruder_reports')
                    ->select('id, ip_address, created_at')
                    ->orderBy('id', 'ASC')
                    ->limit($batchSize)
                    ->get()
                : $this->db->table('intruder_reports')
                    ->select('id, ip_address, created_at')
                    ->where('created_at <=', $cutoff)
                    ->orderBy('id', 'ASC')
                    ->limit($batchSize)
                    ->get();
            $rows = $this->resultOrThrow($query, 'vacuumIntruderReports');

            if ($rows === []) {
                break;
            }

            $toDelete = [];
            $rollupBuckets = [];
            foreach ($rows as $row) {
                $toDelete[] = (int) $row->id;
                $bytesSaved += 512;

                $created = (string) ($row->created_at ?? date('Y-m-d H:i:s', $this->nowTs));
                $day = substr($created, 0, 10);
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                    $day = date('Y-m-d', $this->nowTs);
                }
                $eventKey = 'intruder_report';
                $bKey = "{$day}|{$eventKey}";
                if (! isset($rollupBuckets[$bKey])) {
                    $rollupBuckets[$bKey] = [
                        'date'  => $day,
                        'event' => $eventKey,
                        'count' => 0,
                        'ips'   => [],
                    ];
                }
                $rollupBuckets[$bKey]['count']++;
                if (! empty($row->ip_address)) {
                    $rollupBuckets[$bKey]['ips'][(string) $row->ip_address] = true;
                }
            }

            $pruned += count($toDelete);
            if ($dryRun) {
                break;
            }

            $this->db->transStart();
            foreach ($rollupBuckets as $bucket) {
                $this->upsertDailyRollup(
                    $bucket['date'],
                    'intruder_reports',
                    $bucket['event'],
                    LogSalienceClassifier::SALIENCE_HIGH,
                    $bucket['count'],
                    count($bucket['ips'])
                );
            }
            $this->db->table('intruder_reports')->whereIn('id', $toDelete)->delete();
            $this->db->transComplete();

            if ($overSizeCap) {
                $overSizeCap = $this->getTableSizeBytes('intruder_reports') > $maxBytes;
            }
            if (count($rows) < $batchSize) {
                break;
            }
        }

        return ['count' => $pruned, 'bytes_saved' => $bytesSaved];
    }

    /**
     * Garbage-collect baris `content_snapshots` yang tidak lagi dirujuk oleh `test_logs` maupun `test_log_answers`.
     *
     * @return array{count:int, bytes_saved:int}
     */
    private function gcOrphanSnapshots(int $batchSize, bool $dryRun): array
    {
        $limit = max(1, (int) $batchSize);
        $query = $this->db->query(
            "SELECT cs.id, cs.gz_bytes
             FROM content_snapshots cs
             LEFT JOIN test_logs tl ON tl.question_snapshot_id = cs.id
             LEFT JOIN test_log_answers tla ON tla.answer_snapshot_id = cs.id
             WHERE tl.id IS NULL AND tla.id IS NULL
             ORDER BY cs.id ASC
             LIMIT {$limit}"
        );
        $rows = $this->resultOrThrow($query, 'gcOrphanSnapshots');

        if ($rows === []) {
            return ['count' => 0, 'bytes_saved' => 0];
        }

        $ids = [];
        $bytesSaved = 0;
        foreach ($rows as $row) {
            $ids[] = (int) $row->id;
            $bytesSaved += (int) ($row->gz_bytes ?? 0);
        }

        if (! $dryRun) {
            $this->db->table('content_snapshots')->whereIn('id', $ids)->delete();
        }

        return ['count' => count($ids), 'bytes_saved' => $bytesSaved];
    }

    private function upsertDailyRollup(
        string $date,
        string $sourceTable,
        string $eventKey,
        int $salience,
        int $countDelta,
        int $uniqueUsersDelta
    ): void {
        $now = date('Y-m-d H:i:s', $this->nowTs);

        if ($this->isMySqlDriver()) {
            $this->db->query(
                "INSERT INTO log_daily_rollups (rollup_date, source_table, event_key, salience, event_count, unique_users, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   event_count = event_count + VALUES(event_count),
                   unique_users = unique_users + VALUES(unique_users),
                   updated_at = VALUES(updated_at)",
                [$date, $sourceTable, $eventKey, $salience, $countDelta, $uniqueUsersDelta, $now]
            );
            return;
        }

        // SQLite / generic fallback
        $existing = $this->db->table('log_daily_rollups')
            ->where('rollup_date', $date)
            ->where('source_table', $sourceTable)
            ->where('event_key', $eventKey)
            ->get()
            ->getRow();

        if ($existing !== null) {
            $this->db->table('log_daily_rollups')
                ->where('id', (int) $existing->id)
                ->update([
                    'event_count'  => (int) $existing->event_count + $countDelta,
                    'unique_users' => (int) $existing->unique_users + $uniqueUsersDelta,
                    'updated_at'   => $now,
                ]);
        } else {
            $this->db->table('log_daily_rollups')->insert([
                'rollup_date'  => $date,
                'source_table' => $sourceTable,
                'event_key'    => $eventKey,
                'salience'     => $salience,
                'event_count'  => $countDelta,
                'unique_users' => $uniqueUsersDelta,
                'updated_at'   => $now,
            ]);
        }
    }

    /**
     * Jalankan OPTIMIZE TABLE hanya bila DATA_FREE > 32 MB, fragmentasi > 20%,
     * dan free disk space >= 2x estimasi ukuran tabel aktif + 256 MB.
     *
     * @return list<string>
     */
    private function optimizeFragmentedTables(): array
    {
        $candidates = ['test_logs', 'test_log_answers', 'activity_logs', 'exam_kiosk_events', 'intruder_reports'];
        $optimized  = [];
        $freeDisk   = @disk_free_space(WRITEPATH);
        $minMargin  = 256 * 1024 * 1024;
        $minFreeGap = 32 * 1024 * 1024;

        foreach ($candidates as $table) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            $row = $this->db->query(
                "SELECT DATA_LENGTH, INDEX_LENGTH, DATA_FREE
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
                [$table]
            )->getRow();

            if ($row === null) {
                continue;
            }

            $activeBytes = (int) ($row->DATA_LENGTH ?? 0) + (int) ($row->INDEX_LENGTH ?? 0);
            $dataFree    = (int) ($row->DATA_FREE ?? 0);
            $totalBytes  = $activeBytes + $dataFree;

            if ($dataFree < $minFreeGap || $totalBytes <= 0) {
                continue;
            }
            if (($dataFree / $totalBytes) < 0.20) {
                continue;
            }
            if ($freeDisk !== false && $freeDisk < (($activeBytes * 2) + $minMargin)) {
                log_message('warning', "SleepLogConsolidator: skip OPTIMIZE TABLE {$table} karena free disk space tidak mencukupi.");
                continue;
            }

            try {
                $this->db->query("OPTIMIZE TABLE `{$table}`");
                $optimized[] = $table;
            } catch (\Throwable $e) {
                log_message('warning', "SleepLogConsolidator: OPTIMIZE TABLE {$table} gagal: " . $e->getMessage());
            }
        }

        return $optimized;
    }

    /**
     * Kumpulkan metrik storage tabel log, progres catch-up backlog, dan 5 riwayat siklus terakhir
     * untuk panel Admin `/admin/settings/system`.
     *
     * @return array<string, mixed>
     */
    public function getStorageMetrics(): array
    {
        $tables = ['test_logs', 'test_log_answers', 'content_snapshots', 'activity_logs', 'exam_kiosk_events', 'intruder_reports', 'log_daily_rollups'];
        $tableStats = [];

        foreach ($tables as $table) {
            $tableStats[$table] = $this->getTableMetrics($table);
        }

        $schemaReady = SnapshotHydrator::hasSnapshotSchema($this->db);
        $backlog = [
            'test_logs_compacted'        => 0,
            'test_logs_pending'          => 0,
            'test_logs_percent'          => 100.0,
            'test_log_answers_compacted' => 0,
            'test_log_answers_pending'   => 0,
            'test_log_answers_percent'   => 100.0,
        ];

        $snapshotStats = [
            'unique_snapshots' => 0,
            'total_raw_bytes'  => 0,
            'total_gz_bytes'   => 0,
            'compression_pct'  => 0.0,
        ];

        $recentRuns = [];

        if ($schemaReady) {
            $tlRow = $this->db->query(
                "SELECT
                    SUM(CASE WHEN tl.question_snapshot_id IS NOT NULL THEN 1 ELSE 0 END) AS compacted,
                    SUM(CASE WHEN tl.question_snapshot_id IS NULL AND tl.question_text IS NOT NULL AND tl.question_text <> '' THEN 1 ELSE 0 END) AS pending
                 FROM test_logs tl
                 INNER JOIN test_attempts ta ON ta.id = tl.test_attempt_id
                 WHERE ta.status = ?",
                [AttemptStatus::COMPLETED->value]
            )->getRow();

            $tlComp = (int) ($tlRow->compacted ?? 0);
            $tlPend = (int) ($tlRow->pending ?? 0);
            $tlTot  = $tlComp + $tlPend;
            $backlog['test_logs_compacted'] = $tlComp;
            $backlog['test_logs_pending']   = $tlPend;
            $backlog['test_logs_percent']   = $tlTot > 0 ? round(($tlComp / $tlTot) * 100, 1) : 100.0;

            $tlaRow = $this->db->query(
                "SELECT
                    SUM(CASE WHEN tla.answer_snapshot_id IS NOT NULL THEN 1 ELSE 0 END) AS compacted,
                    SUM(CASE WHEN tla.answer_snapshot_id IS NULL AND tla.answer_text IS NOT NULL AND tla.answer_text <> '' THEN 1 ELSE 0 END) AS pending
                 FROM test_log_answers tla
                 INNER JOIN test_logs tl ON tl.id = tla.test_log_id
                 INNER JOIN test_attempts ta ON ta.id = tl.test_attempt_id
                 WHERE ta.status = ?",
                [AttemptStatus::COMPLETED->value]
            )->getRow();

            $tlaComp = (int) ($tlaRow->compacted ?? 0);
            $tlaPend = (int) ($tlaRow->pending ?? 0);
            $tlaTot  = $tlaComp + $tlaPend;
            $backlog['test_log_answers_compacted'] = $tlaComp;
            $backlog['test_log_answers_pending']   = $tlaPend;
            $backlog['test_log_answers_percent']   = $tlaTot > 0 ? round(($tlaComp / $tlaTot) * 100, 1) : 100.0;

            $csRow = $this->db->query(
                'SELECT COUNT(*) AS cnt, COALESCE(SUM(raw_bytes), 0) AS raw_b, COALESCE(SUM(gz_bytes), 0) AS gz_b FROM content_snapshots'
            )->getRow();

            $rawB = (int) ($csRow->raw_b ?? 0);
            $gzB  = (int) ($csRow->gz_b ?? 0);
            $snapshotStats = [
                'unique_snapshots' => (int) ($csRow->cnt ?? 0),
                'total_raw_bytes'  => $rawB,
                'total_gz_bytes'   => $gzB,
                'compression_pct'  => $rawB > 0 ? round((1 - ($gzB / $rawB)) * 100, 1) : 0.0,
            ];

            if ($this->db->tableExists('log_consolidation_runs')) {
                $recentRuns = $this->db->table('log_consolidation_runs')
                    ->orderBy('id', 'DESC')
                    ->limit(5)
                    ->get()
                    ->getResultArray();
            }
        }

        return [
            'schema_ready'    => $schemaReady,
            'active_attempts' => $this->countActiveExamAttempts(),
            'in_sleep_window' => self::isWithinSleepWindow(
                (string) $this->config['log_sleep_window_start'],
                (string) $this->config['log_sleep_window_end'],
                $this->nowTs
            ),
            'tables'          => $tableStats,
            'backlog'         => $backlog,
            'snapshots'       => $snapshotStats,
            'recent_runs'     => $recentRuns,
            'config'          => $this->config,
        ];
    }

    /**
     * @return array{exists:bool, rows:int, data_bytes:int, index_bytes:int, total_bytes:int, data_free_bytes:int}
     */
    private function getTableMetrics(string $table): array
    {
        if (! $this->db->tableExists($table)) {
            return [
                'exists'          => false,
                'rows'            => 0,
                'data_bytes'      => 0,
                'index_bytes'     => 0,
                'total_bytes'     => 0,
                'data_free_bytes' => 0,
            ];
        }

        if ($this->isMySqlDriver()) {
            $row = $this->db->query(
                "SELECT TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH, DATA_FREE
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
                [$table]
            )->getRow();

            if ($row !== null) {
                $data  = (int) ($row->DATA_LENGTH ?? 0);
                $index = (int) ($row->INDEX_LENGTH ?? 0);
                return [
                    'exists'          => true,
                    'rows'            => (int) ($row->TABLE_ROWS ?? 0),
                    'data_bytes'      => $data,
                    'index_bytes'     => $index,
                    'total_bytes'     => $data + $index,
                    'data_free_bytes' => (int) ($row->DATA_FREE ?? 0),
                ];
            }
        }

        return [
            'exists'          => true,
            'rows'            => (int) $this->db->table($table)->countAllResults(),
            'data_bytes'      => 0,
            'index_bytes'     => 0,
            'total_bytes'     => 0,
            'data_free_bytes' => 0,
        ];
    }

    private function getTableSizeBytes(string $table): int
    {
        return $this->getTableMetrics($table)['total_bytes'];
    }

    private function isMySqlDriver(): bool
    {
        return stripos((string) $this->db->DBDriver, 'MySQL') !== false;
    }

    /**
     * @param mixed $queryResult
     * @return list<object>
     */
    private function resultOrThrow($queryResult, string $context): array
    {
        if ($queryResult === false || ! is_object($queryResult)) {
            $err = $this->db->error();
            $msg = is_array($err) && ! empty($err['message']) ? (string) $err['message'] : 'Query database gagal.';
            throw new \RuntimeException("{$context}: {$msg}");
        }
        return $queryResult->getResult();
    }

    /**
     * @return string|false|null string token bila lock didapat, false bila lock sedang dipakai, null bila Redis tidak aktif.
     */
    private function acquireLock(): string|false|null
    {
        try {
            $redis = RedisClient::getInstance();
            if ($redis === null) {
                return null;
            }
            $token = bin2hex(random_bytes(8));
            $ok = $redis->set(self::LOCK_KEY, $token, ['nx', 'ex' => self::LOCK_TTL]);
            return $ok ? $token : false;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function releaseLock(string $token): void
    {
        try {
            $redis = RedisClient::getInstance();
            if ($redis === null) {
                return;
            }
            if ($redis->get(self::LOCK_KEY) === $token) {
                $redis->del(self::LOCK_KEY);
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, mixed>
     */
    private function finalizeRun(array $summary, float $startedMicro, bool $persist): array
    {
        $summary['duration_ms'] = (int) round((microtime(true) - $startedMicro) * 1000);
        $summary['finished_at'] = date('Y-m-d H:i:s');

        if ($persist && $this->db->tableExists('log_consolidation_runs')) {
            try {
                $this->db->table('log_consolidation_runs')->insert([
                    'trigger_mode'               => (string) $summary['trigger_mode'],
                    'status'                     => (string) $summary['status'],
                    'reason'                     => $summary['reason'],
                    'test_logs_compacted'        => (int) $summary['test_logs_compacted'],
                    'test_log_answers_compacted' => (int) $summary['test_log_answers_compacted'],
                    'archived_attempts_pruned'   => (int) $summary['archived_attempts_pruned'],
                    'activity_logs_pruned'       => (int) $summary['activity_logs_pruned'],
                    'kiosk_events_pruned'        => (int) $summary['kiosk_events_pruned'],
                    'intruder_reports_pruned'    => (int) $summary['intruder_reports_pruned'],
                    'snapshots_gc_deleted'       => (int) $summary['snapshots_gc_deleted'],
                    'bytes_saved_estimate'       => (int) $summary['bytes_saved_estimate'],
                    'duration_ms'                => (int) $summary['duration_ms'],
                    'started_at'                 => (string) $summary['started_at'],
                    'finished_at'                => (string) $summary['finished_at'],
                ]);
            } catch (\Throwable $e) {
                log_message('warning', 'Gagal mencatat log_consolidation_runs: ' . $e->getMessage());
            }
        }

        return $summary;
    }
}
