package supervisor

import (
	"bytes"
	"context"
	"errors"
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"runtime"
	"strconv"
	"strings"
	"time"

	"cbt-mf/windows-launcher/internal/config"
	"cbt-mf/windows-launcher/internal/winos"
)

// SetupParams captures operator inputs from the localhost Setup Wizard.
type SetupParams struct {
	HTTPPort      int    `json:"http_port"`
	BaseURL       string `json:"base_url"`
	AdminUsername string `json:"admin_username"`
	AdminEmail    string `json:"admin_email"`
	AdminPassword string `json:"admin_password"`
	CFTunnelToken string `json:"cf_tunnel_token"`
}

var validAdminUserRe = regexp.MustCompile(`^[A-Za-z0-9._-]{3,50}$`)

// RenderRedisConf generates data/redis.conf so the Redis password is stored strictly
// in a restricted config file inside data/ and NEVER passed via CLI --requirepass.
// Uses a relative POSIX dir ("./redis") because MSYS2 redis-server.exe treats
// Windows drive paths like "C:/..." as relative POSIX paths.
func RenderRedisConf(redisDir string, port int, password, maxMemory string) string {
	if port <= 0 {
		port = config.DefaultRedisPort
	}
	if maxMemory == "" {
		maxMemory = config.DefaultRedisMaxMem
	}
	if redisDir == "" {
		redisDir = "./redis"
	}
	dirSlash := filepath.ToSlash(redisDir)
	var b strings.Builder
	b.WriteString("# Dibuat otomatis oleh cbt-server.exe\n")
	b.WriteString("bind 127.0.0.1\n")
	b.WriteString("protected-mode yes\n")
	fmt.Fprintf(&b, "port %d\n", port)
	fmt.Fprintf(&b, "dir \"%s\"\n", dirSlash)
	b.WriteString("appendonly yes\n")
	b.WriteString("appendfilename \"appendonly.aof\"\n")
	b.WriteString("save 900 1\n")
	b.WriteString("save 300 10\n")
	fmt.Fprintf(&b, "maxmemory %s\n", maxMemory)
	b.WriteString("maxmemory-policy volatile-lru\n")
	if password != "" {
		fmt.Fprintf(&b, "requirepass \"%s\"\n", strings.ReplaceAll(password, `"`, `\"`))
	}
	return b.String()
}

// RenderMyINI generates data/my.ini for portable MariaDB on loopback 127.0.0.1:13306.
func RenderMyINI(mariadbBaseDir, mariaDataDir string, port int, bufferPool string, maxConns int) string {
	if port <= 0 {
		port = config.DefaultDBPort
	}
	if bufferPool == "" {
		bufferPool = config.DefaultDBBufferPool
	}
	if maxConns <= 0 {
		maxConns = config.DefaultDBMaxConns
	}
	baseSlash := filepath.ToSlash(mariadbBaseDir)
	dataSlash := filepath.ToSlash(mariaDataDir)

	var b strings.Builder
	b.WriteString("[mysqld]\n")
	fmt.Fprintf(&b, "basedir=%s\n", baseSlash)
	fmt.Fprintf(&b, "datadir=%s\n", dataSlash)
	b.WriteString("bind-address=127.0.0.1\n")
	fmt.Fprintf(&b, "port=%d\n", port)
	b.WriteString("character-set-server=utf8mb4\n")
	b.WriteString("collation-server=utf8mb4_general_ci\n")
	fmt.Fprintf(&b, "innodb_buffer_pool_size=%s\n", bufferPool)
	fmt.Fprintf(&b, "max_connections=%d\n", maxConns)
	b.WriteString("skip-name-resolve=1\n")
	b.WriteString("max_allowed_packet=64M\n")
	b.WriteString("console=1\n")
	return b.String()
}

// RenderPHPIni generates data/php.ini aligned with docker/php-fpm/{security,opcache}.ini
// and 50 MB multipart upload limits.
func RenderPHPIni(phpExtDir, tempDir, errorLogPath string) string {
	extSlash := filepath.ToSlash(phpExtDir)
	tmpSlash := filepath.ToSlash(tempDir)
	logSlash := filepath.ToSlash(errorLogPath)

	var b strings.Builder
	b.WriteString("[PHP]\n")
	b.WriteString("engine = On\n")
	b.WriteString("expose_php = Off\n")
	b.WriteString("display_errors = Off\n")
	b.WriteString("log_errors = On\n")
	fmt.Fprintf(&b, "error_log = \"%s\"\n", logSlash)
	b.WriteString("cgi.fix_pathinfo = 0\n")
	b.WriteString("cgi.force_redirect = 1\n")
	b.WriteString("memory_limit = 256M\n")
	b.WriteString("max_execution_time = 60\n")
	b.WriteString("max_input_time = 60\n")
	b.WriteString("upload_max_filesize = 50M\n")
	b.WriteString("post_max_size = 52M\n")
	b.WriteString("max_file_uploads = 50\n")
	fmt.Fprintf(&b, "sys_temp_dir = \"%s\"\n", tmpSlash)
	fmt.Fprintf(&b, "upload_tmp_dir = \"%s\"\n", tmpSlash)
	b.WriteString("date.timezone = Asia/Jakarta\n")
	b.WriteString("session.cookie_httponly = 1\n")
	b.WriteString("session.use_strict_mode = 1\n")
	b.WriteString("disable_functions = exec,passthru,shell_exec,system,proc_open,popen,parse_ini_file,show_source\n")
	fmt.Fprintf(&b, "extension_dir = \"%s\"\n\n", extSlash)

	exts := []string{
		"curl", "exif", "fileinfo", "gd", "intl",
		"mbstring", "mysqli", "openssl", "pdo_mysql", "zip", "redis",
	}
	for _, e := range exts {
		fmt.Fprintf(&b, "extension=%s\n", e)
	}
	b.WriteString("zend_extension=opcache\n\n")
	b.WriteString("[opcache]\n")
	b.WriteString("opcache.enable=1\n")
	b.WriteString("opcache.enable_cli=0\n")
	b.WriteString("opcache.memory_consumption=128\n")
	b.WriteString("opcache.interned_strings_buffer=16\n")
	b.WriteString("opcache.max_accelerated_files=20000\n")
	b.WriteString("opcache.revalidate_freq=2\n")
	b.WriteString("opcache.validate_timestamps=1\n")
	b.WriteString("opcache.save_comments=1\n")
	return b.String()
}

// RenderWSServePHP produces data/runtime-scripts/ws-serve.php so WebSocketServe logic runs
// bound strictly to 127.0.0.1:<CBT_WS_PORT> (default 18060) with zero modifications to src/.
func RenderWSServePHP(srcDir string) string {
	srcEsc := strings.ReplaceAll(filepath.ToSlash(srcDir), `'`, `\'`)
	return fmt.Sprintf(`<?php
declare(strict_types=1);

// Generated by cbt-server.exe into data/runtime-scripts/ws-serve.php.
// Keeps src/ untouched while binding WebSocket strictly to loopback CBT_WS_BIND (default 127.0.0.1:18060).

use App\Libraries\BoundedWsServer;
use App\Libraries\RedisConnectionConfig;
use App\Libraries\WebSocketOriginGuard;
use App\Libraries\WebSocketPromiseErrors;
use App\Libraries\WebSocketServerHandler;
use Clue\React\Redis\Client;
use Clue\React\Redis\Factory;
use CodeIgniter\Boot;
use Config\Paths;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;
use React\EventLoop\Loop;
use React\Socket\Connector;
use React\Socket\SocketServer;

$srcRoot = '%s';
define('FCPATH', $srcRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);
chdir(FCPATH);

require $srcRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'Paths.php';
$paths = new Paths();
if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', getenv('CI_ENVIRONMENT') ?: 'production');
}
require $paths->systemDirectory . DIRECTORY_SEPARATOR . 'Boot.php';
Boot::bootConsole($paths);

if (trim((string) ini_get('memory_limit')) === '-1') {
    ini_set('memory_limit', '256M');
}

WebSocketPromiseErrors::install(static function (string $message): void {
    fwrite(STDERR, "[ws] " . $message . PHP_EOL);
});

$bind = getenv('CBT_WS_BIND');
if (!is_string($bind) || trim($bind) === '') {
    $bind = '127.0.0.1:18060';
}

$loop = Loop::get();
fwrite(STDOUT, "Starting CBT Windows WebSocket on {$bind} (loop=" . get_class($loop) . ")\n");

$redisUrl = RedisConnectionConfig::fromEnvironment()->uri();
// Disable ReactPHP DNS auto-discovery (which calls shell_exec("wmic ...") on Windows
// and crashes when shell_exec is disabled in php.ini); Redis always binds 127.0.0.1.
$factory = new Factory($loop, new Connector(['dns' => false], $loop));

$asyncRedis = $factory->createLazyClient($redisUrl);
$asyncRedis->on('error', static function (\Throwable $e): void {
    fwrite(STDERR, 'Redis async client error (' . get_class($e) . ')' . PHP_EOL);
});

$wsHandler = new WebSocketServerHandler($asyncRedis);

$pubSubState = 'disconnected';
$setPubSubState = static function (string $next) use (&$pubSubState, $wsHandler): void {
    $pubSubState = $next;
    $wsHandler->setPubSubHealthy($next === 'subscribed');
};
$setPubSubState('disconnected');

$connectPubSub = function () use (&$connectPubSub, $factory, $redisUrl, $wsHandler, &$pubSubState, $setPubSubState): void {
    if ($pubSubState !== 'disconnected') {
        return;
    }
    $setPubSubState('connecting');

    $factory->createClient($redisUrl)->then(
        function (Client $client) use ($wsHandler, $setPubSubState): void {
            $client->on('message', function ($channel, $payload) use ($wsHandler): void {
                if ($channel === 'exam_events') {
                    $eventData = json_decode((string) $payload, true);
                    if (is_array($eventData)) {
                        $wsHandler->broadcastEvent($eventData);
                    }
                }
            });
            $client->on('error', function ($e) use ($setPubSubState): void {
                $setPubSubState('disconnected');
                fwrite(STDERR, 'Redis Pub/Sub error (' . get_class($e) . ')' . PHP_EOL);
            });
            $client->on('close', function () use ($setPubSubState): void {
                $setPubSubState('disconnected');
                fwrite(STDOUT, "Redis Pub/Sub closed. Will reconnect...\n");
            });
            $client->subscribe('exam_events')->then(
                function () use ($setPubSubState): void {
                    $setPubSubState('subscribed');
                    fwrite(STDOUT, "Connected to Redis Pub/Sub.\n");
                },
                function (\Throwable $e) use ($client, $setPubSubState): void {
                    $setPubSubState('disconnected');
                    fwrite(STDERR, 'Redis subscribe failed (' . get_class($e) . ')' . PHP_EOL);
                    $client->close();
                }
            );
        },
        function (\Throwable $e) use ($setPubSubState): void {
            $setPubSubState('disconnected');
            fwrite(STDERR, 'Failed to connect Redis Pub/Sub (' . get_class($e) . ')' . PHP_EOL);
        }
    );
};

$connectPubSub();
$loop->addPeriodicTimer(15, function () use (&$pubSubState, $connectPubSub): void {
    if ($pubSubState === 'disconnected') {
        $connectPubSub();
    }
});

$socket = new SocketServer($bind, [], $loop);
$server = new IoServer(
    new HttpServer(
        new WebSocketOriginGuard(
            new BoundedWsServer($wsHandler),
            (string) config('App')->baseURL,
            (string) (env('KIOSK_CORS_ORIGIN') ?: 'https://appassets.androidplatform.net'),
            explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
        )
    ),
    $socket,
    $loop
);

$loop->addPeriodicTimer(30, function () use ($wsHandler): void {
    $wsHandler->broadcastHeartbeat();
});
$loop->addPeriodicTimer(45, function () use ($wsHandler): void {
    $wsHandler->pruneStaleConnections();
});

$server->run();
`, srcEsc)
}

// RenderAdminUpdatePHP produces a one-shot helper script run during Setup to update
// the seeded admin user with Argon2ID password hash via environment variables (no CLI secrets).
func RenderAdminUpdatePHP() string {
	return `<?php
declare(strict_types=1);

$user  = getenv('CBT_SETUP_ADMIN_USER') ?: 'admin';
$email = getenv('CBT_SETUP_ADMIN_EMAIL') ?: 'admin@sekolah.sch.id';
$pass  = getenv('CBT_SETUP_ADMIN_PASS') ?: '';
if ($pass === '') {
    fwrite(STDERR, "CBT_SETUP_ADMIN_PASS empty\n");
    exit(1);
}

$algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
$hash = password_hash($pass, $algo);
if (!is_string($hash) || $hash === '') {
    fwrite(STDERR, "password_hash failed\n");
    exit(1);
}

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    getenv('DB_HOST') ?: '127.0.0.1',
    getenv('DB_PORT') ?: '13306',
    getenv('DB_DATABASE') ?: 'cbt'
);
$pdo = new PDO($dsn, getenv('DB_USERNAME') ?: 'cbt_user', getenv('DB_PASSWORD') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$stmt = $pdo->prepare('UPDATE users SET username = ?, email = ?, password = ?, updated_at = NOW() WHERE role = ? ORDER BY id ASC LIMIT 1');
$stmt->execute([$user, $email, $hash, 'admin']);
if ($stmt->rowCount() < 1) {
    $ins = $pdo->prepare('INSERT INTO users (username, email, password, role, firstname, lastname, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), NOW())');
    $ins->execute([$user, $email, $hash, 'admin', 'Administrator', 'Sistem']);
}
fwrite(STDOUT, "Admin credentials updated.\n");
`
}

// ValidateSetupParams checks operator input from the Setup Wizard.
func ValidateSetupParams(p SetupParams) (SetupParams, error) {
	if p.HTTPPort == 0 {
		p.HTTPPort = config.DefaultHTTPPort
	}
	if p.HTTPPort < 1 || p.HTTPPort > 65535 {
		return p, errors.New("port HTTP harus antara 1 dan 65535")
	}
	if p.BaseURL == "" {
		p.BaseURL = fmt.Sprintf("http://localhost:%d/", p.HTTPPort)
	}
	normURL, err := config.NormalizeBaseURL(p.BaseURL)
	if err != nil {
		return p, err
	}
	p.BaseURL = normURL

	p.AdminUsername = strings.TrimSpace(p.AdminUsername)
	if p.AdminUsername == "" {
		p.AdminUsername = "admin"
	}
	if !validAdminUserRe.MatchString(p.AdminUsername) {
		return p, errors.New("username admin harus 3-50 karakter (huruf, angka, titik, underscore, strip)")
	}

	p.AdminEmail = strings.TrimSpace(p.AdminEmail)
	if p.AdminEmail == "" {
		p.AdminEmail = "admin@sekolah.sch.id"
	}
	if !strings.Contains(p.AdminEmail, "@") || len(p.AdminEmail) > 120 {
		return p, errors.New("email admin tidak valid")
	}

	if len(p.AdminPassword) < 8 {
		return p, errors.New("password admin minimal 8 karakter")
	}
	p.CFTunnelToken = strings.TrimSpace(p.CFTunnelToken)
	if err := config.ValidateSafeEnvValue("CF_TUNNEL_TOKEN", p.CFTunnelToken); err != nil {
		return p, err
	}
	return p, nil
}

// ensureDataLayout creates all persistent directories under data/, applies NTFS ACL,
// and maps src/writable and src/public/uploads via NTFS directory junctions.
func (m *Manager) ensureDataLayout() error {
	dirs := []string{
		m.dataDir,
		filepath.Join(m.dataDir, "mariadb"),
		filepath.Join(m.dataDir, "redis"),
		filepath.Join(m.dataDir, "backups"),
		filepath.Join(m.dataDir, "logs"),
		filepath.Join(m.dataDir, "tmp"),
		filepath.Join(m.dataDir, "errors"),
		filepath.Join(m.dataDir, "runtime-scripts"),
		filepath.Join(m.dataDir, "writable"),
		filepath.Join(m.dataDir, "writable", "cache"),
		filepath.Join(m.dataDir, "writable", "session"),
		filepath.Join(m.dataDir, "writable", "debugbar"),
		filepath.Join(m.dataDir, "writable", "uploads"),
		filepath.Join(m.dataDir, "writable", "logs"),
		filepath.Join(m.dataDir, "writable", "imports", "jobs"),
		filepath.Join(m.dataDir, "writable", "imports", "uploads"),
		filepath.Join(m.dataDir, "uploads"),
		filepath.Join(m.dataDir, "uploads", "kiosk"),
		filepath.Join(m.dataDir, "uploads", "questions"),
	}
	for _, d := range dirs {
		if err := os.MkdirAll(d, 0o700); err != nil {
			return fmt.Errorf("mkdir %s: %w", d, err)
		}
	}

	if err := winos.RestrictDataDirACL(m.dataDir); err != nil {
		m.logs.Logf("[setup] peringatan pembatasan ACL data/: %v", err)
	}

	// Ensure src/public/static and src/public/ui-bundle exist if src/ is present.
	if _, err := os.Stat(m.srcDir); err == nil {
		_ = os.MkdirAll(filepath.Join(m.srcDir, "public", "static"), 0o755)
		_ = os.MkdirAll(filepath.Join(m.srcDir, "public", "ui-bundle"), 0o755)

		if err := winos.EnsureDirectoryJunction(
			filepath.Join(m.srcDir, "writable"),
			filepath.Join(m.dataDir, "writable"),
		); err != nil {
			return fmt.Errorf("junction src/writable -> data/writable: %w", err)
		}
		if err := winos.EnsureDirectoryJunction(
			filepath.Join(m.srcDir, "public", "uploads"),
			filepath.Join(m.dataDir, "uploads"),
		); err != nil {
			return fmt.Errorf("junction src/public/uploads -> data/uploads: %w", err)
		}
	}
	return nil
}

// writeRuntimeConfigs writes data/my.ini, data/redis.conf, data/php.ini,
// data/runtime-scripts/ws-serve.php, and renders error templates with INTRUDER_TOKEN.
func (m *Manager) writeRuntimeConfigs(cfg *config.EnvConfig) error {
	myIniPath := filepath.Join(m.dataDir, "my.ini")
	myIni := RenderMyINI(
		filepath.Join(m.runtimeDir, "mariadb"),
		filepath.Join(m.dataDir, "mariadb"),
		cfg.DBPort,
		cfg.DBBufferPool,
		cfg.DBMaxConns,
	)
	if err := os.WriteFile(myIniPath, []byte(myIni), 0o600); err != nil {
		return fmt.Errorf("write my.ini: %w", err)
	}

	redisConfPath := filepath.Join(m.dataDir, "redis.conf")
	// Use relative "./redis" (with redis-server.exe cwd = data/) so MSYS2 POSIX
	// path resolution works on every Windows drive letter and path with spaces.
	redisConf := RenderRedisConf(
		"./redis",
		cfg.RedisPort,
		cfg.RedisPassword,
		cfg.RedisMaxMemory,
	)
	if err := os.WriteFile(redisConfPath, []byte(redisConf), 0o600); err != nil {
		return fmt.Errorf("write redis.conf: %w", err)
	}

	phpIniPath := filepath.Join(m.dataDir, "php.ini")
	phpIni := RenderPHPIni(
		filepath.Join(m.runtimeDir, "php", "ext"),
		filepath.Join(m.dataDir, "tmp"),
		filepath.Join(m.dataDir, "logs", "php-error.log"),
	)
	if err := os.WriteFile(phpIniPath, []byte(phpIni), 0o600); err != nil {
		return fmt.Errorf("write php.ini: %w", err)
	}

	wsScriptPath := filepath.Join(m.dataDir, "runtime-scripts", "ws-serve.php")
	if err := os.WriteFile(wsScriptPath, []byte(RenderWSServePHP(m.srcDir)), 0o600); err != nil {
		return fmt.Errorf("write ws-serve.php: %w", err)
	}

	m.renderErrorTemplates(cfg.IntruderToken)
	return nil
}

func (m *Manager) renderErrorTemplates(intruderToken string) {
	templateDirs := []string{
		filepath.Join(m.runtimeDir, "errors"),
		filepath.Join(m.rootDir, "docker", "nginx", "html", "errors"),
	}
	var srcErrDir string
	for _, d := range templateDirs {
		if info, err := os.Stat(d); err == nil && info.IsDir() {
			srcErrDir = d
			break
		}
	}
	if srcErrDir == "" {
		return
	}
	dstErrDir := filepath.Join(m.dataDir, "errors")
	for _, name := range []string{"403.html", "404.html", "maintenance.html"} {
		b, err := os.ReadFile(filepath.Join(srcErrDir, name))
		if err != nil {
			continue
		}
		if intruderToken != "" && (name == "403.html" || name == "404.html") {
			b = bytes.ReplaceAll(b, []byte("__INTRUDER_TOKEN__"), []byte(intruderToken))
		}
		_ = os.WriteFile(filepath.Join(dstErrDir, name), b, 0o644)
	}
}

// checkPHPRuntime runs a fast `php.exe -v` smoke check so missing Visual C++ Redistributable
// (0xC0000135 / vcruntime140.dll) is reported immediately with an actionable message.
func (m *Manager) checkPHPRuntime(ctx context.Context) error {
	phpBin := m.findRuntimeBin("php", "php.exe", "php")
	if phpBin == "" {
		return errors.New("binary php.exe tidak ditemukan di runtime/php")
	}
	cctx, cancel := context.WithTimeout(ctx, 10*time.Second)
	defer cancel()
	cmd := exec.CommandContext(cctx, phpBin, "-v")
	winos.PrepareChildCmd(cmd)
	out, err := cmd.CombinedOutput()
	if err != nil {
		msg := err.Error()
		lower := strings.ToLower(msg)
		if strings.Contains(lower, "c0000135") || strings.Contains(lower, "3221225781") {
			return fmt.Errorf("PHP gagal dijalankan (%s): Visual C++ Redistributable 2015-2022 (x64) belum terpasang di Windows (vcruntime140.dll). Unduh & pasang https://aka.ms/vs/17/release/vc_redist.x64.exe lalu coba lagi", msg)
		}
		return fmt.Errorf("PHP gagal dijalankan (%v): %s", err, strings.TrimSpace(string(out)))
	}
	return nil
}

// Setup runs the complete first-time initialization flow from the localhost Setup Wizard.
func (m *Manager) Setup(ctx context.Context, raw SetupParams) (retErr error) {
	p, err := ValidateSetupParams(raw)
	if err != nil {
		return err
	}

	m.opMu.Lock()
	defer m.opMu.Unlock()

	if m.IsConfigured() {
		return errors.New("aplikasi sudah terkonfigurasi (data/.env dengan INSTALLER_LOCKED=true sudah ada)")
	}

	m.logs.Logf("[setup] memulai setup awal Windows Portable...")
	defer func() {
		if retErr != nil {
			m.logs.Logf("[setup] ERROR: %v", retErr)
		}
	}()

	if err := m.checkPHPRuntime(ctx); err != nil {
		return err
	}

	if err := m.ensureDataLayout(); err != nil {
		return err
	}

	envPath := filepath.Join(m.dataDir, ".env")
	// If a previous incomplete setup wrote a provisional unlocked data/.env, reuse its
	// generated credentials so retrying setup stays consistent with data/mariadb/.
	var prev *config.EnvConfig
	if existing, loadErr := config.LoadEnvFile(envPath); loadErr == nil && !existing.InstallerLocked {
		prev = existing
	}

	pickSecret := func(existing string, n int) (string, error) {
		if existing != "" {
			return existing, nil
		}
		return config.RandomHex(n)
	}

	prevDBPass, prevRootPass, prevRedisPass, prevEncKey, prevIntruder := "", "", "", "", ""
	if prev != nil {
		prevDBPass = prev.DBPassword
		prevRootPass = prev.DBRootPass
		prevRedisPass = prev.RedisPassword
		prevEncKey = prev.EncryptionKey
		prevIntruder = prev.IntruderToken
	}

	dbPass, err := pickSecret(prevDBPass, 16)
	if err != nil {
		return err
	}
	rootPass, err := pickSecret(prevRootPass, 16)
	if err != nil {
		return err
	}
	redisPass, err := pickSecret(prevRedisPass, 16)
	if err != nil {
		return err
	}
	encKey := prevEncKey
	if encKey == "" {
		encHex, err := config.RandomHex(32)
		if err != nil {
			return err
		}
		encKey = "hex2bin:" + encHex
	}
	intruderTok, err := pickSecret(prevIntruder, 32)
	if err != nil {
		return err
	}

	cfg := &config.EnvConfig{
		HTTPPort:        p.HTTPPort,
		AdminPort:       m.adminPort,
		BaseURL:         p.BaseURL,
		DBHost:          "127.0.0.1",
		DBPort:          config.DefaultDBPort,
		DBDatabase:      config.DefaultDBDatabase,
		DBUsername:      config.DefaultDBUsername,
		DBPassword:      dbPass,
		DBRootPass:      rootPass,
		DBBufferPool:    config.DefaultDBBufferPool,
		DBMaxConns:      config.DefaultDBMaxConns,
		RedisHost:       "127.0.0.1",
		RedisPort:       config.DefaultRedisPort,
		RedisPassword:   redisPass,
		RedisMaxMemory:  config.DefaultRedisMaxMem,
		WSPort:          config.DefaultWSPort,
		FCGIBasePort:    config.DefaultFCGIBasePort,
		FCGIWorkers:     config.DefaultWorkerCount(runtime.NumCPU()),
		FCGIMaxReqs:     config.DefaultFCGIMaxReqs,
		EncryptionKey:   encKey,
		IntruderToken:   intruderTok,
		CFTunnelToken:   p.CFTunnelToken,
		InstallerLocked: false,
	}

	setupOK := false
	defer func() {
		if !setupOK {
			m.logs.Logf("[setup] setup tidak selesai, membersihkan state layanan sementara...")
			m.stopAllLocked()
		}
	}()

	// Write provisional data/.env (INSTALLER_LOCKED=false) so spark commands can read it;
	// INSTALLER_LOCKED=true is only committed atomically after migrate/seed/admin succeed.
	if err := config.WriteEnvAtomic(envPath, cfg); err != nil {
		return fmt.Errorf("gagal menulis data/.env: %w", err)
	}
	m.logs.Logf("[setup] data/.env sementara ditulis (menunggu bootstrap selesai)")

	if err := m.writeRuntimeConfigs(cfg); err != nil {
		return err
	}
	m.setConfig(cfg)

	// Initialize MariaDB datadir if empty.
	mariaData := filepath.Join(m.dataDir, "mariadb")
	if _, err := os.Stat(filepath.Join(mariaData, "mysql")); os.IsNotExist(err) {
		installDB := m.findRuntimeBin("mariadb", "mariadb-install-db.exe", "mysql_install_db.exe")
		if installDB == "" {
			return errors.New("binary mariadb-install-db.exe / mysql_install_db.exe tidak ditemukan di runtime/mariadb/bin")
		}
		m.logs.Logf("[setup] inisialisasi MariaDB datadir...")
		cmd := exec.CommandContext(ctx, installDB, "--datadir="+mariaData)
		winos.PrepareChildCmd(cmd)
		if out, err := cmd.CombinedOutput(); err != nil {
			return fmt.Errorf("mariadb-install-db gagal: %w (%s)", err, strings.TrimSpace(string(out)))
		}
	}

	// Start MariaDB & Redis so we can provision DB, migrate, seed, and build ui-bundle.
	if err := m.startDataStores(ctx, cfg); err != nil {
		return fmt.Errorf("gagal menjalankan MariaDB/Redis saat setup: %w", err)
	}

	// Provision database, application user, and root password via stdin (no CLI password args).
	if err := m.provisionMariaDB(ctx, cfg); err != nil {
		return err
	}

	// Run CI4 migrations, InitialSeeder, admin credentials update, and UI bundle build.
	m.logs.Logf("[setup] menjalankan php spark migrate --all...")
	if err := m.runSpark(ctx, cfg, nil, "migrate", "--all"); err != nil {
		return fmt.Errorf("spark migrate gagal: %w", err)
	}

	m.logs.Logf("[setup] menjalankan php spark db:seed InitialSeeder...")
	if err := m.runSpark(ctx, cfg, nil, "db:seed", "InitialSeeder"); err != nil {
		return fmt.Errorf("spark db:seed InitialSeeder gagal: %w", err)
	}

	m.logs.Logf("[setup] menyetel akun admin '%s'...", p.AdminUsername)
	if err := m.updateSeededAdmin(ctx, cfg, p.AdminUsername, p.AdminEmail, p.AdminPassword); err != nil {
		return fmt.Errorf("gagal menyetel akun admin: %w", err)
	}

	m.logs.Logf("[setup] membangun Kiosk UI bundle (cbt:build-ui-bundle)...")
	if err := m.runSpark(ctx, cfg, nil, "cbt:build-ui-bundle"); err != nil {
		m.logs.Logf("[setup] peringatan cbt:build-ui-bundle: %v", err)
	}

	// Lock installer atomically now that DB, migrations, seeder, and admin account are ready.
	cfg.InstallerLocked = true
	if err := config.WriteEnvAtomic(envPath, cfg); err != nil {
		return fmt.Errorf("gagal mengunci data/.env (INSTALLER_LOCKED=true): %w", err)
	}
	m.setConfig(cfg)
	m.logs.Logf("[setup] data/.env dikunci dengan INSTALLER_LOCKED=true")

	// Start full application runtime (php-cgi pool, websocket, cloudflared, scheduler, HTTP proxy).
	if err := m.startAppServices(ctx, cfg); err != nil {
		return fmt.Errorf("gagal menjalankan layanan CBT pasca-setup: %w", err)
	}

	setupOK = true
	m.logs.Logf("[setup] selesai! CBT siap diakses di %s", cfg.BaseURL)
	return nil
}

func (m *Manager) provisionMariaDB(ctx context.Context, cfg *config.EnvConfig) error {
	mysqlBin := m.findRuntimeBin("mariadb", "mariadb.exe", "mysql.exe")
	if mysqlBin == "" {
		return errors.New("binary mariadb.exe / mysql.exe tidak ditemukan di runtime/mariadb/bin")
	}

	esc := func(s string) string {
		s = strings.ReplaceAll(s, `\`, `\\`)
		return strings.ReplaceAll(s, `'`, `\'`)
	}

	sqlScript := fmt.Sprintf(`
CREATE DATABASE IF NOT EXISTS `+"`%s`"+` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE USER IF NOT EXISTS '%s'@'127.0.0.1' IDENTIFIED BY '%s';
ALTER USER '%s'@'127.0.0.1' IDENTIFIED BY '%s';
CREATE USER IF NOT EXISTS '%s'@'localhost' IDENTIFIED BY '%s';
ALTER USER '%s'@'localhost' IDENTIFIED BY '%s';
GRANT ALL PRIVILEGES ON `+"`%s`"+`.* TO '%s'@'127.0.0.1';
GRANT ALL PRIVILEGES ON `+"`%s`"+`.* TO '%s'@'localhost';
ALTER USER 'root'@'localhost' IDENTIFIED BY '%s';
CREATE USER IF NOT EXISTS 'root'@'127.0.0.1' IDENTIFIED BY '%s';
ALTER USER 'root'@'127.0.0.1' IDENTIFIED BY '%s';
GRANT ALL PRIVILEGES ON *.* TO 'root'@'127.0.0.1' WITH GRANT OPTION;
FLUSH PRIVILEGES;
`,
		cfg.DBDatabase,
		esc(cfg.DBUsername), esc(cfg.DBPassword),
		esc(cfg.DBUsername), esc(cfg.DBPassword),
		esc(cfg.DBUsername), esc(cfg.DBPassword),
		esc(cfg.DBUsername), esc(cfg.DBPassword),
		cfg.DBDatabase, esc(cfg.DBUsername),
		cfg.DBDatabase, esc(cfg.DBUsername),
		esc(cfg.DBRootPass),
		esc(cfg.DBRootPass),
		esc(cfg.DBRootPass),
	)

	execProvision := func(rootPwd string) ([]byte, error) {
		cmd := exec.CommandContext(
			ctx,
			mysqlBin,
			"--protocol=TCP",
			"--host="+cfg.DBHost,
			"--port="+strconv.Itoa(cfg.DBPort),
			"--user=root",
		)
		winos.PrepareChildCmd(cmd)
		env := make([]string, 0, len(os.Environ())+1)
		for _, kv := range os.Environ() {
			if strings.HasPrefix(strings.ToUpper(kv), "MYSQL_PWD=") {
				continue
			}
			env = append(env, kv)
		}
		if rootPwd != "" {
			env = append(env, "MYSQL_PWD="+rootPwd)
		}
		cmd.Env = env
		cmd.Stdin = strings.NewReader(sqlScript)
		return cmd.CombinedOutput()
	}

	out, err := execProvision("")
	if err != nil && cfg.DBRootPass != "" && strings.Contains(strings.ToLower(string(out)), "access denied") {
		// Retry with existing root password in case a previous setup attempt already set it.
		out, err = execProvision(cfg.DBRootPass)
	}
	if err != nil {
		return fmt.Errorf("provision MariaDB database/user gagal: %w (%s)", err, strings.TrimSpace(string(out)))
	}
	return nil
}

func (m *Manager) updateSeededAdmin(ctx context.Context, cfg *config.EnvConfig, username, email, password string) error {
	phpBin := m.findRuntimeBin("php", "php.exe", "php")
	if phpBin == "" {
		return errors.New("php.exe tidak ditemukan")
	}
	helperPath := filepath.Join(m.dataDir, "runtime-scripts", "setup-admin.php")
	if err := os.WriteFile(helperPath, []byte(RenderAdminUpdatePHP()), 0o600); err != nil {
		return err
	}
	defer os.Remove(helperPath)

	cmd := exec.CommandContext(ctx, phpBin, "-c", filepath.Join(m.dataDir, "php.ini"), helperPath)
	winos.PrepareChildCmd(cmd)
	cmd.Env = config.ChildEnv(os.Environ(), m.dataDir, cfg, map[string]string{
		"CBT_SETUP_ADMIN_USER":  username,
		"CBT_SETUP_ADMIN_EMAIL": email,
		"CBT_SETUP_ADMIN_PASS":  password,
	})
	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("%w (%s)", err, strings.TrimSpace(string(out)))
	}
	return nil
}

// BackupDatabase dumps MariaDB to data/backups/cbt-backup-<timestamp>.sql using MYSQL_PWD env.
func (m *Manager) BackupDatabase(ctx context.Context) (string, error) {
	cfg := m.Config()
	if cfg == nil {
		return "", errors.New("konfigurasi belum tersedia")
	}
	dumpBin := m.findRuntimeBin("mariadb", "mariadb-dump.exe", "mysqldump.exe")
	if dumpBin == "" {
		return "", errors.New("binary mariadb-dump.exe / mysqldump.exe tidak ditemukan di runtime/mariadb/bin")
	}

	backupDir := filepath.Join(m.dataDir, "backups")
	if err := os.MkdirAll(backupDir, 0o700); err != nil {
		return "", err
	}

	filename := fmt.Sprintf("cbt-backup-%s.sql", time.Now().Format("20060102-150405"))
	outPath := filepath.Join(backupDir, filename)
	tmpPath := outPath + ".tmp"

	f, err := os.OpenFile(tmpPath, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return "", err
	}

	cctx, cancel := context.WithTimeout(ctx, 5*time.Minute)
	defer cancel()

	cmd := exec.CommandContext(
		cctx,
		dumpBin,
		"--protocol=TCP",
		"--host="+cfg.DBHost,
		"--port="+strconv.Itoa(cfg.DBPort),
		"--user="+cfg.DBUsername,
		"--single-transaction",
		"--routines",
		"--triggers",
		"--hex-blob",
		cfg.DBDatabase,
	)
	winos.PrepareChildCmd(cmd)
	env := append([]string{}, os.Environ()...)
	if cfg.DBPassword != "" {
		env = append(env, "MYSQL_PWD="+cfg.DBPassword)
	}
	cmd.Env = env
	cmd.Stdout = f
	var stderr bytes.Buffer
	cmd.Stderr = &stderr

	err = cmd.Run()
	closeErr := f.Close()
	if err != nil || closeErr != nil {
		_ = os.Remove(tmpPath)
		if err != nil {
			return "", fmt.Errorf("backup MariaDB gagal: %w (%s)", err, strings.TrimSpace(stderr.String()))
		}
		return "", closeErr
	}

	if err := os.Rename(tmpPath, outPath); err != nil {
		_ = os.Remove(tmpPath)
		return "", err
	}
	m.logs.Logf("[backup] database dicadangkan ke %s", outPath)
	return outPath, nil
}
