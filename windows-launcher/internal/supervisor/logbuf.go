package supervisor

import (
	"bytes"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"sync"
	"time"
)

// LogEntry represents one timestamped line in the live ring buffer.
type LogEntry struct {
	Seq       int64  `json:"seq"`
	Timestamp string `json:"ts"`
	Message   string `json:"msg"`
}

// LogBuffer is a thread-safe bounded ring buffer with optional file mirroring.
type LogBuffer struct {
	mu      sync.Mutex
	max     int
	nextSeq int64
	entries []LogEntry
	file    *os.File
}

// NewLogBuffer creates a ring buffer retaining the most recent maxEntries lines.
func NewLogBuffer(maxEntries int, logFilePath string) *LogBuffer {
	if maxEntries <= 0 {
		maxEntries = 500
	}
	lb := &LogBuffer{
		max:     maxEntries,
		entries: make([]LogEntry, 0, maxEntries),
	}
	if logFilePath != "" {
		if err := os.MkdirAll(filepath.Dir(logFilePath), 0o700); err == nil {
			if f, err := os.OpenFile(logFilePath, os.O_CREATE|os.O_WRONLY|os.O_APPEND, 0o600); err == nil {
				lb.file = f
			}
		}
	}
	return lb
}

// Logf appends a formatted line to the ring buffer and optional log file.
func (l *LogBuffer) Logf(format string, args ...any) {
	msg := fmt.Sprintf(format, args...)
	ts := time.Now().Format("2006-01-02 15:04:05")

	l.mu.Lock()
	l.nextSeq++
	entry := LogEntry{
		Seq:       l.nextSeq,
		Timestamp: ts,
		Message:   msg,
	}
	if len(l.entries) >= l.max {
		copy(l.entries, l.entries[1:])
		l.entries[len(l.entries)-1] = entry
	} else {
		l.entries = append(l.entries, entry)
	}
	if l.file != nil {
		_, _ = fmt.Fprintf(l.file, "[%s] %s\n", ts, msg)
	}
	l.mu.Unlock()
}

// Since returns all buffered entries with Seq > afterSeq.
func (l *LogBuffer) Since(afterSeq int64) []LogEntry {
	l.mu.Lock()
	defer l.mu.Unlock()
	out := make([]LogEntry, 0, len(l.entries))
	for _, e := range l.entries {
		if e.Seq > afterSeq {
			out = append(out, e)
		}
	}
	return out
}

// Close closes the underlying log file if open.
func (l *LogBuffer) Close() {
	l.mu.Lock()
	defer l.mu.Unlock()
	if l.file != nil {
		_ = l.file.Close()
		l.file = nil
	}
}

// LineWriter returns an io.Writer that forwards complete lines with a component prefix.
func (l *LogBuffer) LineWriter(prefix string) io.Writer {
	return &prefixLineWriter{lb: l, prefix: prefix}
}

type prefixLineWriter struct {
	lb     *LogBuffer
	prefix string
	mu     sync.Mutex
	buf    bytes.Buffer
}

func (w *prefixLineWriter) Write(p []byte) (int, error) {
	w.mu.Lock()
	defer w.mu.Unlock()
	w.buf.Write(p)
	for {
		b := w.buf.Bytes()
		idx := bytes.IndexByte(b, '\n')
		if idx < 0 {
			break
		}
		line := string(bytes.TrimRight(b[:idx], "\r"))
		w.buf.Next(idx + 1)
		if line != "" {
			w.lb.Logf("[%s] %s", w.prefix, line)
		}
	}
	return len(p), nil
}
