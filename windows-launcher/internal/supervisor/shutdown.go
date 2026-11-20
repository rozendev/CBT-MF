package supervisor

import (
	"bufio"
	"context"
	"errors"
	"fmt"
	"io"
	"net"
	"os"
	"os/exec"
	"strconv"
	"strings"
	"time"

	"cbt-mf/windows-launcher/internal/winos"
)

// encodeRESP formats a Redis RESP array command cleanly for arbitrary binary/password strings.
func encodeRESP(args ...string) []byte {
	var b strings.Builder
	fmt.Fprintf(&b, "*%d\r\n", len(args))
	for _, a := range args {
		fmt.Fprintf(&b, "$%d\r\n%s\r\n", len(a), a)
	}
	return []byte(b.String())
}

// PingRedis checks Redis TCP connectivity + AUTH (if configured) + PING -> +PONG.
func PingRedis(addr, password string, timeout time.Duration) error {
	if timeout <= 0 {
		timeout = 2 * time.Second
	}
	conn, err := net.DialTimeout("tcp", addr, timeout)
	if err != nil {
		return err
	}
	defer conn.Close()
	_ = conn.SetDeadline(time.Now().Add(timeout))
	r := bufio.NewReader(conn)

	if password != "" {
		if _, err := conn.Write(encodeRESP("AUTH", password)); err != nil {
			return fmt.Errorf("redis AUTH write: %w", err)
		}
		line, err := r.ReadString('\n')
		if err != nil {
			return fmt.Errorf("redis AUTH read: %w", err)
		}
		if !strings.HasPrefix(line, "+OK") {
			return fmt.Errorf("redis AUTH rejected: %s", strings.TrimSpace(line))
		}
	}

	if _, err := conn.Write(encodeRESP("PING")); err != nil {
		return fmt.Errorf("redis PING write: %w", err)
	}
	line, err := r.ReadString('\n')
	if err != nil {
		return fmt.Errorf("redis PING read: %w", err)
	}
	if !strings.HasPrefix(line, "+PONG") {
		return fmt.Errorf("redis PING unexpected reply: %s", strings.TrimSpace(line))
	}
	return nil
}

// ShutdownRedis sends RESP AUTH (if needed) + SHUTDOWN SAVE over TCP so Redis persists
// AOF/RDB cleanly before terminating.
func ShutdownRedis(addr, password string, timeout time.Duration) error {
	if timeout <= 0 {
		timeout = 5 * time.Second
	}
	conn, err := net.DialTimeout("tcp", addr, timeout)
	if err != nil {
		return err
	}
	defer conn.Close()
	_ = conn.SetDeadline(time.Now().Add(timeout))
	r := bufio.NewReader(conn)

	if password != "" {
		if _, err := conn.Write(encodeRESP("AUTH", password)); err != nil {
			return fmt.Errorf("redis AUTH write: %w", err)
		}
		line, err := r.ReadString('\n')
		if err != nil {
			return fmt.Errorf("redis AUTH read: %w", err)
		}
		if !strings.HasPrefix(line, "+OK") {
			return fmt.Errorf("redis AUTH rejected: %s", strings.TrimSpace(line))
		}
	}

	if _, err := conn.Write(encodeRESP("SHUTDOWN", "SAVE")); err != nil {
		return fmt.Errorf("redis SHUTDOWN SAVE write: %w", err)
	}
	line, err := r.ReadString('\n')
	if err != nil {
		// On successful SHUTDOWN SAVE, Redis closes the connection immediately (EOF).
		if errors.Is(err, io.EOF) || strings.Contains(err.Error(), "reset") || strings.Contains(err.Error(), "closed") {
			return nil
		}
		return err
	}
	if strings.HasPrefix(line, "-") {
		return fmt.Errorf("redis SHUTDOWN SAVE error: %s", strings.TrimSpace(line))
	}
	return nil
}

// ShutdownMariaDB invokes mysqladmin/mariadb-admin shutdown using MYSQL_PWD in env
// (never passing the root password on the command line). If rootPassword is rejected
// (e.g., MariaDB was stopped before initial provisioning set root's password), it
// retries once without a password.
func ShutdownMariaDB(ctx context.Context, adminBin, host string, port int, rootPassword string) error {
	if adminBin == "" {
		return errors.New("mariadb-admin binary not found")
	}
	tryShutdown := func(pw string) error {
		cctx, cancel := context.WithTimeout(ctx, 10*time.Second)
		defer cancel()

		cmd := exec.CommandContext(
			cctx,
			adminBin,
			"--protocol=TCP",
			"--host="+host,
			"--port="+strconv.Itoa(port),
			"--user=root",
			"shutdown",
		)
		winos.PrepareChildCmd(cmd)
		env := make([]string, 0, len(os.Environ())+1)
		for _, kv := range os.Environ() {
			if strings.HasPrefix(strings.ToUpper(kv), "MYSQL_PWD=") {
				continue
			}
			env = append(env, kv)
		}
		if pw != "" {
			env = append(env, "MYSQL_PWD="+pw)
		}
		cmd.Env = env

		out, err := cmd.CombinedOutput()
		if err != nil {
			return fmt.Errorf("mariadb shutdown failed: %w (%s)", err, strings.TrimSpace(string(out)))
		}
		return nil
	}

	err := tryShutdown(rootPassword)
	if err != nil && rootPassword != "" && strings.Contains(strings.ToLower(err.Error()), "access denied") {
		if err2 := tryShutdown(""); err2 == nil {
			return nil
		}
	}
	return err
}
