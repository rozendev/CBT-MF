//go:build windows

package winos

import (
	"fmt"
	"io"
	"os"
	"os/exec"
	"os/user"
	"path/filepath"
	"strings"
)

// EnsureDirectoryJunction maps linkPath -> targetDir using an NTFS directory junction
// (mklink /J), which does not require Administrator privileges on Windows.
// If linkPath currently exists as a real directory (e.g., from a fresh zip extraction or
// src/ upgrade), any seed files not already present in targetDir are copied over before
// replacing linkPath with the junction so data/ is never overwritten.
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
		// Check if it is already a reparse point (junction or symlink) pointing to targetDir.
		if fi.Mode()&os.ModeSymlink != 0 || fi.Mode()&os.ModeIrregular != 0 {
			if resolved, rerr := filepath.EvalSymlinks(absLink); rerr == nil {
				if strings.EqualFold(filepath.Clean(resolved), filepath.Clean(absTarget)) {
					return nil
				}
			}
			// Remove stale junction/link without touching target contents.
			if err := os.Remove(absLink); err != nil {
				return fmt.Errorf("remove stale junction %s: %w", absLink, err)
			}
		} else if fi.IsDir() {
			// Real directory from zip extraction: copy seed files without overwriting data/.
			if err := copyMissingFiles(absLink, absTarget); err != nil {
				return fmt.Errorf("migrate seed files from %s to %s: %w", absLink, absTarget, err)
			}
			if err := os.RemoveAll(absLink); err != nil {
				return fmt.Errorf("remove original dir %s before junction: %w", absLink, err)
			}
		} else {
			if err := os.Remove(absLink); err != nil {
				return fmt.Errorf("remove file %s before junction: %w", absLink, err)
			}
		}
	} else if !os.IsNotExist(statErr) {
		return fmt.Errorf("lstat %s: %w", absLink, statErr)
	}

	// Create NTFS directory junction via cmd /C mklink /J (no elevation required).
	cmd := exec.Command("cmd.exe", "/C", "mklink", "/J", absLink, absTarget)
	PrepareChildCmd(cmd)
	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("mklink /J %s -> %s failed: %w (%s)", absLink, absTarget, err, strings.TrimSpace(string(out)))
	}
	return nil
}

// RestrictDataDirACL restricts NTFS permissions on dataDir to SYSTEM, Administrators,
// and the current user SID, disabling inherited permissions from parent folders.
func RestrictDataDirACL(dataDir string) error {
	absDir, err := filepath.Abs(dataDir)
	if err != nil {
		return err
	}
	if err := os.MkdirAll(absDir, 0o700); err != nil {
		return err
	}

	args := []string{
		absDir,
		"/inheritance:r",
		"/grant:r", "*S-1-5-18:(OI)(CI)F",
		"/grant:r", "*S-1-5-32-544:(OI)(CI)F",
	}
	if u, err := user.Current(); err == nil && u.Uid != "" {
		uid := u.Uid
		if !strings.HasPrefix(uid, "*") {
			uid = "*" + uid
		}
		args = append(args, "/grant:r", uid+":(OI)(CI)F")
	}

	cmd := exec.Command("icacls.exe", args...)
	PrepareChildCmd(cmd)
	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("icacls restrict %s failed: %w (%s)", absDir, err, strings.TrimSpace(string(out)))
	}
	return nil
}

// OpenBrowser opens the local control panel URL in the user's default Windows browser.
func OpenBrowser(urlStr string) error {
	cmd := exec.Command("rundll32.exe", "url.dll,FileProtocolHandler", urlStr)
	PrepareChildCmd(cmd)
	return cmd.Start()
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
			// Preserve existing file in data/.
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
