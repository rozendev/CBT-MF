package config

import (
	"crypto/rand"
	"encoding/hex"
	"errors"
	"fmt"
	"net/url"
	"os"
	"path/filepath"
	"runtime"
	"strconv"
	"strings"
)

// Default loopback non-default ports to avoid colliding with existing local services.
const (
	DefaultHTTPPort      = 8080
	DefaultAdminPort     = 9999
	DefaultDBPort        = 13306
	DefaultRedisPort     = 16379
	DefaultWSPort        = 18060
	DefaultFCGIBasePort  = 19001
	DefaultFCGIMaxReqs   = 500
	DefaultDBDatabase    = "cbt"
	DefaultDBUsername    = "cbt_user"
	DefaultDBBufferPool  = "256M"
	DefaultDBMaxConns    = 300
	DefaultRedisMaxMem   = "1gb"
	DefaultUploadMaxMB   = 50
)

// EnvConfig holds all parsed configuration stored in data/.env.
type EnvConfig struct {
	Raw map[string]string

	HTTPPort  int
	AdminPort int
	BaseURL   string

	DBHost       string
	DBPort       int
	DBDatabase   string
	DBUsername   string
	DBPassword   string
	DBRootPass   string
	DBBufferPool string
	DBMaxConns   int

	RedisHost      string
	RedisPort      int
	RedisPassword  string
	RedisMaxMemory string

	WSPort        int
	FCGIBasePort  int
	FCGIWorkers   int
	FCGIMaxReqs   int

	EncryptionKey      string
	IntruderToken      string
	CORSAllowedOrigins string
	KioskAppSecret     string
	CFTunnelToken      string
	InstallerLocked    bool
}

// DefaultWorkerCount returns adaptive php-cgi worker count: min(16, max(4, 2*CPU)).
func DefaultWorkerCount(cpus int) int {
	if cpus <= 0 {
		cpus = runtime.NumCPU()
	}
	n := 2 * cpus
	if n < 4 {
		n = 4
	}
	if n > 16 {
		n = 16
	}
	return n
}

// ParseDotEnv parses a .env file following CodeIgniter 4 / EnvironmentGate rules:
// - strips UTF-8 BOM
// - ignores blank lines and '#' comment lines
// - supports single/double quoted values and unquoted values with inline '#' comments
// - last assignment wins for duplicate keys
func ParseDotEnv(content string) map[string]string {
	content = strings.TrimPrefix(content, "\xEF\xBB\xBF")
	out := make(map[string]string)

	normalized := strings.ReplaceAll(content, "\r\n", "\n")
	normalized = strings.ReplaceAll(normalized, "\r", "\n")
	for _, rawLine := range strings.Split(normalized, "\n") {
		line := strings.TrimSpace(rawLine)
		if line == "" || strings.HasPrefix(line, "#") {
			continue
		}
		if strings.HasPrefix(line, "export ") {
			line = strings.TrimSpace(strings.TrimPrefix(line, "export "))
		}
		eq := strings.IndexByte(line, '=')
		if eq <= 0 {
			continue
		}
		key := strings.TrimSpace(line[:eq])
		if key == "" {
			continue
		}
		valRaw := strings.TrimLeft(line[eq+1:], " \t")
		val := parseEnvValue(valRaw)
		out[key] = val
	}
	return out
}

func parseEnvValue(raw string) string {
	if raw == "" {
		return ""
	}
	quote := raw[0]
	if quote == '"' || quote == '\'' {
		// Find matching closing quote (respecting \" escape in double quotes).
		var b strings.Builder
		escaped := false
		for i := 1; i < len(raw); i++ {
			ch := raw[i]
			if quote == '"' && escaped {
				switch ch {
				case 'n':
					b.WriteByte('\n')
				case 'r':
					b.WriteByte('\r')
				case 't':
					b.WriteByte('\t')
				case '"', '\\':
					b.WriteByte(ch)
				default:
					b.WriteByte('\\')
					b.WriteByte(ch)
				}
				escaped = false
				continue
			}
			if quote == '"' && ch == '\\' {
				escaped = true
				continue
			}
			if ch == quote {
				return b.String()
			}
			b.WriteByte(ch)
		}
		// Unterminated quote: mirror EnvironmentGate fallback.
		return strings.Trim(raw, string(quote)+" \t")
	}

	if idx := strings.IndexByte(raw, '#'); idx >= 0 {
		raw = raw[:idx]
	}
	return strings.TrimSpace(raw)
}

// ParseBool mirrors EnvironmentGate::isInstallerLocked truthiness ('true','1','yes','on').
func ParseBool(v string) bool {
	switch strings.ToLower(strings.TrimSpace(v)) {
	case "true", "1", "yes", "on":
		return true
	default:
		return false
	}
}

// LoadEnvFile reads and parses data/.env into an EnvConfig with safe defaults.
func LoadEnvFile(path string) (*EnvConfig, error) {
	b, err := os.ReadFile(path)
	if err != nil {
		return nil, err
	}
	return FromMap(ParseDotEnv(string(b))), nil
}

// FromMap constructs an EnvConfig from parsed .env key/values.
func FromMap(m map[string]string) *EnvConfig {
	get := func(keys ...string) string {
		for _, k := range keys {
			if v, ok := m[k]; ok && strings.TrimSpace(v) != "" {
				return strings.TrimSpace(v)
			}
		}
		return ""
	}
	getRaw := func(keys ...string) string {
		for _, k := range keys {
			if v, ok := m[k]; ok && v != "" {
				return v
			}
		}
		return ""
	}
	getInt := func(def int, keys ...string) int {
		s := get(keys...)
		if s == "" {
			return def
		}
		n, err := strconv.Atoi(s)
		if err != nil || n <= 0 {
			return def
		}
		return n
	}

	cfg := &EnvConfig{
		Raw:                m,
		HTTPPort:           getInt(DefaultHTTPPort, "CBT_HTTP_PORT"),
		AdminPort:          getInt(DefaultAdminPort, "CBT_ADMIN_PORT"),
		BaseURL:            get("app.baseURL"),
		DBHost:             get("database.default.hostname", "DB_HOST"),
		DBPort:             getInt(DefaultDBPort, "database.default.port", "DB_PORT"),
		DBDatabase:         get("database.default.database", "DB_DATABASE"),
		DBUsername:         get("database.default.username", "DB_USERNAME"),
		DBPassword:         getRaw("database.default.password", "DB_PASSWORD"),
		DBRootPass:         getRaw("MYSQL_ROOT_PASSWORD"),
		DBBufferPool:       get("DB_BUFFER_POOL"),
		DBMaxConns:         getInt(DefaultDBMaxConns, "DB_MAX_CONNECTIONS"),
		RedisHost:          get("REDIS_HOST", "redis.host"),
		RedisPort:          getInt(DefaultRedisPort, "REDIS_PORT", "redis.port"),
		RedisPassword:      getRaw("REDIS_PASSWORD", "redis.password"),
		RedisMaxMemory:     get("REDIS_MAXMEMORY"),
		WSPort:             getInt(DefaultWSPort, "CBT_WS_PORT"),
		FCGIBasePort:       getInt(DefaultFCGIBasePort, "CBT_FCGI_BASE_PORT"),
		FCGIWorkers:        getInt(DefaultWorkerCount(0), "CBT_PHP_WORKERS"),
		FCGIMaxReqs:        getInt(DefaultFCGIMaxReqs, "PHP_FCGI_MAX_REQUESTS"),
		EncryptionKey:      getRaw("encryption.key"),
		IntruderToken:      getRaw("INTRUDER_TOKEN"),
		CORSAllowedOrigins: get("CORS_ALLOWED_ORIGINS"),
		KioskAppSecret:     getRaw("KIOSK_APP_SECRET"),
		CFTunnelToken:      getRaw("CF_TUNNEL_TOKEN"),
		InstallerLocked:    ParseBool(m["INSTALLER_LOCKED"]),
	}

	if cfg.DBHost == "" {
		cfg.DBHost = "127.0.0.1"
	}
	if cfg.DBDatabase == "" {
		cfg.DBDatabase = DefaultDBDatabase
	}
	if cfg.DBUsername == "" {
		cfg.DBUsername = DefaultDBUsername
	}
	if cfg.DBBufferPool == "" {
		cfg.DBBufferPool = DefaultDBBufferPool
	}
	if cfg.RedisHost == "" {
		cfg.RedisHost = "127.0.0.1"
	}
	if cfg.RedisMaxMemory == "" {
		cfg.RedisMaxMemory = DefaultRedisMaxMem
	}
	if cfg.BaseURL == "" {
		cfg.BaseURL = fmt.Sprintf("http://localhost:%d/", cfg.HTTPPort)
	}
	return cfg
}

// ValidateSafeEnvValue ensures a secret/value will not break single-quoted .env serialization.
func ValidateSafeEnvValue(name, val string) error {
	if strings.ContainsAny(val, "\r\n'") {
		return fmt.Errorf("%s contains unsupported characters (newline or single quote)", name)
	}
	return nil
}

// NormalizeBaseURL validates and normalizes an http/https base URL with a trailing slash.
func NormalizeBaseURL(raw string) (string, error) {
	raw = strings.TrimSpace(raw)
	if raw == "" {
		return "", errors.New("base URL wajib diisi")
	}
	u, err := url.Parse(raw)
	if err != nil {
		return "", fmt.Errorf("base URL tidak valid: %w", err)
	}
	if u.Scheme != "http" && u.Scheme != "https" {
		return "", errors.New("base URL harus menggunakan http:// atau https://")
	}
	if u.Host == "" {
		return "", errors.New("base URL harus memiliki hostname")
	}
	if !strings.HasSuffix(u.Path, "/") {
		u.Path += "/"
	}
	return u.String(), nil
}

// RandomHex returns n random bytes hex-encoded (2*n hex characters).
func RandomHex(n int) (string, error) {
	b := make([]byte, n)
	if _, err := rand.Read(b); err != nil {
		return "", err
	}
	return hex.EncodeToString(b), nil
}

// RenderDotEnv formats EnvConfig into a clean CI4-compatible data/.env file.
// Note: session.savePath is deliberately omitted so Config\Session builds tcp://host:port?timeout=2&auth=...
// from REDIS_HOST / REDIS_PORT / REDIS_PASSWORD (preventing NOAUTH bugs).
func RenderDotEnv(cfg *EnvConfig) (string, error) {
	checks := [][2]string{
		{"app.baseURL", cfg.BaseURL},
		{"DB_HOST", cfg.DBHost},
		{"DB_DATABASE", cfg.DBDatabase},
		{"DB_USERNAME", cfg.DBUsername},
		{"DB_PASSWORD", cfg.DBPassword},
		{"MYSQL_ROOT_PASSWORD", cfg.DBRootPass},
		{"REDIS_HOST", cfg.RedisHost},
		{"REDIS_PASSWORD", cfg.RedisPassword},
		{"encryption.key", cfg.EncryptionKey},
		{"INTRUDER_TOKEN", cfg.IntruderToken},
		{"CORS_ALLOWED_ORIGINS", cfg.CORSAllowedOrigins},
		{"KIOSK_APP_SECRET", cfg.KioskAppSecret},
		{"CF_TUNNEL_TOKEN", cfg.CFTunnelToken},
	}
	for _, pair := range checks {
		if err := ValidateSafeEnvValue(pair[0], pair[1]); err != nil {
			return "", err
		}
	}

	httpPort := cfg.HTTPPort
	if httpPort <= 0 {
		httpPort = DefaultHTTPPort
	}
	adminPort := cfg.AdminPort
	if adminPort <= 0 {
		adminPort = DefaultAdminPort
	}
	dbPort := cfg.DBPort
	if dbPort <= 0 {
		dbPort = DefaultDBPort
	}
	redisPort := cfg.RedisPort
	if redisPort <= 0 {
		redisPort = DefaultRedisPort
	}
	wsPort := cfg.WSPort
	if wsPort <= 0 {
		wsPort = DefaultWSPort
	}
	fcgiBase := cfg.FCGIBasePort
	if fcgiBase <= 0 {
		fcgiBase = DefaultFCGIBasePort
	}
	fcgiWorkers := cfg.FCGIWorkers
	if fcgiWorkers <= 0 {
		fcgiWorkers = DefaultWorkerCount(0)
	}
	fcgiMaxReqs := cfg.FCGIMaxReqs
	if fcgiMaxReqs <= 0 {
		fcgiMaxReqs = DefaultFCGIMaxReqs
	}
	bufPool := cfg.DBBufferPool
	if bufPool == "" {
		bufPool = DefaultDBBufferPool
	}
	maxConns := cfg.DBMaxConns
	if maxConns <= 0 {
		maxConns = DefaultDBMaxConns
	}
	redisMaxMem := cfg.RedisMaxMemory
	if redisMaxMem == "" {
		redisMaxMem = DefaultRedisMaxMem
	}

	locked := "false"
	if cfg.InstallerLocked {
		locked = "true"
	}

	var b strings.Builder
	b.WriteString("# Dibuat oleh cbt-server.exe (Windows Portable). Jangan dibagikan.\n")
	b.WriteString("# Lokasi file ini berada di luar src/public/ dan dilindungi ACL folder data/.\n\n")
	b.WriteString("CI_ENVIRONMENT = production\n")
	fmt.Fprintf(&b, "app.baseURL = '%s'\n\n", cfg.BaseURL)

	b.WriteString("# ── Windows Launcher Runtime ───────────────────────────────\n")
	fmt.Fprintf(&b, "CBT_HTTP_PORT = %d\n", httpPort)
	fmt.Fprintf(&b, "CBT_ADMIN_PORT = %d\n", adminPort)
	fmt.Fprintf(&b, "CBT_WS_PORT = %d\n", wsPort)
	fmt.Fprintf(&b, "CBT_FCGI_BASE_PORT = %d\n", fcgiBase)
	fmt.Fprintf(&b, "CBT_PHP_WORKERS = %d\n", fcgiWorkers)
	fmt.Fprintf(&b, "PHP_FCGI_MAX_REQUESTS = %d\n\n", fcgiMaxReqs)

	b.WriteString("# ── Database (MariaDB Loopback) ───────────────────────────\n")
	fmt.Fprintf(&b, "database.default.hostname = '%s'\n", cfg.DBHost)
	fmt.Fprintf(&b, "database.default.port = %d\n", dbPort)
	fmt.Fprintf(&b, "database.default.database = '%s'\n", cfg.DBDatabase)
	fmt.Fprintf(&b, "database.default.username = '%s'\n", cfg.DBUsername)
	fmt.Fprintf(&b, "database.default.password = '%s'\n", cfg.DBPassword)
	fmt.Fprintf(&b, "DB_HOST = '%s'\n", cfg.DBHost)
	fmt.Fprintf(&b, "DB_PORT = %d\n", dbPort)
	fmt.Fprintf(&b, "DB_DATABASE = '%s'\n", cfg.DBDatabase)
	fmt.Fprintf(&b, "DB_USERNAME = '%s'\n", cfg.DBUsername)
	fmt.Fprintf(&b, "DB_PASSWORD = '%s'\n", cfg.DBPassword)
	fmt.Fprintf(&b, "MYSQL_ROOT_PASSWORD = '%s'\n", cfg.DBRootPass)
	fmt.Fprintf(&b, "DB_BUFFER_POOL = '%s'\n", bufPool)
	fmt.Fprintf(&b, "DB_MAX_CONNECTIONS = %d\n\n", maxConns)

	b.WriteString("# ── Redis (Loopback, session.savePath dirakit otomatis) ───\n")
	fmt.Fprintf(&b, "REDIS_HOST = '%s'\n", cfg.RedisHost)
	fmt.Fprintf(&b, "REDIS_PORT = %d\n", redisPort)
	fmt.Fprintf(&b, "REDIS_PASSWORD = '%s'\n", cfg.RedisPassword)
	fmt.Fprintf(&b, "REDIS_MAXMEMORY = '%s'\n\n", redisMaxMem)

	b.WriteString("# ── Keamanan & Integrasi ──────────────────────────────────\n")
	fmt.Fprintf(&b, "encryption.key = '%s'\n", cfg.EncryptionKey)
	fmt.Fprintf(&b, "INTRUDER_TOKEN = '%s'\n", cfg.IntruderToken)
	fmt.Fprintf(&b, "CORS_ALLOWED_ORIGINS = '%s'\n", cfg.CORSAllowedOrigins)
	fmt.Fprintf(&b, "KIOSK_APP_SECRET = '%s'\n", cfg.KioskAppSecret)
	fmt.Fprintf(&b, "CF_TUNNEL_TOKEN = '%s'\n\n", cfg.CFTunnelToken)
	fmt.Fprintf(&b, "INSTALLER_LOCKED = %s\n", locked)

	return b.String(), nil
}

// WriteEnvAtomic writes data/.env atomically via temp file + rename with 0600 permissions.
func WriteEnvAtomic(path string, cfg *EnvConfig) error {
	content, err := RenderDotEnv(cfg)
	if err != nil {
		return err
	}
	dir := filepath.Dir(path)
	if err := os.MkdirAll(dir, 0o700); err != nil {
		return fmt.Errorf("mkdir %s: %w", dir, err)
	}

	tmp, err := os.CreateTemp(dir, ".env.tmp.*")
	if err != nil {
		return fmt.Errorf("create temp env: %w", err)
	}
	tmpPath := tmp.Name()
	cleanup := true
	defer func() {
		if cleanup {
			_ = os.Remove(tmpPath)
		}
	}()

	if err := tmp.Chmod(0o600); err != nil {
		_ = tmp.Close()
		return fmt.Errorf("chmod temp env: %w", err)
	}
	if _, err := tmp.WriteString(content); err != nil {
		_ = tmp.Close()
		return fmt.Errorf("write temp env: %w", err)
	}
	if err := tmp.Sync(); err != nil {
		_ = tmp.Close()
		return fmt.Errorf("sync temp env: %w", err)
	}
	if err := tmp.Close(); err != nil {
		return fmt.Errorf("close temp env: %w", err)
	}
	if err := os.Rename(tmpPath, path); err != nil {
		return fmt.Errorf("rename env: %w", err)
	}
	cleanup = false
	return nil
}

// ChildEnv builds the environment variable slice injected into php-cgi.exe and php.exe spark
// so src/ works with zero code changes (EnvironmentGate, Config\Paths, kiosk-heartbeat.php,
// maintenance-check.php, Config\Cache, Config\Session).
func ChildEnv(baseEnv []string, dataDir string, cfg *EnvConfig, extra map[string]string) []string {
	overrides := map[string]string{
		"CBT_ENV_DIR":       dataDir,
		"CI_ENVIRONMENT":    "production",
		"DB_HOST":           cfg.DBHost,
		"DB_PORT":           strconv.Itoa(cfg.DBPort),
		"DB_DATABASE":       cfg.DBDatabase,
		"DB_USERNAME":       cfg.DBUsername,
		"DB_PASSWORD":       cfg.DBPassword,
		"REDIS_HOST":        cfg.RedisHost,
		"REDIS_PORT":        strconv.Itoa(cfg.RedisPort),
		"REDIS_PASSWORD":    cfg.RedisPassword,
		"CBT_WS_BIND":       fmt.Sprintf("127.0.0.1:%d", cfg.WSPort),
	}
	for k, v := range extra {
		overrides[k] = v
	}

	// Preserve unrelated system env vars (SystemRoot, PATH, TEMP, etc.), replacing overridden keys
	// case-insensitively (Windows env keys are case-insensitive).
	overrideUpper := make(map[string]struct{}, len(overrides))
	for k := range overrides {
		overrideUpper[strings.ToUpper(k)] = struct{}{}
	}

	out := make([]string, 0, len(baseEnv)+len(overrides))
	for _, entry := range baseEnv {
		eq := strings.IndexByte(entry, '=')
		if eq <= 0 {
			continue
		}
		keyUpper := strings.ToUpper(entry[:eq])
		if _, replaced := overrideUpper[keyUpper]; replaced {
			continue
		}
		out = append(out, entry)
	}
	for k, v := range overrides {
		out = append(out, k+"="+v)
	}
	return out
}
