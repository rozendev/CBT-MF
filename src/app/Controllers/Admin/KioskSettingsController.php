<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\KioskOfflineCode;
use App\Libraries\SebService;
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
