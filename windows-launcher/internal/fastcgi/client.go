package fastcgi

import (
	"bufio"
	"bytes"
	"context"
	"encoding/binary"
	"errors"
	"fmt"
	"io"
	"net"
	"net/http"
	"strconv"
	"strings"
	"time"
)

const (
	fcgiVersion1 = 1

	fcgiBeginRequest = 1
	fcgiAbortRequest = 2
	fcgiEndRequest   = 3
	fcgiParams       = 4
	fcgiStdin        = 5
	fcgiStdout       = 6
	fcgiStderr       = 7

	fcgiResponder = 1

	fcgiHeaderLen   = 8
	fcgiMaxChunkLen = 32768
)

// Request represents a FastCGI execution request.
type Request struct {
	Params map[string]string
	Body   io.Reader
}

// Response represents a parsed CGI response from FastCGI.
type Response struct {
	StatusCode int
	Header     http.Header
	Body       []byte
	Stderr     string
}

type recordHeader struct {
	Version       uint8
	Type          uint8
	RequestID     uint16
	ContentLength uint16
	PaddingLength uint8
	Reserved      uint8
}

// Do executes a single FastCGI request against addr (e.g. "127.0.0.1:19001").
// It streams stdin concurrently with reading stdout/stderr so large (50 MB)
// multipart uploads cannot deadlock if PHP responds early.
func Do(ctx context.Context, addr string, req *Request, dialTimeout, rwTimeout time.Duration) (*Response, error) {
	if dialTimeout <= 0 {
		dialTimeout = 5 * time.Second
	}
	if rwTimeout <= 0 {
		rwTimeout = 120 * time.Second
	}

	dialer := &net.Dialer{Timeout: dialTimeout}
	conn, err := dialer.DialContext(ctx, "tcp", addr)
	if err != nil {
		return nil, &TransportError{Op: "dial", Addr: addr, Err: err}
	}
	defer conn.Close()

	// Cancel in-flight I/O if context expires.
	done := make(chan struct{})
	defer close(done)
	go func() {
		select {
		case <-ctx.Done():
			_ = conn.SetDeadline(time.Now())
		case <-done:
		}
	}()

	_ = conn.SetDeadline(time.Now().Add(rwTimeout))

	const reqID uint16 = 1

	// Write BEGIN_REQUEST + PARAMS synchronously first.
	if err := writeBeginRequest(conn, reqID); err != nil {
		return nil, &TransportError{Op: "write_begin", Addr: addr, Err: err}
	}
	if err := writeParams(conn, reqID, req.Params); err != nil {
		return nil, &TransportError{Op: "write_params", Addr: addr, Err: err}
	}

	// Stream STDIN concurrently so large uploads don't deadlock on early PHP response.
	stdinErrCh := make(chan error, 1)
	go func() {
		stdinErrCh <- writeStdin(conn, reqID, req.Body)
	}()

	var stdoutBuf bytes.Buffer
	var stderrBuf bytes.Buffer
	var readErr error
	gotEnd := false

	br := bufio.NewReaderSize(conn, 32*1024)
	for {
		recType, _, payload, err := readRecord(br)
		if err != nil {
			if errors.Is(err, io.EOF) && stdoutBuf.Len() > 0 {
				break
			}
			readErr = &TransportError{Op: "read_record", Addr: addr, Err: err}
			break
		}
		switch recType {
		case fcgiStdout:
			if len(payload) > 0 {
				stdoutBuf.Write(payload)
			}
		case fcgiStderr:
			if len(payload) > 0 {
				stderrBuf.Write(payload)
			}
		case fcgiEndRequest:
			gotEnd = true
		}
		if gotEnd {
			break
		}
	}

	// Wait briefly for stdin writer to finish.
	select {
	case werr := <-stdinErrCh:
		if readErr == nil && werr != nil && !gotEnd {
			readErr = &TransportError{Op: "write_stdin", Addr: addr, Err: werr}
		}
	case <-time.After(2 * time.Second):
	}

	if readErr != nil {
		return nil, readErr
	}

	resp, err := parseCGIResponse(stdoutBuf.Bytes(), stderrBuf.String())
	if err != nil {
		return nil, err
	}
	return resp, nil
}

// TransportError signals a network/socket-level failure before receiving a valid CGI response.
type TransportError struct {
	Op   string
	Addr string
	Err  error
}

func (e *TransportError) Error() string {
	return fmt.Sprintf("fastcgi %s %s: %v", e.Op, e.Addr, e.Err)
}

func (e *TransportError) Unwrap() error { return e.Err }

func writeRecord(w io.Writer, recType uint8, reqID uint16, payload []byte) error {
	padLen := uint8((8 - (len(payload) % 8)) % 8)
	var hdr [fcgiHeaderLen]byte
	hdr[0] = fcgiVersion1
	hdr[1] = recType
	binary.BigEndian.PutUint16(hdr[2:4], reqID)
	binary.BigEndian.PutUint16(hdr[4:6], uint16(len(payload)))
	hdr[6] = padLen
	hdr[7] = 0

	if _, err := w.Write(hdr[:]); err != nil {
		return err
	}
	if len(payload) > 0 {
		if _, err := w.Write(payload); err != nil {
			return err
		}
	}
	if padLen > 0 {
		var pad [8]byte
		if _, err := w.Write(pad[:padLen]); err != nil {
			return err
		}
	}
	return nil
}

func writeBeginRequest(w io.Writer, reqID uint16) error {
	var body [8]byte
	binary.BigEndian.PutUint16(body[0:2], fcgiResponder)
	body[2] = 0 // Do not keep connection alive (safest for Windows php-cgi.exe)
	return writeRecord(w, fcgiBeginRequest, reqID, body[:])
}

func writeParams(w io.Writer, reqID uint16, params map[string]string) error {
	var buf bytes.Buffer
	for k, v := range params {
		encodeNameValue(&buf, k, v)
	}
	data := buf.Bytes()
	for len(data) > 0 {
		n := len(data)
		if n > fcgiMaxChunkLen {
			n = fcgiMaxChunkLen
		}
		if err := writeRecord(w, fcgiParams, reqID, data[:n]); err != nil {
			return err
		}
		data = data[n:]
	}
	// Empty PARAMS record terminates the parameter stream.
	return writeRecord(w, fcgiParams, reqID, nil)
}

func encodeNameValue(buf *bytes.Buffer, name, val string) {
	writeLen(buf, len(name))
	writeLen(buf, len(val))
	buf.WriteString(name)
	buf.WriteString(val)
}

func writeLen(buf *bytes.Buffer, n int) {
	if n < 128 {
		buf.WriteByte(byte(n))
		return
	}
	var b [4]byte
	binary.BigEndian.PutUint32(b[:], uint32(n)|0x80000000)
	buf.Write(b[:])
}

func writeStdin(w io.Writer, reqID uint16, body io.Reader) error {
	if body != nil {
		chunk := make([]byte, fcgiMaxChunkLen)
		for {
			n, err := body.Read(chunk)
			if n > 0 {
				if werr := writeRecord(w, fcgiStdin, reqID, chunk[:n]); werr != nil {
					return werr
				}
			}
			if err == io.EOF {
				break
			}
			if err != nil {
				return err
			}
		}
	}
	// Empty STDIN record signals EOF.
	return writeRecord(w, fcgiStdin, reqID, nil)
}

func readRecord(r *bufio.Reader) (uint8, uint16, []byte, error) {
	var hdr [fcgiHeaderLen]byte
	if _, err := io.ReadFull(r, hdr[:]); err != nil {
		return 0, 0, nil, err
	}
	recType := hdr[1]
	reqID := binary.BigEndian.Uint16(hdr[2:4])
	contentLen := binary.BigEndian.Uint16(hdr[4:6])
	padLen := hdr[6]

	var payload []byte
	if contentLen > 0 {
		payload = make([]byte, contentLen)
		if _, err := io.ReadFull(r, payload); err != nil {
			return 0, 0, nil, err
		}
	}
	if padLen > 0 {
		if _, err := r.Discard(int(padLen)); err != nil {
			return 0, 0, nil, err
		}
	}
	return recType, reqID, payload, nil
}

// parseCGIResponse parses CGI headers + body from raw FCGI_STDOUT, preserving
// duplicate headers (especially multiple Set-Cookie headers) and CGI Status.
func parseCGIResponse(raw []byte, stderr string) (*Response, error) {
	headerBytes, bodyBytes, found := splitHeaderBody(raw)
	if !found {
		return nil, fmt.Errorf("malformed CGI response: missing header separator (len=%d)", len(raw))
	}

	hdr := make(http.Header)
	statusCode := http.StatusOK
	hasLocation := false

	lines := strings.Split(strings.ReplaceAll(string(headerBytes), "\r\n", "\n"), "\n")
	for _, line := range lines {
		if strings.TrimSpace(line) == "" {
			continue
		}
		colon := strings.IndexByte(line, ':')
		if colon <= 0 {
			continue
		}
		key := strings.TrimSpace(line[:colon])
		val := strings.TrimSpace(line[colon+1:])
		if strings.EqualFold(key, "Status") {
			fields := strings.Fields(val)
			if len(fields) > 0 {
				if code, err := strconv.Atoi(fields[0]); err == nil && code >= 100 && code <= 999 {
					statusCode = code
				}
			}
			continue
		}
		if strings.EqualFold(key, "Location") {
			hasLocation = true
		}
		// Add (not Set) preserves multiple Set-Cookie headers!
		hdr.Add(key, val)
	}

	if hasLocation && statusCode == http.StatusOK {
		statusCode = http.StatusFound
	}

	return &Response{
		StatusCode: statusCode,
		Header:     hdr,
		Body:       bodyBytes,
		Stderr:     stderr,
	}, nil
}

func splitHeaderBody(raw []byte) ([]byte, []byte, bool) {
	if idx := bytes.Index(raw, []byte("\r\n\r\n")); idx >= 0 {
		return raw[:idx], raw[idx+4:], true
	}
	if idx := bytes.Index(raw, []byte("\n\n")); idx >= 0 {
		return raw[:idx], raw[idx+2:], true
	}
	return nil, nil, false
}
