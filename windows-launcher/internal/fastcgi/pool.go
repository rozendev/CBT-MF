package fastcgi

import (
	"bytes"
	"context"
	"errors"
	"fmt"
	"io"
	"net"
	"os"
	"os/exec"
	"path/filepath"
	"strconv"
	"strings"
	"sync"
	"time"

	"cbt-mf/windows-launcher/internal/winos"
)

// WorkerProcess abstracts a spawned FastCGI worker process for testability.
type WorkerProcess interface {
	Addr() string
	Alive() bool
	Kill() error
	Wait() error
}

// WorkerFactory spawns a FastCGI worker bound to addr (e.g. "127.0.0.1:19001").
type WorkerFactory interface {
	Spawn(addr string, maxRequests int) (WorkerProcess, error)
}

// PHPCGIFactory spawns real php-cgi.exe worker processes on loopback ports.
type PHPCGIFactory struct {
	BinaryPath string
	PHPIniPath string
	WorkDir    string
	Env        []string
	LogWriter  io.Writer
	OnStartPID func(pid int)
}

type execWorker struct {
	addr string
	cmd  *exec.Cmd

	mu   sync.Mutex
	done chan struct{}
	err  error
}

type cappedBuffer struct {
	mu  sync.Mutex
	buf bytes.Buffer
	max int
}

func (c *cappedBuffer) Write(p []byte) (int, error) {
	c.mu.Lock()
	defer c.mu.Unlock()
	rem := c.max - c.buf.Len()
	if rem > 0 {
		if len(p) > rem {
			c.buf.Write(p[:rem])
		} else {
			c.buf.Write(p)
		}
	}
	return len(p), nil
}

func (c *cappedBuffer) String() string {
	c.mu.Lock()
	defer c.mu.Unlock()
	return strings.TrimSpace(c.buf.String())
}

func prependPathEnv(env []string, dir string) []string {
	if dir == "" {
		return env
	}
	out := make([]string, 0, len(env)+1)
	found := false
	for _, kv := range env {
		eq := strings.IndexByte(kv, '=')
		if eq > 0 && strings.EqualFold(kv[:eq], "PATH") {
			out = append(out, kv[:eq+1]+dir+string(os.PathListSeparator)+kv[eq+1:])
			found = true
			continue
		}
		out = append(out, kv)
	}
	if !found {
		out = append(out, "PATH="+dir)
	}
	return out
}

func formatExitHint(err error, output string) string {
	var parts []string
	if err != nil {
		msg := err.Error()
		parts = append(parts, msg)
		lower := strings.ToLower(msg)
		if strings.Contains(lower, "c0000135") || strings.Contains(lower, "3221225781") {
			parts = append(parts, "kemungkinan Visual C++ Redistributable 2015-2022 (x64) belum terpasang (vcruntime140.dll tidak ditemukan: https://aka.ms/vs/17/release/vc_redist.x64.exe)")
		}
	}
	if output != "" {
		parts = append(parts, "output="+output)
	}
	if len(parts) == 0 {
		return "no exit detail"
	}
	return strings.Join(parts, "; ")
}

func (f *PHPCGIFactory) Spawn(addr string, maxRequests int) (WorkerProcess, error) {
	args := []string{"-b", addr}
	if f.PHPIniPath != "" {
		args = append(args, "-c", f.PHPIniPath)
	}
	cmd := exec.Command(f.BinaryPath, args...)
	if f.WorkDir != "" {
		cmd.Dir = f.WorkDir
	}
	winos.PrepareChildCmd(cmd)

	env := prependPathEnv(f.Env, filepath.Dir(f.BinaryPath))
	env = append(env, "PHP_FCGI_MAX_REQUESTS="+strconv.Itoa(maxRequests))
	env = append(env, "PHP_FCGI_CHILDREN=0")
	cmd.Env = env

	capture := &cappedBuffer{max: 2048}
	if f.LogWriter != nil {
		mw := io.MultiWriter(f.LogWriter, capture)
		cmd.Stdout = mw
		cmd.Stderr = mw
	} else {
		cmd.Stdout = capture
		cmd.Stderr = capture
	}

	if err := cmd.Start(); err != nil {
		return nil, fmt.Errorf("start php-cgi on %s: %w", addr, err)
	}
	if f.OnStartPID != nil && cmd.Process != nil {
		f.OnStartPID(cmd.Process.Pid)
	}

	w := &execWorker{
		addr: addr,
		cmd:  cmd,
		done: make(chan struct{}),
	}
	go func() {
		err := cmd.Wait()
		w.mu.Lock()
		w.err = err
		w.mu.Unlock()
		close(w.done)
	}()

	if err := waitTCPReady(addr, 5*time.Second, w.done); err != nil {
		_ = w.Kill()
		w.mu.Lock()
		exitErr := w.err
		w.mu.Unlock()
		return nil, fmt.Errorf("php-cgi on %s failed readiness probe: %w (%s)", addr, err, formatExitHint(exitErr, capture.String()))
	}
	return w, nil
}

func (w *execWorker) Addr() string { return w.addr }

func (w *execWorker) Alive() bool {
	select {
	case <-w.done:
		return false
	default:
		return true
	}
}

func (w *execWorker) Kill() error {
	if w.cmd != nil && w.cmd.Process != nil {
		_ = w.cmd.Process.Kill()
	}
	select {
	case <-w.done:
	case <-time.After(3 * time.Second):
	}
	return nil
}

func (w *execWorker) Wait() error {
	<-w.done
	w.mu.Lock()
	defer w.mu.Unlock()
	return w.err
}

func waitTCPReady(addr string, timeout time.Duration, aborted <-chan struct{}) error {
	deadline := time.Now().Add(timeout)
	for time.Now().Before(deadline) {
		select {
		case <-aborted:
			return errors.New("worker exited before accepting connections")
		default:
		}
		conn, err := net.DialTimeout("tcp", addr, 200*time.Millisecond)
		if err == nil {
			_ = conn.Close()
			return nil
		}
		time.Sleep(40 * time.Millisecond)
	}
	return fmt.Errorf("timed out waiting for %s", addr)
}

// PoolConfig configures the health-aware php-cgi FastCGI pool.
type PoolConfig struct {
	BasePort    int
	Workers     int
	MaxRequests int
	DialTimeout time.Duration
	RWTimeout   time.Duration
	Factory     WorkerFactory
	Logger      func(format string, args ...any)
}

type slot struct {
	index    int
	addr     string
	proc     WorkerProcess
	requests int
	restarts int
}

// PoolStats exposes runtime telemetry for the control panel.
type PoolStats struct {
	Workers       int `json:"workers"`
	Healthy       int `json:"healthy"`
	Idle          int `json:"idle"`
	TotalRequests int64 `json:"total_requests"`
	TotalRespawns int64 `json:"total_respawns"`
}

// Pool manages an idle queue of health-checked FastCGI workers with proactive
// auto-respawn before/after PHP_FCGI_MAX_REQUESTS and automatic crash recovery.
type Pool struct {
	cfg     PoolConfig
	idle    chan *slot
	slots   []*slot

	mu            sync.Mutex
	started       bool
	stopped       bool
	totalRequests int64
	totalRespawns int64
}

// NewPool creates a FastCGI worker pool. Call Start() before dispatching requests.
func NewPool(cfg PoolConfig) *Pool {
	if cfg.Workers <= 0 {
		cfg.Workers = 4
	}
	if cfg.BasePort <= 0 {
		cfg.BasePort = 19001
	}
	if cfg.MaxRequests <= 0 {
		cfg.MaxRequests = 500
	}
	if cfg.DialTimeout <= 0 {
		cfg.DialTimeout = 5 * time.Second
	}
	if cfg.RWTimeout <= 0 {
		cfg.RWTimeout = 120 * time.Second
	}
	return &Pool{
		cfg:   cfg,
		idle:  make(chan *slot, cfg.Workers),
		slots: make([]*slot, cfg.Workers),
	}
}

func (p *Pool) logf(format string, args ...any) {
	if p.cfg.Logger != nil {
		p.cfg.Logger(format, args...)
	}
}

// Start spawns all worker slots and queues them as idle.
func (p *Pool) Start() error {
	p.mu.Lock()
	if p.started && !p.stopped {
		p.mu.Unlock()
		return nil
	}
	p.started = true
	p.stopped = false
	p.mu.Unlock()

	var firstErr error
	startedCount := 0
	for i := 0; i < p.cfg.Workers; i++ {
		s := &slot{
			index: i,
			addr:  fmt.Sprintf("127.0.0.1:%d", p.cfg.BasePort+i),
		}
		p.slots[i] = s
		if err := p.respawnSlot(s, false); err != nil {
			p.logf("[php-cgi] worker #%d (%s) gagal start awal: %v", i, s.addr, err)
			if firstErr == nil {
				firstErr = err
			}
		} else {
			startedCount++
		}
		p.idle <- s
	}
	if startedCount == 0 && firstErr != nil {
		return firstErr
	}
	return nil
}

// Stop terminates all worker processes cleanly.
func (p *Pool) Stop() {
	p.mu.Lock()
	if p.stopped {
		p.mu.Unlock()
		return
	}
	p.stopped = true
	p.mu.Unlock()

	for _, s := range p.slots {
		if s != nil && s.proc != nil {
			_ = s.proc.Kill()
		}
	}
}

// Stats returns a snapshot of worker pool health & counters.
func (p *Pool) Stats() PoolStats {
	p.mu.Lock()
	defer p.mu.Unlock()
	healthy := 0
	for _, s := range p.slots {
		if s != nil && s.proc != nil && s.proc.Alive() {
			healthy++
		}
	}
	return PoolStats{
		Workers:       p.cfg.Workers,
		Healthy:       healthy,
		Idle:          len(p.idle),
		TotalRequests: p.totalRequests,
		TotalRespawns: p.totalRespawns,
	}
}

func (p *Pool) isStopped() bool {
	p.mu.Lock()
	defer p.mu.Unlock()
	return p.stopped
}

func (p *Pool) respawnSlot(s *slot, countAsRespawn bool) error {
	if s.proc != nil {
		_ = s.proc.Kill()
		s.proc = nil
	}
	proc, err := p.cfg.Factory.Spawn(s.addr, p.cfg.MaxRequests)
	if err != nil {
		return err
	}
	s.proc = proc
	s.requests = 0
	if countAsRespawn {
		s.restarts++
		p.mu.Lock()
		p.totalRespawns++
		p.mu.Unlock()
	}
	return nil
}

// Do dispatches a FastCGI request to an idle healthy worker.
// It proactively respawns workers approaching PHP_FCGI_MAX_REQUESTS and retries once
// if a dead/stale worker fails before returning a response (preventing 502s).
func (p *Pool) Do(ctx context.Context, req *Request) (*Response, error) {
	if p.isStopped() {
		return nil, errors.New("fastcgi pool stopped")
	}

	// Acquire an idle slot (blocks cleanly when all workers are busy).
	var s *slot
	select {
	case s = <-p.idle:
	case <-ctx.Done():
		return nil, ctx.Err()
	}

	defer func() {
		if !p.isStopped() {
			// Proactive post-request recycle when reaching threshold.
			if s.proc == nil || !s.proc.Alive() || s.requests >= p.cfg.MaxRequests {
				if err := p.respawnSlot(s, true); err != nil {
					p.logf("[php-cgi] worker #%d respawn pasca-request gagal: %v", s.index, err)
				}
			}
		}
		p.idle <- s
	}()

	// Proactive pre-request health & threshold check (respawn BEFORE hitting PHP_FCGI_MAX_REQUESTS).
	needRespawn := s.proc == nil || !s.proc.Alive() || (p.cfg.MaxRequests > 1 && s.requests >= p.cfg.MaxRequests-1)
	if needRespawn {
		if err := p.respawnSlot(s, s.proc != nil || s.requests > 0); err != nil {
			return nil, fmt.Errorf("respawn worker #%d: %w", s.index, err)
		}
	}

	resp, err := Do(ctx, s.addr, req, p.cfg.DialTimeout, p.cfg.RWTimeout)
	if err != nil {
		// If dial failed (worker died right before we connected), respawn once and retry.
		var te *TransportError
		if errors.As(err, &te) && te.Op == "dial" && !p.isStopped() {
			p.logf("[php-cgi] worker #%d (%s) tidak merespons dial, respawn & retry", s.index, s.addr)
			if rerr := p.respawnSlot(s, true); rerr == nil {
				resp, err = Do(ctx, s.addr, req, p.cfg.DialTimeout, p.cfg.RWTimeout)
			}
		}
		if err != nil {
			// Mark dead so defer recycles this slot.
			if s.proc != nil {
				_ = s.proc.Kill()
				s.proc = nil
			}
			return nil, err
		}
	}

	s.requests++
	p.mu.Lock()
	p.totalRequests++
	p.mu.Unlock()
	return resp, nil
}
