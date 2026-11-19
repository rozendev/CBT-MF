package proxy

import (
	"net/http"
	"os"
	"path/filepath"
	"strings"
)

const (
	errorPermissionsPolicy = "camera=(self), geolocation=(self), microphone=()"
	errorCSP               = "default-src 'self'; base-uri 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; media-src 'self' blob:; frame-ancestors 'self'; form-action 'self'; object-src 'self';"
)

const default403HTML = `<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>403 Akses Ditolak</title></head><body><h1>403 Forbidden</h1><p>Akses ke sumber daya ini ditolak.</p></body></html>`
const default404HTML = `<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>404 Tidak Ditemukan</title></head><body><h1>404 Not Found</h1><p>Halaman yang diminta tidak ditemukan.</p></body></html>`
const defaultMaintenanceHTML = `<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>503 Layanan Tidak Tersedia Sementara</title></head><body><h1>503 Layanan Tidak Tersedia Sementara</h1><p>Sistem sedang dalam pemeliharaan atau layanan inti tidak tersedia.</p><script>setInterval(function(){fetch('/maintenance-check.php',{cache:'no-store'}).then(function(r){return r.json()}).then(function(d){if(d.mode==='none')location.reload()})},10000);</script></body></html>`

func applyErrorPageHeaders(h http.Header) {
	h.Set("Content-Type", "text/html; charset=utf-8")
	h.Set("Cache-Control", "no-store, max-age=0")
	h.Set("X-Frame-Options", "SAMEORIGIN")
	h.Set("X-Content-Type-Options", "nosniff")
	h.Set("Referrer-Policy", "strict-origin-when-cross-origin")
	h.Set("Strict-Transport-Security", "max-age=31536000; includeSubDomains")
	h.Set("Permissions-Policy", errorPermissionsPolicy)
	h.Set("Content-Security-Policy", errorCSP)
}

func (s *Server) serveErrorPage(w http.ResponseWriter, r *http.Request, code int) {
	var filename, fallback string
	switch code {
	case http.StatusForbidden:
		filename = "403.html"
		fallback = default403HTML
	case http.StatusServiceUnavailable:
		filename = "maintenance.html"
		fallback = defaultMaintenanceHTML
	default:
		filename = "404.html"
		fallback = default404HTML
	}

	var body []byte
	if s.cfg.ErrorsDir != "" {
		if b, err := os.ReadFile(filepath.Join(s.cfg.ErrorsDir, filename)); err == nil && len(b) > 0 {
			body = b
		}
	}
	if len(body) == 0 {
		body = []byte(fallback)
	}
	if s.cfg.IntruderToken != "" && (code == http.StatusForbidden || code == http.StatusNotFound) {
		body = []byte(strings.ReplaceAll(string(body), "__INTRUDER_TOKEN__", s.cfg.IntruderToken))
	}

	applyErrorPageHeaders(w.Header())
	w.WriteHeader(code)
	if r.Method != http.MethodHead {
		_, _ = w.Write(body)
	}
}
