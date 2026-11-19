//go:build !windows

package winos

import (
	"context"
	"errors"
)

var errWindowsServiceUnsupported = errors.New("Windows Service commands are only supported on Windows")

func InstallService(name, displayName, description, exePath string, args []string) error {
	return errWindowsServiceUnsupported
}

func UninstallService(name string) error {
	return errWindowsServiceUnsupported
}

func StartService(name string) error {
	return errWindowsServiceUnsupported
}

func StopService(name string) error {
	return errWindowsServiceUnsupported
}

func RunAsService(name string, fn func(ctx context.Context) error) error {
	return errWindowsServiceUnsupported
}
