<?php

namespace App\Commands;

use App\Libraries\SleepLogConsolidator;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Menjalankan satu siklus konsolidasi & vacuum log (Journald + Sleep Mechanism).
 *
 * Contoh:
 *   php spark logs:consolidate
 *   php spark logs:consolidate --dry-run
 *   php spark logs:consolidate --force --max-batches=100
 *   php spark logs:consolidate --force --optimize
 */
class LogsConsolidate extends BaseCommand
{
    protected $group       = 'Maintenance';
    protected $name        = 'logs:consolidate';
    protected $description = 'Konsolidasi snapshot test_logs dan vacuum log sistem (Journald + Sleep Mechanism).';
    protected $usage       = 'logs:consolidate [--dry-run] [--force] [--max-batches=N] [--optimize]';
    protected $options     = [
        '--dry-run'     => 'Simulasi tanpa mengubah data di database.',
        '--force'       => 'Abaikan jendela jam tidur (tetap menolak mutasi jika ada ujian aktif).',
        '--max-batches' => 'Batas maksimum batch per tabel untuk siklus ini (1-500).',
        '--optimize'    => 'Jalankan OPTIMIZE TABLE pada tabel yang terfragmentasi berat (dengan cek disk).',
    ];

    public function run(array $params)
    {
        $dryRun     = array_key_exists('dry-run', $params) || CLI::getOption('dry-run') !== null;
        $force      = array_key_exists('force', $params) || CLI::getOption('force') !== null;
        $optimize   = array_key_exists('optimize', $params) || CLI::getOption('optimize') !== null;
        $maxBatches = CLI::getOption('max-batches');
        if ($maxBatches === null && isset($params['max-batches'])) {
            $maxBatches = $params['max-batches'];
        }

        $consolidator = new SleepLogConsolidator();
        $result = $consolidator->run([
            'dry_run'      => $dryRun,
            'force'        => $force,
            'trigger_mode' => $force ? 'cli-force' : 'cron',
            'max_batches'  => is_numeric($maxBatches) ? (int) $maxBatches : null,
            'optimize'     => $optimize ? true : null,
        ]);

        $status = (string) ($result['status'] ?? 'unknown');
        $prefix = $dryRun ? '[DRY-RUN] ' : '';

        if ($status === 'skipped') {
            CLI::write($prefix . 'logs:consolidate — dilewati: ' . ($result['reason'] ?? '-'), 'yellow');
            return EXIT_SUCCESS;
        }

        if ($status === 'failed') {
            CLI::error($prefix . 'logs:consolidate — gagal: ' . ($result['reason'] ?? '-'));
            return EXIT_ERROR;
        }

        $savedKb = round(((int) ($result['bytes_saved_estimate'] ?? 0)) / 1024, 1);
        CLI::write(sprintf(
            '%slogs:consolidate — selesai dalam %d ms | test_logs=%d, test_log_answers=%d, arsip=%d, activity=%d, kiosk=%d, intruder=%d, gc_snap=%d, hemat≈%s KB',
            $prefix,
            (int) ($result['duration_ms'] ?? 0),
            (int) ($result['test_logs_compacted'] ?? 0),
            (int) ($result['test_log_answers_compacted'] ?? 0),
            (int) ($result['archived_attempts_pruned'] ?? 0),
            (int) ($result['activity_logs_pruned'] ?? 0),
            (int) ($result['kiosk_events_pruned'] ?? 0),
            (int) ($result['intruder_reports_pruned'] ?? 0),
            (int) ($result['snapshots_gc_deleted'] ?? 0),
            number_format($savedKb, 1)
        ), 'green');

        if (! empty($result['optimized_tables'])) {
            CLI::write('  OPTIMIZE TABLE dijalankan pada: ' . implode(', ', $result['optimized_tables']), 'cyan');
        }

        return EXIT_SUCCESS;
    }
}
