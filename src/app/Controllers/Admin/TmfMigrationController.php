<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\Import\ImportFailure;
use App\Libraries\Import\ImportQueue;
use App\Models\ActivityLogModel;
use App\Models\ModuleModel;

/**
 * Admin-only controller for migrating legacy TMF / TCExam data (.xml, .json, .sql)
 * into CBT-MF via a two-phase Dry-Run Preview -> Background Queue Commit workflow.
 */
class TmfMigrationController extends BaseController
{
    private const MAX_UPLOAD_BYTES   = 128 * 1024 * 1024; // 128 MiB (.sql streaming; .xml/.json capped at 32 MiB in parser)
    private const MAX_CHUNK_BYTES    = 4 * 1024 * 1024;   // UI sends 1.5 MiB multipart chunks
    private const STAGING_TTL_SECOND = 3600;              // 1 hour staging retention for dry-run -> commit reuse
    private const ALLOWED_EXTENSIONS = ['xml', 'json', 'sql'];

    private ModuleModel $moduleModel;
    private ActivityLogModel $activityLog;

    public function __construct()
    {
        $this->moduleModel = new ModuleModel();
        $this->activityLog = new ActivityLogModel();
    }

    public function index()
    {
        if (session()->get('role') !== 'admin') {
            return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', [
                'message' => 'Anda tidak memiliki akses ke halaman ini.',
            ]));
        }

        $this->pruneStagingDir();
        $queue = new ImportQueue();

        return view('admin/settings/tmf_migration', [
            'title'          => 'Migrasi Data TMF / TCExam',
            'modules'        => $this->moduleModel->orderBy('name', 'ASC')->findAll(),
            'workerAlive'    => $queue->workerAlive(),
            'questionsCount' => (int) \Config\Database::connect()->table('questions')->where('deleted_at', null)->countAllResults(),
        ]);
    }

    /**
     * Permanently clears all Bank Soal records (`answers`, `questions`, `topics`,
     * `subjects`, and `modules` except default id=1 if present) so admins can re-import
     * cleanly from scratch. Does not delete exams, attempts, or student accounts.
     */
    public function purgeBankSoal()
    {
        $userId = (int) session()->get('user_id');
        if ($userId < 1 || session()->get('role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'error',
                'message'   => 'Akses ditolak.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $db = \Config\Database::connect();
        $qCount   = (int) $db->table('questions')->countAllResults();
        $subCount = (int) $db->table('subjects')->countAllResults();
        $modCount = (int) $db->table('modules')->where('id !=', 1)->countAllResults();

        $db->resetTransStatus()->transException(true);
        if (! $db->transBegin()) {
            return $this->response->setStatusCode(503)->setJSON([
                'status'    => 'error',
                'message'   => 'Database sedang sibuk. Coba lagi sesaat.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        try {
            if ($db->tableExists('test_subjects')) {
                $db->table('test_subjects')->where('id >', 0)->delete();
            }
            $db->table('answers')->where('id >', 0)->delete();
            $db->table('questions')->where('id >', 0)->delete();
            if ($db->tableExists('topics')) {
                $db->table('topics')->where('id >', 0)->delete();
            }
            $db->table('subjects')->where('id >', 0)->delete();
            $db->table('modules')->where('id !=', 1)->delete();

            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new \RuntimeException('Transaksi pengosongan Bank Soal gagal disimpan.');
            }

            service('cache')->delete('admin_dashboard_chart');

            $this->activityLog->log(
                'purge_bank_soal',
                $userId,
                'question',
                null,
                "Mengosongkan seluruh Bank Soal ({$qCount} soal, {$subCount} subjek, {$modCount} modul)"
            );

            return $this->response->setJSON([
                'status'          => 'ok',
                'deleted_modules' => $modCount,
                'deleted_subjects'=> $subCount,
                'deleted_questions'=> $qCount,
                'csrf_hash'       => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            try {
                $db->transRollback();
            } catch (\Throwable $ignored) {
            }

            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'message'   => 'Gagal mengosongkan Bank Soal: ' . $e->getMessage(),
                'csrf_hash' => csrf_hash(),
            ]);
        }
    }

    /**
     * Multipart chunked upload (`FormData` with `$_FILES['chunk']`) so CI4's CSRF
     * `Security::removeTokenInRequest()` never mutates payload bytes, and large
     * `.json`/`.sql` exports bypass small reverse-proxy / PHP upload limits cleanly.
     */
    public function uploadChunk()
    {
        $userId = (int) session()->get('user_id');
        if ($userId < 1 || session()->get('role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Akses ditolak.',
            ]);
        }

        $chunkIndex  = (int) ($this->request->getPost('chunk_index') ?? -1);
        $totalChunks = (int) ($this->request->getPost('total_chunks') ?? 0);
        $totalSize   = (int) ($this->request->getPost('total_size') ?? 0);
        $extension   = strtolower(trim((string) ($this->request->getPost('extension') ?? '')));
        $uploadId    = strtolower(trim((string) ($this->request->getPost('upload_id') ?? '')));

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Format berkas tidak didukung. Gunakan berkas .xml, .json, atau .sql dari TMF/TCExam.',
            ]);
        }

        if ($chunkIndex < 0 || $totalChunks < 1 || $chunkIndex >= $totalChunks) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Metadata potongan unggahan (chunk) tidak valid.',
            ]);
        }

        $maxAllowed = $extension === 'sql' ? self::MAX_UPLOAD_BYTES : (32 * 1024 * 1024);
        if ($totalSize < 16 || $totalSize > $maxAllowed) {
            $limitMb = (int) ($maxAllowed / (1024 * 1024));

            return $this->response->setStatusCode(413)->setJSON([
                'status'  => 'error',
                'message' => "Ukuran berkas .{$extension} tidak valid (maksimal {$limitMb} MB).",
            ]);
        }

        $uploadedChunk = $this->request->getFile('chunk');
        if ($uploadedChunk === null || ! $uploadedChunk->isValid() || $uploadedChunk->hasMoved()) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Potongan berkas (chunk) tidak diterima dengan benar.',
            ]);
        }

        $tmpChunkPath = $uploadedChunk->getTempName();
        $chunkLen     = (int) @filesize($tmpChunkPath);
        $rawChunk     = ($chunkLen > 0 && $chunkLen <= self::MAX_CHUNK_BYTES)
            ? (string) @file_get_contents($tmpChunkPath)
            : '';

        if ($chunkLen === 0 || $chunkLen > self::MAX_CHUNK_BYTES || strlen($rawChunk) !== $chunkLen) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Ukuran chunk unggahan tidak valid.',
            ]);
        }

        $stagingDir = $this->stagingDir();
        $this->pruneStagingDir();

        if ($chunkIndex === 0) {
            if (! $this->looksLikeExpectedTextFormat($rawChunk, $extension)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => "Isi berkas tidak sesuai dengan format ekspor .{$extension} TMF/TCExam (berkas biner atau arsip terkompresi harus diekstrak terlebih dahulu).",
                ]);
            }

            $uploadId = bin2hex(random_bytes(16));
            $partPath = $this->stagedFilePath($userId, $uploadId, $extension) . '.part';
            if (@file_put_contents($partPath, $rawChunk, LOCK_EX) === false) {
                return $this->response->setStatusCode(500)->setJSON([
                    'status'  => 'error',
                    'message' => 'Gagal menulis potongan pertama berkas TMF.',
                ]);
            }
            @chmod($partPath, 0600);
        } else {
            if (! preg_match('/^[a-f0-9]{32}$/D', $uploadId)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Upload ID tidak valid.',
                ]);
            }

            $partPath = $this->stagedFilePath($userId, $uploadId, $extension) . '.part';
            if (! is_file($partPath)) {
                return $this->response->setStatusCode(404)->setJSON([
                    'status'  => 'error',
                    'message' => 'Sesi unggahan tidak ditemukan atau sudah kedaluwarsa.',
                ]);
            }

            if ((int) filesize($partPath) + $chunkLen > $totalSize) {
                @unlink($partPath);

                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Ukuran unggahan melebihi deklarasi awal.',
                ]);
            }

            if (@file_put_contents($partPath, $rawChunk, FILE_APPEND | LOCK_EX) === false) {
                return $this->response->setStatusCode(500)->setJSON([
                    'status'  => 'error',
                    'message' => 'Gagal menyambung potongan berkas TMF.',
                ]);
            }
        }

        clearstatcache(true, $partPath);
        $received = (int) filesize($partPath);
        $complete = ($chunkIndex === $totalChunks - 1);

        if ($complete) {
            if ($received !== $totalSize) {
                @unlink($partPath);

                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Ukuran total berkas tidak cocok (unggahan terpotong).',
                ]);
            }

            $finalPath = $this->stagedFilePath($userId, $uploadId, $extension);
            if (! @rename($partPath, $finalPath)) {
                @unlink($partPath);

                return $this->response->setStatusCode(500)->setJSON([
                    'status'  => 'error',
                    'message' => 'Gagal memfinalisasi berkas TMF.',
                ]);
            }
            @chmod($finalPath, 0600);
        }

        return $this->response->setJSON([
            'status'         => 'ok',
            'upload_id'      => $uploadId,
            'extension'      => $extension,
            'received_bytes' => $received,
            'complete'       => $complete,
            'csrf_hash'      => csrf_hash(),
        ]);
    }

    /**
     * Enqueues either a Dry-Run Preview (`dry_run = 1`) or the real Commit (`dry_run = 0`)
     * into `ImportQueue` for asynchronous execution by `ex_php_import_worker`.
     */
    public function enqueue()
    {
        $userId = (int) session()->get('user_id');
        if ($userId < 1 || session()->get('role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Akses ditolak.',
            ]);
        }

        $uploadId        = strtolower(trim((string) ($this->request->getPost('upload_id') ?? '')));
        $extension       = strtolower(trim((string) ($this->request->getPost('extension') ?? '')));
        $requestId       = trim((string) ($this->request->getPost('request_id') ?? ''));
        $dryRun          = ((string) ($this->request->getPost('dry_run') ?? '1')) === '1';
        $importQuestions = ((string) ($this->request->getPost('import_questions') ?? '1')) === '1';
        $importStudents  = ((string) ($this->request->getPost('import_students') ?? '0')) === '1';
        $mcmaMode        = ((string) ($this->request->getPost('mcma_mode') ?? 'type2')) === 'type5' ? 'type5' : 'type2';
        $targetModuleId  = trim((string) ($this->request->getPost('target_module_id') ?? 'preserve'));
        $fallbackPw      = (string) ($this->request->getPost('fallback_password') ?? '');

        if (! preg_match('/^[a-f0-9]{32}$/D', $uploadId) || ! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'message'   => 'Referensi berkas unggahan TMF tidak valid.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        if (! $importQuestions && ! $importStudents) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'message'   => 'Pilih minimal satu cakupan data yang ingin dimigrasikan (Bank Soal atau Akun Siswa).',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        if ($targetModuleId !== 'preserve' && ! ctype_digit($targetModuleId)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'message'   => 'Pilihan modul tujuan tidak valid.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $stagedPath = $this->stagedFilePath($userId, $uploadId, $extension);
        if (! is_file($stagedPath) || ! is_readable($stagedPath)) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'    => 'error',
                'message'   => 'Berkas TMF yang diunggah sudah kedaluwarsa (lebih dari 1 jam) atau telah selesai diproses. Silakan pilih ulang berkas.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        if ($requestId === '') {
            $requestId = bin2hex(random_bytes(16));
        }

        try {
            $queue   = new ImportQueue();
            $options = [
                'dry_run'           => $dryRun,
                'extension'         => $extension,
                'import_questions'  => $importQuestions,
                'import_students'   => $importStudents,
                'mcma_mode'         => $mcmaMode,
                'target_module_id'  => $targetModuleId,
                'fallback_password' => $fallbackPw,
            ];

            $job = $queue->enqueue('tmf', $userId, $stagedPath, $options, $requestId, $extension);

            if (! $dryRun) {
                // Clean up staged source once copied into ImportQueue's job spool
                @unlink($stagedPath);
                $this->activityLog->log(
                    'tmf_migration_queued',
                    $userId,
                    'system',
                    null,
                    "Menjadwalkan migrasi data TMF (.{$extension}) job {$job['job_id']}"
                );
            } else {
                // Refresh staging TTL so user has plenty of time to inspect preview
                @touch($stagedPath);
            }

            $job['worker_alive'] = $queue->workerAlive();
            $job['csrf_hash']    = csrf_hash();

            return $this->response->setStatusCode(202)->setHeader('Cache-Control', 'no-store')->setJSON($job);
        } catch (\Throwable $e) {
            $failure = ImportFailure::from($e);

            return $this->response->setStatusCode($failure->httpStatus)->setJSON([
                'status'    => 'error',
                'message'   => $failure->getMessage(),
                'csrf_hash' => csrf_hash(),
            ]);
        }
    }

    private function stagingDir(): string
    {
        $base = (string) env('IMPORT_QUEUE_PATH', WRITEPATH . 'imports');
        $dir  = rtrim($base, '/') . '/tmf_staging';
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        @chmod($dir, 0700);

        return $dir;
    }

    private function stagedFilePath(int $userId, string $uploadId, string $extension): string
    {
        return $this->stagingDir() . '/u' . $userId . '_' . $uploadId . '.' . $extension;
    }

    private function pruneStagingDir(): void
    {
        $dir    = $this->stagingDir();
        $cutoff = time() - self::STAGING_TTL_SECOND;
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file) && (int) @filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }

    private function looksLikeExpectedTextFormat(string $firstChunk, string $extension): bool
    {
        // Reject binary archives (.zip, .rar, .gz, .cbtbak, NUL bytes) immediately
        if (str_contains(substr($firstChunk, 0, 1024), "\0")) {
            return false;
        }

        $head = ltrim(substr($firstChunk, 0, 1024), "\xEF\xBB\xBF \t\r\n");
        if ($head === '') {
            return false;
        }

        return match ($extension) {
            'json'  => str_starts_with($head, '{'),
            'xml'   => str_starts_with($head, '<?xml') || str_starts_with($head, '<tcexam') || str_starts_with($head, '<!--'),
            'sql'   => (bool) preg_match('/^(?:--|#|\/\*|SET\b|START\b|CREATE\b|INSERT\b|DROP\b|LOCK\b|USE\b)/i', $head),
            default => false,
        };
    }
}
