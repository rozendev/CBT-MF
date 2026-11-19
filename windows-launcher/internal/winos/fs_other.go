//go:build !windows

package winos

import (
	"fmt"
	"io"
	"os"
	"path/filepath"
)

// EnsureDirectoryJunction maps linkPath -> targetDir using a symlink on non-Windows systems
// so directory isolation & seed preservation logic can be tested directly on Linux.
func EnsureDirectoryJunction(linkPath, targetDir string) error {
	absLink, err := filepath.Abs(linkPath)
	if err != nil {
		return fmt.Errorf("abs link path: %w", err)
	}
	absTarget, err := filepath.Abs(targetDir)
	if err != nil {
		return fmt.Errorf("abs target path: %w", err)
	}

	if err := os.MkdirAll(absTarget, 0o700); err != nil {
		return fmt.Errorf("create target dir %s: %w", absTarget, err)
	}
	if err := os.MkdirAll(filepath.Dir(absLink), 0o755); err != nil {
		return fmt.Errorf("create link parent dir: %w", err)
	}

	fi, statErr := os.Lstat(absLink)
	if statErr == nil {
		if fi.Mode()&os.ModeSymlink != 0 {
			if resolved, rerr := filepath.EvalSymlinks(absLink); rerr == nil && filepath.Clean(resolved) == filepath.Clean(absTarget) {
				return nil
			}
			if err := os.Remove(absLink); err != nil {
				return fmt.Errorf("remove stale symlink %s: %w", absLink, err)
			}
		} else if fi.IsDir() {
			if err := copyMissingFiles(absLink, absTarget); err != nil {
				return fmt.Errorf("migrate seed files: %w", err)
			}
			if err := os.RemoveAll(absLink); err != nil {
				return fmt.Errorf("remove original dir %s: %w", absLink, err)
			}
		} else {
			if err := os.Remove(absLink); err != nil {
				return fmt.Errorf("remove file %s: %w", absLink, err)
			}
		}
	} else if !os.IsNotExist(statErr) {
		return fmt.Errorf("lstat %s: %w", absLink, statErr)
	}

	if err := os.Symlink(absTarget, absLink); err != nil {
		return fmt.Errorf("symlink %s -> %s: %w", absLink, absTarget, err)
	}
	return nil
}

// RestrictDataDirACL restricts permissions to 0700 on Unix systems.
func RestrictDataDirACL(dataDir string) error {
	if err := os.MkdirAll(dataDir, 0o700); err != nil {
		return err
	}
	return os.Chmod(dataDir, 0o700)
}

// OpenBrowser is a no-op on non-Windows builds.
func OpenBrowser(urlStr string) error {
	return nil
}

func copyMissingFiles(srcDir, dstDir string) error {
	return filepath.Walk(srcDir, func(path string, info os.FileInfo, walkErr error) error {
		if walkErr != nil {
			return walkErr
		}
		rel, err := filepath.Rel(srcDir, path)
		if err != nil {
			return err
		}
		if rel == "." {
			return nil
		}
		target := filepath.Join(dstDir, rel)
		if info.IsDir() {
			return os.MkdirAll(target, 0o755)
		}
		if _, err := os.Stat(target); err == nil {
			return nil
		}
		if err := os.MkdirAll(filepath.Dir(target), 0o755); err != nil {
			return err
		}
		in, err := os.Open(path)
		if err != nil {
			return err
		}
		defer in.Close()

		out, err := os.OpenFile(target, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o644)
		if err != nil {
			return err
		}
		defer out.Close()

		_, err = io.Copy(out, in)
		return err
	})
}
