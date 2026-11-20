//go:build windows

package winos

import (
	"fmt"
	"os/exec"
	"syscall"
	"unsafe"
)

const (
	infoClassExtendedLimit       = 9
	jobObjectLimitKillOnJobClose = 0x00002000
	processTerminate             = 0x0001
	processSetQuota              = 0x0100
	createNoWindow               = 0x08000000
)

var (
	kernel32                 = syscall.NewLazyDLL("kernel32.dll")
	procCreateJobObjectW     = kernel32.NewProc("CreateJobObjectW")
	procSetInfoJobObject     = kernel32.NewProc("SetInformationJobObject")
	procAssignProcessToJob   = kernel32.NewProc("AssignProcessToJobObject")
	procOpenProcess          = kernel32.NewProc("OpenProcess")
	procCloseHandle          = kernel32.NewProc("CloseHandle")
)

type jobObjectBasicLimitInformation struct {
	PerProcessUserTimeLimit int64
	PerJobUserTimeLimit     int64
	LimitFlags              uint32
	MinimumWorkingSetSize   uintptr
	MaximumWorkingSetSize   uintptr
	ActiveProcessLimit      uint32
	Affinity                uintptr
	PriorityClass           uint32
	SchedulingClass         uint32
}

type ioCounters struct {
	ReadOperationCount  uint64
	WriteOperationCount uint64
	OtherOperationCount uint64
	ReadTransferCount   uint64
	WriteTransferCount  uint64
	OtherTransferCount  uint64
}

type jobObjectExtendedLimitInformation struct {
	BasicLimitInformation jobObjectBasicLimitInformation
	IoInfo                ioCounters
	ProcessMemoryLimit    uintptr
	JobMemoryLimit        uintptr
	PeakProcessMemoryUsed uintptr
	PeakJobMemoryUsed     uintptr
}

// JobObject binds child processes to a Win32 Job Object configured with
// JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE so no orphaned mysqld/redis/php-cgi
// processes remain if cbt-server.exe terminates unexpectedly.
type JobObject struct {
	handle syscall.Handle
}

// NewJobObject creates a Windows Job Object with KILL_ON_JOB_CLOSE enabled.
func NewJobObject() (*JobObject, error) {
	r1, _, err := procCreateJobObjectW.Call(0, 0)
	if r1 == 0 {
		return nil, fmt.Errorf("CreateJobObjectW failed: %w", err)
	}
	handle := syscall.Handle(r1)

	var info jobObjectExtendedLimitInformation
	info.BasicLimitInformation.LimitFlags = jobObjectLimitKillOnJobClose

	r2, _, err2 := procSetInfoJobObject.Call(
		uintptr(handle),
		uintptr(infoClassExtendedLimit),
		uintptr(unsafe.Pointer(&info)),
		unsafe.Sizeof(info),
	)
	if r2 == 0 {
		_, _, _ = procCloseHandle.Call(uintptr(handle))
		return nil, fmt.Errorf("SetInformationJobObject(KILL_ON_JOB_CLOSE) failed: %w", err2)
	}
	return &JobObject{handle: handle}, nil
}

// Assign attaches a started child process PID to the Job Object.
func (j *JobObject) Assign(pid int) error {
	if j == nil || j.handle == 0 || pid <= 0 {
		return nil
	}
	procH, _, err := procOpenProcess.Call(
		uintptr(processSetQuota|processTerminate),
		0,
		uintptr(uint32(pid)),
	)
	if procH == 0 {
		return fmt.Errorf("OpenProcess(%d) failed: %w", pid, err)
	}
	defer procCloseHandle.Call(procH)

	r1, _, err2 := procAssignProcessToJob.Call(uintptr(j.handle), procH)
	if r1 == 0 {
		return fmt.Errorf("AssignProcessToJobObject(%d) failed: %w", pid, err2)
	}
	return nil
}

// Close releases the Job Object handle (which terminates any remaining child processes).
func (j *JobObject) Close() error {
	if j == nil || j.handle == 0 {
		return nil
	}
	h := j.handle
	j.handle = 0
	r1, _, err := procCloseHandle.Call(uintptr(h))
	if r1 == 0 {
		return err
	}
	return nil
}

// PrepareChildCmd configures a child process to run without spawning a console window.
func PrepareChildCmd(cmd *exec.Cmd) {
	if cmd.SysProcAttr == nil {
		cmd.SysProcAttr = &syscall.SysProcAttr{}
	}
	cmd.SysProcAttr.HideWindow = true
	cmd.SysProcAttr.CreationFlags |= createNoWindow
}
