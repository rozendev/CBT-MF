package supervisor

import (
	"bufio"
	"context"
	"net"
	"os/exec"
	"strings"
	"sync/atomic"
	"testing"
	"time"
)

func TestRedisConfContainsPasswordInFileNotCLI(t *testing.T) {
	conf := RenderRedisConf("./redis", 16379, "superSecret123", "1gb")
	if !strings.Contains(conf, "bind 127.0.0.1") {
		t.Fatalf("missing loopback bind")
	}
	if !strings.Contains(conf, "port 16379") {
		t.Fatalf("missing port 16379")
	}
	if !strings.Contains(conf, `dir "./redis"`) {
		t.Fatalf("expected relative POSIX dir for MSYS2 redis-server.exe, got:\n%s", conf)
	}
	if !strings.Contains(conf, `requirepass "superSecret123"`) {
		t.Fatalf("missing requirepass in redis.conf")
	}
	if !strings.Contains(conf, "appendonly yes") {
		t.Fatalf("missing appendonly yes")
	}
}

func TestMyINIAndPHPIniAndWSServe(t *testing.T) {
	my := RenderMyINI(`C:\CBT\runtime\mariadb`, `C:\CBT\data\mariadb`, 13306, "256M", 300)
	if !strings.Contains(my, "bind-address=127.0.0.1") || !strings.Contains(my, "port=13306") {
		t.Fatalf("unexpected my.ini:\n%s", my)
	}

	php := RenderPHPIni(`C:\CBT\runtime\php\ext`, `C:\CBT\data\tmp`, `C:\CBT\data\logs\php.log`)
	for _, want := range []string{"upload_max_filesize = 50M", "post_max_size = 52M", "extension=redis", "cgi.fix_pathinfo = 0", "disable_functions ="} {
		if !strings.Contains(php, want) {
			t.Fatalf("php.ini missing %q", want)
		}
	}

	ws := RenderWSServePHP(`C:\CBT\src`)
	if !strings.Contains(ws, "127.0.0.1:18060") || !strings.Contains(ws, "WebSocketServerHandler") || !strings.Contains(ws, "define('ENVIRONMENT'") || !strings.Contains(ws, "'dns' => false") {
		t.Fatalf("ws-serve.php missing expected loopback bind, ENVIRONMENT define, dns=false connector, or handler")
	}
}

func TestPingAndShutdownRedisRESP(t *testing.T) {
	ln, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	defer ln.Close()

	var sawAuth, sawShutdown bool
	done := make(chan struct{})
	go func() {
		defer close(done)
		for i := 0; i < 2; i++ {
			conn, err := ln.Accept()
			if err != nil {
				return
			}
			r := bufio.NewReader(conn)
			for {
				line, err := r.ReadString('\n')
				if err != nil {
					break
				}
				if strings.HasPrefix(line, "*") {
					// Read RESP args
					var args []string
					nArgs := 0
					for _, ch := range strings.TrimSpace(line[1:]) {
						nArgs = nArgs*10 + int(ch-'0')
					}
					for j := 0; j < nArgs; j++ {
						_, _ = r.ReadString('\n') // $<len>
						val, _ := r.ReadString('\n')
						args = append(args, strings.TrimSpace(val))
					}
					if len(args) == 0 {
						continue
					}
					switch strings.ToUpper(args[0]) {
					case "AUTH":
						if len(args) == 2 && args[1] == "pw123" {
							sawAuth = true
							_, _ = conn.Write([]byte("+OK\r\n"))
						} else {
							_, _ = conn.Write([]byte("-ERR invalid password\r\n"))
						}
					case "PING":
						_, _ = conn.Write([]byte("+PONG\r\n"))
					case "SHUTDOWN":
						if len(args) == 2 && strings.ToUpper(args[1]) == "SAVE" {
							sawShutdown = true
						}
						_ = conn.Close()
						break
					}
				}
			}
			_ = conn.Close()
		}
	}()

	addr := ln.Addr().String()
	if err := PingRedis(addr, "pw123", 2*time.Second); err != nil {
		t.Fatalf("PingRedis: %v", err)
	}
	if err := ShutdownRedis(addr, "pw123", 2*time.Second); err != nil {
		t.Fatalf("ShutdownRedis: %v", err)
	}
	<-done

	if !sawAuth || !sawShutdown {
		t.Fatalf("expected sawAuth=%v sawShutdown=%v", sawAuth, sawShutdown)
	}
}

func TestLogBufferRingAndSince(t *testing.T) {
	lb := NewLogBuffer(3, "")
	lb.Logf("one")
	lb.Logf("two")
	lb.Logf("three")
	lb.Logf("four")

	all := lb.Since(0)
	if len(all) != 3 || all[0].Message != "two" || all[2].Message != "four" {
		t.Fatalf("unexpected ring buffer entries: %+v", all)
	}
	recent := lb.Since(all[1].Seq)
	if len(recent) != 1 || recent[0].Message != "four" {
		t.Fatalf("unexpected Since entries: %+v", recent)
	}
}

func TestValidateSetupParams(t *testing.T) {
	p, err := ValidateSetupParams(SetupParams{
		HTTPPort:      8080,
		BaseURL:       "http://192.168.10.5:8080",
		AdminUsername: "admin_cbt",
		AdminEmail:    "admin@sekolah.sch.id",
		AdminPassword: "StrongPassword123",
	})
	if err != nil {
		t.Fatalf("valid setup params rejected: %v", err)
	}
	if p.BaseURL != "http://192.168.10.5:8080/" {
		t.Fatalf("BaseURL not normalized: %q", p.BaseURL)
	}

	if _, err := ValidateSetupParams(SetupParams{AdminPassword: "short"}); err == nil {
		t.Fatalf("expected error for short admin password")
	}
	if _, err := ValidateSetupParams(SetupParams{HTTPPort: 70000, AdminPassword: "StrongPassword123"}); err == nil {
		t.Fatalf("expected error for out-of-range HTTP port")
	}
	if _, err := ValidateSetupParams(SetupParams{AdminPassword: "StrongPassword123", CFTunnelToken: "bad\ninjection"}); err == nil {
		t.Fatalf("expected error for newline in CF_TUNNEL_TOKEN")
	}
}

func TestManagedProcGracefulStopDoesNotRestart(t *testing.T) {
	lb := NewLogBuffer(50, "")
	var starts atomic.Int32
	mp := newManagedProc("dummy", "127.0.0.1:0", lb, nil, func(ctx context.Context) (*exec.Cmd, error) {
		starts.Add(1)
		return exec.CommandContext(ctx, "sh", "-c", "trap 'exit 0' TERM; sleep 10"), nil
	})
	mp.Start(context.Background())

	deadline := time.Now().Add(2 * time.Second)
	for time.Now().Before(deadline) {
		if mp.Status().State == "running" {
			break
		}
		time.Sleep(20 * time.Millisecond)
	}
	if mp.Status().State != "running" {
		t.Fatalf("expected running, got %+v", mp.Status())
	}

	mp.Stop(func() error {
		mp.mu.Lock()
		c := mp.cmd
		mp.mu.Unlock()
		if c != nil && c.Process != nil {
			return c.Process.Kill()
		}
		return nil
	}, 2*time.Second)

	time.Sleep(150 * time.Millisecond)
	if got := starts.Load(); got != 1 {
		t.Fatalf("expected process to start once (no spurious restart on graceful stop), got %d", got)
	}
	if st := mp.Status(); st.State != "stopped" || st.Restarts != 0 {
		t.Fatalf("unexpected final status: %+v", st)
	}
}
