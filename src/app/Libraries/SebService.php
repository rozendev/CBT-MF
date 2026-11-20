<?php

namespace App\Libraries;

use App\Models\SettingModel;
use CodeIgniter\HTTP\IncomingRequest;
use Config\Services;

/**
 * Manajemen dukungan Safe Exam Browser (SEB) untuk iPhone/iOS dan klien SEB.
 *
 * - Menghasilkan konfigurasi XML plist `.seb` global dari tabel `settings`
 *   (tanpa migrasi skema tabel `tests`) dan menghitung ConfigKey SHA-256
 *   sesuai spesifikasi SEB.
 * - Memverifikasi SEB melalui header `X-SafeExamBrowser-ConfigKeyHash` maupun
 *   SEB JS API (`SafeExamBrowser.security.configKey`, wajib bagi SEB 3.x iOS
 *   berbasis `WKWebView` yang tidak mengirim header kustom pada navigasi/AJAX).
 * - Mengikat verifikasi SEB ke sesi CI4 dan Redis (`seb_verified:{userId}`)
 *   terhadap `login_token`, `config_key`, dan `User-Agent` aktif.
 */
final class SebService
{
    public const REDIS_PREFIX         = 'seb_verified:';
    public const REDIS_TTL_SECONDS    = 86400;
    public const SETTING_ENABLED      = 'seb_enabled';
    public const SETTING_FALLBACK     = 'seb_allow_safari_fallback';
    public const SETTING_AAC          = 'seb_enable_aac';
    public const SETTING_QUIT_TOKEN   = 'seb_quit_token';
    public const SESSION_CONFIG_KEY   = 'seb_config_key';
    public const SESSION_UA_HASH_KEY  = 'seb_ua_hash';

    public const CLIENT_STATES = [
        'disabled',
        'kiosk_native',
        'seb_required',
        'seb_unverified',
        'seb_config_mismatch',
        'seb_verified',
        'iphone_safari_fallback',
        'non_ios_or_web',
    ];

    public static function isEnabled(?SettingModel $settingModel = null): bool
    {
        return (bool) self::settings($settingModel)->getValue(self::SETTING_ENABLED, false);
    }

    public static function isSafariFallbackAllowed(?SettingModel $settingModel = null): bool
    {
        return (bool) self::settings($settingModel)->getValue(self::SETTING_FALLBACK, false);
    }

    public static function isAacEnabled(?SettingModel $settingModel = null): bool
    {
        return (bool) self::settings($settingModel)->getValue(self::SETTING_AAC, true);
    }

    public static function redisKey(int $userId): string
    {
        return self::REDIS_PREFIX . $userId;
    }

    public static function getOrCreateQuitToken(?SettingModel $settingModel = null): string
    {
        $model = self::settings($settingModel);
        $raw   = trim((string) $model->getValue(self::SETTING_QUIT_TOKEN, ''));
        if (preg_match('/^[a-f0-9]{16,64}$/i', $raw)) {
            return strtolower($raw);
        }

        $token = bin2hex(random_bytes(12));
        try {
            $model->setValue(self::SETTING_QUIT_TOKEN, $token, 'string', 'kiosk');
        } catch (\Throwable $e) {
            log_message('warning', 'SebService gagal menyimpan seb_quit_token: ' . $e->getMessage());
        }

        return $token;
    }

    public static function baseUrl(?string $override = null): string
    {
        $raw = $override !== null && trim($override) !== ''
            ? trim($override)
            : (string) base_url();

        return rtrim($raw, '/');
    }

    public static function configUrl(?string $baseUrlOverride = null): string
    {
        return self::baseUrl($baseUrlOverride) . '/seb/config.seb';
    }

    public static function clientSettingsUrl(?string $baseUrlOverride = null): string
    {
        return self::baseUrl($baseUrlOverride) . '/safeexambrowser/SEBClientSettings.seb';
    }

    public static function institutionUrl(?string $baseUrlOverride = null): string
    {
        $base = self::baseUrl($baseUrlOverride);
        $host = parse_url($base, PHP_URL_HOST);
        $port = parse_url($base, PHP_URL_PORT);

        if (is_string($host) && $host !== '') {
            return $port ? ($host . ':' . $port) : $host;
        }

        return $base;
    }

    public static function launchUrl(?string $baseUrlOverride = null): string
    {
        $url = self::configUrl($baseUrlOverride);
        if (stripos($url, 'https://') === 0) {
            return 'sebs://' . substr($url, 8);
        }
        if (stripos($url, 'http://') === 0) {
            return 'seb://' . substr($url, 7);
        }

        return 'sebs://' . ltrim($url, '/');
    }

    public static function quitUrl(string $quitToken, ?string $baseUrlOverride = null): string
    {
        return self::baseUrl($baseUrlOverride) . '/seb/quit/' . rawurlencode($quitToken);
    }

    public static function hasPendingAttempts(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            $db = \Config\Database::connect();
            try {
                return $db->table('test_attempts ta')
                    ->join('tests t', 't.id = ta.test_id', 'left')
                    ->where('ta.user_id', $userId)
                    ->whereIn('ta.status', AttemptStatus::activeQueryValues())
                    ->groupStart()
                        ->where('t.id IS NULL', null, false)
                        ->orWhere('t.deleted_at IS NULL', null, false)
                    ->groupEnd()
                    ->countAllResults() > 0;
            } catch (\Throwable $e) {
                return $db->table('test_attempts')
                    ->where('user_id', $userId)
                    ->whereIn('status', AttemptStatus::activeQueryValues())
                    ->countAllResults() > 0;
            }
        } catch (\Throwable $e) {
            return true; // fail-closed: jangan tampilkan quitURL jika query gagal
        }
    }

    /**
     * Susun kamus konfigurasi `.seb` global sekolah (terurut case-insensitive).
     *
     * @return array<string, bool|int|string>
     */
    public static function buildConfigArray(
        ?SettingModel $settingModel = null,
        ?string $baseUrlOverride = null,
        ?string $quitTokenOverride = null,
        ?string $exitPasswordOverride = null,
        int $configPurpose = 0
    ): array {
        $model        = self::settings($settingModel);
        $base         = self::baseUrl($baseUrlOverride);
        $exitPassword = $exitPasswordOverride !== null
            ? trim($exitPasswordOverride)
            : trim((string) $model->getValue('kiosk_exit_password', ''));
        $hasExitPass  = $exitPassword !== '';
        $hashedQuit   = $hasExitPass ? hash('sha256', $exitPassword) : '';
        $quitToken    = $quitTokenOverride !== null && trim($quitTokenOverride) !== ''
            ? trim($quitTokenOverride)
            : self::getOrCreateQuitToken($model);

        $config = [
            'allowDictation'                        => false,
            'allowQuit'                             => $hasExitPass,
            'allowScreenSharing'                    => false,
            'allowSpellCheck'                       => false,
            'allowSwitchToApplications'             => false,
            'browserViewMode'                       => 0,
            'browserWindowAllowAddressBar'          => false,
            'browserWindowShowURL'                  => 0,
            'enableURLFilter'                       => false,
            'examSessionClearCookiesOnStart'        => true,
            'hashedQuitPassword'                    => $hashedQuit,
            'mobileAllowSingleAppMode'              => false,
            'mobileEnableASAM'                      => self::isAacEnabled($model),
            'mobileEnableGuidedAccessLinkTransform' => false,
            'mobileShowSettingsInApp'               => false,
            'quitURL'                               => self::quitUrl($quitToken, $base),
            'quitURLConfirm'                        => false,
            'sebConfigPurpose'                      => ($configPurpose === 1) ? 1 : 0,
            'sendBrowserExamKey'                    => true,
            'showNavigationButtons'                 => false,
            'showReloadButton'                      => true,
            'showTaskBar'                           => true,
            'startURL'                              => $base . '/login',
        ];

        return self::sortKeysCaseInsensitive($config);
    }

    /**
     * Hitung ConfigKey SHA-256 sesuai spesifikasi resmi Safe Exam Browser:
     * hapus `originatorVersion` dan dict kosong, urutkan key rekursif secara
     * case-insensitive, lalu hash JSON ringkas tanpa escape slash.
     *
     * @param array<string, mixed> $config
     */
    public static function computeConfigKey(array $config): string
    {
        unset($config['originatorVersion']);
        $normalized = self::normalizeForConfigKey($config);
        $json       = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash('sha256', (string) $json);
    }

    public static function getActiveConfigKey(
        ?SettingModel $settingModel = null,
        ?string $baseUrlOverride = null,
        ?string $quitTokenOverride = null,
        ?string $exitPasswordOverride = null
    ): string {
        return self::computeConfigKey(self::buildConfigArray(
            $settingModel,
            $baseUrlOverride,
            $quitTokenOverride,
            $exitPasswordOverride,
            0
        ));
    }

    /**
     * Kembalikan seluruh ConfigKey aktif yang sah:
     * - tujuan 0 (`sebConfigPurposeStartingExam` dari `/seb/config.seb`), dan
     * - tujuan 1 (`sebConfigPurposeConfiguringClient` dari `SEBClientSettings.seb`
     *   saat siswa membuka aplikasi SEB via URL Institusi tanpa path).
     *
     * @return list<string>
     */
    public static function getActiveConfigKeys(
        ?SettingModel $settingModel = null,
        ?string $baseUrlOverride = null,
        ?string $quitTokenOverride = null,
        ?string $exitPasswordOverride = null
    ): array {
        $startingKey = self::computeConfigKey(self::buildConfigArray(
            $settingModel,
            $baseUrlOverride,
            $quitTokenOverride,
            $exitPasswordOverride,
            0
        ));
        $clientSettingsKey = self::computeConfigKey(self::buildConfigArray(
            $settingModel,
            $baseUrlOverride,
            $quitTokenOverride,
            $exitPasswordOverride,
            1
        ));

        return array_values(array_unique([$startingKey, $clientSettingsKey]));
    }

    public static function getConfigKeyFingerprint(
        ?SettingModel $settingModel = null,
        ?string $configKeyOverride = null
    ): string {
        $ck = $configKeyOverride ?? self::getActiveConfigKey($settingModel);
        if (strlen($ck) < 16) {
            return strtoupper($ck);
        }

        return strtoupper(substr($ck, 0, 8) . '-' . substr($ck, -8));
    }

    /**
     * Render kamus konfigurasi SEB menjadi berkas XML Property List 1.0 (`.seb`).
     *
     * @param array<string, mixed> $config
     */
    public static function toPlistXml(array $config): string
    {
        $sorted = self::sortKeysCaseInsensitive($config);
        $lines  = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">',
            '<plist version="1.0">',
            self::renderPlistDict($sorted, 0),
            '</plist>',
        ];

        return implode("\n", $lines) . "\n";
    }

    public static function isSebUserAgent(string $userAgent): bool
    {
        $ua = trim($userAgent);
        if ($ua === '') {
            return false;
        }
        if (stripos($ua, 'Dalvik') !== false || stripos($ua, 'kiosk-bundle') !== false) {
            return false;
        }

        return (bool) preg_match('/\bSEB\/[0-9]+(?:\.[0-9]+)*/i', $ua);
    }

    public static function isSebRequest(?object $request = null): bool
    {
        $req = $request ?? self::resolveHttpRequest();
        if ($req !== null && DeviceFlagService::isKioskAppContext($req)) {
            return false;
        }

        return self::isSebUserAgent(self::extractUserAgent($req));
    }

    public static function verifyUrlConfigKeyHash(
        string $url,
        string $givenHash,
        string $expectedConfigKey,
        ?object $request = null
    ): bool {
        $hash = strtolower(trim($givenHash));
        if (!preg_match('/^[a-f0-9]{64}$/', $hash)) {
            return false;
        }
        if (!preg_match('/^[a-f0-9]{64}$/', strtolower($expectedConfigKey))) {
            return false;
        }

        $cleanUrl = explode('#', trim($url), 2)[0];
        if ($cleanUrl === '' || !preg_match('#^https?://#i', $cleanUrl)) {
            return false;
        }

        $urlHost = strtolower((string) (parse_url($cleanUrl, PHP_URL_HOST) ?? ''));
        if ($urlHost === '' || !self::isAllowedHost($urlHost, $request)) {
            return false;
        }

        $expectedHash = hash('sha256', $cleanUrl . strtolower($expectedConfigKey));

        return hash_equals($expectedHash, $hash);
    }

    public static function isUrlAllowedForVerification(string $url, ?object $request = null): bool
    {
        $cleanUrl = explode('#', trim($url), 2)[0];
        if ($cleanUrl === '' || !preg_match('#^https?://#i', $cleanUrl)) {
            return false;
        }

        $urlHost = strtolower((string) (parse_url($cleanUrl, PHP_URL_HOST) ?? ''));
        return $urlHost !== '' && self::isAllowedHost($urlHost, $request);
    }

    public static function verifyHeaderFromRequest(?object $request, string $expectedConfigKey): bool
    {
        return self::verifyHeaderAgainstKeys($request, [$expectedConfigKey]) !== null;
    }

    /**
     * @param list<string> $expectedConfigKeys
     */
    private static function verifyHeaderAgainstKeys(?object $request, array $expectedConfigKeys): ?string
    {
        if ($request === null || !method_exists($request, 'getHeaderLine')) {
            return null;
        }

        $headerHash = strtolower(trim((string) $request->getHeaderLine('X-SafeExamBrowser-ConfigKeyHash')));
        if (!preg_match('/^[a-f0-9]{64}$/', $headerHash)) {
            return null;
        }

        $candidates = self::candidateRequestUrls($request);

        foreach ($expectedConfigKeys as $expectedKey) {
            $ck = strtolower((string) $expectedKey);
            if (!preg_match('/^[a-f0-9]{64}$/', $ck)) {
                continue;
            }
            foreach ($candidates as $url) {
                if (hash_equals(hash('sha256', $url . $ck), $headerHash)) {
                    return $ck;
                }
            }
        }

        return null;
    }

    /**
     * @param list<string> $expectedConfigKeys
     */
    private static function verifyUrlAgainstKeys(
        string $url,
        string $givenHash,
        array $expectedConfigKeys,
        ?object $request = null
    ): ?string {
        foreach ($expectedConfigKeys as $expectedKey) {
            $ck = strtolower((string) $expectedKey);
            if ($ck !== '' && self::verifyUrlConfigKeyHash($url, $givenHash, $ck, $request)) {
                return $ck;
            }
        }

        return null;
    }

    /**
     * @param list<string> $activeKeys
     */
    private static function matchesAnyConfigKey(string $candidateKey, array $activeKeys): bool
    {
        $cand = strtolower(trim($candidateKey));
        if ($cand === '') {
            return false;
        }
        foreach ($activeKeys as $active) {
            if (hash_equals(strtolower((string) $active), $cand)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Temukan ConfigKey aktif (`purpose=0` atau `purpose=1`) yang cocok dengan request
     * atau payload, sehingga status terverifikasi di sesi/Redis tetap memakai kunci
     * milik profil SEB yang benar-benar dipakai siswa.
     */
    public static function resolveMatchingConfigKey(
        ?object $request = null,
        ?string $urlOverride = null,
        ?string $hashOverride = null,
        ?SettingModel $settingModel = null
    ): string {
        $model      = self::settings($settingModel);
        $activeKeys = self::getActiveConfigKeys($model);
        $defaultKey = $activeKeys[0];

        $req = $request ?? self::resolveHttpRequest();
        $byHeader = self::verifyHeaderAgainstKeys($req, $activeKeys);
        if ($byHeader !== null) {
            return $byHeader;
        }

        $url  = $urlOverride ?? '';
        $hash = $hashOverride ?? '';
        if (($url === '' || $hash === '') && $req !== null && method_exists($req, 'getPost')) {
            $postUrl  = $req->getPost('seb_url') ?? $req->getPost('url');
            $postHash = $req->getPost('seb_ck_hash') ?? $req->getPost('config_key_hash');
            if ($url === '' && is_string($postUrl)) {
                $url = $postUrl;
            }
            if ($hash === '' && is_string($postHash)) {
                $hash = $postHash;
            }
        }

        if ($url !== '' && $hash !== '') {
            $byPayload = self::verifyUrlAgainstKeys($url, $hash, $activeKeys, $req);
            if ($byPayload !== null) {
                return $byPayload;
            }
        }

        return $defaultKey;
    }

    /**
     * Verifikasi payload dari form login / `/api/seb/verify` ATAU header HTTP SEB.
     */
    public static function verifyPayloadOrHeader(
        ?object $request = null,
        ?SettingModel $settingModel = null,
        ?string $urlOverride = null,
        ?string $hashOverride = null
    ): bool {
        $model = self::settings($settingModel);
        if (!self::isEnabled($model)) {
            return false;
        }

        $req = $request ?? self::resolveHttpRequest();
        if ($req !== null && DeviceFlagService::isKioskAppContext($req)) {
            return false;
        }
        if (!self::isSebUserAgent(self::extractUserAgent($req))) {
            return false;
        }

        $activeKeys = self::getActiveConfigKeys($model);
        if (self::verifyHeaderAgainstKeys($req, $activeKeys) !== null) {
            return true;
        }

        $url  = $urlOverride ?? '';
        $hash = $hashOverride ?? '';

        if (($url === '' || $hash === '') && $req !== null && method_exists($req, 'getPost')) {
            $postUrl  = $req->getPost('seb_url') ?? $req->getPost('url');
            $postHash = $req->getPost('seb_ck_hash') ?? $req->getPost('config_key_hash');
            if ($url === '' && is_string($postUrl)) {
                $url = $postUrl;
            }
            if ($hash === '' && is_string($postHash)) {
                $hash = $postHash;
            }
        }

        if ($url === '' || $hash === '') {
            return false;
        }

        return self::verifyUrlAgainstKeys($url, $hash, $activeKeys, $req) !== null;
    }

    public static function markSessionVerified(
        int $userId,
        ?string $loginToken,
        ?object $request = null,
        ?object $redis = null,
        ?SettingModel $settingModel = null,
        ?string $matchedConfigKeyOverride = null
    ): bool {
        $model     = self::settings($settingModel);
        $req       = $request ?? self::resolveHttpRequest();
        $configKey = $matchedConfigKeyOverride !== null && $matchedConfigKeyOverride !== ''
            ? $matchedConfigKeyOverride
            : self::resolveMatchingConfigKey($req, null, null, $model);
        $uaHash    = hash('sha256', self::extractUserAgent($req));

        try {
            if (function_exists('session')) {
                session()->set([
                    self::SESSION_CONFIG_KEY  => $configKey,
                    self::SESSION_UA_HASH_KEY => $uaHash,
                ]);
            }
        } catch (\Throwable $e) {
            log_message('warning', 'SebService gagal menulis sesi: ' . $e->getMessage());
        }

        if ($userId <= 0) {
            return false;
        }

        $redisConn = $redis ?? self::resolveRedis();
        if ($redisConn === null) {
            return true;
        }

        $record = [
            'login_token' => (string) ($loginToken ?? ''),
            'config_key'  => $configKey,
            'ua_hash'     => $uaHash,
            'verified_at' => time(),
        ];

        try {
            return (bool) $redisConn->setex(
                self::redisKey($userId),
                self::REDIS_TTL_SECONDS,
                (string) json_encode($record, JSON_UNESCAPED_UNICODE)
            );
        } catch (\Throwable $e) {
            log_message('warning', 'SebService gagal menulis Redis seb_verified: ' . $e->getMessage());
            return false;
        }
    }

    public static function clearSessionVerification(int $userId, ?string $loginToken = null, ?object $redis = null): void
    {
        try {
            if (function_exists('session')) {
                session()->remove([self::SESSION_CONFIG_KEY, self::SESSION_UA_HASH_KEY]);
            }
        } catch (\Throwable $e) {
        }

        if ($userId <= 0) {
            return;
        }

        $redisConn = $redis ?? self::resolveRedis();
        if ($redisConn === null) {
            return;
        }

        $key = self::redisKey($userId);
        try {
            if ($loginToken !== null && $loginToken !== '') {
                $raw = $redisConn->get($key);
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    $owner   = is_array($decoded) ? (string) ($decoded['login_token'] ?? '') : '';
                    if ($owner !== '' && !hash_equals($owner, $loginToken)) {
                        return;
                    }
                }
            }
            $redisConn->del($key);
        } catch (\Throwable $e) {
            log_message('warning', 'SebService gagal hapus Redis seb_verified: ' . $e->getMessage());
        }
    }

    public static function isVerifiedRequest(
        ?object $request = null,
        int $userId = 0,
        ?object $redis = null,
        ?SettingModel $settingModel = null
    ): bool {
        $model = self::settings($settingModel);
        if (!self::isEnabled($model)) {
            return false;
        }

        $req = $request ?? self::resolveHttpRequest();
        if ($req !== null && DeviceFlagService::isKioskAppContext($req)) {
            return false;
        }

        $ua = self::extractUserAgent($req);
        if (!self::isSebUserAgent($ua)) {
            return false;
        }

        $activeKeys = self::getActiveConfigKeys($model);
        if (self::verifyHeaderAgainstKeys($req, $activeKeys) !== null) {
            return true;
        }

        $uaHash       = hash('sha256', $ua);
        $sessionToken = '';
        $sessionUid   = 0;
        $sessionCk    = '';
        $sessionUa    = '';

        try {
            if (function_exists('session')) {
                $sessionToken = is_string(session()->get('login_token')) ? (string) session()->get('login_token') : '';
                $sessionUid   = (int) session()->get('user_id');
                $sessionCk    = (string) (session()->get(self::SESSION_CONFIG_KEY) ?? '');
                $sessionUa    = (string) (session()->get(self::SESSION_UA_HASH_KEY) ?? '');
            }
        } catch (\Throwable $e) {
        }

        if ($userId > 0) {
            $redisConn = $redis ?? self::resolveRedis();
            if ($redisConn !== null) {
                try {
                    $raw = $redisConn->get(self::redisKey($userId));
                    if (is_string($raw) && $raw !== '') {
                        $decoded = json_decode($raw, true);
                        if (is_array($decoded)) {
                            $storedCk    = (string) ($decoded['config_key'] ?? '');
                            $storedUa    = (string) ($decoded['ua_hash'] ?? '');
                            $storedToken = (string) ($decoded['login_token'] ?? '');

                            $ckOk    = self::matchesAnyConfigKey($storedCk, $activeKeys);
                            $uaOk    = $storedUa !== '' && hash_equals($uaHash, $storedUa);
                            $tokenOk = ($sessionToken === '' || $storedToken === '' || hash_equals($sessionToken, $storedToken));

                            if ($ckOk && $uaOk && $tokenOk) {
                                return true;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    log_message('warning', 'SebService gagal baca Redis seb_verified: ' . $e->getMessage());
                }
            }
        }

        if ($sessionCk !== '' && $sessionUa !== '' && ($userId <= 0 || $sessionUid === $userId)) {
            return self::matchesAnyConfigKey($sessionCk, $activeKeys) && hash_equals($uaHash, $sessionUa);
        }

        return false;
    }

    public static function shouldOfferLaunch(?object $request = null, ?SettingModel $settingModel = null): bool
    {
        if (!self::isEnabled($settingModel)) {
            return false;
        }
        $req = $request ?? self::resolveHttpRequest();
        if ($req !== null && DeviceFlagService::isKioskAppContext($req)) {
            return false;
        }
        $ua = self::extractUserAgent($req);

        return DeviceFlagService::isIphoneUserAgent($ua) && !self::isSebUserAgent($ua);
    }

    public static function hasConfigKeyMismatch(
        ?object $request = null,
        int $userId = 0,
        ?object $redis = null,
        ?SettingModel $settingModel = null
    ): bool {
        $model = self::settings($settingModel);
        if (!self::isEnabled($model)) {
            return false;
        }

        $req = $request ?? self::resolveHttpRequest();
        if ($req !== null && DeviceFlagService::isKioskAppContext($req)) {
            return false;
        }

        $ua = self::extractUserAgent($req);
        if (!self::isSebUserAgent($ua)) {
            return false;
        }

        $activeKeys = self::getActiveConfigKeys($model);
        if (self::verifyHeaderAgainstKeys($req, $activeKeys) !== null) {
            return false;
        }

        if ($req !== null && method_exists($req, 'getHeaderLine')) {
            $headerHash = strtolower(trim((string) $req->getHeaderLine('X-SafeExamBrowser-ConfigKeyHash')));
            if (preg_match('/^[a-f0-9]{64}$/', $headerHash) === 1) {
                return true;
            }
        }

        $effectiveUserId = $userId > 0 ? $userId : self::resolveSessionUserId();
        $uaHash          = hash('sha256', $ua);

        if ($effectiveUserId > 0) {
            $redisConn = $redis ?? self::resolveRedis();
            if ($redisConn !== null) {
                try {
                    $raw = $redisConn->get(self::redisKey($effectiveUserId));
                    if (is_string($raw) && $raw !== '') {
                        $decoded = json_decode($raw, true);
                        if (is_array($decoded)) {
                            $storedCk = (string) ($decoded['config_key'] ?? '');
                            $storedUa = (string) ($decoded['ua_hash'] ?? '');
                            if (
                                $storedCk !== ''
                                && $storedUa !== ''
                                && hash_equals($uaHash, $storedUa)
                                && !self::matchesAnyConfigKey($storedCk, $activeKeys)
                            ) {
                                return true;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                }
            }
        }

        try {
            if (function_exists('session')) {
                $sessionUid = (int) session()->get('user_id');
                $sessionCk  = (string) (session()->get(self::SESSION_CONFIG_KEY) ?? '');
                $sessionUa  = (string) (session()->get(self::SESSION_UA_HASH_KEY) ?? '');
                if (
                    $sessionCk !== ''
                    && $sessionUa !== ''
                    && ($effectiveUserId <= 0 || $sessionUid === $effectiveUserId)
                    && hash_equals($uaHash, $sessionUa)
                    && !self::matchesAnyConfigKey($sessionCk, $activeKeys)
                ) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
        }

        return false;
    }

    public static function resolveSebClientState(
        ?object $request = null,
        int $userId = 0,
        ?object $redis = null,
        ?SettingModel $settingModel = null
    ): string {
        $model = self::settings($settingModel);
        $req   = $request ?? self::resolveHttpRequest();
        if ($req !== null && DeviceFlagService::isKioskAppContext($req)) {
            return 'kiosk_native';
        }
        if (!self::isEnabled($model)) {
            return 'disabled';
        }

        $effectiveUserId = $userId > 0 ? $userId : self::resolveSessionUserId();
        if (self::isVerifiedRequest($req, $effectiveUserId, $redis, $model)) {
            return 'seb_verified';
        }
        if (self::isSebRequest($req)) {
            return self::hasConfigKeyMismatch($req, $effectiveUserId, $redis, $model)
                ? 'seb_config_mismatch'
                : 'seb_unverified';
        }
        if (DeviceFlagService::isIphoneBrowser($req)) {
            return self::isSafariFallbackAllowed($model) ? 'iphone_safari_fallback' : 'seb_required';
        }

        return 'non_ios_or_web';
    }

    public static function denyAuditReason(
        ?object $request = null,
        ?SettingModel $settingModel = null,
        int $userId = 0,
        ?object $redis = null
    ): string {
        $req = $request ?? self::resolveHttpRequest();
        if (self::isEnabled($settingModel) && self::isSebUserAgent(self::extractUserAgent($req))) {
            $effectiveUserId = $userId > 0 ? $userId : self::resolveSessionUserId();
            if (self::hasConfigKeyMismatch($req, $effectiveUserId, $redis, $settingModel)) {
                return 'seb_config_mismatch';
            }
            return 'seb_unverified';
        }
        if (self::shouldOfferLaunch($req, $settingModel)) {
            return 'seb_required';
        }

        return 'web_entry';
    }

    public static function messageForBlockedRequest(
        ?object $request = null,
        ?SettingModel $settingModel = null,
        ?string $reasonOverride = null
    ): string {
        $req             = $request ?? self::resolveHttpRequest();
        $effectiveUserId = self::resolveSessionUserId();

        if (
            $reasonOverride === 'seb_config_mismatch'
            || ($reasonOverride === null && self::hasConfigKeyMismatch($req, $effectiveUserId, null, $settingModel))
        ) {
            return 'Konfigurasi Safe Exam Browser (SEB) atau Password Keluar Pengawas di server telah berubah (ConfigKey mismatch). '
                . 'Tutup SEB dan buka ulang tautan konfigurasi SEB terbaru untuk melanjutkan.';
        }
        if (
            $reasonOverride === 'seb_unverified'
            || (self::isEnabled($settingModel) && self::isSebUserAgent(self::extractUserAgent($req)))
        ) {
            return 'Verifikasi Safe Exam Browser gagal atau konfigurasi SEB telah diperbarui. '
                . 'Tutup dan buka ulang tautan konfigurasi SEB terbaru sebelum melanjutkan.';
        }
        if ($reasonOverride === 'seb_required' || self::shouldOfferLaunch($req, $settingModel)) {
            return 'Ujian ini mewajibkan aplikasi Safe Exam Browser (SEB) di iPhone/iPad. '
                . 'Tekan tombol "Buka di Safe Exam Browser" di atas untuk memulai.';
        }

        return KioskPresence::message();
    }

    /**
     * Catat ringkasan diagnostik aman saat verifikasi SEB gagal (tanpa rahasia penuh)
     * agar ketidaksesuaian ConfigKey vs payload kosong dapat langsung terlacak di log.
     */
    public static function logVerificationFailure(
        string $context,
        int $userId,
        ?object $request = null,
        string $url = '',
        string $hash = ''
    ): void {
        try {
            $req = $request ?? self::resolveHttpRequest();
            if (!self::isEnabled() || !self::isSebRequest($req)) {
                return;
            }
            $cleanUrl   = explode('#', trim($url), 2)[0];
            $cleanHash  = strtolower(trim($hash));
            $headerHash = ($req !== null && method_exists($req, 'getHeaderLine'))
                ? strtolower(trim((string) $req->getHeaderLine('X-SafeExamBrowser-ConfigKeyHash')))
                : '';
            $activeKeys = self::getActiveConfigKeys();
            $exp0       = $cleanUrl !== '' ? substr(hash('sha256', $cleanUrl . strtolower($activeKeys[0])), 0, 8) : '-';
            $exp1       = ($cleanUrl !== '' && isset($activeKeys[1]))
                ? substr(hash('sha256', $cleanUrl . strtolower($activeKeys[1])), 0, 8)
                : '-';

            log_message(
                'warning',
                sprintf(
                    'SEB verify failed (%s) user=%d path=%s url_allowed=%d hdr_len=%d post_len=%d post_prefix=%s exp0=%s exp1=%s',
                    $context,
                    $userId,
                    $cleanUrl !== '' ? (string) (parse_url($cleanUrl, PHP_URL_PATH) ?? '-') : '-',
                    ($cleanUrl !== '' && self::isUrlAllowedForVerification($cleanUrl, $req)) ? 1 : 0,
                    strlen($headerHash),
                    strlen($cleanHash),
                    $cleanHash !== '' ? substr($cleanHash, 0, 8) : '-',
                    $exp0,
                    $exp1
                )
            );
        } catch (\Throwable $e) {
        }
    }

    private static function resolveSessionUserId(): int
    {
        try {
            if (function_exists('session')) {
                return (int) session()->get('user_id');
            }
        } catch (\Throwable $e) {
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $arr
     * @return array<string, mixed>
     */
    private static function sortKeysCaseInsensitive(array $arr): array
    {
        uksort($arr, 'strcasecmp');
        foreach ($arr as $key => $val) {
            if (is_array($val) && !array_is_list($val)) {
                $arr[$key] = self::sortKeysCaseInsensitive($val);
            }
        }

        return $arr;
    }

    /**
     * @param array<mixed> $value
     * @return array<mixed>
     */
    private static function normalizeForConfigKey(array $value): array
    {
        if (array_is_list($value)) {
            $out = [];
            foreach ($value as $item) {
                if (is_array($item)) {
                    $norm = self::normalizeForConfigKey($item);
                    if (!array_is_list($item) && $norm === []) {
                        continue;
                    }
                    $out[] = $norm;
                } else {
                    $out[] = $item;
                }
            }

            return $out;
        }

        $dict = [];
        foreach ($value as $k => $v) {
            if (is_array($v)) {
                $norm = self::normalizeForConfigKey($v);
                if (!array_is_list($v) && $norm === []) {
                    continue;
                }
                $dict[$k] = $norm;
            } else {
                $dict[$k] = $v;
            }
        }
        uksort($dict, 'strcasecmp');

        return $dict;
    }

    /**
     * @param array<string, mixed> $dict
     */
    private static function renderPlistDict(array $dict, int $depth): string
    {
        $indent      = str_repeat('    ', $depth);
        $childIndent = str_repeat('    ', $depth + 1);
        $lines       = [$indent . '<dict>'];

        foreach ($dict as $key => $val) {
            $lines[] = $childIndent . '<key>' . htmlspecialchars((string) $key, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</key>';
            $lines[] = self::renderPlistValue($val, $depth + 1);
        }

        $lines[] = $indent . '</dict>';

        return implode("\n", $lines);
    }

    private static function renderPlistValue(mixed $val, int $depth): string
    {
        $indent = str_repeat('    ', $depth);
        if (is_bool($val)) {
            return $indent . ($val ? '<true/>' : '<false/>');
        }
        if (is_int($val)) {
            return $indent . '<integer>' . $val . '</integer>';
        }
        if (is_float($val)) {
            return $indent . '<real>' . $val . '</real>';
        }
        if (is_array($val)) {
            if (array_is_list($val)) {
                $lines = [$indent . '<array>'];
                foreach ($val as $item) {
                    $lines[] = self::renderPlistValue($item, $depth + 1);
                }
                $lines[] = $indent . '</array>';
                return implode("\n", $lines);
            }
            return self::renderPlistDict($val, $depth);
        }

        return $indent . '<string>' . htmlspecialchars((string) $val, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</string>';
    }

    private static function isAllowedHost(string $urlHost, ?object $request = null): bool
    {
        $allowed  = [];
        $baseHost = strtolower((string) (parse_url(self::baseUrl(), PHP_URL_HOST) ?? ''));
        if ($baseHost !== '') {
            $allowed[] = $baseHost;
        }

        if ($request !== null) {
            if (method_exists($request, 'getUri')) {
                $uriHost = strtolower((string) $request->getUri()->getHost());
                if ($uriHost !== '') {
                    $allowed[] = $uriHost;
                }
            }
            if (method_exists($request, 'getHeaderLine')) {
                $hdrHost = strtolower(trim(explode(':', (string) $request->getHeaderLine('Host'), 2)[0]));
                if ($hdrHost !== '') {
                    $allowed[] = $hdrHost;
                }
            }
        }

        return in_array($urlHost, array_unique($allowed), true);
    }

    /**
     * @return list<string>
     */
    private static function candidateRequestUrls(object $request): array
    {
        $candidates = [];
        if (method_exists($request, 'getUri')) {
            $raw = explode('#', (string) $request->getUri(), 2)[0];
            if ($raw !== '') {
                $candidates[] = $raw;
            }
        }

        $path  = method_exists($request, 'getPath') ? ltrim((string) $request->getPath(), '/') : '';
        $query = '';
        if (method_exists($request, 'getUri')) {
            $q = (string) $request->getUri()->getQuery();
            if ($q !== '') {
                $query = '?' . $q;
            }
        }

        $publicUrl = self::baseUrl() . ($path !== '' ? '/' . $path : '/') . $query;
        $candidates[] = $publicUrl;

        return array_values(array_unique(array_filter($candidates)));
    }

    private static function settings(?SettingModel $settingModel): SettingModel
    {
        return $settingModel ?? new SettingModel();
    }

    private static function resolveHttpRequest(): ?IncomingRequest
    {
        if (!class_exists(Services::class)) {
            return null;
        }
        try {
            $req = Services::request();
            return $req instanceof IncomingRequest ? $req : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function extractUserAgent(?object $request): string
    {
        if ($request !== null && method_exists($request, 'getHeaderLine')) {
            $ua = trim((string) $request->getHeaderLine('User-Agent'));
            if ($ua !== '') {
                return $ua;
            }
            if (method_exists($request, 'getServer')) {
                $srvUa = trim((string) ($request->getServer('HTTP_USER_AGENT') ?? ''));
                if ($srvUa !== '') {
                    return $srvUa;
                }
            }
        }

        return isset($_SERVER['HTTP_USER_AGENT']) ? trim((string) $_SERVER['HTTP_USER_AGENT']) : '';
    }

    private static function resolveRedis(): ?object
    {
        try {
            return RedisClient::getInstance();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
