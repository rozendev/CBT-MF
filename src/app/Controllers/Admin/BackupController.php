<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\BackupServiceClient;
use App\Libraries\BackupStepUpAuth;
use App\Libraries\SessionInvalidation;
use App\Models\ActivityLogModel;
use App\Models\UserModel;

class BackupController extends BaseController
{
    private const MAX_UPLOAD_BYTES = 2147483648; // 2 GiB ceiling
    private const MAX_CHUNK_BYTES  = 16777216;   // 16 MiB per chunk ceiling
    private const MAGIC_HEADER     = 'CBTBAK01';

    protected UserModel $userModel;
    protected ActivityLogModel $activityLog;
    protected BackupServiceClient $backupClient;

    public function __construct()
    {
        $this->userModel    = new UserModel();
        $this->activityLog  = new ActivityLogModel();
        $this->backupClient = new BackupServiceClient();
    }

    private function currentSessionId(): string
    {
        $sid = session_id();

        return is_string($sid) ? $sid : '';
    }

    /**
     * Resolve currently logged-in admin row from DB and verify step-up grant.
     *
     * @return array{admin: object|null, remaining: int}
     */
    private function resolveStepUpContext(): array
    {
        if (session()->get('role') !== 'admin') {
            return ['admin' => null, 'remaining' => 0];
        }

        $userId = (int) session()->get('user_id');
        if ($userId <= 0) {
            return ['admin' => null, 'remaining' => 0];
        }

        $admin = $this->userModel->find($userId);
        if (! $admin || $admin->role !== 'admin' || (int) $admin->is_active !== 1 || $this->userModel->isLocked($admin)) {
            return ['admin' => null, 'remaining' => 0];
        }

        $remaining = BackupStepUpAuth::remainingSeconds(
            $userId,
            $this->currentSessionId(),
            SessionInvalidation::normalizeVersion($admin->auth_version ?? 1),
            SessionInvalidation::normalizeVersion($admin->cred_version ?? 1)
        );

        return ['admin' => $admin, 'remaining' => $remaining];
    }

    public function index()
    {
        if (session()->get('role') !== 'admin') {
            return redirect()->to('/admin/dashboard')->with('error', 'Akses ditolak.');
        }

        $ctx = $this->resolveStepUpContext();
        if (! $ctx['admin']) {
            return redirect()->to('/login');
        }

        if ($ctx['remaining'] <= 0) {
            return view('admin/settings/backup', [
                'unlocked'         => false,
                'remainingSeconds' => 0,
                'adminUsername'    => (string) $ctx['admin']->username,
                'sidecar'          => null,
                'sidecarError'     => null,
            ]);
        }

        $sidecar      = null;
        $sidecarError = null;
        try {
            $sidecar = $this->backupClient->health();
        } catch (\Throwable $e) {
            $sidecarError = $e->getMessage();
        }

        return view('admin/settings/backup', [
            'unlocked'         => true,
            'remainingSeconds' => $ctx['remaining'],
            'adminUsername'    => (string) $ctx['admin']->username,
            'sidecar'          => $sidecar,
            'sidecarError'     => $sidecarError,
        ]);
    }

    public function unlock()
    {
        if (session()->get('role') !== 'admin') {
            return redirect()->to('/admin/dashboard')->with('error', 'Akses ditolak.');
        }

        $userId = (int) session()->get('user_id');
        $ip     = $this->request->getIPAddress();

        if ($userId <= 0 || BackupStepUpAuth::isRateLimited($ip, $userId)) {
            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Terlalu banyak percobaan gagal atau Redis tidak terjangkau. Coba lagi dalam 15 menit.');
        }

        $username = trim((string) $this->request->getPost('username'));
        $password = (string) $this->request->getPost('password');

        if ($username === '' || $password === '') {
            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Username dan kata sandi Administrator wajib diisi ulang.');
        }

        $admin = $this->userModel->find($userId);
        if (
            ! $admin
            || $admin->role !== 'admin'
            || (int) $admin->is_active !== 1
            || $this->userModel->isLocked($admin)
            || mb_strtolower($username) !== mb_strtolower((string) $admin->username)
            || ! $this->userModel->verifyPassword($password, (string) $admin->password)
        ) {
            $fails = BackupStepUpAuth::recordFailure($ip, $userId);
            $this->activityLog->log(
                'backup_vault_denied',
                $userId,
                'system',
                null,
                "Verifikasi ulang brankas database gagal (percobaan ke-{$fails})"
            );

            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Kredensial tidak cocok dengan akun Administrator yang sedang aktif.');
        }

        BackupStepUpAuth::clearFailures($ip, $userId);
        $granted = BackupStepUpAuth::grant(
            $userId,
            $this->currentSessionId(),
            SessionInvalidation::normalizeVersion($admin->auth_version ?? 1),
            SessionInvalidation::normalizeVersion($admin->cred_version ?? 1)
        );

        if (! $granted) {
            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Gagal menerbitkan token sesi brankas di Redis.');
        }

        $this->activityLog->log(
            'backup_vault_unlock',
            $userId,
            'system',
            null,
            'Membuka kunci akses Cadangan & Pemulihan Database (berlaku 5 menit)'
        );

        return redirect()->to('/admin/settings/backup')
            ->with('success', 'Verifikasi berhasil. Brankas database terbuka selama 5 menit.');
    }

    public function lock()
    {
        $userId = (int) session()->get('user_id');
        if ($userId > 0) {
            BackupStepUpAuth::revoke($userId, $this->currentSessionId());
        }

        return redirect()->to('/admin/settings/backup')
            ->with('success', 'Brankas database telah dikunci kembali.');
    }

    public function export()
    {
        $ctx = $this->resolveStepUpContext();
        if (! $ctx['admin'] || $ctx['remaining'] <= 0) {
            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Sesi verifikasi brankas telah berakhir. Silakan masukkan ulang kata sandi Admin.');
        }

        $passphrase        = (string) $this->request->getPost('backup_passphrase');
        $passphraseConfirm = (string) $this->request->getPost('backup_passphrase_confirm');

        if (strlen($passphrase) < 8 || strlen($passphrase) > 256) {
            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Passphrase enkripsi cadangan minimal 8 karakter (maksimal 256 karakter).');
        }

        if (! hash_equals($passphrase, $passphraseConfirm)) {
            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Konfirmasi passphrase cadangan tidak cocok.');
        }

        try {
            $result   = $this->backupClient->export($passphrase);
            $exportId = (string) ($result['export_id'] ?? '');
            if (! preg_match('/^[a-f0-9]{32}$/', $exportId)) {
                throw new \RuntimeException('ID berkas ekspor dari sidecar tidak valid.');
            }

            $filePath = $this->backupClient->backupRoot() . '/exports/' . $exportId . '.cbtbak';
            if (! is_file($filePath) || ! is_readable($filePath)) {
                throw new \RuntimeException('Berkas ekspor tidak ditemukan pada volume internal.');
            }

            $dlName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($result['download_filename'] ?? 'cbt_backup.cbtbak'));
            $size   = (int) filesize($filePath);
            $sha256 = (string) ($result['sha256'] ?? '');

            $this->activityLog->log(
                'db_backup_export',
                (int) $ctx['admin']->id,
                'system',
                null,
                "Mengunduh cadangan database terenkripsi {$dlName} (" . number_format($size / 1024, 1) . " KB, SHA-256: " . substr($sha256, 0, 16) . "...)"
            );

            $this->streamAndDeleteFile($filePath, $dlName, $size, $sha256);
            exit;
        } catch (\Throwable $e) {
            log_message('error', 'BackupController::export failed: ' . $e->getMessage());

            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Gagal membuat cadangan: ' . $e->getMessage());
        }
    }

    public function uploadChunk()
    {
        if (\App\Libraries\DemoMode::isEnabled()) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Mode Demo: Unggah & pemulihan basis data dinonaktifkan untuk menjaga kredensial demo.',
            ]);
        }
        $ctx = $this->resolveStepUpContext();
        if (! $ctx['admin'] || $ctx['remaining'] <= 0) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Sesi brankas telah berakhir. Muat ulang halaman dan verifikasi ulang sandi Admin.',
            ]);
        }

        $chunkIndex  = (int) ($this->request->getPost('chunk_index') ?? $this->request->getHeaderLine('X-Chunk-Index'));
        $totalChunks = (int) ($this->request->getPost('total_chunks') ?? $this->request->getHeaderLine('X-Total-Chunks'));
        $totalSize   = (int) ($this->request->getPost('total_size') ?? $this->request->getHeaderLine('X-Total-Size'));
        $uploadId    = trim((string) ($this->request->getPost('upload_id') ?? $this->request->getHeaderLine('X-Upload-Id')));

        if ($chunkIndex < 0 || $totalChunks < 1 || $chunkIndex >= $totalChunks) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Metadata potongan unggahan (chunk) tidak valid.',
            ]);
        }

        if ($totalSize < 80 || $totalSize > self::MAX_UPLOAD_BYTES) {
            return $this->response->setStatusCode(413)->setJSON([
                'status'  => 'error',
                'message' => 'Ukuran berkas cadangan tidak valid (maksimal 2 GB).',
            ]);
        }

        // Read binary chunk via multipart UploadedFile ($_FILES['chunk']) so
        // CodeIgniter's CSRF Security::removeTokenInRequest() never touches
        // binary bytes with parse_str() / http_build_query().
        $uploadedChunk = $this->request->getFile('chunk');
        if ($uploadedChunk !== null && $uploadedChunk->isValid() && ! $uploadedChunk->hasMoved()) {
            $tmpChunkPath = $uploadedChunk->getTempName();
            $chunkLen     = (int) filesize($tmpChunkPath);
            $rawChunk     = $chunkLen > 0 && $chunkLen <= self::MAX_CHUNK_BYTES
                ? (string) @file_get_contents($tmpChunkPath)
                : '';
        } else {
            $rawChunk = (string) $this->request->getBody();
            $chunkLen = strlen($rawChunk);
        }

        if ($chunkLen === 0 || $chunkLen > self::MAX_CHUNK_BYTES || strlen($rawChunk) !== $chunkLen) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Ukuran chunk tidak valid.',
            ]);
        }

        $incomingDir = $this->backupClient->backupRoot() . '/incoming';
        if (! is_dir($incomingDir)) {
            @mkdir($incomingDir, 0700, true);
        }

        if ($chunkIndex === 0) {
            if (substr($rawChunk, 0, strlen(self::MAGIC_HEADER)) !== self::MAGIC_HEADER) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Berkas ditolak: hanya arsip terenkripsi resmi CBT-MF (.cbtbak) yang dapat dipulihkan. Berkas .sql mentah tidak diizinkan.',
                ]);
            }
            if ($totalChunks > 1 && $chunkLen >= $totalSize) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Metadata total potongan unggahan tidak sesuai ukuran berkas.',
                ]);
            }
            $uploadId = bin2hex(random_bytes(16));
            $partPath = $incomingDir . '/' . $uploadId . '.part';
            $metaPath = $partPath . '.meta';
            if (@file_put_contents($partPath, $rawChunk, LOCK_EX) === false) {
                return $this->response->setStatusCode(500)->setJSON([
                    'status'  => 'error',
                    'message' => 'Gagal menulis potongan pertama berkas cadangan.',
                ]);
            }
            @chmod($partPath, 0600);
            @file_put_contents($metaPath, json_encode([
                'chunk_size'    => $chunkLen,
                'expected_next' => 1,
                'total_chunks'  => $totalChunks,
                'total_size'    => $totalSize,
            ]), LOCK_EX);
            @chmod($metaPath, 0600);
        } else {
            if (! preg_match('/^[a-f0-9]{32}$/', $uploadId)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Upload ID tidak valid.',
                ]);
            }
            $partPath = $incomingDir . '/' . $uploadId . '.part';
            $metaPath = $partPath . '.meta';
            if (! is_file($partPath) || ! is_file($metaPath)) {
                return $this->response->setStatusCode(404)->setJSON([
                    'status'  => 'error',
                    'message' => 'Sesi unggahan tidak ditemukan atau sudah kedaluwarsa.',
                ]);
            }

            $meta = json_decode((string) @file_get_contents($metaPath), true);
            $currentSize = (int) filesize($partPath);
            if (! is_array($meta)
                || (int) ($meta['expected_next'] ?? -1) !== $chunkIndex
                || (int) ($meta['total_chunks'] ?? -1) !== $totalChunks
                || (int) ($meta['total_size'] ?? -1) !== $totalSize
                || $currentSize !== ($chunkIndex * (int) ($meta['chunk_size'] ?? 0))
                || ($chunkIndex < $totalChunks - 1 && $chunkLen !== (int) ($meta['chunk_size'] ?? 0))
            ) {
                return $this->response->setStatusCode(409)->setJSON([
                    'status'  => 'error',
                    'message' => 'Urutan atau offset potongan berkas (chunk) tidak valid. Ulangi unggahan.',
                ]);
            }

            if ($currentSize + $chunkLen > $totalSize) {
                @unlink($partPath);
                @unlink($metaPath);

                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Ukuran unggahan melebihi deklarasi awal.',
                ]);
            }
            if (@file_put_contents($partPath, $rawChunk, FILE_APPEND | LOCK_EX) === false) {
                return $this->response->setStatusCode(500)->setJSON([
                    'status'  => 'error',
                    'message' => 'Gagal menyambung potongan berkas cadangan.',
                ]);
            }
            $meta['expected_next'] = $chunkIndex + 1;
            @file_put_contents($metaPath, json_encode($meta), LOCK_EX);
        }

        clearstatcache(true, $partPath);
        $received = (int) filesize($partPath);
        $complete = ($chunkIndex === $totalChunks - 1);

        if ($complete) {
            @unlink($partPath . '.meta');
            if ($received !== $totalSize) {
                @unlink($partPath);

                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Ukuran total berkas tidak cocok (unggahan terpotong).',
                ]);
            }
            $finalPath = $incomingDir . '/' . $uploadId . '.cbtbak';
            if (! @rename($partPath, $finalPath)) {
                @unlink($partPath);

                return $this->response->setStatusCode(500)->setJSON([
                    'status'  => 'error',
                    'message' => 'Gagal memfinalisasi berkas unggahan.',
                ]);
            }
            @chmod($finalPath, 0600);
        }

        return $this->response->setJSON([
            'status'         => 'ok',
            'upload_id'      => $uploadId,
            'received_bytes' => $received,
            'complete'       => $complete,
            'csrf_hash'      => csrf_hash(),
        ]);
    }

    public function startRestore()
    {
        if (\App\Libraries\DemoMode::isEnabled()) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Mode Demo: Pemulihan basis data dinonaktifkan untuk melindungi kredensial Administrator utama.',
            ]);
        }
        $ctx = $this->resolveStepUpContext();
        if (! $ctx['admin'] || $ctx['remaining'] <= 0) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Sesi brankas telah berakhir. Muat ulang halaman dan masukkan ulang kata sandi Admin.',
            ]);
        }

        $uploadId         = trim((string) $this->request->getPost('upload_id'));
        $sourceRollback   = trim((string) $this->request->getPost('source_rollback'));
        $passphrase       = (string) $this->request->getPost('restore_passphrase');
        $confirmReplace   = (string) $this->request->getPost('confirm_replace') === '1';
        $forceAbortActive = (string) $this->request->getPost('force_abort_active') === '1';

        if (! $confirmReplace) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Anda wajib mencentang pernyataan konfirmasi penggantian basis data.',
            ]);
        }

        if (strlen($passphrase) < 8 || strlen($passphrase) > 256) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Passphrase cadangan minimal 8 karakter.',
            ]);
        }

        $pollToken     = bin2hex(random_bytes(32));
        $pollTokenHash = hash('sha256', $pollToken);

        $payload = [
            'passphrase'         => $passphrase,
            'force_abort_active' => $forceAbortActive,
            'poll_token_hash'    => $pollTokenHash,
        ];

        if ($sourceRollback !== '') {
            if (! preg_match('/^pre_restore_\d{8}_\d{6}_[a-f0-9]{8}\.cbtbak$/', $sourceRollback)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Nama berkas snapshot tidak valid.',
                ]);
            }
            $payload['source_rollback'] = $sourceRollback;
            $sourceDesc                 = "snapshot lokal {$sourceRollback}";
        } else {
            if (! preg_match('/^[a-f0-9]{32}$/', $uploadId)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Berkas cadangan belum selesai diunggah.',
                ]);
            }
            $payload['upload_id'] = $uploadId;
            $sourceDesc           = "arsip unggahan {$uploadId}";
        }

        try {
            // Pre-verify passphrase & HMAC before launching async job so typos return instant 400
            if ($sourceRollback === '') {
                $this->backupClient->inspect($uploadId, $passphrase);
            }

            $this->activityLog->log(
                'db_backup_restore_start',
                (int) $ctx['admin']->id,
                'system',
                null,
                "Memulai pemulihan basis data dari {$sourceDesc}"
            );

            $res = $this->backupClient->startRestore($payload);

            return $this->response->setJSON([
                'status'     => 'accepted',
                'job_id'     => $res['job_id'],
                'poll_token' => $pollToken,
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'message'   => $e->getMessage(),
                'csrf_hash' => csrf_hash(),
            ]);
        }
    }

    /**
     * Read-only job progress endpoint authenticated by per-job cryptographic
     * X-Restore-Poll-Token on disk so polling survives Redis FLUSHALL cleanly.
     */
    public function jobStatus(string $jobId)
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $jobId)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Job ID tidak valid.',
            ]);
        }

        $pollToken = trim($this->request->getHeaderLine('X-Restore-Poll-Token'));
        if (! preg_match('/^[a-f0-9]{64}$/', $pollToken)) {
            return $this->response->setStatusCode(401)->setJSON([
                'status'  => 'error',
                'message' => 'Token pemantauan tidak sah.',
            ]);
        }

        $jobFile = $this->backupClient->backupRoot() . '/jobs/' . $jobId . '.json';
        if (! is_file($jobFile) || ! is_readable($jobFile)) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Status pekerjaan tidak ditemukan.',
            ]);
        }

        $raw = @file_get_contents($jobFile);
        $job = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($job)) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => 'Data status pekerjaan belum siap.',
            ]);
        }

        $expectedHash = (string) ($job['poll_token_hash'] ?? '');
        if ($expectedHash === '' || ! hash_equals($expectedHash, hash('sha256', $pollToken))) {
            return $this->response->setStatusCode(401)->setJSON([
                'status'  => 'error',
                'message' => 'Token pemantauan ditolak.',
            ]);
        }

        if (time() > (int) ($job['expires_at'] ?? 0)) {
            return $this->response->setStatusCode(410)->setJSON([
                'status'  => 'error',
                'message' => 'Token pemantauan sudah kedaluwarsa.',
            ]);
        }

        return $this->response->setJSON([
            'status'            => 'ok',
            'state'             => (string) ($job['state'] ?? 'running'),
            'phase'             => (string) ($job['phase'] ?? ''),
            'progress'          => (int) ($job['progress'] ?? 0),
            'message'           => (string) ($job['message'] ?? ''),
            'error_code'        => (string) ($job['error_code'] ?? ''),
            'rollback_snapshot' => (string) ($job['rollback_snapshot'] ?? ''),
            'redirect'          => ($job['state'] ?? '') === 'completed' ? base_url('/login') : null,
        ]);
    }

    public function downloadRollback(string $filename)
    {
        $ctx = $this->resolveStepUpContext();
        if (! $ctx['admin'] || $ctx['remaining'] <= 0) {
            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Sesi brankas telah berakhir.');
        }

        if (! preg_match('/^pre_restore_\d{8}_\d{6}_[a-f0-9]{8}\.cbtbak$/', $filename)) {
            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Nama berkas snapshot tidak valid.');
        }

        $filePath = $this->backupClient->backupRoot() . '/rollback/' . $filename;
        if (! is_file($filePath) || ! is_readable($filePath)) {
            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Berkas snapshot tidak ditemukan.');
        }

        $this->activityLog->log(
            'db_rollback_download',
            (int) $ctx['admin']->id,
            'system',
            null,
            "Mengunduh snapshot pra-pemulihan {$filename}"
        );

        $this->streamFile($filePath, $filename, (int) filesize($filePath), '', false);
        exit;
    }

    public function deleteRollback()
    {
        $ctx = $this->resolveStepUpContext();
        if (! $ctx['admin'] || $ctx['remaining'] <= 0) {
            return redirect()->to('/admin/settings/backup')
                ->with('error', 'Sesi brankas telah berakhir.');
        }

        $filename = trim((string) $this->request->getPost('filename'));

        try {
            $this->backupClient->deleteRollback($filename);
            $this->activityLog->log(
                'db_rollback_delete',
                (int) $ctx['admin']->id,
                'system',
                null,
                "Menghapus snapshot pra-pemulihan {$filename}"
            );

            return redirect()->to('/admin/settings/backup')
                ->with('success', 'Snapshot pra-pemulihan berhasil dihapus.');
        } catch (\Throwable $e) {
            return redirect()->to('/admin/settings/backup')
                ->with('error', $e->getMessage());
        }
    }

    private function streamAndDeleteFile(string $filePath, string $downloadName, int $size, string $sha256): void
    {
        $this->streamFile($filePath, $downloadName, $size, $sha256, true);
    }

    private function streamFile(string $filePath, string $downloadName, int $size, string $sha256, bool $deleteAfter): void
    {
        if ($deleteAfter) {
            register_shutdown_function(static function () use ($filePath): void {
                if (is_file($filePath)) {
                    @unlink($filePath);
                }
            });
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . $size);
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('X-Accel-Buffering: no');
        if ($sha256 !== '') {
            header('X-Backup-SHA256: ' . $sha256);
        }

        $fp = fopen($filePath, 'rb');
        if ($fp !== false) {
            while (! feof($fp)) {
                $buf = fread($fp, 65536);
                if ($buf === false) {
                    break;
                }
                echo $buf;
                flush();
            }
            fclose($fp);
        }

        if ($deleteAfter && is_file($filePath)) {
            @unlink($filePath);
        }
    }
}
