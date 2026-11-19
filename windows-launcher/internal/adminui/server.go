package adminui

import (
	"context"
	_ "embed"
	"encoding/json"
	"fmt"
	"net"
	"net/http"
	"strconv"
	"strings"
	"time"

	"cbt-mf/windows-launcher/internal/config"
	"cbt-mf/windows-launcher/internal/supervisor"
)

//go:embed ui.html
var uiHTMLTemplate string

// Controller defines the supervisor operations exposed to the localhost Web Control Panel.
type Controller interface {
	Status() supervisor.RuntimeSnapshot
	Logs() *supervisor.LogBuffer
	Setup(ctx context.Context, p supervisor.SetupParams) error
	StartAll(ctx context.Context) error
	StopAll()
	RestartAll(ctx context.Context) error
	BackupDatabase(ctx context.Context) (string, error)
}

// Server serves the strictly localhost-only Web Control Panel.
type Server struct {
	port      int
	csrfToken string
	ctrl      Controller
	handler   http.Handler
	httpSrv   *http.Server
}

// New creates a new localhost-only Control Panel server bound exclusively to 127.0.0.1:<port>.
func New(port int, ctrl Controller) (*Server, error) {
	if port <= 0 {
		port = config.DefaultAdminPort
	}
	tok, err := config.RandomHex(32)
	if err != nil {
		return nil, fmt.Errorf("generate admin CSRF token: %w", err)
	}

	s := &Server{
		port:      port,
		csrfToken: tok,
		ctrl:      ctrl,
	}

	mux := http.NewServeMux()
	mux.HandleFunc("/", s.handleIndex)
	mux.HandleFunc("/api/status", s.handleStatus)
	mux.HandleFunc("/api/logs", s.handleLogs)
	mux.HandleFunc("/api/setup", s.handleSetup)
	mux.HandleFunc("/api/control/start", s.handleStart)
	mux.HandleFunc("/api/control/stop", s.handleStop)
	mux.HandleFunc("/api/control/restart", s.handleRestart)
	mux.HandleFunc("/api/backup", s.handleBackup)

	guard := &Guard{
		Port:      port,
		CSRFToken: tok,
	}
	s.handler = guard.Wrap(mux)
	return s, nil
}

// Handler returns the guarded http.Handler (for testing and serving).
func (s *Server) Handler() http.Handler { return s.handler }

// CSRFToken returns the active CSRF token (intended for tests).
func (s *Server) CSRFToken() string { return s.csrfToken }

// ListenAddr returns the mandatory loopback-only bind address (`127.0.0.1:<port>`).
func (s *Server) ListenAddr() string {
	return fmt.Sprintf("127.0.0.1:%d", s.port)
}

// URL returns the local browser URL for the control panel.
func (s *Server) URL() string {
	return fmt.Sprintf("http://127.0.0.1:%d/", s.port)
}

// Start binds strictly to 127.0.0.1:<port> (never 0.0.0.0) and serves until ctx is cancelled.
func (s *Server) Start(ctx context.Context) error {
	ln, err := net.Listen("tcp4", s.ListenAddr())
	if err != nil {
		return fmt.Errorf("bind control panel on %s: %w", s.ListenAddr(), err)
	}
	s.httpSrv = &http.Server{
		Handler:           s.handler,
		ReadHeaderTimeout: 10 * time.Second,
		IdleTimeout:       60 * time.Second,
	}

	go func() {
		<-ctx.Done()
		shutCtx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
		defer cancel()
		_ = s.httpSrv.Shutdown(shutCtx)
	}()

	err = s.httpSrv.Serve(ln)
	if err == http.ErrServerClosed {
		return nil
	}
	return err
}

func (s *Server) handleIndex(w http.ResponseWriter, r *http.Request) {
	if r.URL.Path != "/" {
		http.NotFound(w, r)
		return
	}
	if r.Method != http.MethodGet && r.Method != http.MethodHead {
		http.Error(w, "Method Not Allowed", http.StatusMethodNotAllowed)
		return
	}
	http.SetCookie(w, &http.Cookie{
		Name:     csrfCookieName,
		Value:    s.csrfToken,
		Path:     "/",
		HttpOnly: true,
		SameSite: http.SameSiteStrictMode,
	})
	w.Header().Set("Content-Type", "text/html; charset=utf-8")
	html := strings.ReplaceAll(uiHTMLTemplate, "__CSRF_TOKEN__", s.csrfToken)
	w.WriteHeader(http.StatusOK)
	if r.Method != http.MethodHead {
		_, _ = w.Write([]byte(html))
	}
}

func (s *Server) handleStatus(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodGet {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "method not allowed"})
		return
	}
	writeJSON(w, http.StatusOK, s.ctrl.Status())
}

func (s *Server) handleLogs(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodGet {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "method not allowed"})
		return
	}
	var after int64
	if raw := r.URL.Query().Get("after"); raw != "" {
		if v, err := strconv.ParseInt(raw, 10, 64); err == nil && v >= 0 {
			after = v
		}
	}
	var entries []supervisor.LogEntry
	if lb := s.ctrl.Logs(); lb != nil {
		entries = lb.Since(after)
	}
	writeJSON(w, http.StatusOK, map[string]any{"entries": entries})
}

func (s *Server) handleSetup(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "method not allowed"})
		return
	}
	r.Body = http.MaxBytesReader(w, r.Body, 1<<20)
	var params supervisor.SetupParams
	if err := json.NewDecoder(r.Body).Decode(&params); err != nil {
		writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "error": "payload JSON tidak valid"})
		return
	}
	if err := s.ctrl.Setup(context.Background(), params); err != nil {
		writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "message": "Setup selesai dan layanan CBT berjalan."})
}

func (s *Server) handleStart(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "method not allowed"})
		return
	}
	if err := s.ctrl.StartAll(context.Background()); err != nil {
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "message": "Semua layanan berhasil dinyalakan."})
}

func (s *Server) handleStop(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "method not allowed"})
		return
	}
	s.ctrl.StopAll()
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "message": "Semua layanan telah dihentikan."})
}

func (s *Server) handleRestart(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "method not allowed"})
		return
	}
	if err := s.ctrl.RestartAll(context.Background()); err != nil {
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "message": "Semua layanan berhasil di-restart."})
}

func (s *Server) handleBackup(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "method not allowed"})
		return
	}
	outPath, err := s.ctrl.BackupDatabase(r.Context())
	if err != nil {
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"ok":      true,
		"path":    outPath,
		"message": "Backup database tersimpan di " + outPath,
	})
}

func writeJSON(w http.ResponseWriter, code int, payload any) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(code)
	_ = json.NewEncoder(w).Encode(payload)
}
