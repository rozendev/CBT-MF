package proxy

import (
	"bufio"
	"bytes"
	"compress/gzip"
	"errors"
	"mime"
	"net"
	"net/http"
	"strings"
)

const (
	gzipMinLength = 1024
	gzipCompLevel = 5
)

var compressibleTypes = map[string]bool{
	"text/html":                     true,
	"text/plain":                    true,
	"text/css":                      true,
	"text/javascript":               true,
	"application/javascript":        true,
	"application/json":              true,
	"application/xml":               true,
	"text/xml":                      true,
	"image/svg+xml":                 true,
	"application/vnd.ms-fontobject": true,
	"application/x-font-ttf":        true,
	"font/opentype":                 true,
}

func isCompressibleContentType(ct string) bool {
	if ct == "" {
		return false
	}
	mt, _, err := mime.ParseMediaType(ct)
	if err != nil {
		mt = strings.TrimSpace(strings.Split(ct, ";")[0])
	}
	return compressibleTypes[strings.ToLower(mt)]
}

func clientAcceptsGzip(r *http.Request) bool {
	if r.Method == http.MethodHead {
		return false
	}
	if strings.EqualFold(r.Header.Get("Upgrade"), "websocket") {
		return false
	}
	for _, part := range strings.Split(r.Header.Get("Accept-Encoding"), ",") {
		enc := strings.TrimSpace(strings.Split(part, ";")[0])
		if strings.EqualFold(enc, "gzip") {
			return true
		}
	}
	return false
}

// gzipMiddleware mirrors docker/nginx/default.conf gzip settings:
// gzip_min_length 1024, gzip_comp_level 5, gzip_vary on, matching gzip_types.
func gzipMiddleware(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if !clientAcceptsGzip(r) {
			next.ServeHTTP(w, r)
			return
		}
		gw := &gzipResponseWriter{
			ResponseWriter: w,
			statusCode:     http.StatusOK,
		}
		defer gw.Close()
		next.ServeHTTP(gw, r)
	})
}

type gzipResponseWriter struct {
	http.ResponseWriter
	statusCode  int
	wroteHeader bool
	decided     bool
	useGzip     bool
	buf         bytes.Buffer
	gz          *gzip.Writer
}

func (g *gzipResponseWriter) WriteHeader(code int) {
	if g.wroteHeader {
		return
	}
	g.statusCode = code
	g.wroteHeader = true

	// Immediately bypass buffering for status codes without body or upgrades.
	if code < 200 || code == http.StatusNoContent || code == http.StatusNotModified {
		g.decided = true
		g.useGzip = false
		g.ResponseWriter.WriteHeader(code)
	}
}

func (g *gzipResponseWriter) Write(p []byte) (int, error) {
	if !g.wroteHeader {
		g.WriteHeader(http.StatusOK)
	}
	if g.decided {
		if g.useGzip {
			return g.gz.Write(p)
		}
		return g.ResponseWriter.Write(p)
	}

	g.buf.Write(p)
	if g.buf.Len() < gzipMinLength {
		return len(p), nil
	}

	if err := g.decide(true); err != nil {
		return 0, err
	}
	return len(p), nil
}

func (g *gzipResponseWriter) decide(reachedThreshold bool) error {
	if g.decided {
		return nil
	}
	g.decided = true

	hdr := g.ResponseWriter.Header()
	ct := hdr.Get("Content-Type")
	if ct == "" && g.buf.Len() > 0 {
		ct = http.DetectContentType(g.buf.Bytes())
		hdr.Set("Content-Type", ct)
	}

	alreadyEncoded := hdr.Get("Content-Encoding") != ""
	canGzip := reachedThreshold &&
		!alreadyEncoded &&
		g.statusCode >= 200 &&
		g.statusCode != http.StatusNoContent &&
		g.statusCode != http.StatusNotModified &&
		isCompressibleContentType(ct)

	if canGzip {
		gz, err := gzip.NewWriterLevel(g.ResponseWriter, gzipCompLevel)
		if err == nil {
			g.useGzip = true
			g.gz = gz
			hdr.Del("Content-Length")
			hdr.Set("Content-Encoding", "gzip")
			addVary(hdr, "Accept-Encoding")
			g.ResponseWriter.WriteHeader(g.statusCode)
			if g.buf.Len() > 0 {
				_, werr := g.gz.Write(g.buf.Bytes())
				g.buf.Reset()
				return werr
			}
			return nil
		}
	}

	g.useGzip = false
	if isCompressibleContentType(ct) {
		addVary(hdr, "Accept-Encoding")
	}
	g.ResponseWriter.WriteHeader(g.statusCode)
	if g.buf.Len() > 0 {
		_, werr := g.ResponseWriter.Write(g.buf.Bytes())
		g.buf.Reset()
		return werr
	}
	return nil
}

func (g *gzipResponseWriter) Close() {
	if !g.decided {
		if g.wroteHeader || g.buf.Len() > 0 {
			_ = g.decide(g.buf.Len() >= gzipMinLength)
		}
	}
	if g.gz != nil {
		_ = g.gz.Close()
		g.gz = nil
	}
}

func (g *gzipResponseWriter) Flush() {
	if !g.decided {
		_ = g.decide(g.buf.Len() >= gzipMinLength)
	}
	if g.gz != nil {
		_ = g.gz.Flush()
	}
	if f, ok := g.ResponseWriter.(http.Flusher); ok {
		f.Flush()
	}
}

func (g *gzipResponseWriter) Hijack() (net.Conn, *bufio.ReadWriter, error) {
	h, ok := g.ResponseWriter.(http.Hijacker)
	if !ok {
		return nil, nil, errors.New("underlying ResponseWriter does not support Hijack")
	}
	g.decided = true
	g.useGzip = false
	return h.Hijack()
}

func addVary(h http.Header, val string) {
	for _, existing := range h.Values("Vary") {
		for _, tok := range strings.Split(existing, ",") {
			if strings.EqualFold(strings.TrimSpace(tok), val) {
				return
			}
		}
	}
	h.Add("Vary", val)
}
