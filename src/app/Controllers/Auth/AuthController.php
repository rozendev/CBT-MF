<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Libraries\DeviceBan;
use App\Libraries\MultiLoginPolicy;
use App\Libraries\SessionInvalidation;
use App\Libraries\SessionTakeover;
use App\Libraries\StudentAccessRequestService;
use App\Libraries\StudentIdleSession;
use App\Libraries\UserAuthState;
use App\Libraries\WebSocketToken;
use App\Models\UserModel;
use App\Models\ActivityLogModel;

class AuthController extends BaseController
{
    protected UserModel $userModel;
    protected ActivityLogModel $activityLog;

    public function __construct()
    {
        $this->userModel   = new UserModel();
        $this->activityLog = new ActivityLogModel();
    }

    /**
     * Show login form
     */
    public function login()
    {
        $session = session();
        // If already logged in, redirect
        if ($session->get('logged_in')) {
            return $this->redirectByRole();
        }
        if ($session->get('is_queued')) {
            return redirect()->to('/queue');
        }

        return view('auth/login');
    }

    public function maintenance()
    {
        $settingModel = new \App\Models\SettingModel();
        $message = $settingModel->getValue('maintenance_message', 'Sistem sedang dalam pemeliharaan. Silakan coba lagi beberapa saat lagi.');

        return view('auth/maintenance', ['message' => $message]);
    }

    /**
     * Handle login attempt
     */
    public function attemptLogin()
    {
        $wantsProto = \App\Libraries\Protobuf\ProtoHttp::wantsProtobuf($this->request)
            || $this->request->getHeaderLine('X-Requested-With') === 'kiosk-bundle';

        $protoData = [];
        if (\App\Libraries\Protobuf\ProtoHttp::hasProtobufContentType($this->request)) {
            try {
                $protoData = $this->protoInput('LoginRequest');
            } catch (\InvalidArgumentException $e) {
                return $this->protoError(['status' => 'error', 'message' => $e->getMessage()], 415);
            }
        }

        $fail = function (string $message, array $extra = []) use ($wantsProto) {
            if ($wantsProto) {
                return $this->protoResponse('LoginResponse', array_merge([
                    'status'  => 'error',
                    'message' => $message,
                ], $extra), 401);
            }
            $redirect = redirect()->back()->withInput()->with('error', $message);
            foreach ($extra as $key => $val) {
                $redirect = $redirect->with($key, $val);
            }
            return $redirect;
        };

        $username = trim((string) ($protoData['username'] ?? $this->request->getPost('username') ?? ''));
        $password = (string) ($protoData['password'] ?? $this->request->getPost('password') ?? '');

        if ($username === '' || $password === '') {
            return $fail('Username dan password wajib diisi.');
        }

        // Find user
        $user = $this->userModel->getByUsername($username);

        // Seragamkan pesan error agar tidak membocorkan eksistensi akun,
        // status aktif/nonaktif, atau sisa waktu kunci kepada pihak tak tepercaya.
        if (!$user || !$user->is_active || $this->userModel->isLocked($user)) {
            return $fail('Username atau password salah, atau akun Anda terblokir.');
        }

        // Verify password
        if (!$this->userModel->verifyPassword($password, $user->password)) {
            $attempts = $this->userModel->recordFailedLoginAttempt($user);

            // Record last failed login IP in Redis to allow admin to reset the IP rate limit when unlocking
            try {
                $redis = \App\Libraries\RedisClient::getInstance();
                if ($redis) {
                    $redis->setex("last_failed_login_ip:{$user->id}", 86400, $this->request->getIPAddress());
                }
            } catch (\Exception $e) {
                // Ignore Redis write failure for failed IP log
            }

            // Check if we should lock the account
            $maxAttempts = $this->getSettingValue('max_login_attempts', 5);
            if ($attempts >= $maxAttempts) {
                $lockoutDuration = $this->getSettingValue('lockout_duration', 15);
                $this->userModel->lockAccount($user->id, $lockoutDuration);

                $this->activityLog->log('login_locked', $user->id, 'user', $user->id,
                    "Akun dikunci setelah {$maxAttempts} percobaan gagal");
            }

            return $fail('Username atau password salah, atau akun Anda terblokir.');
        }

        // Tolak login siswa saat mode maintenance aktif (admin/guru/proktor tetap diizinkan
        // untuk memelihara dan mematikan mode maintenance dari dashboard).
        if (!\App\Libraries\RolePolicy::isExemptFromStudentSessionRules($user->role)
            && $this->getSettingValue('maintenance_mode', false)
        ) {
            $maintMsg = (string) $this->getSettingValue(
                'maintenance_message',
                'Sistem sedang dalam pemeliharaan. Silakan coba lagi beberapa saat lagi.'
            );
            return $fail($maintMsg);
        }

        // Try to connect to Redis
        $redis = \App\Libraries\RedisClient::getInstance();
        if (!$redis) {
            log_message('error', 'Redis connection failed during login process.');
            return $fail('Layanan database sesi tidak tersedia. Coba lagi beberapa saat.');
        }

        $loginToken = bin2hex(random_bytes(16));
        $tokenKey = "user_login_token:{$user->id}";
        $deviceKey = SessionTakeover::deviceKey($user->id);
        $nowTs = time();
        $sessionTtl = $user->role === 'siswa'
            ? StudentIdleSession::IDLE_TTL_SECONDS
            : SessionTakeover::TTL_SECONDS;

        // Hanya diterima dari aplikasi kiosk, yang mengambilnya dari
        // DeviceIdentityStore — sumber yang sama dengan heartbeat dan
        // /api/kiosk/config. Browser biasa tidak mengirimnya, dan itu berarti
        // ia tidak pernah bisa merebut sesi milik perangkat lain.
        $rawDevice = $protoData['device_id'] ?? $this->request->getPost('device_id');
        $incomingDevice = is_string($rawDevice) ? $rawDevice : '';
        if (!DeviceBan::isValidDeviceId($incomingDevice)) {
            $incomingDevice = '';
        }

        // Block second login for students if prevent_multi_login is enabled
        $preventMultiLogin = ($user->role === 'siswa' && MultiLoginPolicy::isEnabled());
        if ($preventMultiLogin) {
            try {
                $existingRaw = $redis->get($tokenKey);
                $storedRaw = $redis->get($deviceKey);
                $existingToken = $existingRaw === false ? null : (string) $existingRaw;
                $storedDevice = $storedRaw === false ? null : (string) $storedRaw;

                $decision = SessionTakeover::decide($existingToken, $storedDevice, $incomingDevice);

                if ($decision === SessionTakeover::BUSY) {
                    session()->set('pending_access_request_user', [
                        'id'       => (int) $user->id,
                        'username' => (string) $user->username,
                        'type'     => StudentAccessRequestService::TYPE_RESET_SESSION,
                        'exp'      => time() + 900,
                    ]);
                    return $fail('Akun Anda sedang digunakan di perangkat lain. Silakan ke Administrator atau ajukan Request Reset Sesi di bawah.', [
                        'can_request_access'      => true,
                        'access_request_type'     => StudentAccessRequestService::TYPE_RESET_SESSION,
                        'access_request_username' => (string) $user->username,
                    ]);
                }

                if ($decision === SessionTakeover::FRESH) {
                    // Tetap 'nx': dua perangkat yang login bersamaan saat tidak
                    // ada token tidak boleh sama-sama menang.
                    $set = $redis->set($tokenKey, $loginToken, ['nx', 'ex' => $sessionTtl]);
                    if (!$set) {
                        session()->set('pending_access_request_user', [
                            'id'       => (int) $user->id,
                            'username' => (string) $user->username,
                            'type'     => StudentAccessRequestService::TYPE_RESET_SESSION,
                            'exp'      => time() + 900,
                        ]);
                        return $fail('Akun Anda sedang digunakan di perangkat lain. Silakan ke Administrator atau ajukan Request Reset Sesi di bawah.', [
                            'can_request_access'      => true,
                            'access_request_type'     => StudentAccessRequestService::TYPE_RESET_SESSION,
                            'access_request_username' => (string) $user->username,
                        ]);
                    }
                } else {
                    // TAKEOVER dan CLEAR_BANNED sama-sama menimpa. Tidak perlu
                    // 'nx': perangkat LAIN yang mencoba bersamaan sudah ditolak
                    // di pembacaannya sendiri, jadi ia tidak pernah menulis.
                    //
                    // Yang tidak ikut tertutup: dua login serentak dari
                    // perangkat yang SAMA, misalnya tombol login tertekan dua
                    // kali. Keduanya memutuskan TAKEOVER dan sama-sama menulis,
                    // lalu sesi yang kalah dimatikan MultiLoginFilter pada
                    // permintaan berikutnya. Tulisan terakhir menang — dan untuk
                    // pemilik perangkat yang sama, itu memang hasil yang benar.
                    $stored = $redis->setex($tokenKey, $sessionTtl, $loginToken);
                    if (!$stored) {
                        // Bukan perebutan, melainkan penyimpanan yang gagal,
                        // jadi pesannya pun harus mengatakan itu. phpredis
                        // melempar untuk kegagalan koneksi — sudah ditangkap di
                        // bawah — tapi mengembalikan false untuk sebagian balasan
                        // galat dari server. Kalau diloloskan, sesi ini berjalan
                        // dengan login_token yang tidak pernah tersimpan, dan
                        // MultiLoginFilter membaca token yang hilang sebagai
                        // "lanjutkan": perlindungan multi-login mati diam-diam
                        // untuk sesi itu. Gagal tertutup.
                        return $fail('Layanan sedang tidak tersedia. Coba lagi.');
                    }
                }
            } catch (\Exception $e) {
                log_message('error', 'Redis multi-login block/reserve error: ' . $e->getMessage());
                return $fail('Layanan sedang tidak tersedia. Coba lagi.');
            }
        } else {
            // Write it anyway (overwriting)
            try {
                // Filter sekarang membaca setelan yang SAMA lewat
                // MultiLoginPolicy, jadi cabang ini benar-benar hanya jalan
                // ketika filter juga mati. Meski begitu, kegagalan penulisan
                // di sini tetap ditangani seperti di jalur TAKEOVER: sesi yang
                // berjalan dengan login_token yang tidak pernah tersimpan
                // membuat filter membaca token yang hilang sebagai
                // "lanjutkan". Gagal tertutup.
                $stored = $redis->setex($tokenKey, $sessionTtl, $loginToken);
                if (!$stored) {
                    return $fail('Layanan sedang tidak tersedia. Coba lagi.');
                }
            } catch (\Exception $e) {
                log_message('error', 'Redis session store error: ' . $e->getMessage());
                return $fail('Layanan sedang tidak tersedia. Coba lagi.');
            }
        }

        // Samakan penanda perangkat dengan pemegang sesi yang baru: ditulis
        // kalau login ini membawa device_id, dihapus kalau tidak. Dijalankan di
        // kedua jalur di atas.
        $this->syncSessionDevice($redis, $user->id, $incomingDevice, $sessionTtl);

        // Regenerate session ID to prevent fixation
        session()->regenerate(true);

        // Check active sessions limit using Redis
        $maxConnections = (int) $this->getSettingValue('max_concurrent_connections', 90);
        $isQueued = false;
        
        try {
            $redis->zRemRangeByScore('active_sessions', 0, time() - \App\Libraries\PresencePolicy::ONLINE_WINDOW_SECONDS); // Clean dead sessions
            $activeCount = $redis->zCard('active_sessions');
            
            // If this user is already in active_sessions (or is staff), let them re-login without queuing
            $score = $redis->zScore('active_sessions', $user->id);

            if (!\App\Libraries\RolePolicy::isExemptFromStudentSessionRules($user->role)
                && $score === false
                && $activeCount >= $maxConnections
            ) {
                $isQueued = true;
                // EDGE-05: Use microtime(true) as score for login_queue
                $redis->zAdd('login_queue', microtime(true), $user->id);
                $redis->hSet('queue_heartbeats', $user->id, $nowTs);
                $redis->expire('queue_heartbeats', 3600);
            } else {
                $redis->zAdd('active_sessions', $nowTs, $user->id);
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis error in AuthController during queue management: ' . $e->getMessage());
        }

        // Mulai timer idle 30 menit hanya setelah siswa benar-benar masuk sesi aktif (bukan di antrean)
        if ($user->role === 'siswa' && !$isQueued) {
            try {
                StudentIdleSession::initialize($redis, (int) $user->id, $loginToken, $nowTs);
            } catch (\Exception $e) {
                log_message('warning', 'Gagal menulis state idle siswa: ' . $e->getMessage());
            }
        }

        try {
            // Login successful — set session
            $this->userModel->recordLogin($user->id, $this->request->getIPAddress());

            // Reset-on-success hanya untuk pasangan (IP, username) yang berhasil login;
            // penghitung global per-IP tetap berjalan agar satu akun valid di balik NAT/proxy
            // tidak dapat dipakai mereset proteksi credential stuffing lintas akun.
            \App\Libraries\LoginThrottle::clearForPair($this->request->getIPAddress(), (string) $username);

            $authState = UserAuthState::fromUserRow($user);
            UserAuthState::writeCache((int) $user->id, $authState);

            if (method_exists(session(), 'remove')) {
                session()->remove('pending_access_request_user');
            } else {
                session()->set('pending_access_request_user', null);
            }

            session()->set([
                'user_id'      => $user->id,
                'username'     => $user->username,
                'role'         => $user->role,
                'firstname'    => $user->firstname ?? $user->username,
                'lastname'     => $user->lastname ?? '',
                'email'        => $user->email,
                'is_active'    => $user->is_active,
                'auth_version' => SessionInvalidation::normalizeVersion($authState['auth_version']),
                'cred_version' => SessionInvalidation::normalizeVersion($authState['cred_version']),
                'logged_in'      => !$isQueued,
                'is_queued'      => $isQueued,
                'login_token'    => $loginToken,
                'last_active_at' => $nowTs,
            ]);

            if (\App\Libraries\SebService::verifyPayloadOrHeader($this->request)) {
                \App\Libraries\SebService::markSessionVerified((int) $user->id, $loginToken, $this->request, $redis);
            } else {
                \App\Libraries\SebService::logVerificationFailure(
                    'auth/login',
                    (int) $user->id,
                    $this->request,
                    (string) ($protoData['seb_url'] ?? $this->request->getPost('seb_url') ?? ''),
                    (string) ($protoData['seb_ck_hash'] ?? $this->request->getPost('seb_ck_hash') ?? '')
                );
            }
        } catch (\Exception $e) {
            log_message('error', 'Login database/session record failed: ' . $e->getMessage());
            // Clean up the Redis token/activity to avoid blocking future logins
            try {
                $redis->del($tokenKey);
                $redis->del(SessionTakeover::deviceKey($user->id));
                $redis->del(StudentIdleSession::idleKey($user->id));
                $redis->zRem('active_sessions', $user->id);
                $redis->zRem('login_queue', $user->id);
            } catch (\Exception $re) {
                log_message('error', 'Redis cleanup failed during login failure: ' . $re->getMessage());
            }
            return $fail('Gagal memproses login. Coba lagi.');
        }

        // Redirect to queue if limited
        if ($isQueued) {
            $this->activityLog->log('login_queued', $user->id, 'user', $user->id, 'Login ditunda (masuk antrean)');
            if ($wantsProto) {
                return $this->protoResponse('LoginResponse', [
                    'status'   => 'queued',
                    'queued'   => true,
                    'redirect' => base_url('queue'),
                    'message'  => (string) $this->getSettingValue(
                        'queue_waiting_message',
                        'Server sedang penuh. Anda berada dalam antrean. Mohon tunggu tanpa menutup halaman ini.'
                    ),
                ]);
            }
            return redirect()->to('/queue');
        }

        // Log activity
        $this->activityLog->log('login', $user->id, 'user', $user->id, 'Login berhasil');

        // Redirect to intended URL or role-based dashboard
        $redirectUrl = session()->get('redirect_url');
        if ($redirectUrl) {
            session()->remove('redirect_url');
            
            $parsedBase = parse_url(base_url());
            $parsedRedirect = parse_url($redirectUrl);
            
            $redirectHost = $parsedRedirect['host'] ?? '';
            $baseHost = $parsedBase['host'] ?? '';
            $scheme = $parsedRedirect['scheme'] ?? '';
            
            $isSameHost = ($redirectHost !== '' && strcasecmp($redirectHost, $baseHost) === 0);
            $isRelative = ($redirectHost === '' && $scheme === '' && !str_starts_with($redirectUrl, '//'));
            
            if ($isSameHost || $isRelative) {
                return redirect()->to($redirectUrl);
            }
        }

        if ($wantsProto) {
            return $this->protoResponse('LoginResponse', [
                'status'  => 'success',
                'message' => 'Login berhasil.',
                'user_id' => (int) session('user_id'),
                'username' => (string) session('username'),
                'role'    => (string) session('role'),
                'user'    => [
                    'id'        => (int) session('user_id'),
                    'username'  => session('username'),
                    'firstname' => session('firstname'),
                    'lastname'  => session('lastname'),
                ],
            ]);
        }

        return $this->redirectByRole();
    }

    /**
     * Logout user
     */
    public function logout()
    {
        $userId     = session()->get('user_id');
        $loginToken = session()->get('login_token');

        if ($userId) {
            // Remove Redis session tracking and active status
            try {
                $redis = \App\Libraries\RedisClient::getInstance();
                if ($redis) {
                    $hasToken = is_string($loginToken) && $loginToken !== '';
                    $owned    = $hasToken
                        ? StudentIdleSession::clearIfOwned($redis, (int) $userId, $loginToken, time())
                        : true;

                    if (!$hasToken) {
                        // Penanda perangkat selalu mati bersama tokennya: penanda yang
                        // tersisa memberi hak ambil-alih ke perangkat yang sudah tidak
                        // memegang sesi.
                        $redis->del("user_login_token:{$userId}");
                        $redis->del(SessionTakeover::deviceKey($userId));
                    }

                    if ($owned) {
                        $redis->zRem('active_sessions', $userId);
                        $redis->zRem('login_queue', $userId);
                        WebSocketToken::revokeAllForUser((int) $userId, $redis, false);
                        $redis->publish('exam_events', (string) json_encode([
                            'event'       => 'session_expired',
                            'user_id'     => (int) $userId,
                            'login_token' => $hasToken ? $loginToken : '',
                        ], JSON_UNESCAPED_UNICODE));
                    }
                }
            } catch (\Exception $e) {
                log_message('error', 'Redis session cleanup error: ' . $e->getMessage());
            }

            $this->activityLog->log('logout', $userId, 'user', $userId, 'Logout');

            \App\Libraries\SebService::clearSessionVerification(
                (int) $userId,
                is_string($loginToken) ? $loginToken : null,
                $redis ?? null
            );
        }

        session()->destroy();

        // Bundle kiosk memanggil lewat fetch lintas origin: redirect tidak berguna
        // di sana (fetch mengikutinya dan menerima HTML login). Pola sama dengan
        // attemptLogin.
        $wantsProto = \App\Libraries\Protobuf\ProtoHttp::wantsProtobuf($this->request)
            || $this->request->getHeaderLine('X-Requested-With') === 'kiosk-bundle';

        if ($wantsProto) {
            return $this->protoResponse('LogoutResponse', [
                'status'  => 'success',
                'message' => 'Anda telah berhasil logout.',
            ]);
        }

        return redirect()->to('/login')
            ->with('success', 'Anda telah berhasil logout.');
    }

    /**
     * Catat perangkat pemegang sesi, atau buang catatannya.
     *
     * `$deviceId` kosong berarti "sesi ini tidak dipegang perangkat kiosk mana
     * pun" — konvensi yang sama dengan SessionTakeover::decide() — sehingga
     * pemanggil tidak perlu memilih sendiri antara menulis dan menghapus.
     * Login lewat browser biasa masuk ke cabang hapus, supaya pendamping lama
     * tidak tertinggal dan membuat kiosk basi mengira masih memegang sesi ini.
     *
     * Kegagalan di sini tidak boleh menggagalkan login. Tapi arah kebocorannya
     * berbeda di dua cabang, dan keduanya aman:
     *
     * - Gagal menulis mengunci: pendamping tidak ada, jadi perangkat ini nanti
     *   dianggap asing dan pemiliknya harus menunggu TTL atau minta admin —
     *   persis keadaan sebelum fitur ini ada.
     * - Gagal menghapus justru melonggarkan: pendamping lama tetap hidup selagi
     *   token dipegang browser, jadi kiosk basi itu masih bisa merebut sesinya
     *   kembali. Ini kebalikan arah dari cabang di atas.
     *
     * Cabang kedua menyisakan risiko, dan risiko itu tidak nol. Di tingkat akun
     * ia aman — pendamping hanya pernah berisi device_id milik pemilik akun yang
     * sama, jadi tidak ada jalur lintas-akun sama sekali (spec §4.3). Tapi model
     * ancaman fitur ini memang mencakup penyerang yang sudah melewati verifikasi
     * password, dan bagi dia pendamping basi mengubah BUSY menjadi TAKEOVER bila
     * ia kebetulan berada di kiosk yang dulu terdaftar. Sisa risikonya kecil:
     * butuh gangguan Redis, penguasaan fisik atas kiosk itu, DAN password
     * korban sekaligus. Dengan ketiganya terpenuhi, menggagalkan login pun tidak
     * menolong. Karena itu tetap tidak menggagalkan login — tapi dicatat di sini
     * sebagai sisa risiko, bukan sebagai nol.
     */
    private function syncSessionDevice(\Redis $redis, int|string $userId, string $deviceId, int $ttlSeconds = SessionTakeover::TTL_SECONDS): void
    {
        $deviceKey = SessionTakeover::deviceKey($userId);

        try {
            if ($deviceId !== '') {
                $redis->setex($deviceKey, $ttlSeconds, $deviceId);
                // Rekam jejak perangkat -> user terakhir agar /api/kiosk/login-exit-token
                // bisa mengecek attempt aktif sesudah siswa logout ke layar login.
                if (\App\Libraries\DeviceBan::isValidDeviceId($deviceId)) {
                    $redis->setex('kiosk_device_user:' . $deviceId, max($ttlSeconds, 28800), (string) $userId);
                }
            } else {
                $redis->del($deviceKey);
            }
        } catch (\Exception $e) {
            log_message('warning', 'Gagal memperbarui penanda perangkat sesi: ' . $e->getMessage());
        }
    }

    /**
     * Redirect user based on their role
     */
    private function redirectByRole()
    {
        return redirect()->to(\App\Libraries\RolePolicy::homePath((string) session()->get('role')));
    }

    /**
     * Get setting value from database
     */
    private function getSettingValue(string $key, mixed $default = null): mixed
    {
        $settingModel = new \App\Models\SettingModel();
        return $settingModel->getValue($key, $default);
    }

    private function safeCsrfHash(): string
    {
        try {
            return csrf_hash();
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Siswa mengajukan Request Unban atau Request Reset Sesi ke Pengawas & Admin.
     * Wajib lolos verifikasi identitas (sesi aktif, pending_access_request_user,
     * pasangan username+password valid dengan throttle, atau access_request_token
     * pasca-ban/eject) sebelum membaca status akun/sesi atau membuat entri baru.
     */
    public function submitAccessRequest()
    {
        try {
            $pbBody = $this->protoInput('AccessRequestSubmitRequest');
        } catch (\InvalidArgumentException $e) {
            return $this->protoError([
                'status'    => 'error',
                'message'   => $e->getMessage(),
                'csrf_hash' => $this->safeCsrfHash(),
            ], 415);
        }

        $username           = trim((string) ($pbBody['username'] ?? ''));
        $password           = (string) ($pbBody['password'] ?? '');
        $attemptId          = (int) ($pbBody['attempt_id'] ?? 0);
        $requestType        = trim((string) ($pbBody['request_type'] ?? ''));
        $note               = trim((string) ($pbBody['note'] ?? $pbBody['reason'] ?? ''));
        $accessRequestToken = trim((string) ($pbBody['access_request_token'] ?? ''));

        $failUnauthorized = function (?string $customMessage = null) {
            return $this->protoError([
                'status'    => 'error',
                'message'   => $customMessage ?? 'Username atau password salah. Masukkan username dan password yang valid sebelum mengajukan permintaan.',
                'csrf_hash' => $this->safeCsrfHash(),
            ], 401);
        };

        $user                   = null;
        $usedAccessRequestToken = false;
        $sessionUserId          = (int) session('user_id');

        // Bukti (a): Sesi login aktif, terikat ketat ke user_id sesi
        if ($sessionUserId > 0) {
            $sessionUser = $this->userModel->find($sessionUserId);
            if (!$sessionUser || ($sessionUser->role ?? '') !== 'siswa') {
                return $failUnauthorized();
            }
            $user = $sessionUser;

            if ($accessRequestToken !== '') {
                $tokenData = StudentAccessRequestService::verifyAccessRequestToken(
                    $accessRequestToken,
                    $attemptId > 0 ? $attemptId : null
                );
                if ($tokenData !== null && (int) $tokenData['user_id'] === (int) $user->id) {
                    $usedAccessRequestToken = true;
                }
            }
        }

        // Bukti (d): Token acak pasca-ban/eject/locked terikat user_id & attempt_id
        if (!$user && $accessRequestToken !== '') {
            $tokenData = StudentAccessRequestService::verifyAccessRequestToken(
                $accessRequestToken,
                $attemptId > 0 ? $attemptId : null
            );
            if ($tokenData !== null) {
                $candidate = $this->userModel->find((int) $tokenData['user_id']);
                if (
                    $candidate
                    && ($candidate->role ?? '') === 'siswa'
                    && ($username === '' || strcasecmp($username, (string) $candidate->username) === 0)
                ) {
                    $user                   = $candidate;
                    $usedAccessRequestToken = true;
                }
            }
        }

        // Bukti (b): Sesi pending_access_request_user pasca-BUSY/FRESH attemptLogin()
        if (!$user) {
            $pending = session('pending_access_request_user');
            if (is_array($pending) && !empty($pending['id']) && (int) ($pending['exp'] ?? 0) >= time()) {
                $pendingUsername = (string) ($pending['username'] ?? '');
                if ($username === '' || ($pendingUsername !== '' && strcasecmp($username, $pendingUsername) === 0)) {
                    $candidate = $this->userModel->find((int) $pending['id']);
                    if ($candidate && ($candidate->role ?? '') === 'siswa') {
                        $user = $candidate;
                    }
                }
            }
        }

        // Bukti (c): Pasangan username + password valid dengan throttle per-(IP, username)
        if (!$user) {
            if ($accessRequestToken !== '' && $username === '' && $password === '') {
                return $failUnauthorized('Sesi permintaan akses sudah kedaluwarsa. Silakan muat ulang atau ajukan dari halaman login dengan username dan password.');
            }
            if ($username === '' || $password === '') {
                return $failUnauthorized();
            }

            $clientIp = $this->request->getIPAddress();
            try {
                $pairMax   = \App\Libraries\LoginThrottle::pairMaxAttempts();
                $pairCount = \App\Libraries\LoginThrottle::hitAccessRequestPair($clientIp, $username);
                if ($pairCount !== null && $pairCount > $pairMax) {
                    return $this->protoError([
                        'status'    => 'error',
                        'message'   => 'Terlalu banyak percobaan verifikasi. Silakan coba lagi dalam 15 menit.',
                        'csrf_hash' => $this->safeCsrfHash(),
                    ], 429);
                }
            } catch (\Throwable $e) {
                // Fail-open bila Redis bermasalah, selaras dengan LoginRateLimitFilter
                log_message('error', 'AuthController::submitAccessRequest throttle fail-open (Redis error): ' . $e->getMessage());
            }

            $candidate = $this->userModel->getByUsername($username);
            $dummyHash = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
            if (!$candidate || ($candidate->role ?? '') !== 'siswa') {
                password_verify($password, $dummyHash);
                return $failUnauthorized();
            }

            if (!$this->userModel->verifyPassword($password, (string) $candidate->password)) {
                return $failUnauthorized();
            }

            \App\Libraries\LoginThrottle::clearAccessRequestPair($clientIp, $username);
            $user = $candidate;
        }

        $db = \Config\Database::connect();
        $hasPausedAttempt = $db->table('test_attempts')
            ->where('user_id', (int) $user->id)
            ->whereIn('status', \App\Libraries\AttemptStatus::pausedOrLockedRawValues())
            ->countAllResults() > 0;

        $isBannedOrLocked = ((int) $user->is_active === 0) || $this->userModel->isLocked($user);
        $hasRedisSession  = false;
        $isRedisBanned    = false;

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $tok = $redis->get("user_login_token:{$user->id}");
                if ($tok !== false && $tok !== null && $tok !== '') {
                    $hasRedisSession = true;
                    if ((string) $tok === 'BANNED') {
                        $isRedisBanned = true;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Best effort
        }

        if (!in_array($requestType, [StudentAccessRequestService::TYPE_UNBAN, StudentAccessRequestService::TYPE_RESET_SESSION], true)) {
            if ($isBannedOrLocked || $hasPausedAttempt || $isRedisBanned) {
                $requestType = StudentAccessRequestService::TYPE_UNBAN;
            } else {
                $requestType = StudentAccessRequestService::TYPE_RESET_SESSION;
            }
        }

        if ($requestType === StudentAccessRequestService::TYPE_UNBAN) {
            if (!$isBannedOrLocked && !$hasPausedAttempt && !$isRedisBanned) {
                if ($usedAccessRequestToken) {
                    return $this->protoResponse('AccessRequestSubmitResponse', [
                        'status'    => 'already_resolved',
                        'message'   => 'Akun dan sesi ujian Anda sudah dibuka oleh Pengawas/Admin! Silakan muat ulang untuk melanjutkan ujian.',
                        'csrf_hash' => $this->safeCsrfHash(),
                    ]);
                }

                return $this->protoResponse('AccessRequestSubmitResponse', [
                    'status'    => 'not_required',
                    'message'   => 'Akun dan sesi ujian Anda tidak sedang diblokir, sehingga tidak ada permintaan unban yang dikirim ke pengawas.',
                    'csrf_hash' => $this->safeCsrfHash(),
                ]);
            }
        } else {
            // Untuk reset_session: jika akun ternyata justru sedang di-ban, arahkan otomatis sebagai request unban
            if ($isBannedOrLocked || $isRedisBanned) {
                $requestType = StudentAccessRequestService::TYPE_UNBAN;
            } elseif (!MultiLoginPolicy::isEnabled() || !$hasRedisSession) {
                return $this->protoResponse('AccessRequestSubmitResponse', [
                    'status'    => 'not_required',
                    'message'   => !MultiLoginPolicy::isEnabled()
                        ? 'Pembatasan multi-login sedang tidak aktif, sehingga Anda dapat langsung masuk tanpa perlu reset sesi.'
                        : 'Tidak ada sesi login aktif yang terkunci di perangkat lain, sehingga tidak ada pengajuan reset sesi yang dikirim.',
                    'csrf_hash' => $this->safeCsrfHash(),
                ]);
            }
        }

        $service = new StudentAccessRequestService();
        $result  = $service->submitOrGetPending($user, $requestType, $note);

        if (empty($result['ok'])) {
            return $this->protoError([
                'status'    => 'error',
                'message'   => $result['message'] ?? 'Gagal mengirim permintaan.',
                'csrf_hash' => $this->safeCsrfHash(),
            ], 500);
        }

        $reqObj = $result['request'] ?? null;
        return $this->protoResponse('AccessRequestSubmitResponse', [
            'status'     => 'success',
            'is_new'     => (bool) ($result['is_new'] ?? false),
            'request_id' => is_array($reqObj) ? (int) ($reqObj['id'] ?? 0) : null,
            'poll_token' => is_array($reqObj) ? (string) ($reqObj['poll_token'] ?? '') : null,
            'request'    => $reqObj,
            'message'    => $result['message'] ?? 'Permintaan berhasil dikirim.',
            'csrf_hash'  => $this->safeCsrfHash(),
        ]);
    }

    /**
     * Endpoint polling status permintaan akses oleh layar tunggu siswa.
     * Dilindungi poll_token per-request untuk mencegah enumerasi request_id.
     */
    public function checkAccessRequestStatus()
    {
        $requestId = (int) $this->request->getGet('request_id');
        $pollToken = trim((string) $this->request->getGet('poll_token'));
        if ($requestId <= 0) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'ID permintaan tidak valid.',
            ], 400);
        }

        if ($pollToken === '') {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Token polling permintaan tidak valid.',
            ], 403);
        }

        $db  = \Config\Database::connect();
        $row = $db->table('student_access_requests')
            ->select('id, user_id, request_type, status, resolved_action, resolved_by_name, resolved_at, created_at')
            ->where('id', $requestId)
            ->get()
            ->getRowArray();

        $service = new StudentAccessRequestService();
        if (!$row || !$service->verifyPollToken($requestId, $pollToken, $row)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Token polling permintaan tidak valid.',
            ], 403);
        }

        $reqStatus = (string) ($row['status'] ?? 'pending');
        $byName    = (string) ($row['resolved_by_name'] ?? 'Pengawas/Admin');
        $msg       = 'Menunggu persetujuan Pengawas / Admin...';

        if ($reqStatus === StudentAccessRequestService::STATUS_APPROVED || $reqStatus === StudentAccessRequestService::STATUS_SUPERSEDED) {
            $msg = "Permintaan Anda telah disetujui oleh {$byName}! Silakan langsung login / lanjutkan ujian sekarang.";
        } elseif ($reqStatus === StudentAccessRequestService::STATUS_REJECTED) {
            $msg = "Permintaan Anda ditolak oleh {$byName}. Silakan hubungi pengawas ruangan secara langsung.";
        }

        return $this->protoResponse('AccessRequestStatusResponse', [
            'status'           => 'success',
            'request_id'       => (int) $row['id'],
            'request_type'     => (string) $row['request_type'],
            'request_status'   => $reqStatus,
            'resolved'         => $reqStatus !== 'pending',
            'approved'         => in_array($reqStatus, [StudentAccessRequestService::STATUS_APPROVED, StudentAccessRequestService::STATUS_SUPERSEDED], true),
            'resolved_action'  => (string) ($row['resolved_action'] ?? ''),
            'resolved_by_name' => $byName,
            'resolved_at'      => $row['resolved_at'] ?? null,
            'message'          => $msg,
        ]);
    }
}
