package adminui

import (
	"crypto/subtle"
	"net"
	"net/http"
	"net/url"
	"strconv"
	"strings"
)

const (
	csrfCookieName = "cbt_admin_csrf"
	csrfHeaderName = "X-CSRF-Token"
)

// Guard enforces strict localhost-only access, anti-DNS-rebinding Host validation,
// and CSRF + Origin + Sec-Fetch-Site: same-origin checks on all mutating requests.
type Guard struct {
	Port      int
	CSRFToken string
}

// Wrap applies all localhost & CSRF protections to next.
func (g *Guard) Wrap(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		applyAdminSecurityHeaders(w.Header())

		// 1. RemoteAddr must be loopback (127.0.0.0/8 or ::1).
		if !isLoopbackRemoteAddr(r.RemoteAddr) {
			http.Error(w, "Forbidden: localhost access only", http.StatusForbidden)
			return
		}

		// 2. Host header validation (anti-DNS-rebinding).
		if !g.isAllowedHost(r.Host) {
			http.Error(w, "Forbidden: invalid Host header", http.StatusForbidden)
			return
		}

		// 3. Enforce CSRF + Origin + Sec-Fetch-Site on all non-read-only methods.
		if r.Method != http.MethodGet && r.Method != http.MethodHead && r.Method != http.MethodOptions {
			if !g.isValidOrigin(r.Header.Get("Origin")) {
				http.Error(w, "Forbidden: invalid Origin", http.StatusForbidden)
				return
			}
			if sfs := strings.TrimSpace(r.Header.Get("Sec-Fetch-Site")); sfs != "" && sfs != "same-origin" {
				http.Error(w, "Forbidden: cross-origin Sec-Fetch-Site", http.StatusForbidden)
				return
			}
			if !g.isValidCSRF(r) {
				http.Error(w, "Forbidden: invalid CSRF token", http.StatusForbidden)
				return
			}
		}

		next.ServeHTTP(w, r)
	})
}

func applyAdminSecurityHeaders(h http.Header) {
	h.Set("X-Frame-Options", "DENY")
	h.Set("X-Content-Type-Options", "nosniff")
	h.Set("Referrer-Policy", "no-referrer")
	h.Set("Cache-Control", "no-store, max-age=0")
	h.Set("Content-Security-Policy", "default-src 'self'; base-uri 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; object-src 'none';")
}

func isLoopbackRemoteAddr(remoteAddr string) bool {
	host := remoteAddr
	if h, _, err := net.SplitHostPort(remoteAddr); err == nil {
		host = h
	}
	host = strings.Trim(host, "[]")
	ip := net.ParseIP(host)
	return ip != nil && ip.IsLoopback()
}

func (g *Guard) isAllowedHost(hostHeader string) bool {
	if hostHeader == "" {
		return false
	}
	host, port, err := net.SplitHostPort(hostHeader)
	if err != nil {
		// Bare host without port is only valid if admin server is on port 80.
		if g.Port != 80 {
			return false
		}
		host = hostHeader
		port = "80"
	}
	if port != strconv.Itoa(g.Port) {
		return false
	}
	return isAllowedLoopbackHostname(host)
}

func (g *Guard) isValidOrigin(origin string) bool {
	origin = strings.TrimSpace(origin)
	if origin == "" || origin == "null" {
		return false
	}
	u, err := url.Parse(origin)
	if err != nil {
		return false
	}
	if u.Scheme != "http" {
		return false
	}
	return g.isAllowedHost(u.Host)
}

func isAllowedLoopbackHostname(host string) bool {
	h := strings.ToLower(strings.Trim(host, "[]"))
	return h == "127.0.0.1" || h == "localhost" || h == "::1"
}

func (g *Guard) isValidCSRF(r *http.Request) bool {
	if g.CSRFToken == "" {
		return false
	}
	hdrToken := strings.TrimSpace(r.Header.Get(csrfHeaderName))
	if hdrToken == "" {
		return false
	}
	if subtle.ConstantTimeCompare([]byte(hdrToken), []byte(g.CSRFToken)) != 1 {
		return false
	}
	cookie, err := r.Cookie(csrfCookieName)
	if err != nil || cookie == nil {
		return false
	}
	return subtle.ConstantTimeCompare([]byte(cookie.Value), []byte(g.CSRFToken)) == 1
}
