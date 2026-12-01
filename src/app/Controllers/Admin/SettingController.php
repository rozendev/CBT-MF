<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\SettingModel;

class SettingController extends BaseController
{
    protected SettingModel $settingModel;

    private const BOOLEAN_KEYS = [
        'anti_cheat_enabled', 'prevent_multi_login', 'session_match_ip', 'anti_cheat_force_logout',
        'allow_proctor_force_finish',
        'auto_submit', 'mcma_partial_score',
        'show_score_after_exam', 'show_correct_answers', 'allow_review',
        'maintenance_mode', 'default_random_questions', 'default_random_answers',
    ];

    private const INTEGER_KEYS = [
        'max_cheat_strikes', 'suspend_timer_seconds', 'max_concurrent_connections',
        'max_login_attempts', 'lockout_duration', 'login_ip_max_attempts', 'login_pair_max_attempts',
        'default_duration', 'default_passing_grade',
        'default_score_right', 'default_score_wrong', 'default_score_unanswered',
    ];

    private const KEY_META = [
        'app_name'                  => ['group' => 'general',  'type' => 'string'],
        'app_description'           => ['group' => 'general',  'type' => 'string'],
        'site_author'               => ['group' => 'general',  'type' => 'string'],
        'school_name'               => ['group' => 'general',  'type' => 'string'],
        'timezone'                  => ['group' => 'general',  'type' => 'string'],
        'app_logo'                  => ['group' => 'logo',     'type' => 'string'],
        'app_favicon'               => ['group' => 'logo',     'type' => 'string'],
        'login_background'          => ['group' => 'logo',     'type' => 'string'],
        'font_family'               => ['group' => 'logo',     'type' => 'string'],
        'border_radius'             => ['group' => 'logo',     'type' => 'string'],
        'primary_color'             => ['group' => 'logo',     'type' => 'string'],
        'secondary_color'           => ['group' => 'logo',     'type' => 'string'],
        'text_color'                => ['group' => 'logo',     'type' => 'string'],
        'anti_cheat_enabled'        => ['group' => 'security', 'type' => 'boolean'],
        'prevent_multi_login'       => ['group' => 'security', 'type' => 'boolean'],
        'session_match_ip'          => ['group' => 'security', 'type' => 'boolean'],
        'allow_proctor_force_finish'=> ['group' => 'security', 'type' => 'boolean'],
        'anti_cheat_force_logout'   => ['group' => 'security', 'type' => 'boolean'],
        'anti_cheat_title'          => ['group' => 'security', 'type' => 'string'],
        'anti_cheat_message'        => ['group' => 'security', 'type' => 'string'],
        'anti_cheat_logo'           => ['group' => 'security', 'type' => 'string'],
        'max_cheat_strikes'         => ['group' => 'security', 'type' => 'integer'],
        'suspend_timer_seconds'     => ['group' => 'security', 'type' => 'integer'],
        'max_concurrent_connections'=> ['group' => 'security', 'type' => 'integer'],
        'max_login_attempts'        => ['group' => 'security', 'type' => 'integer'],
        'lockout_duration'          => ['group' => 'security', 'type' => 'integer'],
        'login_ip_max_attempts'     => ['group' => 'security', 'type' => 'integer'],
        'login_pair_max_attempts'   => ['group' => 'security', 'type' => 'integer'],
        'queue_waiting_message'     => ['group' => 'security', 'type' => 'string'],
        'maintenance_mode'          => ['group' => 'security', 'type' => 'boolean'],
        'maintenance_message'       => ['group' => 'security', 'type' => 'string'],
        'allow_registration'        => ['group' => 'security', 'type' => 'boolean'],
        'default_duration'          => ['group' => 'exam',     'type' => 'integer'],
        'default_passing_grade'     => ['group' => 'exam',     'type' => 'integer'],
        'default_score_right'       => ['group' => 'exam',     'type' => 'integer'],
        'default_score_wrong'       => ['group' => 'exam',     'type' => 'integer'],
        'default_score_unanswered'  => ['group' => 'exam',     'type' => 'integer'],
        'auto_submit'               => ['group' => 'exam',     'type' => 'boolean'],
        'mcma_partial_score'        => ['group' => 'exam',     'type' => 'boolean'],
        'default_random_questions'  => ['group' => 'exam',     'type' => 'boolean'],
        'default_random_answers'    => ['group' => 'exam',     'type' => 'boolean'],
        'show_score_after_exam'     => ['group' => 'exam',     'type' => 'boolean'],
        'show_correct_answers'     => ['group' => 'exam',     'type' => 'boolean'],
        'allow_review'              => ['group' => 'exam',     'type' => 'boolean'],
        'kiosk_exit_password'        => ['group' => 'kiosk',  'type' => 'string'],
        'kiosk_siren_enabled'        => ['group' => 'kiosk',  'type' => 'boolean'],
        'kiosk_siren_max_volume'     => ['group' => 'kiosk',  'type' => 'boolean'],
        'kiosk_enforce_home_launcher' => ['group' => 'kiosk',  'type' => 'boolean'],
        'kiosk_block_clipboard'      => ['group' => 'kiosk',  'type' => 'boolean'],
        'kiosk_overlay_guard_enabled' => ['group' => 'kiosk',  'type' => 'boolean'],
        'kiosk_enforce_dnd'           => ['group' => 'kiosk',  'type' => 'boolean'],
        'kiosk_min_app_version'       => ['group' => 'kiosk',  'type' => 'string'],
        'kiosk_root_strictness'        => ['group' => 'kiosk',  'type' => 'string'],
        'kiosk_offline_exit_enabled' => ['group' => 'kiosk',  'type' => 'boolean'],
        'websocket_url'               => ['group' => 'system', 'type' => 'string'],
    ];

    public function __construct()
    {
        $this->settingModel = new SettingModel();
    }

    public function index()
    {
        $groupedSettings = $this->settingModel->getGroupedSettings();

        foreach (['general', 'logo', 'security', 'exam', 'kiosk', 'system'] as $g) {
            if (!isset($groupedSettings[$g])) {
                $groupedSettings[$g] = [];
            }
        }

        return view('admin/settings/index', [
            'groupedSettings'      => $groupedSettings,
            'sessionMatchIpActive' => (bool) config('Session')->matchIP,
        ]);
    }

    public function update()
    {
        $settings = $this->request->getPost('settings');

        if (is_array($settings) && array_key_exists('kiosk_exit_password', $settings)) {
            $trimmedExitPassword = trim((string) $settings['kiosk_exit_password']);
            $passwordError       = \App\Libraries\KioskOfflineCode::validateConfiguredPassword($trimmedExitPassword);
            if ($passwordError !== null) {
                return redirect()->back()->withInput()->with('error', $passwordError);
            }
            $settings['kiosk_exit_password'] = $trimmedExitPassword;
        }

        if (is_array($settings)) {
            foreach ($settings as $key => $value) {
                if ($key === 'installer_locked') {
                    continue;
                }

                $meta = self::KEY_META[$key] ?? null;
                $type = $meta['type'] ?? 'string';
                $group = $meta['group'] ?? 'general';

                if ($type === 'boolean') {
                    $value = ($value === 'on' || $value === '1') ? '1' : '0';
                }

                $existing = $this->settingModel->where('key', $key)->first();
                if ($existing) {
                    $this->settingModel->update($existing['id'], [
                        'value' => $value,
                        'type'  => $type,
                        'group' => $group,
                    ]);
                } else {
                    $this->settingModel->setValue($key, $value, $type, $group);
                }
            }
        }

        foreach (self::BOOLEAN_KEYS as $boolKey) {
            if (!isset($settings[$boolKey])) {
                $meta     = self::KEY_META[$boolKey] ?? ['group' => 'general', 'type' => 'boolean'];
                $existing = $this->settingModel->where('key', $boolKey)->first();
                if ($existing) {
                    $this->settingModel->update($existing['id'], ['value' => '0']);
                } else {
                    $this->settingModel->setValue($boolKey, '0', 'boolean', $meta['group']);
                }
            }
        }

        // Sinkronkan flag opt-in .session_match_ip_on untuk dibaca oleh Config\Session::__construct()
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

        // Sync the manual maintenance flag consumed by nginx.
        // The redis flag (set automatically on outage) is never removed here.
        try {
            $maintenanceOn = (isset($settings['maintenance_mode']) && $settings['maintenance_mode'] === '1');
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

        $this->handleFileUpload('app_logo', 'logo', 'is_image[app_logo]|ext_in[app_logo,png,jpg,jpeg,svg]|max_size[app_logo,2048]', 'Format logo tidak valid. Harus berupa gambar (PNG/JPG) maksimal 2MB.');
        $this->handleFileUpload('app_favicon', 'logo', 'is_image[app_favicon]|ext_in[app_favicon,png,jpg,jpeg,ico,svg]|max_size[app_favicon,2048]', 'Format favicon tidak valid. Harus berupa gambar/ico (PNG/JPG/ICO/SVG) maksimal 2MB.');
        $this->handleFileUpload('login_background', 'logo', 'is_image[login_background]|ext_in[login_background,png,jpg,jpeg]|max_size[login_background,5120]', 'Format background tidak valid. Harus berupa gambar maksimal 5MB.');
        $this->handleFileUpload('anti_cheat_logo', 'security', 'ext_in[anti_cheat_logo,svg]|max_size[anti_cheat_logo,1024]', 'Format logo peringatan tidak valid. Harus berupa SVG maksimal 1MB.');

        return redirect()->to('/admin/settings')->with('success', 'Pengaturan berhasil diperbarui.');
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
            service('cache')->clean();
        } catch (\Exception $e) {
            // ignore
        }

        return $this->response->setJSON([
            'status'  => 'success',
            'message' => 'Cache berhasil dibersihkan.',
        ]);
    }

    public function resetSettings()
    {
        $db = \Config\Database::connect();
        $db->table('settings')->truncate();

        $defaults = [
            ['key' => 'app_name',            'value' => 'CBT-MF',          'type' => 'string',  'group' => 'general'],
            ['key' => 'app_version',         'value' => '2.0.0',           'type' => 'string',  'group' => 'general'],
            ['key' => 'app_description',     'value' => 'Aplikasi Ujian Berbasis Komputer (CBT)', 'type' => 'string', 'group' => 'general'],
            ['key' => 'site_author',         'value' => 'Sekolah/Lembaga', 'type' => 'string',  'group' => 'general'],
            ['key' => 'timezone',            'value' => 'Asia/Jakarta',    'type' => 'string',  'group' => 'general'],
            ['key' => 'primary_color',       'value' => '#0d6efd',         'type' => 'string',  'group' => 'logo'],
            ['key' => 'secondary_color',     'value' => '#f4f6f9',         'type' => 'string',  'group' => 'logo'],
            ['key' => 'text_color',          'value' => '#212529',         'type' => 'string',  'group' => 'logo'],
            ['key' => 'font_family',         'value' => 'Inter',           'type' => 'string',  'group' => 'logo'],
            ['key' => 'border_radius',       'value' => '8',               'type' => 'string',  'group' => 'logo'],
            ['key' => 'anti_cheat_enabled',  'value' => '1',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'prevent_multi_login',  'value' => '1',              'type' => 'boolean', 'group' => 'security'],
            ['key' => 'session_match_ip',     'value' => '0',              'type' => 'boolean', 'group' => 'security'],
            ['key' => 'allow_proctor_force_finish', 'value' => '0',        'type' => 'boolean', 'group' => 'security'],
            ['key' => 'max_cheat_strikes',   'value' => '2',               'type' => 'integer', 'group' => 'security'],
            ['key' => 'suspend_timer_seconds','value' => '180',            'type' => 'integer', 'group' => 'security'],
            ['key' => 'max_concurrent_connections', 'value' => '1000',     'type' => 'integer', 'group' => 'security'],
            ['key' => 'max_login_attempts',  'value' => '5',               'type' => 'integer', 'group' => 'security'],
            ['key' => 'lockout_duration',    'value' => '15',              'type' => 'integer', 'group' => 'security'],
            ['key' => 'login_ip_max_attempts', 'value' => '50',            'type' => 'integer', 'group' => 'security'],
            ['key' => 'login_pair_max_attempts', 'value' => '10',          'type' => 'integer', 'group' => 'security'],
            ['key' => 'allow_registration',  'value' => '0',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'default_duration',    'value' => '90',              'type' => 'integer', 'group' => 'exam'],
            ['key' => 'default_passing_grade','value' => '75',             'type' => 'integer', 'group' => 'exam'],
            ['key' => 'default_score_right', 'value' => '1',               'type' => 'integer', 'group' => 'exam'],
            ['key' => 'default_score_wrong', 'value' => '0',               'type' => 'integer', 'group' => 'exam'],
            ['key' => 'default_score_unanswered', 'value' => '0',          'type' => 'integer', 'group' => 'exam'],
            ['key' => 'auto_submit',         'value' => '0',               'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'mcma_partial_score',  'value' => '0',               'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'default_random_questions', 'value' => '1',          'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'default_random_answers', 'value' => '1',            'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'show_score_after_exam','value' => '1',              'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'show_correct_answers', 'value' => '0',              'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'allow_review',        'value' => '1',               'type' => 'boolean', 'group' => 'exam'],
            ['key' => 'maintenance_mode',    'value' => '0',               'type' => 'boolean', 'group' => 'security'],
            ['key' => 'kiosk_exit_password',        'value' => '',        'type' => 'string',  'group' => 'kiosk'],
            ['key' => 'kiosk_siren_enabled',        'value' => '1',       'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_siren_max_volume',     'value' => '1',       'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_enforce_home_launcher', 'value' => '1',       'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_block_clipboard',       'value' => '1',       'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_overlay_guard_enabled', 'value' => '1',       'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_enforce_dnd',           'value' => '1',       'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_min_app_version',       'value' => '1.0.0',   'type' => 'string',  'group' => 'kiosk'],
            ['key' => 'kiosk_root_strictness',       'value' => 'warning', 'type' => 'string',  'group' => 'kiosk'],
            ['key' => 'kiosk_offline_exit_enabled', 'value' => '0', 'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'seb_enabled',                'value' => '0', 'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'seb_enable_aac',             'value' => '1', 'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'seb_allow_safari_fallback',  'value' => '0', 'type' => 'boolean', 'group' => 'kiosk'],
        ];

        $now = date('Y-m-d H:i:s');
        foreach ($defaults as $d) {
            $d['created_at'] = $now;
            $d['updated_at'] = $now;
            $db->table('settings')->insert($d);
        }

        // Bersihkan cache setting di CI4/Redis dan flag filesystem terkait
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

        return $this->response->setJSON([
            'status'  => 'success',
            'message' => 'Semua pengaturan berhasil direset ke default.',
        ]);
    }

    private function handleFileUpload(string $fieldName, string $group, string $rules, string $errorMsg)
    {
        $file = $this->request->getFile($fieldName);
        if (!$file || !$file->isValid() || $file->hasMoved()) {
            return;
        }

        if (!$this->validate([$fieldName => $rules])) {
            session()->setFlashdata('error', $errorMsg);
            return;
        }

        $newName = $file->getRandomName();
        $targetPath = FCPATH . 'uploads/' . $newName;
        $file->move(FCPATH . 'uploads', $newName);

        // Sanitize SVG to prevent Stored XSS
        if (strtolower($file->getClientExtension()) === 'svg' || $file->getClientMimeType() === 'image/svg+xml') {
            $this->sanitizeSvg($targetPath);
        }

        $this->settingModel->setValue($fieldName, 'uploads/' . $newName, 'string', $group);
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
}
