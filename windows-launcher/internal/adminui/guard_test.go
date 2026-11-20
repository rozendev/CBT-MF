package adminui

import (
	"context"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"

	"cbt-mf/windows-launcher/internal/supervisor"
)

type fakeController struct {
	started int
	stopped int
	backups int
	setup   int
	logs    *supervisor.LogBuffer
}

func (f *fakeController) Status() supervisor.RuntimeSnapshot {
	return supervisor.RuntimeSnapshot{Configured: true, Running: f.started > f.stopped, HTTPPort: 8080, AdminPort: 9999}
}
func (f *fakeController) Logs() *supervisor.LogBuffer { return f.logs }
func (f *fakeController) Setup(ctx context.Context, p supervisor.SetupParams) error {
	f.setup++
	return nil
}
func (f *fakeController) StartAll(ctx context.Context) error { f.started++; return nil }
func (f *fakeController) StopAll()                           { f.stopped++ }
func (f *fakeController) RestartAll(ctx context.Context) error {
	f.stopped++
	f.started++
	return nil
}
func (f *fakeController) BackupDatabase(ctx context.Context) (string, error) {
	f.backups++
	return `data\backups\cbt-backup-test.sql`, nil
}

func TestLocalhostOnlyGuardRejectsNonLoopbackAndDNSRebindingAndCSRF(t *testing.T) {
	ctrl := &fakeController{logs: supervisor.NewLogBuffer(10, "")}
	srv, err := New(9999, ctrl)
	if err != nil {
		t.Fatal(err)
	}
	h := srv.Handler()

	// Verify mandatory loopback bind address.
	if srv.ListenAddr() != "127.0.0.1:9999" {
		t.Fatalf("ListenAddr = %q, want 127.0.0.1:9999", srv.ListenAddr())
	}

	// 1. Non-loopback RemoteAddr -> 403.
	req := httptest.NewRequest(http.MethodGet, "http://127.0.0.1:9999/api/status", nil)
	req.RemoteAddr = "192.168.1.50:54321"
	req.Host = "127.0.0.1:9999"
	rec := httptest.NewRecorder()
	h.ServeHTTP(rec, req)
	if rec.Code != http.StatusForbidden {
		t.Fatalf("non-loopback RemoteAddr got %d, want 403", rec.Code)
	}

	// 2. DNS rebinding Host header -> 403.
	req = httptest.NewRequest(http.MethodGet, "http://evil.attacker.com:9999/api/status", nil)
	req.RemoteAddr = "127.0.0.1:54321"
	req.Host = "evil.attacker.com:9999"
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, req)
	if rec.Code != http.StatusForbidden {
		t.Fatalf("DNS rebinding Host got %d, want 403", rec.Code)
	}

	// 3. Valid GET / sets HttpOnly SameSite=Strict CSRF cookie & embeds CSRF meta token.
	req = httptest.NewRequest(http.MethodGet, "http://127.0.0.1:9999/", nil)
	req.RemoteAddr = "127.0.0.1:54321"
	req.Host = "127.0.0.1:9999"
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, req)
	if rec.Code != http.StatusOK {
		t.Fatalf("GET / got %d, want 200", rec.Code)
	}
	cookies := rec.Result().Cookies()
	if len(cookies) == 0 || cookies[0].Name != csrfCookieName || !cookies[0].HttpOnly || cookies[0].SameSite != http.SameSiteStrictMode {
		t.Fatalf("expected HttpOnly SameSite=Strict CSRF cookie, got %+v", cookies)
	}
	csrfTok := cookies[0].Value
	if !strings.Contains(rec.Body.String(), csrfTok) {
		t.Fatalf("HTML missing embedded CSRF token")
	}

	makePost := func() *http.Request {
		r := httptest.NewRequest(http.MethodPost, "http://127.0.0.1:9999/api/control/start", strings.NewReader("{}"))
		r.RemoteAddr = "127.0.0.1:54321"
		r.Host = "127.0.0.1:9999"
		r.Header.Set("Origin", "http://127.0.0.1:9999")
		r.Header.Set("Sec-Fetch-Site", "same-origin")
		r.Header.Set(csrfHeaderName, csrfTok)
		r.AddCookie(&http.Cookie{Name: csrfCookieName, Value: csrfTok})
		return r
	}

	// 4. POST without Origin -> 403.
	r := makePost()
	r.Header.Del("Origin")
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, r)
	if rec.Code != http.StatusForbidden {
		t.Fatalf("POST missing Origin got %d, want 403", rec.Code)
	}

	// 5. POST with cross-site Origin -> 403.
	r = makePost()
	r.Header.Set("Origin", "https://evil.example")
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, r)
	if rec.Code != http.StatusForbidden {
		t.Fatalf("POST cross-site Origin got %d, want 403", rec.Code)
	}

	// 6. POST with Sec-Fetch-Site: cross-site -> 403.
	r = makePost()
	r.Header.Set("Sec-Fetch-Site", "cross-site")
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, r)
	if rec.Code != http.StatusForbidden {
		t.Fatalf("POST cross-site Sec-Fetch-Site got %d, want 403", rec.Code)
	}

	// 7. POST with wrong CSRF header -> 403.
	r = makePost()
	r.Header.Set(csrfHeaderName, "wrong-token")
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, r)
	if rec.Code != http.StatusForbidden {
		t.Fatalf("POST wrong CSRF got %d, want 403", rec.Code)
	}

	// 8. POST with missing CSRF cookie -> 403.
	r = makePost()
	r.Header.Del("Cookie")
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, r)
	if rec.Code != http.StatusForbidden {
		t.Fatalf("POST missing CSRF cookie got %d, want 403", rec.Code)
	}

	// 9. Valid POST succeeds and invokes controller!
	r = makePost()
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, r)
	if rec.Code != http.StatusOK || ctrl.started != 1 {
		t.Fatalf("valid POST got (%d, started=%d)", rec.Code, ctrl.started)
	}

	// 10. IPv6 loopback (::1) with matching localhost Origin also passes.
	r = httptest.NewRequest(http.MethodPost, "http://localhost:9999/api/backup", strings.NewReader("{}"))
	r.RemoteAddr = "[::1]:54321"
	r.Host = "localhost:9999"
	r.Header.Set("Origin", "http://localhost:9999")
	r.Header.Set("Sec-Fetch-Site", "same-origin")
	r.Header.Set(csrfHeaderName, csrfTok)
	r.AddCookie(&http.Cookie{Name: csrfCookieName, Value: csrfTok})
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, r)
	if rec.Code != http.StatusOK || ctrl.backups != 1 {
		t.Fatalf("valid IPv6 loopback POST got (%d, backups=%d)", rec.Code, ctrl.backups)
	}

	// 11. Wrong-port Host header rejected.
	r = httptest.NewRequest(http.MethodGet, "http://127.0.0.1:8080/api/status", nil)
	r.RemoteAddr = "127.0.0.1:54321"
	r.Host = "127.0.0.1:8080"
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, r)
	if rec.Code != http.StatusForbidden {
		t.Fatalf("wrong port Host got %d, want 403", rec.Code)
	}

	// 12. Valid setup, restart, stop, and logs API calls work.
	for _, tc := range []struct {
		path string
		body string
	}{
		{"/api/setup", `{"http_port":8080,"base_url":"http://localhost:8080/","admin_username":"admin","admin_email":"a@b.c","admin_password":"password123"}`},
		{"/api/control/restart", `{}`},
		{"/api/control/stop", `{}`},
	} {
		pr := httptest.NewRequest(http.MethodPost, "http://127.0.0.1:9999"+tc.path, strings.NewReader(tc.body))
		pr.RemoteAddr = "127.0.0.1:54321"
		pr.Host = "127.0.0.1:9999"
		pr.Header.Set("Origin", "http://127.0.0.1:9999")
		pr.Header.Set("Sec-Fetch-Site", "same-origin")
		pr.Header.Set(csrfHeaderName, csrfTok)
		pr.AddCookie(&http.Cookie{Name: csrfCookieName, Value: csrfTok})
		rec = httptest.NewRecorder()
		h.ServeHTTP(rec, pr)
		if rec.Code != http.StatusOK {
			t.Fatalf("POST %s got %d (%s)", tc.path, rec.Code, rec.Body.String())
		}
	}
	if ctrl.setup != 1 || ctrl.stopped < 2 {
		t.Fatalf("expected setup=1 stopped>=2, got setup=%d stopped=%d", ctrl.setup, ctrl.stopped)
	}

	ctrl.logs.Logf("hello-log")
	lr := httptest.NewRequest(http.MethodGet, "http://127.0.0.1:9999/api/logs?after=0", nil)
	lr.RemoteAddr = "127.0.0.1:54321"
	lr.Host = "127.0.0.1:9999"
	rec = httptest.NewRecorder()
	h.ServeHTTP(rec, lr)
	if rec.Code != http.StatusOK || !strings.Contains(rec.Body.String(), "hello-log") {
		t.Fatalf("GET /api/logs got (%d, %q)", rec.Code, rec.Body.String())
	}
}
