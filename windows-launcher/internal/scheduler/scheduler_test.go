package scheduler

import (
	"context"
	"errors"
	"sync/atomic"
	"testing"
	"time"
)

func TestSchedulerNonOverlappingAndResilientAndStopsCleanly(t *testing.T) {
	var inFlight atomic.Int32
	var overlapDetected atomic.Bool
	var runs atomic.Int32

	s := New([]Job{
		{
			Name:     "slow-job",
			Interval: 20 * time.Millisecond,
			Timeout:  time.Second,
			Run: func(ctx context.Context) error {
				if inFlight.Add(1) > 1 {
					overlapDetected.Store(true)
				}
				defer inFlight.Add(-1)
				n := runs.Add(1)
				time.Sleep(35 * time.Millisecond)
				if n == 1 {
					return errors.New("transient error")
				}
				return nil
			},
		},
	}, nil)

	s.Start(context.Background())
	time.Sleep(130 * time.Millisecond)
	s.Stop()

	if overlapDetected.Load() {
		t.Fatalf("detected overlapping job execution")
	}
	if runs.Load() < 2 {
		t.Fatalf("expected >= 2 runs, got %d", runs.Load())
	}

	st := s.Status()
	if len(st) != 1 || st[0].ErrorCount != 1 || st[0].LastError != "" {
		t.Fatalf("unexpected job status: %+v", st)
	}
}

func TestDefaultCBTJobsParity(t *testing.T) {
	jobs := DefaultCBTJobs(func(ctx context.Context, extra []string, args ...string) error {
		return nil
	})
	want := map[string]time.Duration{
		"finalize:expired": 60 * time.Second,
		"deps:probe":       10 * time.Second,
		"kiosk:prune":      60 * time.Second,
		"imports:work":     2 * time.Second,
	}
	if len(jobs) != len(want) {
		t.Fatalf("got %d jobs, want %d", len(jobs), len(want))
	}
	for _, j := range jobs {
		if want[j.Name] != j.Interval {
			t.Fatalf("job %s interval = %v, want %v", j.Name, j.Interval, want[j.Name])
		}
	}
}
