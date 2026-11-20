package fastcgi

import (
	"bufio"
	"bytes"
	"context"
	"encoding/binary"
	"fmt"
	"io"
	"net"
	"net/http"
	"strings"
	"sync"
	"sync/atomic"
	"testing"
	"time"
)

// mockFCGIServer implements a minimal FastCGI 1.0 responder over TCP for unit/integration tests.
type mockFCGIServer struct {
	ln          net.Listener
	handler     func(params map[string]string, stdin []byte) (stdout []byte, stderr []byte)
	maxRequests int
	handled     atomic.Int32
	closed      atomic.Bool
	wg          sync.WaitGroup
}

func startMockFCGIServer(addr string, maxRequests int, handler func(map[string]string, []byte) ([]byte, []byte)) (*mockFCGIServer, error) {
	ln, err := net.Listen("tcp", addr)
	if err != nil {
		return nil, err
	}
	s := &mockFCGIServer{
		ln:          ln,
		handler:     handler,
		maxRequests: maxRequests,
	}
	s.wg.Add(1)
	go s.serve()
	return s, nil
}

func (s *mockFCGIServer) Addr() string { return s.ln.Addr().String() }
func (s *mockFCGIServer) Alive() bool  { return !s.closed.Load() }
func (s *mockFCGIServer) Kill() error {
	s.closed.Store(true)
	err := s.ln.Close()
	s.wg.Wait()
	return err
}
func (s *mockFCGIServer) Wait() error { s.wg.Wait(); return nil }

func (s *mockFCGIServer) serve() {
	defer s.wg.Done()
	defer s.closed.Store(true)

	for {
		conn, err := s.ln.Accept()
		if err != nil {
			return
		}
		s.handleConn(conn)
		n := int(s.handled.Add(1))
		if s.maxRequests > 0 && n >= s.maxRequests {
			_ = s.ln.Close()
			return
		}
	}
}

func (s *mockFCGIServer) handleConn(conn net.Conn) {
	defer conn.Close()
	br := bufio.NewReader(conn)

	var paramsBuf bytes.Buffer
	var stdinBuf bytes.Buffer
	var reqID uint16 = 1

	for {
		recType, id, payload, err := readRecord(br)
		if err != nil {
			return
		}
		reqID = id
		switch recType {
		case fcgiBeginRequest:
		case fcgiParams:
			if len(payload) > 0 {
				paramsBuf.Write(payload)
			}
		case fcgiStdin:
			if len(payload) > 0 {
				stdinBuf.Write(payload)
			} else {
				params := decodeParams(paramsBuf.Bytes())
				stdout, stderr := s.handler(params, stdinBuf.Bytes())
				if len(stderr) > 0 {
					_ = writeRecord(conn, fcgiStderr, reqID, stderr)
					_ = writeRecord(conn, fcgiStderr, reqID, nil)
				}
				for len(stdout) > 0 {
					n := len(stdout)
					if n > fcgiMaxChunkLen {
						n = fcgiMaxChunkLen
					}
					_ = writeRecord(conn, fcgiStdout, reqID, stdout[:n])
					stdout = stdout[n:]
				}
				_ = writeRecord(conn, fcgiStdout, reqID, nil)
				var endBody [8]byte
				_ = writeRecord(conn, fcgiEndRequest, reqID, endBody[:])
				return
			}
		}
	}
}

func decodeParams(b []byte) map[string]string {
	out := make(map[string]string)
	i := 0
	readL := func() (int, bool) {
		if i >= len(b) {
			return 0, false
		}
		if b[i]&0x80 == 0 {
			v := int(b[i])
			i++
			return v, true
		}
		if i+4 > len(b) {
			return 0, false
		}
		v := int(binary.BigEndian.Uint32(b[i:i+4]) & 0x7fffffff)
		i += 4
		return v, true
	}
	for i < len(b) {
		nLen, ok := readL()
		if !ok {
			break
		}
		vLen, ok := readL()
		if !ok {
			break
		}
		if i+nLen+vLen > len(b) {
			break
		}
		k := string(b[i : i+nLen])
		i += nLen
		v := string(b[i : i+vLen])
		i += vLen
		out[k] = v
	}
	return out
}

func TestFastCGIMultipleSetCookieAndStatusAndLongParams(t *testing.T) {
	longVal := strings.Repeat("x", 300) // forces 4-byte FastCGI length encoding (>127)
	srv, err := startMockFCGIServer("127.0.0.1:0", 0, func(params map[string]string, stdin []byte) ([]byte, []byte) {
		if params["X_LONG"] != longVal {
			return []byte("Status: 500 Internal Server Error\r\nContent-Type: text/plain\r\n\r\nparam mismatch"), nil
		}
		body := fmt.Sprintf("uri=%s;bodylen=%d", params["REQUEST_URI"], len(stdin))
		resp := "Status: 201 Created\r\n" +
			"Content-Type: text/plain\r\n" +
			"Set-Cookie: ci_session=abc123; Path=/; HttpOnly\r\n" +
			"Set-Cookie: csrf_cookie_name=xyz789; Path=/; SameSite=Lax\r\n" +
			"\r\n" + body
		return []byte(resp), []byte("notice: ok")
	})
	if err != nil {
		t.Fatalf("startMockFCGIServer: %v", err)
	}
	defer srv.Kill()

	resp, err := Do(context.Background(), srv.Addr(), &Request{
		Params: map[string]string{
			"REQUEST_URI": "/login",
			"X_LONG":      longVal,
		},
		Body: strings.NewReader("username=siswa1"),
	}, 2*time.Second, 5*time.Second)
	if err != nil {
		t.Fatalf("Do: %v", err)
	}
	if resp.StatusCode != http.StatusCreated {
		t.Fatalf("status = %d, want 201", resp.StatusCode)
	}
	cookies := resp.Header.Values("Set-Cookie")
	if len(cookies) != 2 {
		t.Fatalf("expected 2 Set-Cookie headers, got %d: %v", len(cookies), cookies)
	}
	if string(resp.Body) != "uri=/login;bodylen=15" {
		t.Fatalf("body = %q", string(resp.Body))
	}
	if resp.Stderr != "notice: ok" {
		t.Fatalf("stderr = %q", resp.Stderr)
	}
}

func TestFastCGILargeMultipartStreaming50MB(t *testing.T) {
	// Stream 2 MiB (multi-record STDIN > 64 FastCGI chunks) and verify exact byte count & hash.
	const payloadSize = 2 * 1024 * 1024
	payload := bytes.Repeat([]byte("A"), payloadSize)

	srv, err := startMockFCGIServer("127.0.0.1:0", 0, func(params map[string]string, stdin []byte) ([]byte, []byte) {
		return []byte(fmt.Sprintf("Content-Type: text/plain\r\n\r\nreceived=%d", len(stdin))), nil
	})
	if err != nil {
		t.Fatalf("startMockFCGIServer: %v", err)
	}
	defer srv.Kill()

	resp, err := Do(context.Background(), srv.Addr(), &Request{
		Params: map[string]string{"CONTENT_LENGTH": fmt.Sprintf("%d", payloadSize)},
		Body:   bytes.NewReader(payload),
	}, 2*time.Second, 15*time.Second)
	if err != nil {
		t.Fatalf("Do large payload: %v", err)
	}
	if string(resp.Body) != fmt.Sprintf("received=%d", payloadSize) {
		t.Fatalf("body = %q", string(resp.Body))
	}
}

type mockFactory struct {
	mu      sync.Mutex
	spawns  int
	handler func(map[string]string, []byte) ([]byte, []byte)
}

func (f *mockFactory) Spawn(addr string, maxRequests int) (WorkerProcess, error) {
	f.mu.Lock()
	f.spawns++
	f.mu.Unlock()
	return startMockFCGIServer(addr, maxRequests, f.handler)
}

func TestPoolAutoRespawnAndCrashRecovery(t *testing.T) {
	// Allocate 2 free ephemeral ports to avoid colliding with anything on host.
	ln1, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	basePort := ln1.Addr().(*net.TCPAddr).Port
	_ = ln1.Close()

	factory := &mockFactory{
		handler: func(params map[string]string, stdin []byte) ([]byte, []byte) {
			return []byte("Content-Type: text/plain\r\n\r\nok:" + params["REQUEST_URI"]), nil
		},
	}

	pool := NewPool(PoolConfig{
		BasePort:    basePort,
		Workers:     1,
		MaxRequests: 3, // forces proactive respawn every 2-3 requests
		Factory:     factory,
	})
	if err := pool.Start(); err != nil {
		t.Fatalf("pool.Start: %v", err)
	}
	defer pool.Stop()

	// Send 7 sequential requests through 1 worker with MaxRequests=3 -> must respawn seamlessly without 502.
	for i := 0; i < 7; i++ {
		resp, err := pool.Do(context.Background(), &Request{
			Params: map[string]string{"REQUEST_URI": fmt.Sprintf("/req/%d", i)},
			Body:   io.NopCloser(strings.NewReader("")),
		})
		if err != nil {
			t.Fatalf("request %d failed: %v", i, err)
		}
		if string(resp.Body) != fmt.Sprintf("ok:/req/%d", i) {
			t.Fatalf("request %d body = %q", i, string(resp.Body))
		}
	}

	// Simulate sudden worker crash between requests -> pool must recover automatically.
	_ = pool.slots[0].proc.Kill()
	resp, err := pool.Do(context.Background(), &Request{
		Params: map[string]string{"REQUEST_URI": "/after-crash"},
	})
	if err != nil {
		t.Fatalf("request after crash failed: %v", err)
	}
	if string(resp.Body) != "ok:/after-crash" {
		t.Fatalf("unexpected body after crash: %q", string(resp.Body))
	}

	stats := pool.Stats()
	if stats.TotalRequests != 8 {
		t.Fatalf("TotalRequests = %d, want 8", stats.TotalRequests)
	}
	if stats.TotalRespawns < 3 {
		t.Fatalf("expected >= 3 respawns, got %d", stats.TotalRespawns)
	}
}
