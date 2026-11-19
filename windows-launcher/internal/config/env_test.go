package config

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestParseDotEnvMatchesEnvironmentGate(t *testing.T) {
	input := "\xEF\xBB\xBF" + `
# Leading comment
app.baseURL = 'http://localhost:8080/' # inline comment
database.default.hostname = "127.0.0.1"
database.default.port = 13306
REDIS_PASSWORD = 's3cr3t#with#hash'
# INSTALLER_LOCKED = false
INSTALLER_LOCKED = "true" # enabled
DOUBLE_ESCAPED = "line1\nline2"
export CBT_HTTP_PORT=8090
`
	m := ParseDotEnv(input)

	if got := m["app.baseURL"]; got != "http://localhost:8080/" {
		t.Fatalf("app.baseURL = %q, want http://localhost:8080/", got)
	}
	if got := m["database.default.hostname"]; got != "127.0.0.1" {
		t.Fatalf("hostname = %q, want 127.0.0.1", got)
	}
	if got := m["database.default.port"]; got != "13306" {
		t.Fatalf("port = %q, want 13306", got)
	}
	if got := m["REDIS_PASSWORD"]; got != "s3cr3t#with#hash" {
		t.Fatalf("REDIS_PASSWORD = %q, want s3cr3t#with#hash", got)
	}
	if !ParseBool(m["INSTALLER_LOCKED"]) {
		t.Fatalf("expected INSTALLER_LOCKED=true")
	}
	if got := m["DOUBLE_ESCAPED"]; got != "line1\nline2" {
		t.Fatalf("DOUBLE_ESCAPED = %q", got)
	}
	if got := m["CBT_HTTP_PORT"]; got != "8090" {
		t.Fatalf("CBT_HTTP_PORT = %q, want 8090", got)
	}
}

func TestRenderAndReloadEnvAtomic(t *testing.T) {
	dir := t.TempDir()
	envPath := filepath.Join(dir, ".env")

	encHex, err := RandomHex(32)
	if err != nil {
		t.Fatalf("RandomHex: %v", err)
	}
	orig := &EnvConfig{
		HTTPPort:        8088,
		AdminPort:       9999,
		BaseURL:         "https://ujian.sekolah.sch.id/",
		DBHost:          "127.0.0.1",
		DBPort:          13306,
		DBDatabase:      "cbt",
		DBUsername:      "cbt_user",
		DBPassword:      "dbpass123",
		DBRootPass:      "rootpass456",
		RedisHost:       "127.0.0.1",
		RedisPort:       16379,
		RedisPassword:   "redispass789",
		WSPort:          18060,
		FCGIBasePort:    19001,
		FCGIWorkers:     8,
		FCGIMaxReqs:     500,
		EncryptionKey:   "hex2bin:" + encHex,
		IntruderToken:   "abcdef0123456789",
		CFTunnelToken:   "eyJtoken",
		InstallerLocked: true,
	}

	if err := WriteEnvAtomic(envPath, orig); err != nil {
		t.Fatalf("WriteEnvAtomic: %v", err)
	}

	rawBytes, err := os.ReadFile(envPath)
	if err != nil {
		t.Fatalf("ReadFile: %v", err)
	}
	raw := string(rawBytes)
	parsed := ParseDotEnv(raw)
	if _, has := parsed["session.savePath"]; has {
		t.Fatalf("rendered .env must NOT define session.savePath (would bypass Config\\Session auth builder)")
	}
	if !strings.Contains(raw, "INSTALLER_LOCKED = true") {
		t.Fatalf("rendered .env missing INSTALLER_LOCKED = true")
	}

	loaded, err := LoadEnvFile(envPath)
	if err != nil {
		t.Fatalf("LoadEnvFile: %v", err)
	}
	if loaded.HTTPPort != 8088 || loaded.DBPort != 13306 || loaded.RedisPort != 16379 || loaded.WSPort != 18060 {
		t.Fatalf("ports mismatch: %+v", loaded)
	}
	if loaded.DBPassword != orig.DBPassword || loaded.RedisPassword != orig.RedisPassword || loaded.EncryptionKey != orig.EncryptionKey {
		t.Fatalf("secrets mismatch after reload")
	}
	if !loaded.InstallerLocked {
		t.Fatalf("expected InstallerLocked=true")
	}
}

func TestChildEnvInjectsZeroChangeVars(t *testing.T) {
	cfg := FromMap(map[string]string{
		"DB_HOST":        "127.0.0.1",
		"DB_PORT":        "13306",
		"DB_DATABASE":    "cbt",
		"DB_USERNAME":    "cbt_user",
		"DB_PASSWORD":    "p1",
		"REDIS_HOST":     "127.0.0.1",
		"REDIS_PORT":     "16379",
		"REDIS_PASSWORD": "p2",
	})
	base := []string{"PATH=/usr/bin", "db_host=oldhost", "REDIS_PORT=6379"}
	got := ChildEnv(base, `C:\CBT\data`, cfg, map[string]string{"PHP_FCGI_MAX_REQUESTS": "500"})

	envMap := make(map[string]string)
	for _, kv := range got {
		k, v, ok := strings.Cut(kv, "=")
		if !ok {
			t.Fatalf("malformed env entry %q", kv)
		}
		if _, dup := envMap[strings.ToUpper(k)]; dup {
			t.Fatalf("duplicate case-insensitive env key %q", k)
		}
		envMap[strings.ToUpper(k)] = v
	}

	want := map[string]string{
		"CBT_ENV_DIR":           `C:\CBT\data`,
		"DB_HOST":               "127.0.0.1",
		"DB_PORT":               "13306",
		"DB_DATABASE":           "cbt",
		"DB_USERNAME":           "cbt_user",
		"DB_PASSWORD":           "p1",
		"REDIS_HOST":            "127.0.0.1",
		"REDIS_PORT":            "16379",
		"REDIS_PASSWORD":        "p2",
		"PHP_FCGI_MAX_REQUESTS": "500",
		"PATH":                  "/usr/bin",
	}
	for k, w := range want {
		if envMap[k] != w {
			t.Fatalf("env[%s] = %q, want %q", k, envMap[k], w)
		}
	}
}

func TestDefaultWorkerCount(t *testing.T) {
	cases := [][2]int{{1, 4}, {2, 4}, {4, 8}, {8, 16}, {32, 16}}
	for _, tc := range cases {
		if got := DefaultWorkerCount(tc[0]); got != tc[1] {
			t.Fatalf("DefaultWorkerCount(%d) = %d, want %d", tc[0], got, tc[1])
		}
	}
}

func TestNormalizeBaseURL(t *testing.T) {
	u, err := NormalizeBaseURL("http://192.168.1.10:8080")
	if err != nil || u != "http://192.168.1.10:8080/" {
		t.Fatalf("got (%q, %v)", u, err)
	}
	if _, err := NormalizeBaseURL("ftp://example.com"); err == nil {
		t.Fatalf("expected error for ftp scheme")
	}
}
