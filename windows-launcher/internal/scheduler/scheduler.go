package scheduler

import (
	"context"
	"sync"
	"time"
)

// Job defines a periodic background task.
type Job struct {
	Name     string
	Interval time.Duration
	Timeout  time.Duration
	Run      func(ctx context.Context) error
}

// JobStatus exposes runtime observability for a scheduled job.
type JobStatus struct {
	Name       string    `json:"name"`
	IntervalMs int64     `json:"interval_ms"`
	RunCount   int64     `json:"run_count"`
	ErrorCount int64     `json:"error_count"`
	Running    bool      `json:"running"`
	LastRunAt  time.Time `json:"last_run_at,omitempty"`
	LastError  string    `json:"last_error,omitempty"`
}

// Scheduler runs periodic background jobs without overlapping runs per job.
type Scheduler struct {
	jobs   []Job
	logger func(format string, args ...any)

	mu      sync.Mutex
	stats   map[string]*JobStatus
	cancel  context.CancelFunc
	wg      sync.WaitGroup
	running bool
}

// New creates a Scheduler with the provided jobs.
func New(jobs []Job, logger func(format string, args ...any)) *Scheduler {
	stats := make(map[string]*JobStatus, len(jobs))
	for _, j := range jobs {
		stats[j.Name] = &JobStatus{
			Name:       j.Name,
			IntervalMs: j.Interval.Milliseconds(),
		}
	}
	return &Scheduler{
		jobs:   jobs,
		logger: logger,
		stats:  stats,
	}
}

// DefaultCBTJobs builds the 4 standard CBT scheduled jobs matching docker-compose.yml
// (`cron` + `import-worker`):
//   - finalize:expired (60s)
//   - deps:probe (10s)
//   - kiosk:prune (60s)
//   - imports:work --once --no-header (2s)
func DefaultCBTJobs(runSpark func(ctx context.Context, extraPHPArgs []string, sparkArgs ...string) error) []Job {
	return []Job{
		{
			Name:     "finalize:expired",
			Interval: 60 * time.Second,
			Timeout:  55 * time.Second,
			Run: func(ctx context.Context) error {
				return runSpark(ctx, nil, "finalize:expired")
			},
		},
		{
			Name:     "deps:probe",
			Interval: 10 * time.Second,
			Timeout:  8 * time.Second,
			Run: func(ctx context.Context) error {
				return runSpark(ctx, nil, "deps:probe")
			},
		},
		{
			Name:     "kiosk:prune",
			Interval: 60 * time.Second,
			Timeout:  55 * time.Second,
			Run: func(ctx context.Context) error {
				return runSpark(ctx, nil, "kiosk:prune")
			},
		},
		{
			Name:     "imports:work",
			Interval: 2 * time.Second,
			Timeout:  5 * time.Minute,
			Run: func(ctx context.Context) error {
				return runSpark(ctx, []string{"-d", "memory_limit=224M"}, "imports:work", "--once", "--no-header")
			},
		},
	}
}

// Start launches all job loops in background goroutines.
func (s *Scheduler) Start(parent context.Context) {
	s.mu.Lock()
	if s.running {
		s.mu.Unlock()
		return
	}
	ctx, cancel := context.WithCancel(parent)
	s.cancel = cancel
	s.running = true
	s.mu.Unlock()

	for _, job := range s.jobs {
		j := job
		s.wg.Add(1)
		go func() {
			defer s.wg.Done()
			s.loop(ctx, j)
		}()
	}
}

// Stop cancels all scheduled job loops and waits for in-flight jobs to exit.
func (s *Scheduler) Stop() {
	s.mu.Lock()
	cancel := s.cancel
	s.running = false
	s.mu.Unlock()

	if cancel != nil {
		cancel()
	}
	s.wg.Wait()
}

// Status returns a snapshot of all job statuses.
func (s *Scheduler) Status() []JobStatus {
	s.mu.Lock()
	defer s.mu.Unlock()
	out := make([]JobStatus, 0, len(s.jobs))
	for _, j := range s.jobs {
		if st, ok := s.stats[j.Name]; ok {
			out = append(out, *st)
		}
	}
	return out
}

func (s *Scheduler) loop(ctx context.Context, job Job) {
	interval := job.Interval
	if interval <= 0 {
		interval = time.Second
	}
	// Run once on startup (after a short settle delay if ctx is still alive),
	// then wait `interval` after each execution completes so slow jobs never overlap.
	for {
		s.execOnce(ctx, job)
		timer := time.NewTimer(interval)
		select {
		case <-ctx.Done():
			timer.Stop()
			return
		case <-timer.C:
		}
	}
}

func (s *Scheduler) execOnce(parent context.Context, job Job) {
	if parent.Err() != nil {
		return
	}
	s.mu.Lock()
	st := s.stats[job.Name]
	st.Running = true
	s.mu.Unlock()

	runCtx := parent
	var cancel context.CancelFunc
	if job.Timeout > 0 {
		runCtx, cancel = context.WithTimeout(parent, job.Timeout)
	}
	err := job.Run(runCtx)
	if cancel != nil {
		cancel()
	}

	s.mu.Lock()
	st.Running = false
	st.RunCount++
	st.LastRunAt = time.Now()
	if err != nil && parent.Err() == nil {
		st.ErrorCount++
		st.LastError = err.Error()
		if s.logger != nil {
			s.logger("[scheduler] %s error: %v", job.Name, err)
		}
	} else {
		st.LastError = ""
	}
	s.mu.Unlock()
}
