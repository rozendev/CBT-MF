<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\ApkBuilderClient;
use App\Libraries\KioskOfflineCode;
use App\Libraries\SebService;
use App\Libraries\UiBundleBuilder;
use App\Models\SettingModel;
use App\Models\ActivityLogModel;

class KioskSettingsController extends BaseController
{
    protected SettingModel $settingModel;
    protected ActivityLogModel $activityLog;

    private const BOOLEAN_KEYS = [
        'kiosk_siren_enabled',
        'kiosk_siren_max_volume',
        'kiosk_enforce_home_launcher',
        'kiosk_block_clipboard',
        'kiosk_overlay_guard_enabled',
        'kiosk_offline_exit_enabled',
        'kiosk_enforce_dnd',
        'seb_enabled',
        'seb_enable_aac',
        'seb_allow_safari_fallback',
    ];

    private const KEY_META = [
        'kiosk_exit_password'        => ['group' => 'kiosk', 'type' => 'string'],
        'kiosk_siren_enabled'        => ['group' => 'kiosk', 'type' => 'boolean'],
        'kiosk_siren_max_volume'     => ['group' => 'kiosk', 'type' => 'boolean'],
        'kiosk_enforce_home_launcher' => ['group' => 'kiosk', 'type' => 'boolean'],
        'kiosk_block_clipboard'      => ['group' => 'kiosk', 'type' => 'boolean'],
        'kiosk_overlay_guard_enabled' => ['group' => 'kiosk', 'type' => 'boolean'],
        'kiosk_enforce_dnd'          => ['group' => 'kiosk', 'type' => 'boolean'],
        'kiosk_min_app_version'       => ['group' => 'kiosk', 'type' => 'string'],
        'kiosk_root_strictness'        => ['group' => 'kiosk', 'type' => 'string'],
        'kiosk_offline_exit_enabled' => ['group' => 'kiosk', 'type' => 'boolean'],
        'seb_enabled'                => ['group' => 'kiosk', 'type' => 'boolean'],
        'seb_enable_aac'             => ['group' => 'kiosk', 'type' => 'boolean'],
        'seb_allow_safari_fallback'  => ['group' => 'kiosk', 'type' => 'boolean'],
    ];

    public function __construct()
    {
        $this->settingModel = new SettingModel();
        $this->activityLog = new ActivityLogModel();
    }

    public function index()
    {
        $groupedSettings = $this->settingModel->getGroupedSettings();
        $kioskSettings   = $groupedSettings['kiosk'] ?? [];

        $exitPassword = trim((string) $this->settingModel->getValue('kiosk_exit_password', ''));

        // Dihitung ulang tiap kali halaman dibuka, bukan disimpan: kode berubah
        // otomatis begitu password diganti, tanpa langkah rotasi terpisah.
        $offlineCodes = [];
        if ($exitPassword !== '') {
            foreach (KioskOfflineCode::upcomingDays() as $day) {
                $offlineCodes[] = [
                    'day'  => $day,
                    'code' => KioskOfflineCode::codeForDay($exitPassword, $day),
                ];
            }
        }

        $apkPath = $this->resolveApkPath();
        $apkInfo = null;
        if ($apkPath !== null) {
            $apkInfo = [
                'filename' => basename($apkPath),
                'size'     => (int) @filesize($apkPath),
                'mtime'    => (int) @filemtime($apkPath),
            ];
        }

        $bundleData = $this->resolveBundleInfo();
        $bundleInfo = null;
        if ($bundleData !== null) {
            $bundleInfo = [
                'filename' => $bundleData['filename'],
                'version'  => $bundleData['version'],
                'size'     => $bundleData['size'],
                'mtime'    => $bundleData['mtime'],
                'sha256'   => $bundleData['sha256'],
            ];
        }

        return view('admin/kiosk/index', [
            'kioskSettings'        => $kioskSettings,
            'offlineCodes'         => $offlineCodes,
            'passwordWeaknesses'   => KioskOfflineCode::passwordWeaknesses($exitPassword),
            'sebEnabled'           => SebService::isEnabled($this->settingModel),
            'sebConfigUrl'         => SebService::configUrl(),
            'sebClientSettingsUrl' => SebService::clientSettingsUrl(),
            'sebInstitutionUrl'    => SebService::institutionUrl(),
            'sebLaunchUrl'         => SebService::launchUrl(),
            'sebConfigKey'         => SebService::getActiveConfigKey($this->settingModel),
            'sebConfigFingerprint' => SebService::getConfigKeyFingerprint($this->settingModel),
            'apkInfo'              => $apkInfo,
            'bundleInfo'           => $bundleInfo,
            'defaultApkName'       => trim((string) $this->settingModel->getValue('site_name', 'CBT-MF Kiosk')) ?: 'CBT-MF Kiosk',
        ]);
    }

    public function update()
    {
        $prevSebEnabled = SebService::isEnabled($this->settingModel);
        $prevConfigKey  = SebService::getActiveConfigKey($this->settingModel);

        $postedSettings = $this->request->getPost('settings') ?? [];
        $exitPassword   = trim((string) ($postedSettings['kiosk_exit_password'] ?? ''));
        $passwordError  = KioskOfflineCode::validateConfiguredPassword($exitPassword);
        if ($passwordError !== null) {
            return redirect()->back()->withInput()->with('error', $passwordError);
        }
        $postedSettings['kiosk_exit_password'] = $exitPassword;

        // Handle boolean keys (checkbox switches)
        foreach (self::BOOLEAN_KEYS as $boolKey) {
            if (!isset($postedSettings[$boolKey])) {
                $postedSettings[$boolKey] = '0';
            }
        }

        foreach ($postedSettings as $key => $val) {
            if (array_key_exists($key, self::KEY_META)) {
                $meta = self::KEY_META[$key];
                $this->settingModel->setValue($key, (string) $val, $meta['type'], $meta['group']);
            }
        }

        $newSebEnabled = SebService::isEnabled($this->settingModel);
        $newConfigKey  = SebService::getActiveConfigKey($this->settingModel);
        if ($newSebEnabled) {
            SebService::getOrCreateQuitToken($this->settingModel);
        }

        $this->activityLog->log('update', session('user_id'), 'setting', 0, 'Memperbarui pengaturan Aplikasi Kiosk Android');

        $redirect = redirect()->to('/admin/kiosk')->with('success', 'Pengaturan Integrasi EXAMBRO berhasil disimpan.');
        if ($newSebEnabled && $prevSebEnabled && $prevConfigKey !== '' && $prevConfigKey !== $newConfigKey) {
            $fp = SebService::getConfigKeyFingerprint($this->settingModel);
            $redirect = $redirect->with(
                'warning',
                'Password keluar / konfigurasi SEB berubah sehingga ConfigKey baru aktif (Fingerprint: ' . $fp . '). '
                . 'Perangkat SEB yang sedang memakai konfigurasi lama akan ditolak (seb_config_mismatch) dan harus membuka ulang tautan /seb/config terbaru.'
            );
        }

        return $redirect;
    }

    /**
     * Unduh berkas APK Kiosk Android khusus role admin (terlindung filter role:admin).
     * Berkas disimpan di direktori privat WRITEPATH/apk/ (di luar webroot public/).
     */
    public function downloadApk()
    {
        if (session('role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Hanya admin yang dapat mengunduh APK Kiosk.',
            ]);
        }

        $apkPath = $this->resolveApkPath();
        if ($apkPath === null) {
            return redirect()->to('/admin/kiosk')->with('error', 'Berkas APK Kiosk belum tersedia di server.');
        }

        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($apkPath)) ?: 'cbt-kiosk.apk';
        $size     = @filesize($apkPath);
        $bytes    = @file_get_contents($apkPath);
        if ($bytes === false) {
            return redirect()->to('/admin/kiosk')->with('error', 'Gagal membaca berkas APK Kiosk.');
        }

        try {
            $this->activityLog->log('download_kiosk_apk', session('user_id'), 'setting', 0, "Admin mengunduh APK Kiosk ({$filename})");
        } catch (\Throwable $e) {
            log_message('warning', 'Gagal mencatat audit unduh APK: ' . $e->getMessage());
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'application/vnd.android.package-archive')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) ($size !== false ? $size : strlen($bytes)))
            ->setHeader('Cache-Control', 'private, no-store, no-cache, must-revalidate')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($bytes);
    }

    /**
     * Unduh arsip UI Bundle Kiosk (.zip) khusus role admin untuk sideload offline.
     */
    public function downloadBundle()
    {
        if (session('role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Hanya admin yang dapat mengunduh UI Bundle Kiosk.',
            ]);
        }

        $bundle = $this->resolveBundleInfo();
        if ($bundle === null) {
            return redirect()->to('/admin/kiosk')->with('error', 'Berkas UI Bundle Kiosk belum tersedia di server.');
        }

        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $bundle['filename']) ?: 'cbt-kiosk-ui-bundle.zip';
        $bytes    = @file_get_contents($bundle['path']);
        if ($bytes === false) {
            return redirect()->to('/admin/kiosk')->with('error', 'Gagal membaca berkas UI Bundle Kiosk.');
        }

        try {
            $this->activityLog->log('download_kiosk_bundle', session('user_id'), 'setting', 0, "Admin mengunduh UI Bundle Kiosk ({$filename})");
        } catch (\Throwable $e) {
            log_message('warning', 'Gagal mencatat audit unduh UI Bundle: ' . $e->getMessage());
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'application/zip')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($bytes))
            ->setHeader('Cache-Control', 'private, no-store, no-cache, must-revalidate')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($bytes);
    }

    /**
     * Bangun ulang UI Bundle Kiosk langsung dari panel admin (tanpa SSH).
     */
    public function rebuildBundle()
    {
        if (session('role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Hanya admin yang dapat membangun ulang UI Bundle.',
            ]);
        }

        try {
            ob_start();
            try {
                (new UiBundleBuilder())->build();
            } finally {
                if (ob_get_level() > 0) {
                    ob_end_clean();
                }
            }
            $bundleData = $this->resolveBundleInfo();
            try {
                $ver = $bundleData['version'] ?? '-';
                $this->activityLog->log('rebuild_kiosk_bundle', session('user_id'), 'setting', 0, "Admin membangun ulang UI Bundle Kiosk (v" . substr((string) $ver, 0, 12) . ")");
            } catch (\Throwable $e) {
                log_message('warning', 'Gagal mencatat audit rebuild UI Bundle: ' . $e->getMessage());
            }

            return $this->response->setStatusCode(200)->setJSON([
                'status'     => 'ok',
                'message'    => 'UI Bundle berhasil dibangun ulang.',
                'csrf_hash'  => csrf_hash(),
                'bundleInfo' => $bundleData !== null ? [
                    'filename' => $bundleData['filename'],
                    'version'  => $bundleData['version'],
                    'size'     => $bundleData['size'],
                    'mtime'    => $bundleData['mtime'],
                ] : null,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Rebuild UI Bundle gagal: ' . $e->getMessage());

            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'message'   => 'Gagal membangun UI Bundle: ' . $e->getMessage(),
                'csrf_hash' => csrf_hash(),
            ]);
        }
    }

    /**
     * Status layanan sidecar APK Builder + job aktif (HMAC internal IPC).
     */
    public function apkBuilderStatus()
    {
        if (session('role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Hanya admin yang dapat melihat status APK Builder.',
            ]);
        }

        try {
            $res = (new ApkBuilderClient())->status();
            return $this->response->setStatusCode($res['http_code'])->setJSON($res['body']);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(503)->setJSON([
                'status'    => 'unavailable',
                'message'   => $e->getMessage(),
            ]);
        }
    }

    /**
     * Mulai build APK Android via Python sidecar (app_name + optional icon upload).
     */
    public function startApkBuild()
    {
        if (session('role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'error',
                'message'   => 'Hanya admin yang dapat membangun APK Kiosk.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $appName = trim((string) ($this->request->getPost('app_name') ?? ''));
        if ($appName === '') {
            $appName = 'CBT-MF Kiosk';
        }
        if (! preg_match('/^[A-Za-z0-9 _.\-()]{1,48}$/', $appName)) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'    => 'error',
                'message'   => 'Nama aplikasi hanya boleh huruf, angka, spasi, titik, strip, garis bawah, atau tanda kurung (1-48 karakter).',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $iconFilename = null;
        $iconFile     = $this->request->getFile('app_icon');
        if ($iconFile !== null && $iconFile->getError() !== UPLOAD_ERR_NO_FILE) {
            if (! $iconFile->isValid()) {
                return $this->response->setStatusCode(422)->setJSON([
                    'status'    => 'error',
                    'message'   => 'Berkas ikon tidak valid: ' . $iconFile->getErrorString(),
                    'csrf_hash' => csrf_hash(),
                ]);
            }
            if ($iconFile->getSize() > 2 * 1024 * 1024) {
                return $this->response->setStatusCode(422)->setJSON([
                    'status'    => 'error',
                    'message'   => 'Ukuran ikon maksimal 2 MB.',
                    'csrf_hash' => csrf_hash(),
                ]);
            }

            $tmpPath = $iconFile->getTempName();
            $imgInfo = @getimagesize($tmpPath);
            $mime    = is_array($imgInfo) ? ($imgInfo['mime'] ?? '') : '';
            $extMap  = [
                'image/png'  => 'png',
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
            ];
            if (! isset($extMap[$mime])) {
                return $this->response->setStatusCode(422)->setJSON([
                    'status'    => 'error',
                    'message'   => 'Ikon harus berupa gambar PNG, JPEG, atau WebP yang valid.',
                    'csrf_hash' => csrf_hash(),
                ]);
            }

            $iconsDir = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'apk' . DIRECTORY_SEPARATOR . 'icons';
            if (! is_dir($iconsDir)) {
                @mkdir($iconsDir, 0700, true);
            }
            $iconFilename = bin2hex(random_bytes(16)) . '.' . $extMap[$mime];
            if (! $iconFile->move($iconsDir, $iconFilename, true)) {
                return $this->response->setStatusCode(500)->setJSON([
                    'status'    => 'error',
                    'message'   => 'Gagal menyimpan berkas ikon sementara.',
                    'csrf_hash' => csrf_hash(),
                ]);
            }
        }

        try {
            $res  = (new ApkBuilderClient())->startBuild($appName, $iconFilename);
            $body = $res['body'];
            $body['csrf_hash'] = csrf_hash();

            if ($res['http_code'] >= 200 && $res['http_code'] < 300) {
                try {
                    $this->activityLog->log('build_kiosk_apk', session('user_id'), 'setting', 0, "Admin memulai build APK Kiosk ({$appName})");
                } catch (\Throwable $e) {
                    log_message('warning', 'Gagal mencatat audit build APK: ' . $e->getMessage());
                }
            } elseif ($iconFilename !== null) {
                @unlink(rtrim(WRITEPATH, '/\\') . '/apk/icons/' . $iconFilename);
            }

            return $this->response->setStatusCode($res['http_code'])->setJSON($body);
        } catch (\Throwable $e) {
            if ($iconFilename !== null) {
                @unlink(rtrim(WRITEPATH, '/\\') . '/apk/icons/' . $iconFilename);
            }

            return $this->response->setStatusCode(503)->setJSON([
                'status'    => 'unavailable',
                'message'   => $e->getMessage(),
                'csrf_hash' => csrf_hash(),
            ]);
        }
    }

    /**
     * Poll status job build APK dari sidecar.
     */
    public function apkBuildJob(string $jobId)
    {
        if (session('role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Hanya admin yang dapat melihat progres build APK.',
            ]);
        }
        if (! preg_match('/^[a-f0-9]{32}$/', $jobId)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Format job_id tidak valid.',
            ]);
        }

        try {
            $res = (new ApkBuilderClient())->getJob($jobId);
            return $this->response->setStatusCode($res['http_code'])->setJSON($res['body']);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(503)->setJSON([
                'status'  => 'unavailable',
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function resolveBundleInfo(): ?array
    {
        $baseDir = realpath(rtrim(FCPATH, '/\\') . DIRECTORY_SEPARATOR . 'ui-bundle');
        if ($baseDir === false || !is_dir($baseDir)) {
            return null;
        }

        $zipPath = realpath($baseDir . DIRECTORY_SEPARATOR . 'ui-bundle.zip');
        if ($zipPath === false || !is_file($zipPath) || !is_readable($zipPath)) {
            return null;
        }
        if (!str_starts_with($zipPath, $baseDir . DIRECTORY_SEPARATOR)) {
            return null;
        }

        $version = '';
        $sha256  = '';
        $manifestPath = $baseDir . DIRECTORY_SEPARATOR . 'manifest.json';
        if (is_file($manifestPath) && is_readable($manifestPath)) {
            $manifest = json_decode((string) @file_get_contents($manifestPath), true);
            if (is_array($manifest)) {
                $version = trim((string) ($manifest['version'] ?? ''));
                $sha256  = trim((string) ($manifest['zip_sha256'] ?? ''));
            }
        }

        $shortVer = $version !== '' ? substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $version), 0, 12) : '';
        $filename = $shortVer !== '' ? "cbt-kiosk-ui-bundle-{$shortVer}.zip" : 'cbt-kiosk-ui-bundle.zip';

        return [
            'path'     => $zipPath,
            'filename' => $filename,
            'version'  => $version,
            'size'     => (int) @filesize($zipPath),
            'mtime'    => (int) @filemtime($zipPath),
            'sha256'   => $sha256,
        ];
    }

    private function resolveApkPath(): ?string
    {
        $baseDir = realpath(rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'apk');
        if ($baseDir === false || !is_dir($baseDir)) {
            return null;
        }

        $candidates = glob($baseDir . DIRECTORY_SEPARATOR . '*.apk') ?: [];
        $bestPath   = null;
        $bestMtime  = -1;

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if ($real === false || !is_file($real) || !is_readable($real)) {
                continue;
            }
            if (!str_starts_with($real, $baseDir . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $mtime = (int) @filemtime($real);
            if ($bestPath === null || $mtime >= $bestMtime) {
                $bestPath  = $real;
                $bestMtime = $mtime;
            }
        }

        return $bestPath;
    }
}
