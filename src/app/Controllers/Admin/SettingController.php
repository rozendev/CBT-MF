<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\AppearanceHelper;
use App\Models\ActivityLogModel;
use App\Models\SettingModel;

class SettingController extends BaseController
{
    protected SettingModel $settingModel;
    protected ActivityLogModel $activityLog;

    public const SECTIONS = ['website', 'appearance', 'exam', 'security', 'system'];

    private const SYSTEM_GROUPS = ['general', 'logo', 'exam', 'security', 'system'];

    private const SECTION_KEYS = [
        'website' => [
            'app_name', 'app_description', 'site_author', 'school_name',
        ],
        'appearance' => [
            'font_family', 'border_radius', 'primary_color', 'secondary_color', 'text_color',
        ],
        'exam' => [
            'default_duration', 'default_passing_grade',
            'default_score_right', 'default_score_wrong', 'default_score_unanswered',
            'auto_submit', 'mcma_partial_score',
            'default_random_questions', 'default_random_answers',
            'show_score_after_exam', 'show_correct_answers', 'allow_review',
        ],
        'security' => [
            'anti_cheat_enabled', 'prevent_multi_login', 'session_match_ip',
            'allow_proctor_force_finish', 'allow_guru_force_finish',
            'allow_proctor_eject', 'allow_proctor_suspend', 'allow_proctor_kiosk_unlock',
            'anti_cheat_force_logout',
            'anti_cheat_title', 'anti_cheat_message',
            'max_cheat_strikes', 'suspend_timer_seconds',
            'max_concurrent_connections',
            'max_login_attempts', 'lockout_duration', 'login_ip_max_attempts', 'login_pair_max_attempts',
            'queue_waiting_message', 'maintenance_mode', 'maintenance_message',
        ],
        'system' => [
            'websocket_url',
            'enable_learning_module',
            'log_sleep_enabled', 'log_sleep_window_start', 'log_sleep_window_end',
            'log_snapshot_cool_days', 'log_prune_archived_test_logs', 'log_prune_archived_days',
            'log_retention_activity_low_days', 'log_retention_activity_high_days',
            'log_retention_kiosk_low_days', 'log_retention_kiosk_high_days',
            'log_retention_intruder_days',
            'log_max_mb_activity', 'log_max_mb_kiosk', 'log_max_mb_intruder',
            'log_auto_optimize_tables',
        ],
    ];

    private const SECTION_BOOLEAN_KEYS = [
        'website'    => [],
        'appearance' => [],
        'exam'       => [
            'auto_submit', 'mcma_partial_score',
            'default_random_questions', 'default_random_answers',
            'show_score_after_exam', 'show_correct_answers', 'allow_review',
        ],
        'security'   => [
            'anti_cheat_enabled', 'prevent_multi_login', 'session_match_ip',
            'allow_proctor_force_finish', 'allow_guru_force_finish',
            'allow_proctor_eject', 'allow_proctor_suspend', 'allow_proctor_kiosk_unlock',
            'anti_cheat_force_logout',
            'maintenance_mode',
        ],
        'system'     => [
            'enable_learning_module',
            'log_sleep_enabled', 'log_prune_archived_test_logs', 'log_auto_optimize_tables',
        ],
    ];

    private const BOOLEAN_KEYS = [
        'anti_cheat_enabled', 'prevent_multi_login', 'session_match_ip', 'anti_cheat_force_logout',
        'allow_proctor_force_finish', 'allow_guru_force_finish',
        'allow_proctor_eject', 'allow_proctor_suspend', 'allow_proctor_kiosk_unlock',
        'auto_submit', 'mcma_partial_score',
        'show_score_after_exam', 'show_correct_answers', 'allow_review',
        'maintenance_mode', 'default_random_questions', 'default_random_answers',
        'enable_learning_module',
        'log_sleep_enabled', 'log_prune_archived_test_logs', 'log_auto_optimize_tables',
    ];

    private const FILE_FIELD_CONFIG = [
        'app_logo' => [
            'section' => 'appearance',
            'group'   => 'logo',
            'rules'   => 'is_image[app_logo]|ext_in[app_logo,png,jpg,jpeg,webp,svg]|max_size[app_logo,2048]',
            'error'   => 'Format logo tidak valid. Harus berupa gambar (PNG/JPG/WebP/SVG) maksimal 2MB.',
            'max_dim' => 512,
            'quality' => 84,
        ],
        'app_favicon' => [
            'section' => 'appearance',
            'group'   => 'logo',
            'rules'   => 'is_image[app_favicon]|ext_in[app_favicon,png,jpg,jpeg,webp,ico,svg]|max_size[app_favicon,2048]',
            'error'   => 'Format favicon tidak valid. Harus berupa gambar/ico (PNG/JPG/WebP/ICO/SVG) maksimal 2MB.',
            'max_dim' => 128,
            'quality' => 84,
        ],
        'login_background' => [
            'section' => 'appearance',
            'group'   => 'logo',
            'rules'   => 'is_image[login_background]|ext_in[login_background,png,jpg,jpeg,webp]|max_size[login_background,5120]',
            'error'   => 'Format background tidak valid. Harus berupa gambar (PNG/JPG/WebP) maksimal 5MB.',
            'max_dim' => 1920,
            'quality' => 82,
        ],
        'anti_cheat_logo' => [
            'section' => 'security',
            'group'   => 'security',
            'rules'   => 'ext_in[anti_cheat_logo,svg]|max_size[anti_cheat_logo,1024]',
            'error'   => 'Format logo peringatan tidak valid. Harus berupa SVG maksimal 1MB.',
            'max_dim' => 0,
            'quality' => 82,
        ],
    ];

    private const KEY_META = [
        'app_name'                    => ['group' => 'general',  'type' => 'string'],
        'app_description'             => ['group' => 'general',  'type' => 'string'],
        'site_author'                 => ['group' => 'general',  'type' => 'string'],
        'school_name'                 => ['group' => 'general',  'type' => 'string'],
        'timezone'                    => ['group' => 'general',  'type' => 'string'],
        'app_logo'                    => ['group' => 'logo',     'type' => 'string'],
        'app_favicon'                 => ['group' => 'logo',     'type' => 'string'],
        'login_background'            => ['group' => 'logo',     'type' => 'string'],
        'font_family'                 => ['group' => 'logo',     'type' => 'string'],
        'border_radius'               => ['group' => 'logo',     'type' => 'string'],
        'primary_color'               => ['group' => 'logo',     'type' => 'string'],
        'secondary_color'             => ['group' => 'logo',     'type' => 'string'],
        'text_color'                  => ['group' => 'logo',     'type' => 'string'],
        'anti_cheat_enabled'          => ['group' => 'security', 'type' => 'boolean'],
        'prevent_multi_login'         => ['group' => 'security', 'type' => 'boolean'],
        'session_match_ip'            => ['group' => 'security', 'type' => 'boolean'],
        'allow_proctor_force_finish'  => ['group' => 'security', 'type' => 'boolean'],
        'allow_guru_force_finish'     => ['group' => 'security', 'type' => 'boolean'],
        'allow_proctor_eject'         => ['group' => 'security', 'type' => 'boolean'],
        'allow_proctor_suspend'       => ['group' => 'security', 'type' => 'boolean'],
        'allow_proctor_kiosk_unlock'  => ['group' => 'security', 'type' => 'boolean'],
        'anti_cheat_force_logout'     => ['group' => 'security', 'type' => 'boolean'],
        'anti_cheat_title'            => ['group' => 'security', 'type' => 'string'],
        'anti_cheat_message'          => ['group' => 'security', 'type' => 'string'],
        'anti_cheat_logo'             => ['group' => 'security', 'type' => 'string'],
        'max_cheat_strikes'           => ['group' => 'security', 'type' => 'integer'],
        'suspend_timer_seconds'       => ['group' => 'security', 'type' => 'integer'],
        'max_concurrent_connections'  => ['group' => 'security', 'type' => 'integer'],
        'max_login_attempts'          => ['group' => 'security', 'type' => 'integer'],
        'lockout_duration'            => ['group' => 'security', 'type' => 'integer'],
        'login_ip_max_attempts'       => ['group' => 'security', 'type' => 'integer'],
        'login_pair_max_attempts'     => ['group' => 'security', 'type' => 'integer'],
        'queue_waiting_message'       => ['group' => 'security', 'type' => 'string'],
        'maintenance_mode'            => ['group' => 'security', 'type' => 'boolean'],
        'maintenance_message'         => ['group' => 'security', 'type' => 'string'],
        'allow_registration'          => ['group' => 'security', 'type' => 'boolean'],
        'default_duration'            => ['group' => 'exam',     'type' => 'integer'],
        'default_passing_grade'       => ['group' => 'exam',     'type' => 'float'],
        'default_score_right'         => ['group' => 'exam',     'type' => 'float'],
        'default_score_wrong'         => ['group' => 'exam',     'type' => 'float'],
        'default_score_unanswered'    => ['group' => 'exam',     'type' => 'float'],
        'auto_submit'                 => ['group' => 'exam',     'type' => 'boolean'],
        'mcma_partial_score'          => ['group' => 'exam',     'type' => 'boolean'],
        'default_random_questions'    => ['group' => 'exam',     'type' => 'boolean'],
        'default_random_answers'      => ['group' => 'exam',     'type' => 'boolean'],
        'show_score_after_exam'       => ['group' => 'exam',     'type' => 'boolean'],
        'show_correct_answers'        => ['group' => 'exam',     'type' => 'boolean'],
        'allow_review'                => ['group' => 'exam',     'type' => 'boolean'],
        'kiosk_exit_password'         => ['group' => 'kiosk',    'type' => 'string'],
        'kiosk_siren_enabled'         => ['group' => 'kiosk',    'type' => 'boolean'],
        'kiosk_siren_max_volume'      => ['group' => 'kiosk',    'type' => 'boolean'],
        'kiosk_enforce_home_launcher' => ['group' => 'kiosk',    'type' => 'boolean'],
        'kiosk_block_clipboard'       => ['group' => 'kiosk',    'type' => 'boolean'],
        'kiosk_overlay_guard_enabled' => ['group' => 'kiosk',    'type' => 'boolean'],
        'kiosk_enforce_dnd'           => ['group' => 'kiosk',    'type' => 'boolean'],
        'kiosk_min_app_version'       => ['group' => 'kiosk',    'type' => 'string'],
        'kiosk_root_strictness'       => ['group' => 'kiosk',    'type' => 'string'],
        'kiosk_offline_exit_enabled'  => ['group' => 'kiosk',    'type' => 'boolean'],
        'websocket_url'                    => ['group' => 'system', 'type' => 'string'],
        'enable_learning_module'           => ['group' => 'system', 'type' => 'boolean'],
        'log_sleep_enabled'                => ['group' => 'system', 'type' => 'boolean'],
        'log_sleep_window_start'           => ['group' => 'system', 'type' => 'string'],
        'log_sleep_window_end'             => ['group' => 'system', 'type' => 'string'],
        'log_snapshot_cool_days'           => ['group' => 'system', 'type' => 'integer'],
        'log_prune_archived_test_logs'     => ['group' => 'system', 'type' => 'boolean'],
        'log_prune_archived_days'          => ['group' => 'system', 'type' => 'integer'],
        'log_retention_activity_low_days'  => ['group' => 'system', 'type' => 'integer'],
        'log_retention_activity_high_days' => ['group' => 'system', 'type' => 'integer'],
        'log_retention_kiosk_low_days'     => ['group' => 'system', 'type' => 'integer'],
        'log_retention_kiosk_high_days'    => ['group' => 'system', 'type' => 'integer'],
        'log_retention_intruder_days'      => ['group' => 'system', 'type' => 'integer'],
        'log_max_mb_activity'              => ['group' => 'system', 'type' => 'integer'],
        'log_max_mb_kiosk'                 => ['group' => 'system', 'type' => 'integer'],
        'log_max_mb_intruder'              => ['group' => 'system', 'type' => 'integer'],
        'log_auto_optimize_tables'         => ['group' => 'system', 'type' => 'boolean'],
    ];

    public function __construct()
    {
        $this->settingModel = new SettingModel();
        $this->activityLog  = new ActivityLogModel();
    }

    public function index(?string $section = null)
    {
        $activeSection = $section ?? 'website';
        if (!in_array($activeSection, self::SECTIONS, true)) {
            return redirect()->to('/admin/settings/website');
        }

        $groupedSettings = $this->settingModel->getGroupedSettings();
        foreach (['general', 'logo', 'security', 'exam', 'kiosk', 'system'] as $g) {
            if (!isset($groupedSettings[$g])) {
                $groupedSettings[$g] = [];
            }
        }

        $runtimeTimezone = (string) (config('App')->appTimezone ?: date_default_timezone_get());

        return view('admin/settings/index', [
            'activeSection'        => $activeSection,
            'groupedSettings'      => $groupedSettings,
            'sessionMatchIpActive' => (bool) config('Session')->matchIP,
            'runtimeTimezone'      => $runtimeTimezone,
        ]);
    }

    public function update(?string $section = null)
    {
        if ($section !== null && !in_array($section, self::SECTIONS, true)) {
            return redirect()->to('/admin/settings/website')->with('error', 'Bagian pengaturan tidak dikenali.');
        }

        $settings = $this->request->getPost('settings');
        $settings = is_array($settings) ? $settings : [];

        // Kompatibilitas endpoint legacy /admin/settings/update bila kiosk_exit_password dikirim langsung
        if ($section === null && array_key_exists('kiosk_exit_password', $settings)) {
            $trimmedExitPassword = trim((string) $settings['kiosk_exit_password']);
            $passwordError       = \App\Libraries\KioskOfflineCode::validateConfiguredPassword($trimmedExitPassword);
            if ($passwordError !== null) {
                return redirect()->back()->withInput()->with('error', $passwordError);
            }
            $settings['kiosk_exit_password'] = $trimmedExitPassword;
        }

        $allowedKeys = $section !== null ? self::SECTION_KEYS[$section] : null;
        $booleanKeys = $section !== null ? self::SECTION_BOOLEAN_KEYS[$section] : self::BOOLEAN_KEYS;

        $changedKeys = [];

        foreach ($settings as $key => $value) {
            if ($key === 'installer_locked' || $key === 'timezone') {
                continue;
            }
            if ($allowedKeys !== null && !in_array($key, $allowedKeys, true)) {
                continue;
            }

            $meta  = self::KEY_META[$key] ?? null;
            $type  = $meta['type'] ?? 'string';
            $group = $meta['group'] ?? 'general';

            if ($type === 'boolean') {
                $value = ($value === 'on' || $value === '1' || $value === 1 || $value === true) ? '1' : '0';
            } elseif ($type === 'integer') {
                $value = (string) (int) $value;
            } elseif ($type === 'float') {
                $value = (string) (float) $value;
            } else {
                $value = (string) $value;
            }

            // Sanitasi ketat untuk pengaturan tampilan agar warna/font/radius selalu valid
            if ($key === 'primary_color') {
                $value = AppearanceHelper::sanitizeHex($value, AppearanceHelper::DEFAULT_PRIMARY);
            } elseif ($key === 'secondary_color') {
                $value = AppearanceHelper::sanitizeHex($value, AppearanceHelper::DEFAULT_SECONDARY);
            } elseif ($key === 'text_color') {
                $value = AppearanceHelper::sanitizeHex($value, AppearanceHelper::DEFAULT_TEXT);
            } elseif ($key === 'font_family') {
                $value = AppearanceHelper::sanitizeFontFamily($value, AppearanceHelper::DEFAULT_FONT);
            } elseif ($key === 'border_radius') {
                $value = (string) AppearanceHelper::sanitizeBorderRadius($value, AppearanceHelper::DEFAULT_RADIUS);
            }

            $existing = $this->settingModel->where('key', $key)->first();
            if ($existing) {
                if ((string) ($existing['value'] ?? '') !== $value || ($existing['type'] ?? '') !== $type) {
                    $changedKeys[] = $key;
                }
                $this->settingModel->update($existing['id'], [
                    'value' => $value,
                    'type'  => $type,
                    'group' => $group,
                ]);
            } else {
                $changedKeys[] = $key;
                $this->settingModel->setValue($key, $value, $type, $group);
            }
        }

        foreach ($booleanKeys as $boolKey) {
            if (!array_key_exists($boolKey, $settings)) {
                $meta     = self::KEY_META[$boolKey] ?? ['group' => 'general', 'type' => 'boolean'];
                $existing = $this->settingModel->where('key', $boolKey)->first();
                if ($existing) {
                    if ((string) ($existing['value'] ?? '') !== '0') {
                        $changedKeys[] = $boolKey;
                    }
                    $this->settingModel->update($existing['id'], ['value' => '0', 'type' => 'boolean', 'group' => $meta['group']]);
                } else {
                    $changedKeys[] = $boolKey;
                    $this->settingModel->setValue($boolKey, '0', 'boolean', $meta['group']);
                }
            }
        }

        // Side-effects khusus section security (atau legacy full-form update)
        if ($section === null || $section === 'security') {
            $writableDir    = rtrim(WRITEPATH, '/');
            $matchIpOnFlag  = $writableDir . '/.session_match_ip_on';
            $matchIpOffFlag = $writableDir . '/.session_match_ip_off';
            $matchIpOn      = (isset($settings['session_match_ip']) && ($settings['session_match_ip'] === '1' || $settings['session_match_ip'] === 'on'));
            if ($matchIpOn) {
                @file_put_contents($matchIpOnFlag, '1');
                if (is_file($matchIpOffFlag)) {
                    @unlink($matchIpOffFlag);
                }
            } else {
                if (is_file($matchIpOnFlag)) {
                    @unlink($matchIpOnFlag);
                }
                if (is_file($matchIpOffFlag)) {
                    @unlink($matchIpOffFlag);
                }
            }

            try {
                $maintenanceOn = (isset($settings['maintenance_mode']) && ($settings['maintenance_mode'] === '1' || $settings['maintenance_mode'] === 'on'));
                if ($maintenanceOn) {
                    \App\Libraries\MaintenanceFlag::set(
                        \App\Libraries\MaintenanceFlag::MODE_MANUAL,
                        (string) ($settings['maintenance_message'] ?? '')
                    );
                } else {
                    \App\Libraries\MaintenanceFlag::clear(\App\Libraries\MaintenanceFlag::MODE_MANUAL);
                }
            } catch (\Throwable $e) {
                log_message('error', 'MaintenanceFlag sync failed: ' . $e->getMessage());
            }
        }

        // Penanganan penghapusan & unggah aset gambar sesuai section pemiliknya
        $removeAssets = $this->request->getPost('remove_assets');
        $removeAssets = is_array($removeAssets) ? $removeAssets : [];
        $uploadErrors = [];

        foreach (self::FILE_FIELD_CONFIG as $fieldName => $cfg) {
            if ($section !== null && $cfg['section'] !== $section) {
                continue;
            }

            $file = $this->request->getFile($fieldName);
            $hasNewUpload = $file && $file->getError() !== UPLOAD_ERR_NO_FILE;

            if ($hasNewUpload) {
                $res = $this->handleFileUpload(
                    $fieldName,
                    $cfg['group'],
                    $cfg['rules'],
                    $cfg['error'],
                    (int) ($cfg['max_dim'] ?? 0),
                    (int) ($cfg['quality'] ?? 82)
                );
                if (!$res['ok'] && $res['error'] !== null) {
                    $uploadErrors[] = $res['error'];
                } elseif ($res['uploaded']) {
                    $changedKeys[] = $fieldName;
                }
            } elseif (!empty($removeAssets[$fieldName])) {
                $oldPath = (string) ($this->settingModel->getValue($fieldName, '') ?? '');
                if ($oldPath !== '') {
                    $this->deleteManagedUpload($oldPath);
                    $this->settingModel->setValue($fieldName, '', 'string', $cfg['group']);
                    $changedKeys[] = $fieldName . ':removed';
                }
            }
        }

        $changedKeys = array_values(array_unique($changedKeys));
        $targetLabel = $section ?? 'all';
        try {
            $detail = empty($changedKeys)
                ? "Menyimpan pengaturan ({$targetLabel}) tanpa perubahan nilai"
                : "Memperbarui pengaturan ({$targetLabel}): " . implode(', ', array_slice($changedKeys, 0, 20));
            $this->activityLog->log('update_settings', session('user_id'), 'settings', null, $detail);
        } catch (\Throwable $e) {
            log_message('warning', 'ActivityLog failed in SettingController::update: ' . $e->getMessage());
        }

        $redirectUrl = $section !== null ? '/admin/settings/' . $section : '/admin/settings';

        if (!empty($uploadErrors)) {
            return redirect()->to($redirectUrl)->with('error', implode(' ', $uploadErrors));
        }

        return redirect()->to($redirectUrl)->with('success', 'Pengaturan berhasil diperbarui.');
    }

    public function getSystemInfo()
    {
        $dbConnected = false;
        try {
            $db = \Config\Database::connect();
            $db->query('SELECT 1');
            $dbConnected = true;
        } catch (\Exception $e) {
            // DB unreachable
        }

        $redisConnected = false;
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->ping();
                $redisConnected = true;
            }
        } catch (\Exception $e) {
            // Redis unreachable
        }

        $activeSessions = 0;
        if ($redisConnected) {
            try {
                $iterator = null;
                $seenKeys = [];
                $maxIterations = 500;
                $iterations = 0;
                do {
                    $batch = $redis->scan($iterator, 'ci_session:*', 100);
                    if ($batch === false) {
                        break;
                    }
                    if (is_array($batch)) {
                        foreach ($batch as $key) {
                            $seenKeys[$key] = true;
                        }
                    }
                    $iterations++;
                } while ($iterator > 0 && $iterations < $maxIterations);

                $activeSessions = ($iterations >= $maxIterations && $iterator > 0)
                    ? count($seenKeys) . '+'
                    : count($seenKeys);
            } catch (\Exception $e) {
                $activeSessions = '?';
            }
        } else {
            try {
                $db = \Config\Database::connect();
                if ($dbConnected) {
                    $activeSessions = (int) $db->table('ci_sessions')->countAllResults();
                }
            } catch (\Exception $e) {
                $activeSessions = '?';
            }
        }

        $diskFree = disk_free_space(FCPATH);
        $diskTotal = disk_total_space(FCPATH);
        $diskPercent = $diskTotal > 0 ? round((($diskTotal - $diskFree) / $diskTotal) * 100) : 0;

        return $this->response->setJSON([
            'php_version'      => PHP_VERSION,
            'ci_version'       => \CodeIgniter\CodeIgniter::CI_VERSION,
            'db_connected'     => $dbConnected,
            'redis_connected'  => $redisConnected,
            'active_sessions'  => (string) $activeSessions,
            'disk_usage'       => $diskPercent . '%',
        ]);
    }

    public function clearCache()
    {
        try {
            $cleaned = service('cache')->clean();
            if ($cleaned === false) {
                return $this->response->setStatusCode(500)->setJSON([
                    'status'  => 'error',
                    'message' => 'Cache driver mengembalikan status gagal saat membersihkan cache aplikasi.',
                ]);
            }
        } catch (\Throwable $e) {
            log_message('error', 'SettingController::clearCache failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => 'Gagal membersihkan cache aplikasi: ' . $e->getMessage(),
            ]);
        }

        try {
            $this->activityLog->log('clear_cache', session('user_id'), 'settings', null, 'Membersihkan cache aplikasi CI4');
        } catch (\Throwable $e) {
            // non-blocking
        }

        return $this->response->setJSON([
            'status'  => 'success',
            'message' => 'Cache aplikasi berhasil dibersihkan.',
        ]);
    }

    public function resetSettings()
    {
        $db = \Config\Database::connect();

        // Hapus file upload lama milik 5 grup pengaturan sistem sebelum reset DB
        foreach (array_keys(self::FILE_FIELD_CONFIG) as $assetKey) {
            $oldPath = (string) ($this->settingModel->getValue($assetKey, '') ?? '');
            if ($oldPath !== '') {
                $this->deleteManagedUpload($oldPath);
            }
        }

        // Hanya reset 5 grup Pengaturan Sistem — JANGAN sentuh grup 'kiosk' (EXAMBRO/SEB)
        $db->transStart();
        $db->table('settings')->whereIn('group', self::SYSTEM_GROUPS)->delete();

        $defaults = [
            ['key' => 'app_name',                   'value' => 'CBT-MF',          'type' => 'string',  'group' => 'general'],
            ['key' => 'app_version',                'value' => '2.0.0',           'type' => 'string',  'group' => 'general'],
            ['key' => 'app_description',            'value' => 'Aplikasi Ujian Berbasis Komputer (CBT)', 'type' => 'string', 'group' => 'general'],
            ['key' => 'site_author',                'value' => 'Sekolah/Lembaga', 'type' => 'string',  'group' => 'general'],
            ['key' => 'timezone',                   'value' => (string) (config('App')->appTimezone ?: 'Asia/Jakarta'), 'type' => 'string', 'group' => 'general'],
            ['key' => 'primary_color',              'value' => AppearanceHelper::DEFAULT_PRIMARY,   'type' => 'string',  'group' => 'logo'],
            ['key' => 'secondary_color',            'value' => AppearanceHelper::DEFAULT_SECONDARY, 'type' => 'string',  'group' => 'logo'],
            ['key' => 'text_color',                 'value' => AppearanceHelper::DEFAULT_TEXT,      'type' => 'string',  'group' => 'logo'],
            ['key' => 'font_family',                'value' => AppearanceHelper::DEFAULT_FONT,      'type' => 'string',  'group' => 'logo'],
            ['key' => 'border_radius',              'value' => (string) AppearanceHelper::DEFAULT_RADIUS, 'type' => 'string', 'group' => 'logo'],
            ['key' => 'anti_cheat_enabled',         'value' => '1',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'prevent_multi_login',        'value' => '1',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'session_match_ip',           'value' => '0',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'allow_proctor_force_finish', 'value' => '1',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'allow_guru_force_finish',    'value' => '0',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'allow_proctor_eject',        'value' => '1',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'allow_proctor_suspend',      'value' => '1',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'allow_proctor_kiosk_unlock', 'value' => '1',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'anti_cheat_force_logout',    'value' => '0',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'anti_cheat_title',           'value' => 'Maaf ya',         'type' => 'string',  'group' => 'security'],
            ['key' => 'anti_cheat_message',         'value' => 'Halaman ujian sementara waktu ditutup karena kami mendeteksi adanya pelanggaran pada akun Anda. Halaman ujian akan kembali terbuka setelah hitungan mundur selesai.', 'type' => 'string', 'group' => 'security'],
            ['key' => 'max_cheat_strikes',          'value' => '2',               'type' => 'integer', 'group' => 'security'],
            ['key' => 'suspend_timer_seconds',      'value' => '180',             'type' => 'integer', 'group' => 'security'],
            ['key' => 'max_concurrent_connections', 'value' => '1000',            'type' => 'integer', 'group' => 'security'],
            ['key' => 'max_login_attempts',         'value' => '5',               'type' => 'integer', 'group' => 'security'],
            ['key' => 'lockout_duration',           'value' => '15',              'type' => 'integer', 'group' => 'security'],
            ['key' => 'login_ip_max_attempts',      'value' => '50',              'type' => 'integer', 'group' => 'security'],
            ['key' => 'login_pair_max_attempts',    'value' => '10',              'type' => 'integer', 'group' => 'security'],
            ['key' => 'queue_waiting_message',      'value' => 'Server sedang penuh. Anda berada dalam antrean. Mohon tunggu tanpa menutup halaman ini.', 'type' => 'string', 'group' => 'security'],
            ['key' => 'allow_registration',         'value' => '0',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'maintenance_mode',           'value' => '0',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'maintenance_message',        'value' => 'Sistem sedang dalam pemeliharaan. Silakan coba lagi beberapa saat lagi.', 'type' => 'string', 'group' => 'security'],
            ['key' => 'default_duration',           'value' => '90',              'type' => 'integer', 'group' => 'exam'],
            ['key' => 'default_passing_grade',      'value' => '75',              'type' => 'float',   'group' => 'exam'],
            ['key' => 'default_score_right',        'value' => '1',               'type' => 'float',   'group' => 'exam'],
            ['key' => 'default_score_wrong',        'value' => '0',               'type' => 'float',   'group' => 'exam'],
            ['key' => 'default_score_unanswered',   'value' => '0',               'type' => 'float',   'group' => 'exam'],
            ['key' => 'auto_submit',                'value' => '0',               'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'mcma_partial_score',         'value' => '0',               'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'default_random_questions',   'value' => '1',               'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'default_random_answers',     'value' => '1',               'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'show_score_after_exam',      'value' => '1',               'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'show_correct_answers',       'value' => '0',               'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'allow_review',               'value' => '1',               'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'websocket_url',              'value' => '',                'type' => 'string',  'group' => 'system'],
        ];

        $now = date('Y-m-d H:i:s');
        foreach ($defaults as $d) {
            $d['created_at'] = $now;
            $d['updated_at'] = $now;
            $db->table('settings')->insert($d);
        }
        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => 'Gagal mereset pengaturan sistem ke default.',
            ]);
        }

        // Bersihkan cache setting di CI4 dan flag filesystem terkait
        \App\Models\SettingModel::clearLocalCache();
        try {
            service('cache')->clean();
        } catch (\Throwable $e) {
            // abaikan kegagalan cache driver saat reset
        }
        try {
            \App\Libraries\MaintenanceFlag::clear(\App\Libraries\MaintenanceFlag::MODE_MANUAL);
        } catch (\Throwable $e) {
            // abaikan kegagalan hapus flag
        }
        foreach (['.session_match_ip_on', '.session_match_ip_off'] as $flagName) {
            $flagPath = rtrim(WRITEPATH, '/') . '/' . $flagName;
            if (is_file($flagPath)) {
                @unlink($flagPath);
            }
        }

        try {
            $this->activityLog->log('reset_settings', session('user_id'), 'settings', null, 'Mereset pengaturan sistem (5 grup) ke default tanpa menyentuh Kiosk/SEB');
        } catch (\Throwable $e) {
            // non-blocking
        }

        return $this->response->setJSON([
            'status'  => 'success',
            'message' => 'Pengaturan sistem berhasil direset ke default (pengaturan Kiosk/SEB tetap dipertahankan).',
        ]);
    }

    /**
     * @return array{ok: bool, uploaded: bool, error: ?string}
     */
    private function handleFileUpload(
        string $fieldName,
        string $group,
        string $rules,
        string $errorMsg,
        int $maxDimension = 0,
        int $quality = 82
    ): array
    {
        $file = $this->request->getFile($fieldName);
        if (!$file || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true, 'uploaded' => false, 'error' => null];
        }
        if (!$file->isValid() || $file->hasMoved()) {
            return ['ok' => false, 'uploaded' => false, 'error' => $errorMsg];
        }

        if (!$this->validate([$fieldName => $rules])) {
            return ['ok' => false, 'uploaded' => false, 'error' => $errorMsg];
        }

        $oldPath    = (string) ($this->settingModel->getValue($fieldName, '') ?? '');
        $ext        = strtolower((string) $file->getClientExtension());
        $mime       = strtolower((string) $file->getClientMimeType());
        $newName    = $file->getRandomName();
        $targetPath = FCPATH . 'uploads/' . $newName;
        $file->move(FCPATH . 'uploads', $newName);
        @chmod($targetPath, 0644);

        // Sanitize SVG to prevent Stored XSS; optimasi raster via GD untuk PNG/JPG/WebP
        if ($ext === 'svg' || $mime === 'image/svg+xml') {
            $this->sanitizeSvg($targetPath);
            if (!is_file($targetPath)) {
                return ['ok' => false, 'uploaded' => false, 'error' => 'File SVG tidak valid dan ditolak demi keamanan.'];
            }
            @chmod($targetPath, 0644);
        } elseif ($maxDimension > 0 && $ext !== 'ico') {
            try {
                AppearanceHelper::optimizeUploadedImage($targetPath, $maxDimension, $quality);
            } catch (\Throwable $e) {
                log_message('warning', "Image optimization skipped for {$fieldName}: " . $e->getMessage());
            }
            @chmod($targetPath, 0644);
        }

        $newRelPath = 'uploads/' . $newName;
        $this->settingModel->setValue($fieldName, $newRelPath, 'string', $group);

        if ($oldPath !== '' && $oldPath !== $newRelPath) {
            $this->deleteManagedUpload($oldPath);
        }

        return ['ok' => true, 'uploaded' => true, 'error' => null];
    }

    private function deleteManagedUpload(string $relativePath): void
    {
        $normalized = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($normalized === '' || !str_starts_with($normalized, 'uploads/')) {
            return;
        }
        $uploadsBase = realpath(FCPATH . 'uploads');
        $fullPath    = realpath(FCPATH . $normalized);
        if ($uploadsBase === false || $fullPath === false) {
            return;
        }
        $uploadsPrefix = rtrim($uploadsBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (str_starts_with($fullPath, $uploadsPrefix) && is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    private function sanitizeSvg(string $filePath)
    {
        if (!file_exists($filePath)) {
            return;
        }
        $content = file_get_contents($filePath);

        // Use DOMDocument for proper XML parsing instead of regex
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadXML($content, LIBXML_NONET | LIBXML_NOENT);
        libxml_clear_errors();

        if (!$dom->documentElement) {
            // Invalid SVG — delete entirely
            @unlink($filePath);
            return;
        }

        $xpath = new \DOMXPath($dom);

        // Dangerous elements to remove completely
        $dangerousTags = [
            'script', 'foreignObject', 'set', 'animate', 'animateTransform',
            'animateMotion', 'iframe', 'embed', 'object', 'applet',
            'math', 'handler', 'listener',
        ];

        foreach ($dangerousTags as $tag) {
            $nodes = $xpath->query('//*[local-name()="' . $tag . '"]');
            foreach ($nodes as $node) {
                $node->parentNode->removeChild($node);
            }
        }

        // Remove ALL event handler attributes (on*)
        $allElements = $xpath->query('//*');
        foreach ($allElements as $element) {
            $attrsToRemove = [];
            foreach ($element->attributes as $attr) {
                $attrName = strtolower($attr->localName);
                // Remove event handlers
                if (str_starts_with($attrName, 'on')) {
                    $attrsToRemove[] = $attr->nodeName;
                }
                // Remove javascript:/data: URIs from any href-like attribute
                $val = strtolower(trim(preg_replace('/[\x00-\x1f\x7f]+/', '', $attr->value)));
                if (in_array($attrName, ['href', 'xlink:href', 'src', 'action', 'formaction'])
                    && (str_starts_with($val, 'javascript:') || str_starts_with($val, 'data:text'))) {
                    $attrsToRemove[] = $attr->nodeName;
                }
            }
            foreach ($attrsToRemove as $name) {
                $element->removeAttribute($name);
            }
        }

        // Remove <style> elements (CSS-based XSS via @import, expression(), etc.)
        $styleNodes = $xpath->query('//*[local-name()="style"]');
        foreach ($styleNodes as $node) {
            $node->parentNode->removeChild($node);
        }

        // Remove comments
        $comments = $xpath->query('//comment()');
        foreach ($comments as $comment) {
            $comment->parentNode->removeChild($comment);
        }

        file_put_contents($filePath, $dom->saveXML());
    }

    /**
     * GET /admin/settings/log-consolidation-stats
     * Mengembalikan metrik ukuran tabel log, progres catch-up backlog, dan 5 siklus terakhir.
     */
    public function getLogConsolidationStats()
    {
        $consolidator = new \App\Libraries\SleepLogConsolidator();
        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $consolidator->getStorageMetrics(),
        ]);
    }

    /**
     * POST /admin/settings/run-log-consolidation
     * Menjalankan simulasi (dry-run) atau konsolidasi manual dari Admin UI.
     */
    public function runLogConsolidation()
    {
        $dryRun   = (string) ($this->request->getPost('dry_run') ?? '0') === '1';
        $optimize = (string) ($this->request->getPost('optimize') ?? '0') === '1';

        $consolidator = new \App\Libraries\SleepLogConsolidator();
        $result = $consolidator->run([
            'dry_run'      => $dryRun,
            'force'        => true,
            'trigger_mode' => $dryRun ? 'admin-dryrun' : 'admin-manual',
            'optimize'     => $optimize ? true : null,
        ]);

        if (! $dryRun) {
            $this->activityLog->log(
                'log_consolidation_manual',
                session('user_id') ? (int) session('user_id') : null,
                'system',
                null,
                sprintf(
                    'Status=%s, test_logs=%d, test_log_answers=%d, activity=%d, kiosk=%d, intruder=%d, hemat=%d B',
                    (string) ($result['status'] ?? ''),
                    (int) ($result['test_logs_compacted'] ?? 0),
                    (int) ($result['test_log_answers_compacted'] ?? 0),
                    (int) ($result['activity_logs_pruned'] ?? 0),
                    (int) ($result['kiosk_events_pruned'] ?? 0),
                    (int) ($result['intruder_reports_pruned'] ?? 0),
                    (int) ($result['bytes_saved_estimate'] ?? 0)
                )
            );
        }

        return $this->response->setJSON([
            'status'    => 'ok',
            'result'    => $result,
            'metrics'   => $consolidator->getStorageMetrics(),
            'csrf_hash' => csrf_hash(),
        ]);
    }
}
