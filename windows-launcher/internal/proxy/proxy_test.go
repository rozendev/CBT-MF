package proxy

import (
	"bytes"
	"compress/gzip"
	"context"
	"io"
	"net"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"

	"cbt-mf/windows-launcher/internal/fastcgi"
)

type stubFastCGI struct {
	fn func(req *fastcgi.Request) (*fastcgi.Response, error)
}

func (s *stubFastCGI) Do(ctx context.Context, req *fastcgi.Request) (*fastcgi.Response, error) {
	return s.fn(req)
}

func setupTestProxy(t *testing.T, fcgiFn func(*fastcgi.Request) (*fastcgi.Response, error)) (*Server, string, string) {
	t.Helper()
	root := t.TempDir()
	pub := filepath.Join(root, "public")
	writ := filepath.Join(root, "writable")
	errDir := filepath.Join(root, "errors")

	for _, d := range []string{
		filepath.Join(pub, "assets"),
		filepath.Join(pub, "ui-bundle"),
		filepath.Join(pub, "static"),
		filepath.Join(pub, "img"),
		writ,
		errDir,
	} {
		if err := os.MkdirAll(d, 0o755); err != nil {
			t.Fatal(err)
		}
	}

	writeFile := func(p, content string) {
		if err := os.WriteFile(p, []byte(content), 0o644); err != nil {
			t.Fatal(err)
		}
	}
	writeFile(filepath.Join(pub, "index.php"), "<?php // front")
	writeFile(filepath.Join(pub, "maintenance-check.php"), "<?php // maint")
	writeFile(filepath.Join(pub, "kiosk-heartbeat.php"), "<?php // hb")
	writeFile(filepath.Join(pub, "assets", "exam-app.js"), strings.Repeat("console.log('ok');\n", 120))
	writeFile(filepath.Join(pub, "ui-bundle", "manifest.json"), `{"version":"1"}`)
	writeFile(filepath.Join(pub, "static", "exam-1.html"), `<h1>Secret Exam Shell</h1>`)
	writeFile(filepath.Join(pub, "img", "logo.svg"), `<svg xmlns="http://www.w3.org/2000/svg"></svg>`)
	writeFile(filepath.Join(pub, ".env"), "SECRET=1")
	writeFile(filepath.Join(errDir, "403.html"), "<html>403 TOKEN='__INTRUDER_TOKEN__'</html>")
	writeFile(filepath.Join(errDir, "404.html"), "<html>404 TOKEN='__INTRUDER_TOKEN__'</html>")
	writeFile(filepath.Join(errDir, "maintenance.html"), "<html>MAINT PAGE</html>")

	srv, err := New(Config{
		PublicDir:     pub,
		WritableDir:   writ,
		ErrorsDir:     errDir,
		IntruderToken: "tok_test_123",
		FastCGI:       &stubFastCGI{fn: fcgiFn},
	})
	if err != nil {
		t.Fatalf("proxy.New: %v", err)
	}
	return srv, pub, writ
}

func TestNginxParitySecurityHeadersAndDotfileAndSEBException(t *testing.T) {
	srv, _, _ := setupTestProxy(t, func(req *fastcgi.Request) (*fastcgi.Response, error) {
		if !strings.Contains(strings.ToLower(req.Params["SERVER_SOFTWARE"]), "nginx") {
			t.Errorf("SERVER_SOFTWARE must contain nginx for X-Accel-Redirect, got %q", req.Params["SERVER_SOFTWARE"])
		}
		if req.Params["REDIRECT_STATUS"] != "200" {
			t.Errorf("REDIRECT_STATUS = %q, want 200", req.Params["REDIRECT_STATUS"])
		}
		h := make(http.Header)
		h.Set("Content-Type", "text/html; charset=utf-8")
		h.Add("Set-Cookie", "ci_session=s1; Path=/")
		h.Add("Set-Cookie", "csrf_cookie=c1; Path=/")
		return &fastcgi.Response{
			StatusCode: 200,
			Header:     h,
			Body:       []byte("hello:" + req.Params["REQUEST_URI"]),
		}, nil
	})

	// 1. Normal PHP route -> global security headers + multiple Set-Cookie preserved.
	rec := httptest.NewRecorder()
	srv.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/student/dashboard", nil))
	if rec.Code != 200 {
		t.Fatalf("status = %d, want 200", rec.Code)
	}
	if rec.Header().Get("X-Frame-Options") != "SAMEORIGIN" ||
		rec.Header().Get("X-Content-Type-Options") != "nosniff" ||
		rec.Header().Get("Referrer-Policy") != "strict-origin-when-cross-origin" ||
		!strings.Contains(rec.Header().Get("Content-Security-Policy"), "default-src 'self'") {
		t.Fatalf("missing global security headers: %v", rec.Header())
	}
	if got := len(rec.Header().Values("Set-Cookie")); got != 2 {
		t.Fatalf("Set-Cookie count = %d, want 2", got)
	}

	// 2. Dotfile blocked -> 403 with custom error page & substituted INTRUDER_TOKEN.
	rec = httptest.NewRecorder()
	srv.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/.env", nil))
	if rec.Code != http.StatusForbidden {
		t.Fatalf("/.env status = %d, want 403", rec.Code)
	}
	if !strings.Contains(rec.Body.String(), "tok_test_123") {
		t.Fatalf("403 page missing substituted INTRUDER_TOKEN: %q", rec.Body.String())
	}

	// 3. SEB exception `/.well-known/SEBClientSettings.seb` allowed -> reaches index.php.
	rec = httptest.NewRecorder()
	srv.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/.well-known/SEBClientSettings.seb", nil))
	if rec.Code != http.StatusOK || rec.Body.String() != "hello:/.well-known/SEBClientSettings.seb" {
		t.Fatalf("SEB endpoint got (%d, %q)", rec.Code, rec.Body.String())
	}

	// 4. Internal locations blocked directly -> 404.
	for _, internalPath := range []string{"/_internal_static/exam-1.html", "/errors/403.html"} {
		rec = httptest.NewRecorder()
		srv.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, internalPath, nil))
		if rec.Code != http.StatusNotFound {
			t.Fatalf("%s status = %d, want 404", internalPath, rec.Code)
		}
	}
}

func TestNginxParityMaintenanceGate(t *testing.T) {
	srv, _, writ := setupTestProxy(t, func(req *fastcgi.Request) (*fastcgi.Response, error) {
		h := make(http.Header)
		h.Set("Content-Type", "application/json")
		return &fastcgi.Response{
			StatusCode: 200,
			Header:     h,
			Body:       []byte(`{"script":"` + req.Params["SCRIPT_NAME"] + `"}`),
		}, nil
	})

	// Manual maintenance active: / and /.well-known/SEBClientSettings.seb -> 503;
	// /admin, /login, /maintenance-check.php, /kiosk-heartbeat.php -> 200!
	manualFlag := filepath.Join(writ, ".maintenance_manual")
	if err := os.WriteFile(manualFlag, []byte(`{"mode":"manual"}`), 0o644); err != nil {
		t.Fatal(err)
	}

	check := func(p string, want int) {
		t.Helper()
		rec := httptest.NewRecorder()
		srv.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, p, nil))
		if rec.Code != want {
			t.Fatalf("GET %s -> %d, want %d (body=%q)", p, rec.Code, want, rec.Body.String())
		}
	}
	check("/", http.StatusServiceUnavailable)
	check("/student/dashboard", http.StatusServiceUnavailable)
	check("/.well-known/SEBClientSettings.seb", http.StatusServiceUnavailable)
	check("/admin", http.StatusOK)
	check("/admin/settings", http.StatusOK)
	check("/login", http.StatusOK)
	check("/maintenance-check.php", http.StatusOK)
	check("/kiosk-heartbeat.php", http.StatusOK)

	// Deps maintenance active: /admin and /login ALSO return 503;
	// /maintenance-check.php and /kiosk-heartbeat.php remain reachable!
	_ = os.Remove(manualFlag)
	depsFlag := filepath.Join(writ, ".maintenance_deps")
	if err := os.WriteFile(depsFlag, []byte(`{"mode":"deps"}`), 0o644); err != nil {
		t.Fatal(err)
	}
	check("/", http.StatusServiceUnavailable)
	check("/admin", http.StatusServiceUnavailable)
	check("/login", http.StatusServiceUnavailable)
	check("/maintenance-check.php", http.StatusOK)
	check("/kiosk-heartbeat.php", http.StatusOK)
}

func TestNginxParityStaticAssetsUIBundleSVGAndAccelRedirect(t *testing.T) {
	srv, _, _ := setupTestProxy(t, func(req *fastcgi.Request) (*fastcgi.Response, error) {
		if req.Params["REQUEST_URI"] == "/static/exam-1.html" {
			if req.Params["SCRIPT_NAME"] != "/index.php" {
				t.Errorf("/static/* must route via /index.php, got %s", req.Params["SCRIPT_NAME"])
			}
			h := make(http.Header)
			h.Set("Content-Type", "text/html; charset=UTF-8")
			h.Set("X-Accel-Redirect", "/_internal_static/exam-1.html")
			h.Add("Set-Cookie", "ci_session=still_set; Path=/")
			return &fastcgi.Response{StatusCode: 200, Header: h}, nil
		}
		return &fastcgi.Response{StatusCode: 403, Header: http.Header{}, Body: []byte("unauthorized")}, nil
	})

	// 1. /assets/ -> immutable 1y + gzip when Accept-Encoding: gzip & >= 1024 bytes.
	req := httptest.NewRequest(http.MethodGet, "/assets/exam-app.js", nil)
	req.Header.Set("Accept-Encoding", "gzip")
	rec := httptest.NewRecorder()
	srv.ServeHTTP(rec, req)
	if rec.Code != 200 {
		t.Fatalf("/assets/exam-app.js status = %d", rec.Code)
	}
	if rec.Header().Get("Cache-Control") != "public, max-age=31536000, immutable" {
		t.Fatalf("assets Cache-Control = %q", rec.Header().Get("Cache-Control"))
	}
	if rec.Header().Get("Content-Encoding") != "gzip" {
		t.Fatalf("expected gzip Content-Encoding for >1KB JS asset")
	}
	gr, err := gzip.NewReader(bytes.NewReader(rec.Body.Bytes()))
	if err != nil {
		t.Fatalf("gzip.NewReader: %v", err)
	}
	plain, _ := io.ReadAll(gr)
	_ = gr.Close()
	if !strings.Contains(string(plain), "console.log('ok');") {
		t.Fatalf("decompressed asset mismatch")
	}

	// 2. /ui-bundle/ -> must-revalidate, and missing file -> 404 (not index.php).
	rec = httptest.NewRecorder()
	srv.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/ui-bundle/manifest.json", nil))
	if rec.Code != 200 || rec.Header().Get("Cache-Control") != "public, max-age=0, must-revalidate" {
		t.Fatalf("ui-bundle got (%d, %q)", rec.Code, rec.Header().Get("Cache-Control"))
	}
	rec = httptest.NewRecorder()
	srv.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/ui-bundle/missing.json", nil))
	if rec.Code != http.StatusNotFound {
		t.Fatalf("missing ui-bundle status = %d, want 404", rec.Code)
	}

	// 3. .svg -> sandbox CSP.
	rec = httptest.NewRecorder()
	srv.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/img/logo.svg", nil))
	if rec.Code != 200 || rec.Header().Get("Content-Security-Policy") != svgCSP {
		t.Fatalf("svg got (%d, CSP=%q)", rec.Code, rec.Header().Get("Content-Security-Policy"))
	}

	// 4. /static/exam-1.html -> forced through index.php + X-Accel-Redirect intercepted!
	rec = httptest.NewRecorder()
	srv.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/static/exam-1.html", nil))
	if rec.Code != 200 {
		t.Fatalf("/static/exam-1.html status = %d", rec.Code)
	}
	if rec.Header().Get("X-Accel-Redirect") != "" {
		t.Fatalf("X-Accel-Redirect leaked to client!")
	}
	if rec.Header().Get("Cache-Control") != "private, no-store" {
		t.Fatalf("_internal_static Cache-Control = %q", rec.Header().Get("Cache-Control"))
	}
	if !strings.Contains(rec.Body.String(), "Secret Exam Shell") {
		t.Fatalf("expected physical static file body, got %q", rec.Body.String())
	}
	if rec.Header().Get("Set-Cookie") == "" {
		t.Fatalf("expected Set-Cookie preserved on X-Accel-Redirect")
	}
}

func TestAccelRedirectBlocksPathTraversal(t *testing.T) {
	srv, _, _ := setupTestProxy(t, func(req *fastcgi.Request) (*fastcgi.Response, error) {
		h := make(http.Header)
		h.Set("X-Accel-Redirect", "/_internal_static/../.env")
		return &fastcgi.Response{StatusCode: 200, Header: h}, nil
	})
	rec := httptest.NewRecorder()
	srv.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/static/escape", nil))
	if rec.Code != http.StatusNotFound {
		t.Fatalf("X-Accel-Redirect traversal got %d, want 404", rec.Code)
	}
	if strings.Contains(rec.Body.String(), "SECRET=1") {
		t.Fatalf("traversal leaked .env content!")
	}
}

func TestNginxParityUploadCap50MBAndForwardedHTTPS(t *testing.T) {
	var seenHTTPS string
	srv, _, _ := setupTestProxy(t, func(req *fastcgi.Request) (*fastcgi.Response, error) {
		seenHTTPS = req.Params["HTTPS"]
		return &fastcgi.Response{StatusCode: 200, Header: http.Header{}, Body: []byte("ok")}, nil
	})

	// 1. Content-Length > 50 MB -> 413 Request Entity Too Large.
	bigReq := httptest.NewRequest(http.MethodPost, "/admin/questions/import", nil)
	bigReq.ContentLength = MaxBodyBytes + 1
	rec := httptest.NewRecorder()
	srv.ServeHTTP(rec, bigReq)
	if rec.Code != http.StatusRequestEntityTooLarge {
		t.Fatalf("oversized upload status = %d, want 413", rec.Code)
	}

	// 2. X-Forwarded-Proto: https -> FastCGI HTTPS=on.
	httpsReq := httptest.NewRequest(http.MethodGet, "/", nil)
	httpsReq.Header.Set("X-Forwarded-Proto", "https")
	rec = httptest.NewRecorder()
	srv.ServeHTTP(rec, httpsReq)
	if seenHTTPS != "on" {
		t.Fatalf("FastCGI HTTPS = %q, want on", seenHTTPS)
	}
}

func TestWebSocketProxyUpgradeEndToEnd(t *testing.T) {
	// Start a mock upstream HTTP/1.1 server that completes a 101 Switching Protocols upgrade
	// and echoes one line over the hijacked TCP stream.
	upstream := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if !strings.EqualFold(r.Header.Get("Upgrade"), "websocket") {
			http.Error(w, "expected upgrade", http.StatusBadRequest)
			return
		}
		if r.URL.Path != "/ws" || r.URL.RawQuery != "token=secret123" {
			http.Error(w, "unexpected path/query", http.StatusBadRequest)
			return
		}
		hj, ok := w.(http.Hijacker)
		if !ok {
			http.Error(w, "no hijack", http.StatusInternalServerError)
			return
		}
		conn, rw, err := hj.Hijack()
		if err != nil {
			return
		}
		defer conn.Close()
		_, _ = rw.WriteString("HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n\r\n")
		_ = rw.Flush()
		line, err := rw.ReadString('\n')
		if err == nil {
			_, _ = rw.WriteString("echo:" + line)
			_ = rw.Flush()
		}
	}))
	defer upstream.Close()

	pub := t.TempDir()
	srv, err := New(Config{
		PublicDir:  pub,
		WSUpstream: upstream.URL,
	})
	if err != nil {
		t.Fatal(err)
	}
	front := httptest.NewServer(srv)
	defer front.Close()

	// Perform raw HTTP/1.1 WebSocket upgrade through the proxy.
	conn, err := net.Dial("tcp", strings.TrimPrefix(front.URL, "http://"))
	if err != nil {
		t.Fatalf("dial front: %v", err)
	}
	defer conn.Close()

	_, _ = io.WriteString(conn, "GET /ws?token=secret123 HTTP/1.1\r\nHost: localhost\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Version: 13\r\nSec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==\r\n\r\n")
	buf := make([]byte, 512)
	n, err := conn.Read(buf)
	if err != nil {
		t.Fatalf("read upgrade resp: %v", err)
	}
	if !strings.Contains(string(buf[:n]), "101 Switching Protocols") {
		t.Fatalf("expected 101 Switching Protocols, got %q", string(buf[:n]))
	}
	_, _ = io.WriteString(conn, "ping-ws\n")
	n, err = conn.Read(buf)
	if err != nil {
		t.Fatalf("read echoed ws data: %v", err)
	}
	if string(buf[:n]) != "echo:ping-ws\n" {
		t.Fatalf("got %q, want echo:ping-ws\\n", string(buf[:n]))
	}
}
