package supervisor

import (
	"context"
	"errors"
	"fmt"
	"net"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"sync"
	"time"

	"cbt-mf/windows-launcher/internal/config"
	"cbt-mf/windows-launcher/internal/fastcgi"
	"cbt-mf/windows-launcher/internal/proxy"
	"cbt-mf/windows-launcher/internal/scheduler"
	"cbt-mf/windows-launcher/internal/winos"
)

// ServiceStatus describes the live status of a supervised process/component.
type ServiceStatus struct {
	Name      string    `json:"name"`
	State     string    `json:"state"` // stopped | starting | running | error | disabled
	PID       int       `json:"pid,omitempty"`
	Endpoint  string    `json:"endpoint,omitempty"`
	Restarts  int       `json:"restarts"`
	LastError string    `json:"last_error,omitempty"`
	UpdatedAt time.Time `json:"updated_at"`
}

// RuntimeSnapshot is returned by the localhost control panel status API.
type RuntimeSnapshot struct {
	Configured bool                  `json:"configured"`
	Running    bool                  `json:"running"`
	BaseURL    string                `json:"base_url,omitempty"`
	HTTPPort   int                   `json:"http_port"`
	AdminPort  int                   `json:"admin_port"`
	Services   []ServiceStatus       `json:"services"`
	Pool       fastcgi.PoolStats     `json:"pool"`
	Jobs       []scheduler.JobStatus `json:"jobs"`
}

type managedProc struct {
	name     string
	endpoint string
	buildCmd func(ctx context.Context) (*exec.Cmd, error)
	onStart  func(pid int)
	logs     *LogBuffer

	mu        sync.Mutex
	cmd       *exec.Cmd
	state     string
	pid       int
	restarts  int
	lastError string
	updatedAt time.Time
	stopping  bool

	cancel context.CancelFunc
	wg     sync.WaitGroup
}

func newManagedProc(name, endpoint string, logs *LogBuffer, onStart func(pid int), buildCmd func(context.Context) (*exec.Cmd, error)) *managedProc {
	return &managedProc{
		name:      name,
		endpoint:  endpoint,
		buildCmd:  buildCmd,
		onStart:   onStart,
		logs:      logs,
		state:     "stopped",
		updatedAt: time.Now(),
	}
}

func (p *managedProc) Start(parent context.Context) {
	p.mu.Lock()
	if p.state == "running" || p.state == "starting" {
		p.mu.Unlock()
		return
	}
	ctx, cancel := context.WithCancel(parent)
	p.cancel = cancel
	p.stopping = false
	p.state = "starting"
	p.updatedAt = time.Now()
	p.mu.Unlock()

	p.wg.Add(1)
	go p.supervise(ctx)
}

func (p *managedProc) isStopping() bool {
	p.mu.Lock()
	defer p.mu.Unlock()
	return p.stopping
}

func (p *managedProc) supervise(ctx context.Context) {
	defer p.wg.Done()
	backoff := time.Second

	for {
		if ctx.Err() != nil || p.isStopping() {
			p.setState("stopped", 0, "")
			return
		}

		cmd, err := p.buildCmd(ctx)
		if err != nil {
			p.setState("error", 0, err.Error())
			p.logs.Logf("[%s] gagal membangun perintah: %v", p.name, err)
			return
		}
		winos.PrepareChildCmd(cmd)
		lw := p.logs.LineWriter(p.name)
		cmd.Stdout = lw
		cmd.Stderr = lw

		startTime := time.Now()
		if err := cmd.Start(); err != nil {
			p.setState("error", 0, err.Error())
			p.logs.Logf("[%s] gagal start: %v", p.name, err)
		} else {
			pid := 0
			if cmd.Process != nil {
				pid = cmd.Process.Pid
			}
			if p.onStart != nil && pid > 0 {
				p.onStart(pid)
			}
			p.mu.Lock()
			p.cmd = cmd
			p.state = "running"
			p.pid = pid
			p.lastError = ""
			p.updatedAt = time.Now()
			p.mu.Unlock()
			p.logs.Logf("[%s] berjalan (pid=%d, endpoint=%s)", p.name, pid, p.endpoint)

			waitErr := cmd.Wait()
			p.mu.Lock()
			p.cmd = nil
			p.pid = 0
			stopping := p.stopping
			p.mu.Unlock()

			if ctx.Err() != nil || stopping {
				p.setState("stopped", 0, "")
				return
			}
			errMsg := "exited unexpectedly"
			if waitErr != nil {
				errMsg = waitErr.Error()
			}
			p.mu.Lock()
			p.restarts++
			p.state = "error"
			p.lastError = errMsg
			p.updatedAt = time.Now()
			p.mu.Unlock()
			p.logs.Logf("[%s] berhenti tak terduga (%s), restart dalam %s", p.name, errMsg, backoff)

			// Reset backoff if the process stayed healthy for at least 30s.
			if time.Since(startTime) > 30*time.Second {
				backoff = time.Second
			}
		}

		timer := time.NewTimer(backoff)
		select {
		case <-ctx.Done():
			timer.Stop()
			p.setState("stopped", 0, "")
			return
		case <-timer.C:
		}
		backoff *= 2
		if backoff > 15*time.Second {
			backoff = 15 * time.Second
		}
	}
}

func (p *managedProc) setState(state string, pid int, errMsg string) {
	p.mu.Lock()
	p.state = state
	p.pid = pid
	p.lastError = errMsg
	p.updatedAt = time.Now()
	p.mu.Unlock()
}

func (p *managedProc) Stop(graceful func() error, waitTimeout time.Duration) {
	p.mu.Lock()
	cancel := p.cancel
	cmd := p.cmd
	p.cancel = nil
	p.stopping = true
	p.mu.Unlock()

	if cancel != nil {
		// Run graceful hook BEFORE cancelling exec.CommandContext (which sends SIGKILL on cancel).
		if graceful != nil && cmd != nil {
			if err := graceful(); err != nil {
				p.logs.Logf("[%s] graceful shutdown gagal (%v), lanjut force stop", p.name, err)
			}
		}

		// Wait briefly for clean exit before cancelling context.
		done := make(chan struct{})
		go func() {
			p.wg.Wait()
			close(done)
		}()

		if graceful != nil {
			select {
			case <-done:
				cancel()
				return
			case <-time.After(waitTimeout):
			}
		}

		cancel()
		select {
		case <-done:
		case <-time.After(5 * time.Second):
			p.mu.Lock()
			c := p.cmd
			p.mu.Unlock()
			if c != nil && c.Process != nil {
				_ = c.Process.Kill()
			}
			<-done
		}
	}
	p.setState("stopped", 0, "")
}

func (p *managedProc) Status() ServiceStatus {
	p.mu.Lock()
	defer p.mu.Unlock()
	return ServiceStatus{
		Name:      p.name,
		State:     p.state,
		PID:       p.pid,
		Endpoint:  p.endpoint,
		Restarts:  p.restarts,
		LastError: p.lastError,
		UpdatedAt: p.updatedAt,
	}
}

// Manager orchestrates the entire portable CBT Windows stack.
type Manager struct {
	rootDir    string
	srcDir     string
	runtimeDir string
	dataDir    string
	adminPort  int

	logs *LogBuffer
	job  *winos.JobObject

	opMu sync.Mutex // serializes StartAll / StopAll / RestartAll / Setup

	mu         sync.RWMutex
	cfg        *config.EnvConfig
	running    bool
	runCancel  context.CancelFunc
	mysqld     *managedProc
	redis      *managedProc
	ws         *managedProc
	cloudflared *managedProc
	pool       *fastcgi.Pool
	sched      *scheduler.Scheduler
	httpSrv    *http.Server
	proxyState string
	proxyErr   string
}

// NewManager initializes the supervisor for the given portable installation root.
func NewManager(rootDir string, adminPort int) (*Manager, error) {
	absRoot, err := filepath.Abs(rootDir)
	if err != nil {
		return nil, err
	}
	if adminPort <= 0 {
		adminPort = config.DefaultAdminPort
	}
	dataDir := filepath.Join(absRoot, "data")
	logs := NewLogBuffer(600, filepath.Join(dataDir, "logs", "launcher.log"))

	job, err := winos.NewJobObject()
	if err != nil {
		logs.Logf("[winos] peringatan Job Object gagal dibuat: %v", err)
	}

	m := &Manager{
		rootDir:    absRoot,
		srcDir:     filepath.Join(absRoot, "src"),
		runtimeDir: filepath.Join(absRoot, "runtime"),
		dataDir:    dataDir,
		adminPort:  adminPort,
		logs:       logs,
		job:        job,
		proxyState: "stopped",
	}

	if cfg, err := config.LoadEnvFile(filepath.Join(dataDir, ".env")); err == nil {
		m.cfg = cfg
		if cfg.AdminPort > 0 && adminPort == config.DefaultAdminPort {
			m.adminPort = cfg.AdminPort
		}
	}
	return m, nil
}

func (m *Manager) Logs() *LogBuffer { return m.logs }
func (m *Manager) DataDir() string  { return m.dataDir }
func (m *Manager) RootDir() string  { return m.rootDir }

func (m *Manager) Config() *config.EnvConfig {
	m.mu.RLock()
	defer m.mu.RUnlock()
	return m.cfg
}

func (m *Manager) setConfig(cfg *config.EnvConfig) {
	m.mu.Lock()
	m.cfg = cfg
	m.mu.Unlock()
}

// IsConfigured reports whether data/.env exists with INSTALLER_LOCKED=true.
func (m *Manager) IsConfigured() bool {
	cfg, err := config.LoadEnvFile(filepath.Join(m.dataDir, ".env"))
	if err != nil {
		return false
	}
	return cfg.InstallerLocked
}

func (m *Manager) assignJob(pid int) {
	if m.job != nil && pid > 0 {
		if err := m.job.Assign(pid); err != nil {
			m.logs.Logf("[winos] gagal assign pid %d ke Job Object: %v", pid, err)
		}
	}
}

func (m *Manager) findRuntimeBin(subDir string, names ...string) string {
	candidates := []string{
		filepath.Join(m.runtimeDir, subDir, "bin"),
		filepath.Join(m.runtimeDir, subDir),
	}
	for _, dir := range candidates {
		for _, n := range names {
			p := filepath.Join(dir, n)
			if info, err := os.Stat(p); err == nil && !info.IsDir() {
				return p
			}
		}
	}
	return ""
}

// StartAll loads data/.env, prepares junctions/configs, and boots every runtime service.
func (m *Manager) StartAll(parent context.Context) error {
	m.opMu.Lock()
	defer m.opMu.Unlock()

	m.mu.RLock()
	already := m.running
	m.mu.RUnlock()
	if already {
		return nil
	}

	cfg, err := config.LoadEnvFile(filepath.Join(m.dataDir, ".env"))
	if err != nil {
		return fmt.Errorf("gagal membaca data/.env: %w", err)
	}
	if !cfg.InstallerLocked {
		return errors.New("INSTALLER_LOCKED belum aktif; selesaikan Setup Wizard terlebih dahulu")
	}
	m.setConfig(cfg)

	if err := m.ensureDataLayout(); err != nil {
		return err
	}
	if err := m.writeRuntimeConfigs(cfg); err != nil {
		return err
	}

	if err := m.startDataStores(parent, cfg); err != nil {
		m.stopAllLocked()
		return err
	}
	if err := m.startAppServices(parent, cfg); err != nil {
		m.stopAllLocked()
		return err
	}
	return nil
}

func (m *Manager) startDataStores(parent context.Context, cfg *config.EnvConfig) error {
	runCtx, cancel := context.WithCancel(parent)
	m.mu.Lock()
	if m.runCancel != nil {
		m.runCancel()
	}
	m.runCancel = cancel
	m.mu.Unlock()

	mysqldBin := m.findRuntimeBin("mariadb", "mariadbd.exe", "mysqld.exe")
	if mysqldBin == "" {
		return errors.New("binary mysqld.exe / mariadbd.exe tidak ditemukan di runtime/mariadb/bin")
	}
	redisBin := m.findRuntimeBin("redis", "redis-server.exe")
	if redisBin == "" {
		return errors.New("binary redis-server.exe tidak ditemukan di runtime/redis")
	}

	myIniPath := filepath.Join(m.dataDir, "my.ini")

	dbAddr := fmt.Sprintf("%s:%d", cfg.DBHost, cfg.DBPort)
	redisAddr := fmt.Sprintf("%s:%d", cfg.RedisHost, cfg.RedisPort)

	mysqld := newManagedProc("mariadb", dbAddr, m.logs, m.assignJob, func(ctx context.Context) (*exec.Cmd, error) {
		return exec.CommandContext(ctx, mysqldBin, "--defaults-file="+myIniPath), nil
	})
	// CRITICAL:
	// 1. Pass ONLY relative "redis.conf" with cmd.Dir = m.dataDir because MSYS2
	//    redis-server.exe treats Windows drive paths ("C:\...") as relative POSIX paths.
	// 2. NEVER pass --requirepass on CLI; password lives strictly inside data/redis.conf.
	redis := newManagedProc("redis", redisAddr, m.logs, m.assignJob, func(ctx context.Context) (*exec.Cmd, error) {
		cmd := exec.CommandContext(ctx, redisBin, "redis.conf")
		cmd.Dir = m.dataDir
		return cmd, nil
	})

	m.mu.Lock()
	m.mysqld = mysqld
	m.redis = redis
	m.mu.Unlock()

	mysqld.Start(runCtx)
	redis.Start(runCtx)

	m.logs.Logf("[supervisor] menunggu MariaDB (%s) & Redis (%s) siap...", dbAddr, redisAddr)
	if err := waitForTCP(runCtx, dbAddr, 25*time.Second); err != nil {
		return fmt.Errorf("MariaDB tidak siap di %s: %w", dbAddr, err)
	}
	if err := waitForRedis(runCtx, redisAddr, cfg.RedisPassword, 15*time.Second); err != nil {
		return fmt.Errorf("Redis tidak siap di %s: %w", redisAddr, err)
	}
	return nil
}

func (m *Manager) startAppServices(parent context.Context, cfg *config.EnvConfig) error {
	m.mu.RLock()
	runCtx := parent
	m.mu.RUnlock()

	phpCGIBin := m.findRuntimeBin("php", "php-cgi.exe")
	if phpCGIBin == "" {
		return errors.New("binary php-cgi.exe tidak ditemukan di runtime/php")
	}
	phpBin := m.findRuntimeBin("php", "php.exe")
	if phpBin == "" {
		return errors.New("binary php.exe tidak ditemukan di runtime/php")
	}

	phpIniPath := filepath.Join(m.dataDir, "php.ini")
	childEnv := config.ChildEnv(os.Environ(), m.dataDir, cfg, nil)

	pool := fastcgi.NewPool(fastcgi.PoolConfig{
		BasePort:    cfg.FCGIBasePort,
		Workers:     cfg.FCGIWorkers,
		MaxRequests: cfg.FCGIMaxReqs,
		Factory: &fastcgi.PHPCGIFactory{
			BinaryPath: phpCGIBin,
			PHPIniPath: phpIniPath,
			WorkDir:    filepath.Join(m.srcDir, "public"),
			Env:        childEnv,
			LogWriter:  m.logs.LineWriter("php-cgi"),
			OnStartPID: m.assignJob,
		},
		Logger: m.logs.Logf,
	})
	if err := pool.Start(); err != nil {
		return fmt.Errorf("gagal menjalankan php-cgi pool: %w", err)
	}

	wsAddr := fmt.Sprintf("127.0.0.1:%d", cfg.WSPort)
	wsScript := filepath.Join(m.dataDir, "runtime-scripts", "ws-serve.php")
	ws := newManagedProc("websocket", wsAddr, m.logs, m.assignJob, func(ctx context.Context) (*exec.Cmd, error) {
		cmd := exec.CommandContext(ctx, phpBin, "-c", phpIniPath, "-d", "display_errors=stderr", "-d", "memory_limit=256M", wsScript)
		cmd.Dir = m.srcDir
		cmd.Env = childEnv
		return cmd, nil
	})
	ws.Start(runCtx)

	var cf *managedProc
	if cfg.CFTunnelToken != "" {
		cfBin := m.findRuntimeBin("cloudflared", "cloudflared.exe")
		if cfBin != "" {
			cf = newManagedProc("cloudflared", "cloudflare-tunnel", m.logs, m.assignJob, func(ctx context.Context) (*exec.Cmd, error) {
				cmd := exec.CommandContext(ctx, cfBin, "tunnel", "--no-autoupdate", "run")
				// Pass token via environment variable rather than CLI args.
				cmd.Env = append(os.Environ(), "TUNNEL_TOKEN="+cfg.CFTunnelToken)
				return cmd, nil
			})
			cf.Start(runCtx)
		} else {
			m.logs.Logf("[cloudflared] CF_TUNNEL_TOKEN terisi tetapi runtime/cloudflared/cloudflared.exe tidak ditemukan")
		}
	}

	sched := scheduler.New(scheduler.DefaultCBTJobs(func(ctx context.Context, extraPHP []string, sparkArgs ...string) error {
		return m.runSpark(ctx, cfg, extraPHP, sparkArgs...)
	}), m.logs.Logf)
	sched.Start(runCtx)

	proxyHandler, err := proxy.New(proxy.Config{
		PublicDir:     filepath.Join(m.srcDir, "public"),
		WritableDir:   filepath.Join(m.dataDir, "writable"),
		ErrorsDir:     filepath.Join(m.dataDir, "errors"),
		IntruderToken: cfg.IntruderToken,
		WSUpstream:    "http://" + wsAddr,
		FastCGI:       pool,
		Logger:        m.logs.Logf,
	})
	if err != nil {
		sched.Stop()
		ws.Stop(nil, 2*time.Second)
		pool.Stop()
		return fmt.Errorf("gagal inisialisasi HTTP proxy: %w", err)
	}

	listenAddr := fmt.Sprintf("0.0.0.0:%d", cfg.HTTPPort)
	ln, err := net.Listen("tcp", listenAddr)
	if err != nil {
		sched.Stop()
		ws.Stop(nil, 2*time.Second)
		pool.Stop()
		return fmt.Errorf("port HTTP %d sudah digunakan (%v)", cfg.HTTPPort, err)
	}

	httpSrv := &http.Server{
		Handler:           proxyHandler,
		ReadHeaderTimeout: 15 * time.Second,
		IdleTimeout:       120 * time.Second,
	}

	m.mu.Lock()
	m.pool = pool
	m.ws = ws
	m.cloudflared = cf
	m.sched = sched
	m.httpSrv = httpSrv
	m.proxyState = "running"
	m.proxyErr = ""
	m.running = true
	m.mu.Unlock()

	m.logs.Logf("[proxy] CBT HTTP/FastCGI/WS Proxy mendengarkan di http://0.0.0.0:%d", cfg.HTTPPort)
	go func() {
		if err := httpSrv.Serve(ln); err != nil && !errors.Is(err, http.ErrServerClosed) {
			m.mu.Lock()
			m.proxyState = "error"
			m.proxyErr = err.Error()
			m.mu.Unlock()
			m.logs.Logf("[proxy] server berhenti dengan error: %v", err)
		}
	}()
	return nil
}

// StopAll gracefully shuts down HTTP proxy, scheduler, websocket, cloudflared, php-cgi pool,
// Redis (SHUTDOWN SAVE), and MariaDB (SHUTDOWN).
func (m *Manager) StopAll() {
	m.opMu.Lock()
	defer m.opMu.Unlock()
	m.stopAllLocked()
}

func (m *Manager) stopAllLocked() {
	m.mu.Lock()
	httpSrv := m.httpSrv
	sched := m.sched
	ws := m.ws
	cf := m.cloudflared
	pool := m.pool
	redis := m.redis
	mysqld := m.mysqld
	cfg := m.cfg
	runCancel := m.runCancel

	m.httpSrv = nil
	m.sched = nil
	m.ws = nil
	m.cloudflared = nil
	m.pool = nil
	m.redis = nil
	m.mysqld = nil
	m.runCancel = nil
	m.proxyState = "stopped"
	m.running = false
	m.mu.Unlock()

	m.logs.Logf("[supervisor] menghentikan layanan CBT secara tertib...")

	if httpSrv != nil {
		ctx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
		_ = httpSrv.Shutdown(ctx)
		cancel()
	}
	if sched != nil {
		sched.Stop()
	}
	if cf != nil {
		cf.Stop(nil, 2*time.Second)
	}
	if ws != nil {
		ws.Stop(nil, 3*time.Second)
	}
	if pool != nil {
		pool.Stop()
	}

	if redis != nil {
		var graceful func() error
		if cfg != nil {
			addr := fmt.Sprintf("%s:%d", cfg.RedisHost, cfg.RedisPort)
			pw := cfg.RedisPassword
			graceful = func() error {
				m.logs.Logf("[redis] mengirim SHUTDOWN SAVE...")
				return ShutdownRedis(addr, pw, 5*time.Second)
			}
		}
		redis.Stop(graceful, 6*time.Second)
	}

	if mysqld != nil {
		var graceful func() error
		if cfg != nil {
			adminBin := m.findRuntimeBin("mariadb", "mariadb-admin.exe", "mysqladmin.exe")
			if adminBin != "" {
				host, port, rootPass := cfg.DBHost, cfg.DBPort, cfg.DBRootPass
				graceful = func() error {
					m.logs.Logf("[mariadb] mengirim SHUTDOWN...")
					return ShutdownMariaDB(context.Background(), adminBin, host, port, rootPass)
				}
			}
		}
		mysqld.Stop(graceful, 10*time.Second)
	}

	if runCancel != nil {
		runCancel()
	}
	m.logs.Logf("[supervisor] semua layanan dihentikan.")
}

// RestartAll performs a clean StopAll followed by StartAll.
func (m *Manager) RestartAll(ctx context.Context) error {
	m.StopAll()
	return m.StartAll(ctx)
}

// Close releases all child processes, Job Object, and log file handle.
func (m *Manager) Close() {
	m.StopAll()
	if m.job != nil {
		_ = m.job.Close()
	}
	m.logs.Close()
}

// Status builds a live snapshot for the Web Control Panel.
func (m *Manager) Status() RuntimeSnapshot {
	m.mu.RLock()
	cfg := m.cfg
	running := m.running
	proxyState := m.proxyState
	proxyErr := m.proxyErr
	mysqld := m.mysqld
	redis := m.redis
	ws := m.ws
	cf := m.cloudflared
	pool := m.pool
	sched := m.sched
	m.mu.RUnlock()

	snap := RuntimeSnapshot{
		Configured: m.IsConfigured(),
		Running:    running,
		AdminPort:  m.adminPort,
		HTTPPort:   config.DefaultHTTPPort,
	}
	if cfg != nil {
		snap.BaseURL = cfg.BaseURL
		snap.HTTPPort = cfg.HTTPPort
	}

	services := []ServiceStatus{
		{
			Name:      "http-proxy",
			State:     proxyState,
			Endpoint:  fmt.Sprintf("0.0.0.0:%d", snap.HTTPPort),
			LastError: proxyErr,
			UpdatedAt: time.Now(),
		},
	}
	if mysqld != nil {
		services = append(services, mysqld.Status())
	} else {
		services = append(services, ServiceStatus{Name: "mariadb", State: "stopped", Endpoint: fmt.Sprintf("127.0.0.1:%d", config.DefaultDBPort)})
	}
	if redis != nil {
		services = append(services, redis.Status())
	} else {
		services = append(services, ServiceStatus{Name: "redis", State: "stopped", Endpoint: fmt.Sprintf("127.0.0.1:%d", config.DefaultRedisPort)})
	}
	if pool != nil {
		st := pool.Stats()
		snap.Pool = st
		pState := "stopped"
		if st.Healthy > 0 {
			pState = "running"
		}
		services = append(services, ServiceStatus{
			Name:     "php-cgi-pool",
			State:    pState,
			Endpoint: fmt.Sprintf("%d/%d healthy", st.Healthy, st.Workers),
		})
	} else {
		services = append(services, ServiceStatus{Name: "php-cgi-pool", State: "stopped"})
	}
	if ws != nil {
		services = append(services, ws.Status())
	} else {
		services = append(services, ServiceStatus{Name: "websocket", State: "stopped", Endpoint: fmt.Sprintf("127.0.0.1:%d", config.DefaultWSPort)})
	}
	if cf != nil {
		services = append(services, cf.Status())
	} else {
		state := "disabled"
		if cfg != nil && cfg.CFTunnelToken != "" {
			state = "stopped"
		}
		services = append(services, ServiceStatus{Name: "cloudflared", State: state})
	}
	snap.Services = services

	if sched != nil {
		snap.Jobs = sched.Status()
	}
	return snap
}

func (m *Manager) runSpark(ctx context.Context, cfg *config.EnvConfig, extraPHPArgs []string, sparkArgs ...string) error {
	phpBin := m.findRuntimeBin("php", "php.exe", "php")
	if phpBin == "" {
		return errors.New("php.exe tidak ditemukan")
	}
	args := []string{"-c", filepath.Join(m.dataDir, "php.ini")}
	args = append(args, extraPHPArgs...)
	args = append(args, filepath.Join(m.srcDir, "spark"))
	args = append(args, sparkArgs...)

	cmd := exec.CommandContext(ctx, phpBin, args...)
	cmd.Dir = m.srcDir
	winos.PrepareChildCmd(cmd)
	cmd.Env = config.ChildEnv(os.Environ(), m.dataDir, cfg, nil)

	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("spark %s: %w (%s)", strings.Join(sparkArgs, " "), err, strings.TrimSpace(string(out)))
	}
	return nil
}

func waitForTCP(ctx context.Context, addr string, timeout time.Duration) error {
	deadline := time.Now().Add(timeout)
	for time.Now().Before(deadline) {
		if ctx.Err() != nil {
			return ctx.Err()
		}
		conn, err := net.DialTimeout("tcp", addr, 300*time.Millisecond)
		if err == nil {
			_ = conn.Close()
			return nil
		}
		time.Sleep(150 * time.Millisecond)
	}
	return fmt.Errorf("timeout menunggu TCP %s", addr)
}

func waitForRedis(ctx context.Context, addr, password string, timeout time.Duration) error {
	deadline := time.Now().Add(timeout)
	for time.Now().Before(deadline) {
		if ctx.Err() != nil {
			return ctx.Err()
		}
		if err := PingRedis(addr, password, 500*time.Millisecond); err == nil {
			return nil
		}
		time.Sleep(150 * time.Millisecond)
	}
	return fmt.Errorf("timeout menunggu Redis PONG di %s", addr)
}
