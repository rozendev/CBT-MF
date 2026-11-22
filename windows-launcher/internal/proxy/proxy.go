package proxy

import (
	"bytes"
	"context"
	"errors"
	"fmt"
	"io"
	"mime"
	"net"
	"net/http"
	"net/http/httputil"
	"net/url"
	"os"
	"path"
	"path/filepath"
	"strconv"
	"strings"
	"time"

	"cbt-mf/windows-launcher/internal/fastcgi"
)

const (
	// MaxBodyBytes mirrors `client_max_body_size 50M;` in docker/nginx/default.conf.
	MaxBodyBytes = 50 * 1024 * 1024

	globalCSP  = "default-src 'self'; base-uri 'self'; script-src 'self' https://code.jquery.com https://cdn.jsdelivr.net https://static.cloudflareinsights.com 'unsafe-inline' 'unsafe-eval'; style-src 'self' https://fonts.googleapis.com https://cdn.jsdelivr.net 'unsafe-inline'; font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net; img-src 'self' data:; connect-src 'self' https://static.cloudflareinsights.com; frame-ancestors 'self'; form-action 'self'; object-src 'self';"
	svgCSP     = "default-src 'none'; sandbox;"
	serverSoft = "cbt-windows-proxy/1.0 (nginx-compat)"
)

var cachedAssetExts = map[string]bool{
	".ico":   true,
	".css":   true,
	".js":    true,
	".gif":   true,
	".jpeg":  true,
	".jpg":   true,
	".png":   true,
	".webp":  true,
	".woff":  true,
	".ttf":   true,
	".otf":   true,
	".woff2": true,
	".eot":   true,
}

// FastCGIDoer abstracts the FastCGI pool for testing and runtime execution.
type FastCGIDoer interface {
	Do(ctx context.Context, req *fastcgi.Request) (*fastcgi.Response, error)
}

// Config configures the CBT Go HTTP + FastCGI + WebSocket Reverse Proxy.
type Config struct {
	PublicDir     string
	WritableDir   string
	ErrorsDir     string
	IntruderToken string
	WSUpstream    string // e.g. "http://127.0.0.1:18060"
	FastCGI       FastCGIDoer
	MaxBodyBytes  int64
	Logger        func(format string, args ...any)
}

// Server implements nginx-equivalent HTTP/FastCGI/WebSocket reverse proxy behavior.
type Server struct {
	cfg     Config
	wsProxy *httputil.ReverseProxy
	handler http.Handler
}

// New constructs a proxy Server with gzip middleware and WebSocket reverse proxy.
func New(cfg Config) (*Server, error) {
	if cfg.PublicDir == "" {
		return nil, errors.New("proxy PublicDir is required")
	}
	absPub, err := filepath.Abs(cfg.PublicDir)
	if err != nil {
		return nil, fmt.Errorf("abs PublicDir: %w", err)
	}
	cfg.PublicDir = absPub
	if cfg.MaxBodyBytes <= 0 {
		cfg.MaxBodyBytes = MaxBodyBytes
	}
	if cfg.WSUpstream == "" {
		cfg.WSUpstream = "http://127.0.0.1:18060"
	}

	wsURL, err := url.Parse(cfg.WSUpstream)
	if err != nil {
		return nil, fmt.Errorf("invalid WSUpstream %q: %w", cfg.WSUpstream, err)
	}

	s := &Server{cfg: cfg}
	s.wsProxy = &httputil.ReverseProxy{
		Rewrite: func(pr *httputil.ProxyRequest) {
			pr.SetURL(wsURL)
			pr.Out.Host = pr.In.Host
			clientIP := extractRemoteIP(pr.In.RemoteAddr)
			pr.Out.Header.Set("X-Real-IP", clientIP)
			pr.SetXForwarded()
			if pr.In.TLS != nil || strings.EqualFold(pr.In.Header.Get("X-Forwarded-Proto"), "https") {
				pr.Out.Header.Set("X-Forwarded-Proto", "https")
			} else {
				pr.Out.Header.Set("X-Forwarded-Proto", "http")
			}
		},
		Transport: &http.Transport{
			Proxy:                 nil,
			DialContext:           (&net.Dialer{Timeout: 10 * time.Second, KeepAlive: 30 * time.Second}).DialContext,
			ResponseHeaderTimeout: 30 * time.Second,
			IdleConnTimeout:       90 * time.Second,
		},
		ErrorHandler: func(w http.ResponseWriter, r *http.Request, err error) {
			// Never log r.URL.RawQuery for /ws (contains bearer WS tokens).
			s.logf("[ws-proxy] upstream error: %v", err)
			w.WriteHeader(http.StatusBadGateway)
		},
	}

	s.handler = gzipMiddleware(http.HandlerFunc(s.route))
	return s, nil
}

func (s *Server) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	s.handler.ServeHTTP(w, r)
}

func (s *Server) logf(format string, args ...any) {
	if s.cfg.Logger != nil {
		s.cfg.Logger(format, args...)
	}
}

func (s *Server) hasMaintenanceFlag(name string) bool {
	if s.cfg.WritableDir == "" {
		return false
	}
	info, err := os.Stat(filepath.Join(s.cfg.WritableDir, name))
	return err == nil && !info.IsDir()
}

func (s *Server) hasDepsMaintenance() bool   { return s.hasMaintenanceFlag(".maintenance_deps") }
func (s *Server) hasManualMaintenance() bool { return s.hasMaintenanceFlag(".maintenance_manual") }

func applyGlobalSecurityHeaders(h http.Header) {
	h.Set("X-Frame-Options", "SAMEORIGIN")
	h.Set("X-Content-Type-Options", "nosniff")
	h.Set("Referrer-Policy", "strict-origin-when-cross-origin")
	h.Set("Permissions-Policy", "camera=(), microphone=(), geolocation=()")
	h.Set("Strict-Transport-Security", "max-age=31536000; includeSubDomains")
	h.Set("Content-Security-Policy", globalCSP)
}

func applyStaticSecurityHeaders(h http.Header) {
	h.Set("X-Frame-Options", "SAMEORIGIN")
	h.Set("X-Content-Type-Options", "nosniff")
	h.Set("Referrer-Policy", "strict-origin-when-cross-origin")
}

func (s *Server) route(w http.ResponseWriter, r *http.Request) {
	// 0. Enforce 50 MB upload cap upfront.
	if r.ContentLength > s.cfg.MaxBodyBytes {
		applyGlobalSecurityHeaders(w.Header())
		http.Error(w, "Request Entity Too Large", http.StatusRequestEntityTooLarge)
		return
	}
	if r.Body != nil {
		r.Body = http.MaxBytesReader(w, r.Body, s.cfg.MaxBodyBytes)
	}

	rawPath := r.URL.Path
	if rawPath == "" {
		rawPath = "/"
	}

	// Reject null bytes or backslashes in path.
	if strings.ContainsAny(rawPath, "\x00\\") {
		s.serveErrorPage(w, r, http.StatusForbidden)
		return
	}

	// Check raw uncleaned path for path traversal or hidden dotfile segments before cleaning.
	cleanPath := path.Clean(rawPath)
	if !strings.HasPrefix(cleanPath, "/") {
		cleanPath = "/" + cleanPath
	}
	// Preserve trailing slash distinction for directory/prefix checks when needed.
	if strings.HasSuffix(rawPath, "/") && cleanPath != "/" {
		cleanPath += "/"
	}

	// 1. Exact match: /maintenance-check.php — exempt from maintenance gate.
	if cleanPath == "/maintenance-check.php" {
		s.serveDirectPHP(w, r, "/maintenance-check.php")
		return
	}

	// 2. Exact match: /kiosk-heartbeat.php — exempt from maintenance gate (location ~ \.php$).
	if cleanPath == "/kiosk-heartbeat.php" {
		s.serveDirectPHP(w, r, "/kiosk-heartbeat.php")
		return
	}

	// 3. Exact match: /.well-known/SEBClientSettings.seb — allowed BEFORE dotfile block,
	//    subject to both .maintenance_deps and .maintenance_manual.
	if cleanPath == "/.well-known/SEBClientSettings.seb" {
		if s.hasDepsMaintenance() || s.hasManualMaintenance() {
			s.serveErrorPage(w, r, http.StatusServiceUnavailable)
			return
		}
		if fpath, ok := s.resolvePublicFile(cleanPath); ok {
			applyGlobalSecurityHeaders(w.Header())
			http.ServeFile(w, r, fpath)
			return
		}
		s.dispatchIndexPHP(w, r)
		return
	}

	// 4. Dotfile deny (`location ~ /\.`): block any segment starting with '.'
	if hasDotSegment(rawPath) || hasDotSegment(cleanPath) {
		s.serveErrorPage(w, r, http.StatusForbidden)
		return
	}

	// 5. Internal-only locations (`/errors/` and `/_internal_static/`): return 404 directly.
	if cleanPath == "/errors" || strings.HasPrefix(cleanPath, "/errors/") ||
		cleanPath == "/_internal_static" || strings.HasPrefix(cleanPath, "/_internal_static/") {
		s.serveErrorPage(w, r, http.StatusNotFound)
		return
	}

	// 6. WebSocket proxy (`location ~ ^/ws/?$`): forward to 127.0.0.1:18060.
	if cleanPath == "/ws" || cleanPath == "/ws/" {
		s.wsProxy.ServeHTTP(w, r)
		return
	}

	// 7. Sector 1 — `/static/*`: ALWAYS routed via CI4 index.php (never direct static file!).
	//    X-Accel-Redirect: /_internal_static/<rel> is intercepted inside dispatchFastCGI.
	if cleanPath == "/static" || strings.HasPrefix(cleanPath, "/static/") {
		s.dispatchIndexPHP(w, r)
		return
	}

	// 8. Sector 2 — `/assets/*`: immutable 1-year cache + static security headers (+ SVG sandbox CSP).
	if strings.HasPrefix(cleanPath, "/assets/") {
		fpath, ok := s.resolvePublicFile(cleanPath)
		if !ok {
			s.serveErrorPage(w, r, http.StatusNotFound)
			return
		}
		applyStaticSecurityHeaders(w.Header())
		w.Header().Set("Cache-Control", "public, max-age=31536000, immutable")
		if strings.EqualFold(path.Ext(cleanPath), ".svg") {
			w.Header().Set("Content-Security-Policy", svgCSP)
		}
		http.ServeFile(w, r, fpath)
		return
	}

	// 9. Kiosk UI bundle — `/ui-bundle/*`: must-revalidate, try_files $uri =404 (no PHP fallback).
	if strings.HasPrefix(cleanPath, "/ui-bundle/") {
		fpath, ok := s.resolvePublicFile(cleanPath)
		if !ok {
			s.serveErrorPage(w, r, http.StatusNotFound)
			return
		}
		applyStaticSecurityHeaders(w.Header())
		w.Header().Set("Cache-Control", "public, max-age=0, must-revalidate")
		if strings.EqualFold(path.Ext(cleanPath), ".svg") {
			w.Header().Set("Content-Security-Policy", svgCSP)
		}
		http.ServeFile(w, r, fpath)
		return
	}

	// 10. `/admin*` and `/login*`: blocked by `.maintenance_deps` ONLY (reachable during manual maintenance).
	if cleanPath == "/admin" || strings.HasPrefix(cleanPath, "/admin/") ||
		cleanPath == "/login" || strings.HasPrefix(cleanPath, "/login/") {
		if s.hasDepsMaintenance() {
			s.serveErrorPage(w, r, http.StatusServiceUnavailable)
			return
		}
		if fpath, ok := s.resolvePublicFile(cleanPath); ok && !strings.HasSuffix(strings.ToLower(cleanPath), ".php") {
			applyGlobalSecurityHeaders(w.Header())
			http.ServeFile(w, r, fpath)
			return
		}
		s.dispatchIndexPHP(w, r)
		return
	}

	// 11. Other `*.php` endpoints (`location ~ \.php$`): try_files $uri =404, then FastCGI.
	if strings.HasSuffix(strings.ToLower(cleanPath), ".php") {
		s.serveDirectPHP(w, r, cleanPath)
		return
	}

	// 12. `.svg` files anywhere under public/: sandbox CSP + 30d cache.
	ext := strings.ToLower(path.Ext(cleanPath))
	if ext == ".svg" {
		fpath, ok := s.resolvePublicFile(cleanPath)
		if !ok {
			s.serveErrorPage(w, r, http.StatusNotFound)
			return
		}
		applyStaticSecurityHeaders(w.Header())
		w.Header().Set("Cache-Control", "public, max-age=2592000")
		w.Header().Set("Content-Security-Policy", svgCSP)
		http.ServeFile(w, r, fpath)
		return
	}

	// 13. Static cached asset extensions (`location ~* \.(ico|css|js|...)$`): 30d cache.
	if cachedAssetExts[ext] {
		fpath, ok := s.resolvePublicFile(cleanPath)
		if !ok {
			s.serveErrorPage(w, r, http.StatusNotFound)
			return
		}
		applyStaticSecurityHeaders(w.Header())
		w.Header().Set("Cache-Control", "public, max-age=2592000")
		http.ServeFile(w, r, fpath)
		return
	}

	// 14. Default `location /`: blocked by BOTH `.maintenance_deps` and `.maintenance_manual`.
	if s.hasDepsMaintenance() || s.hasManualMaintenance() {
		s.serveErrorPage(w, r, http.StatusServiceUnavailable)
		return
	}

	if fpath, ok := s.resolvePublicFile(cleanPath); ok {
		applyGlobalSecurityHeaders(w.Header())
		http.ServeFile(w, r, fpath)
		return
	}

	s.dispatchIndexPHP(w, r)
}

func hasDotSegment(p string) bool {
	for _, seg := range strings.Split(p, "/") {
		if strings.HasPrefix(seg, ".") && seg != "" {
			return true
		}
	}
	return false
}

// resolvePublicFile safely resolves a URL path to an existing regular file strictly within PublicDir.
func (s *Server) resolvePublicFile(urlPath string) (string, bool) {
	rel := strings.TrimPrefix(path.Clean(urlPath), "/")
	if rel == "" || rel == "." || strings.HasPrefix(rel, "..") {
		return "", false
	}
	full := filepath.Join(s.cfg.PublicDir, filepath.FromSlash(rel))
	if !isWithinDir(s.cfg.PublicDir, full) {
		return "", false
	}
	info, err := os.Stat(full)
	if err != nil || info.IsDir() {
		return "", false
	}
	return full, true
}

func isWithinDir(baseDir, target string) bool {
	rel, err := filepath.Rel(baseDir, target)
	if err != nil {
		return false
	}
	if rel == ".." || strings.HasPrefix(rel, ".."+string(filepath.Separator)) {
		return false
	}
	return true
}

func (s *Server) serveDirectPHP(w http.ResponseWriter, r *http.Request, scriptName string) {
	scriptPath, ok := s.resolvePublicFile(scriptName)
	if !ok {
		s.serveErrorPage(w, r, http.StatusNotFound)
		return
	}
	s.dispatchFastCGI(w, r, scriptName, scriptPath)
}

func (s *Server) dispatchIndexPHP(w http.ResponseWriter, r *http.Request) {
	indexPath := filepath.Join(s.cfg.PublicDir, "index.php")
	s.dispatchFastCGI(w, r, "/index.php", indexPath)
}

func (s *Server) dispatchFastCGI(w http.ResponseWriter, r *http.Request, scriptName, scriptFilename string) {
	if s.cfg.FastCGI == nil {
		applyGlobalSecurityHeaders(w.Header())
		http.Error(w, "FastCGI backend unavailable", http.StatusBadGateway)
		return
	}

	// Prepare request body and accurate CONTENT_LENGTH for php-cgi.exe.
	var bodyReader io.Reader
	contentLen := r.ContentLength
	if r.Body != nil {
		if contentLen < 0 {
			// Chunked request: buffer up to MaxBodyBytes so php-cgi gets exact CONTENT_LENGTH.
			data, err := io.ReadAll(r.Body)
			if err != nil {
				var maxErr *http.MaxBytesError
				if errors.As(err, &maxErr) {
					applyGlobalSecurityHeaders(w.Header())
					http.Error(w, "Request Entity Too Large", http.StatusRequestEntityTooLarge)
					return
				}
				applyGlobalSecurityHeaders(w.Header())
				http.Error(w, "Bad Request", http.StatusBadRequest)
				return
			}
			contentLen = int64(len(data))
			bodyReader = bytes.NewReader(data)
		} else if contentLen > 0 {
			bodyReader = r.Body
		}
	}
	if contentLen < 0 {
		contentLen = 0
	}

	params := buildFastCGIParams(r, s.cfg.PublicDir, scriptName, scriptFilename, contentLen)

	resp, err := s.cfg.FastCGI.Do(r.Context(), &fastcgi.Request{
		Params: params,
		Body:   bodyReader,
	})
	if err != nil {
		var maxErr *http.MaxBytesError
		if errors.As(err, &maxErr) {
			applyGlobalSecurityHeaders(w.Header())
			http.Error(w, "Request Entity Too Large", http.StatusRequestEntityTooLarge)
			return
		}
		s.logf("[proxy] fastcgi error (%s): %v", scriptName, err)
		applyGlobalSecurityHeaders(w.Header())
		http.Error(w, "Bad Gateway", http.StatusBadGateway)
		return
	}
	if resp.Stderr != "" {
		s.logf("[php-stderr] %s", strings.TrimSpace(resp.Stderr))
	}

	// Intercept `X-Accel-Redirect: /_internal_static/<rel>` from StaticAssetController.
	if accel := resp.Header.Get("X-Accel-Redirect"); accel != "" {
		s.handleAccelRedirect(w, r, resp, accel)
		return
	}

	// Copy all headers from PHP, preserving multiple Set-Cookie headers.
	dst := w.Header()
	for k, vals := range resp.Header {
		if strings.EqualFold(k, "X-Powered-By") || strings.EqualFold(k, "X-Accel-Redirect") {
			continue
		}
		for _, v := range vals {
			dst.Add(k, v)
		}
	}
	// Apply global security headers without clobbering headers explicitly set by the app
	// except keeping baseline security headers present (matching nginx `add_header ... always`).
	applyGlobalSecurityHeadersIfMissing(dst)

	status := resp.StatusCode
	if status <= 0 {
		status = http.StatusOK
	}
	w.WriteHeader(status)
	if r.Method != http.MethodHead && len(resp.Body) > 0 {
		_, _ = w.Write(resp.Body)
	}
}

func applyGlobalSecurityHeadersIfMissing(h http.Header) {
	setDefault := func(k, v string) {
		if h.Get(k) == "" {
			h.Set(k, v)
		}
	}
	setDefault("X-Frame-Options", "SAMEORIGIN")
	setDefault("X-Content-Type-Options", "nosniff")
	setDefault("Referrer-Policy", "strict-origin-when-cross-origin")
	setDefault("Permissions-Policy", "camera=(), microphone=(), geolocation=()")
	setDefault("Strict-Transport-Security", "max-age=31536000; includeSubDomains")
	setDefault("Content-Security-Policy", globalCSP)
}

func (s *Server) handleAccelRedirect(w http.ResponseWriter, r *http.Request, phpResp *fastcgi.Response, accel string) {
	const prefix = "/_internal_static/"
	if !strings.HasPrefix(accel, prefix) {
		s.serveErrorPage(w, r, http.StatusForbidden)
		return
	}
	rel := strings.TrimPrefix(accel, prefix)
	if rel == "" || strings.ContainsAny(rel, "\x00\\") || hasDotSegment("/"+rel) {
		s.serveErrorPage(w, r, http.StatusNotFound)
		return
	}

	staticRoot := filepath.Join(s.cfg.PublicDir, "static")
	cleanRel := strings.TrimPrefix(path.Clean("/"+rel), "/")
	target := filepath.Join(staticRoot, filepath.FromSlash(cleanRel))
	if !isWithinDir(staticRoot, target) {
		s.serveErrorPage(w, r, http.StatusNotFound)
		return
	}
	info, err := os.Stat(target)
	if err != nil || info.IsDir() {
		s.serveErrorPage(w, r, http.StatusNotFound)
		return
	}

	// Preserve Set-Cookie and Content-Type from PHP response; never expose X-Accel-Redirect.
	dst := w.Header()
	for _, c := range phpResp.Header.Values("Set-Cookie") {
		dst.Add("Set-Cookie", c)
	}
	if ct := phpResp.Header.Get("Content-Type"); ct != "" {
		dst.Set("Content-Type", ct)
	} else if mt := mime.TypeByExtension(filepath.Ext(target)); mt != "" {
		dst.Set("Content-Type", mt)
	} else {
		dst.Set("Content-Type", "text/html; charset=UTF-8")
	}

	// Match `location ^~ /_internal_static/` headers in docker/nginx/default.conf.
	dst.Set("Cache-Control", "private, no-store")
	applyStaticSecurityHeaders(dst)

	f, err := os.Open(target)
	if err != nil {
		s.serveErrorPage(w, r, http.StatusNotFound)
		return
	}
	defer f.Close()

	w.WriteHeader(http.StatusOK)
	if r.Method != http.MethodHead {
		_, _ = io.Copy(w, f)
	}
}

func buildFastCGIParams(r *http.Request, publicDir, scriptName, scriptFilename string, contentLen int64) map[string]string {
	remoteIP, remotePort := splitHostPortSafe(r.RemoteAddr)
	serverName, serverPort := splitServerHostPort(r)

	params := map[string]string{
		"GATEWAY_INTERFACE": "CGI/1.1",
		"SERVER_SOFTWARE":   serverSoft,
		"SERVER_PROTOCOL":   r.Proto,
		"REQUEST_METHOD":    r.Method,
		"REQUEST_URI":       r.URL.RequestURI(),
		"QUERY_STRING":      r.URL.RawQuery,
		"DOCUMENT_ROOT":     publicDir,
		"DOCUMENT_URI":      scriptName,
		"SCRIPT_NAME":       scriptName,
		"SCRIPT_FILENAME":   scriptFilename,
		"PHP_SELF":          scriptName,
		"REDIRECT_STATUS":   "200",
		"REMOTE_ADDR":       remoteIP,
		"REMOTE_PORT":       remotePort,
		"SERVER_ADDR":       "127.0.0.1",
		"SERVER_NAME":       serverName,
		"SERVER_PORT":       serverPort,
		"CONTENT_LENGTH":    strconv.FormatInt(contentLen, 10),
	}

	if ct := r.Header.Get("Content-Type"); ct != "" {
		params["CONTENT_TYPE"] = ct
	}
	// Parity with `map $http_x_forwarded_proto $fastcgi_https`:
	if r.TLS != nil || strings.EqualFold(r.Header.Get("X-Forwarded-Proto"), "https") {
		params["HTTPS"] = "on"
	}

	// Convert HTTP headers to CGI HTTP_* variables.
	if r.Host != "" {
		params["HTTP_HOST"] = r.Host
	}
	for k, vals := range r.Header {
		if len(vals) == 0 {
			continue
		}
		upper := strings.ToUpper(strings.ReplaceAll(k, "-", "_"))
		if upper == "CONTENT_TYPE" || upper == "CONTENT_LENGTH" {
			continue
		}
		sep := ", "
		if upper == "COOKIE" {
			sep = "; "
		}
		params["HTTP_"+upper] = strings.Join(vals, sep)
	}
	return params
}

func extractRemoteIP(remoteAddr string) string {
	ip, _ := splitHostPortSafe(remoteAddr)
	return ip
}

func splitHostPortSafe(addr string) (string, string) {
	if host, port, err := net.SplitHostPort(addr); err == nil {
		return host, port
	}
	return addr, ""
}

func splitServerHostPort(r *http.Request) (string, string) {
	host := r.Host
	if h, p, err := net.SplitHostPort(host); err == nil {
		return h, p
	}
	if r.TLS != nil || strings.EqualFold(r.Header.Get("X-Forwarded-Proto"), "https") {
		return host, "443"
	}
	return host, "80"
}
