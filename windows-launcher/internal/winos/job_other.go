//go:build !windows

package winos

import "os/exec"

// JobObject is a no-op stub on non-Windows platforms (used for Linux test execution).
type JobObject struct{}

func NewJobObject() (*JobObject, error) {
	return &JobObject{}, nil
}

func (j *JobObject) Assign(pid int) error {
	return nil
}

func (j *JobObject) Close() error {
	return nil
}

func PrepareChildCmd(cmd *exec.Cmd) {}
