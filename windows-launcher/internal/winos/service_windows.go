//go:build windows

package winos

import (
	"context"
	"fmt"
	"strings"
	"sync"
	"syscall"
	"time"
	"unsafe"
)

const (
	scManagerAllAccess       = 0xF003F
	serviceAllAccess         = 0xF01FF
	serviceWin32OwnProcess   = 0x00000010
	serviceAutoStart         = 0x00000002
	serviceErrorNormal       = 0x00000001
	serviceConfigDescription = 1

	serviceStopped       = 1
	serviceStartPending  = 2
	serviceStopPending   = 3
	serviceRunning       = 4

	serviceAcceptStop        = 0x00000001
	serviceAcceptShutdown    = 0x00000004
	serviceControlStop       = 0x00000001
	serviceControlInterrogate = 0x00000004
	serviceControlShutdown   = 0x00000005
)

var (
	advapi32                    = syscall.NewLazyDLL("advapi32.dll")
	procOpenSCManagerW          = advapi32.NewProc("OpenSCManagerW")
	procCloseServiceHandle      = advapi32.NewProc("CloseServiceHandle")
	procCreateServiceW          = advapi32.NewProc("CreateServiceW")
	procOpenServiceW            = advapi32.NewProc("OpenServiceW")
	procDeleteService           = advapi32.NewProc("DeleteService")
	procStartServiceW           = advapi32.NewProc("StartServiceW")
	procControlService          = advapi32.NewProc("ControlService")
	procQueryServiceStatus      = advapi32.NewProc("QueryServiceStatus")
	procChangeServiceConfig2W   = advapi32.NewProc("ChangeServiceConfig2W")
	procStartServiceCtrlDispW   = advapi32.NewProc("StartServiceCtrlDispatcherW")
	procRegisterServiceCtrlExW  = advapi32.NewProc("RegisterServiceCtrlHandlerExW")
	procSetServiceStatus        = advapi32.NewProc("SetServiceStatus")
)

type serviceStatus struct {
	ServiceType             uint32
	CurrentState            uint32
	ControlsAccepted        uint32
	Win32ExitCode           uint32
	ServiceSpecificExitCode uint32
	CheckPoint              uint32
	WaitHint                uint32
}

type serviceTableEntryW struct {
	ServiceName *uint16
	ServiceProc uintptr
}

type serviceDescriptionW struct {
	Description *uint16
}

func quoteWinArg(s string) string {
	if !strings.ContainsAny(s, " \t\"") {
		return s
	}
	return `"` + strings.ReplaceAll(s, `"`, `\"`) + `"`
}

func formatBinPath(exePath string, args []string) string {
	parts := make([]string, 0, 1+len(args))
	parts = append(parts, quoteWinArg(exePath))
	for _, a := range args {
		parts = append(parts, quoteWinArg(a))
	}
	return strings.Join(parts, " ")
}

// InstallService registers cbt-server.exe as an auto-start Windows Service.
func InstallService(name, displayName, description, exePath string, args []string) error {
	scm, _, err := procOpenSCManagerW.Call(0, 0, uintptr(scManagerAllAccess))
	if scm == 0 {
		return fmt.Errorf("OpenSCManagerW failed (jalankan sebagai Administrator): %w", err)
	}
	defer procCloseServiceHandle.Call(scm)

	namePtr, _ := syscall.UTF16PtrFromString(name)
	dispPtr, _ := syscall.UTF16PtrFromString(displayName)
	binPtr, _ := syscall.UTF16PtrFromString(formatBinPath(exePath, args))

	svc, _, err := procCreateServiceW.Call(
		scm,
		uintptr(unsafe.Pointer(namePtr)),
		uintptr(unsafe.Pointer(dispPtr)),
		uintptr(serviceAllAccess),
		uintptr(serviceWin32OwnProcess),
		uintptr(serviceAutoStart),
		uintptr(serviceErrorNormal),
		uintptr(unsafe.Pointer(binPtr)),
		0, 0, 0, 0, 0,
	)
	if svc == 0 {
		return fmt.Errorf("CreateServiceW(%s) failed: %w", name, err)
	}
	defer procCloseServiceHandle.Call(svc)

	if description != "" {
		descPtr, _ := syscall.UTF16PtrFromString(description)
		desc := serviceDescriptionW{Description: descPtr}
		_, _, _ = procChangeServiceConfig2W.Call(
			svc,
			uintptr(serviceConfigDescription),
			uintptr(unsafe.Pointer(&desc)),
		)
	}
	return nil
}

// UninstallService stops (if running) and deletes the Windows Service.
func UninstallService(name string) error {
	scm, _, err := procOpenSCManagerW.Call(0, 0, uintptr(scManagerAllAccess))
	if scm == 0 {
		return fmt.Errorf("OpenSCManagerW failed (jalankan sebagai Administrator): %w", err)
	}
	defer procCloseServiceHandle.Call(scm)

	namePtr, _ := syscall.UTF16PtrFromString(name)
	svc, _, err := procOpenServiceW.Call(scm, uintptr(unsafe.Pointer(namePtr)), uintptr(serviceAllAccess))
	if svc == 0 {
		return fmt.Errorf("OpenServiceW(%s) failed: %w", name, err)
	}
	defer procCloseServiceHandle.Call(svc)

	var st serviceStatus
	_, _, _ = procControlService.Call(svc, uintptr(serviceControlStop), uintptr(unsafe.Pointer(&st)))
	deadline := time.Now().Add(15 * time.Second)
	for time.Now().Before(deadline) {
		r1, _, _ := procQueryServiceStatus.Call(svc, uintptr(unsafe.Pointer(&st)))
		if r1 == 0 || st.CurrentState == serviceStopped {
			break
		}
		time.Sleep(300 * time.Millisecond)
	}

	r1, _, err := procDeleteService.Call(svc)
	if r1 == 0 {
		return fmt.Errorf("DeleteService(%s) failed: %w", name, err)
	}
	return nil
}

// StartService starts an installed Windows Service.
func StartService(name string) error {
	scm, _, err := procOpenSCManagerW.Call(0, 0, uintptr(scManagerAllAccess))
	if scm == 0 {
		return fmt.Errorf("OpenSCManagerW failed (jalankan sebagai Administrator): %w", err)
	}
	defer procCloseServiceHandle.Call(scm)

	namePtr, _ := syscall.UTF16PtrFromString(name)
	svc, _, err := procOpenServiceW.Call(scm, uintptr(unsafe.Pointer(namePtr)), uintptr(serviceAllAccess))
	if svc == 0 {
		return fmt.Errorf("OpenServiceW(%s) failed: %w", name, err)
	}
	defer procCloseServiceHandle.Call(svc)

	r1, _, err := procStartServiceW.Call(svc, 0, 0)
	if r1 == 0 {
		return fmt.Errorf("StartServiceW(%s) failed: %w", name, err)
	}
	return nil
}

// StopService sends STOP to a running Windows Service and waits up to 20s for stop.
func StopService(name string) error {
	scm, _, err := procOpenSCManagerW.Call(0, 0, uintptr(scManagerAllAccess))
	if scm == 0 {
		return fmt.Errorf("OpenSCManagerW failed (jalankan sebagai Administrator): %w", err)
	}
	defer procCloseServiceHandle.Call(scm)

	namePtr, _ := syscall.UTF16PtrFromString(name)
	svc, _, err := procOpenServiceW.Call(scm, uintptr(unsafe.Pointer(namePtr)), uintptr(serviceAllAccess))
	if svc == 0 {
		return fmt.Errorf("OpenServiceW(%s) failed: %w", name, err)
	}
	defer procCloseServiceHandle.Call(svc)

	var st serviceStatus
	r1, _, err := procControlService.Call(svc, uintptr(serviceControlStop), uintptr(unsafe.Pointer(&st)))
	if r1 == 0 {
		return fmt.Errorf("ControlService(STOP, %s) failed: %w", name, err)
	}

	deadline := time.Now().Add(20 * time.Second)
	for time.Now().Before(deadline) {
		r2, _, _ := procQueryServiceStatus.Call(svc, uintptr(unsafe.Pointer(&st)))
		if r2 == 0 || st.CurrentState == serviceStopped {
			return nil
		}
		time.Sleep(300 * time.Millisecond)
	}
	return fmt.Errorf("service %s did not stop within 20s", name)
}

var (
	activeSvcMu   sync.Mutex
	activeSvcName string
	activeSvcRun  func(ctx context.Context) error
	activeSvcErr  error
)

// RunAsService connects to the Windows Service Control Manager and runs fn until
// SCM sends SERVICE_CONTROL_STOP or SERVICE_CONTROL_SHUTDOWN.
func RunAsService(name string, fn func(ctx context.Context) error) error {
	activeSvcMu.Lock()
	activeSvcName = name
	activeSvcRun = fn
	activeSvcErr = nil
	activeSvcMu.Unlock()

	namePtr, _ := syscall.UTF16PtrFromString(name)
	serviceMainCb := syscall.NewCallback(serviceMain)

	table := [2]serviceTableEntryW{
		{ServiceName: namePtr, ServiceProc: serviceMainCb},
		{ServiceName: nil, ServiceProc: 0},
	}

	r1, _, err := procStartServiceCtrlDispW.Call(uintptr(unsafe.Pointer(&table[0])))
	if r1 == 0 {
		return fmt.Errorf("StartServiceCtrlDispatcherW failed: %w", err)
	}

	activeSvcMu.Lock()
	runErr := activeSvcErr
	activeSvcMu.Unlock()
	return runErr
}

func setSvcStatus(handle uintptr, state, accepted, exitCode, waitHint uint32) {
	st := serviceStatus{
		ServiceType:      serviceWin32OwnProcess,
		CurrentState:     state,
		ControlsAccepted: accepted,
		Win32ExitCode:    exitCode,
		WaitHint:         waitHint,
	}
	_, _, _ = procSetServiceStatus.Call(handle, uintptr(unsafe.Pointer(&st)))
}

func serviceMain(argc uint32, argv **uint16) uintptr {
	activeSvcMu.Lock()
	name := activeSvcName
	fn := activeSvcRun
	activeSvcMu.Unlock()

	ctx, cancel := context.WithCancel(context.Background())
	defer cancel()

	var statusHandle uintptr
	handlerCb := syscall.NewCallback(func(control, eventType uint32, eventData, ctxPtr uintptr) uintptr {
		switch control {
		case serviceControlStop, serviceControlShutdown:
			if statusHandle != 0 {
				setSvcStatus(statusHandle, serviceStopPending, 0, 0, 20000)
			}
			cancel()
			return 0
		case serviceControlInterrogate:
			return 0
		default:
			return 0
		}
	})

	namePtr, _ := syscall.UTF16PtrFromString(name)
	h, _, _ := procRegisterServiceCtrlExW.Call(
		uintptr(unsafe.Pointer(namePtr)),
		handlerCb,
		0,
	)
	if h == 0 {
		return 0
	}
	statusHandle = h

	setSvcStatus(statusHandle, serviceStartPending, 0, 0, 10000)
	setSvcStatus(statusHandle, serviceRunning, serviceAcceptStop|serviceAcceptShutdown, 0, 0)

	var runErr error
	if fn != nil {
		runErr = fn(ctx)
	}
	activeSvcMu.Lock()
	activeSvcErr = runErr
	activeSvcMu.Unlock()

	var exitCode uint32
	if runErr != nil {
		exitCode = 1
	}
	setSvcStatus(statusHandle, serviceStopped, 0, exitCode, 0)
	return 0
}
