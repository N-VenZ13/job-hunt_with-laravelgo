// Package runner decides which sources are due, fetches them in parallel and
// stores the results. It knows nothing about any specific source.
package runner

import (
	"context"
	"errors"
	"fmt"
	"log/slog"
	"strings"
	"sync"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/store"
)

// Store is the part of store.Store the runner needs. Declaring it here lets
// tests use an in-memory fake instead of a database.
type Store interface {
	ActiveSources(ctx context.Context) ([]store.Source, error)
	SaveFetch(ctx context.Context, sourceID int64, startedAt time.Time, jobs []normalize.Job) (store.SaveResult, error)
	LogFetch(ctx context.Context, l store.FetchLog) error
}

var _ Store = (*store.Store)(nil)

const (
	// Ticks drift by a few milliseconds. Without slack, a source with a 6h
	// interval on an hourly ticker could miss its slot by a hair and wait 7h.
	dueSlack = time.Minute

	// Writing the fetch log must still work while shutting down.
	logTimeout = 5 * time.Second
)

// ErrNoListings is returned when a source yields nothing usable. Saving an
// empty batch would close every listing of that source, which is far more
// likely to be an outage or a format change than a real empty board.
// The exceptions are sources that implement source.MaybeEmpty, and company
// boards that report source.ErrNoITRoles.
var ErrNoListings = errors.New("no usable listings")

// Factory builds the adapter for one row of the sources table. board is
// that row's board column: ignored by single-site adapters like Remotive,
// required by shared ones like Greenhouse, where it names the company.
type Factory func(board string) (source.Source, error)

type Runner struct {
	store       Store
	factories   map[string]Factory // keyed by sources.adapter
	logger      *slog.Logger
	now         func() time.Time
	concurrency int // most sources fetched at once; 0 means no limit
}

func New(st Store, logger *slog.Logger, factories map[string]Factory) *Runner {
	return &Runner{
		store:     st,
		factories: factories,
		logger:    logger,
		now:       time.Now,
	}
}

type Result struct {
	Key      string
	Fetched  int // listings returned by the source
	Skipped  int // listings the normalizer rejected
	Saved    store.SaveResult
	Duration time.Duration
	Err      error
	ErrKind  string // one of the Kind constants, empty on success
}

// WithConcurrency limits how many sources are fetched at the same time:
// 1 fetches them one after the other, 0 (the default) has no limit.
func (r *Runner) WithConcurrency(n int) *Runner {
	r.concurrency = n
	return r
}

// Run fetches once right away and then on every tick until ctx is cancelled.
func (r *Runner) Run(ctx context.Context, interval time.Duration) {
	ticker := time.NewTicker(interval)
	defer ticker.Stop()

	for {
		if _, err := r.RunOnce(ctx); err != nil {
			r.logger.Error("run failed", "error", err)
		}
		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
		}
	}
}

// RunOnce fetches every active source that is due, all at the same time.
// A failing source never stops the others; its error is in its Result.
func (r *Runner) RunOnce(ctx context.Context) ([]Result, error) {
	active, err := r.store.ActiveSources(ctx)
	if err != nil {
		return nil, fmt.Errorf("list sources: %w", err)
	}

	type task struct {
		id   int64
		key  string
		name string
		src  source.Source
	}
	var due []task
	now := r.now()
	for _, s := range active {
		factory, ok := r.factories[s.Adapter]
		if !ok {
			r.logger.Warn("active source has no adapter", "source", s.Key, "adapter", s.Adapter)
			continue
		}
		// A configuration problem, not a fetch attempt: it is not logged to
		// fetch_logs, so fixing the row makes the source run on the next tick.
		src, err := factory(s.Board)
		if err != nil {
			r.logger.Warn("source is misconfigured", "source", s.Key, "error", err)
			continue
		}
		if s.LastAttemptAt != nil {
			next := s.LastAttemptAt.Add(src.MinInterval() - dueSlack)
			if now.Before(next) {
				r.logger.Info("source not due yet", "source", s.Key, "next_after", next.Round(time.Second))
				continue
			}
		}
		due = append(due, task{s.ID, s.Key, s.Name, src})
	}

	// A buffered channel as a semaphore: a goroutine puts a token in before
	// fetching and takes it out when done, so at most cap(slots) fetch at
	// once and the rest wait their turn. nil means no limit.
	var slots chan struct{}
	if r.concurrency > 0 {
		slots = make(chan struct{}, r.concurrency)
	}

	// Each goroutine writes only its own slot, so no mutex is needed.
	results := make([]Result, len(due))
	var wg sync.WaitGroup
	for i, t := range due {
		wg.Go(func() {
			if slots != nil {
				slots <- struct{}{}
				defer func() { <-slots }()
			}
			results[i] = r.runOne(ctx, t.id, t.key, t.name, t.src)
		})
	}
	wg.Wait()

	failed := 0
	for _, res := range results {
		if res.Err != nil {
			failed++
		}
	}
	r.logger.Info("run finished", "fetched_sources", len(results), "failed", failed)
	return results, nil
}

func (r *Runner) runOne(ctx context.Context, sourceID int64, key, name string, src source.Source) (res Result) {
	res.Key = key
	startedAt := r.now()

	defer func() {
		// A bug in one adapter must not take the whole process down.
		if p := recover(); p != nil {
			res.Err = fmt.Errorf("panic: %v", p)
			res.ErrKind = KindInternal
		}
		res.Duration = r.now().Sub(startedAt)
		r.record(ctx, sourceID, startedAt, res)
	}()

	raw, err := src.Fetch(ctx)
	mayBeEmpty := errors.Is(err, source.ErrNoITRoles)
	if err != nil && !mayBeEmpty {
		res.Err = fmt.Errorf("fetch: %w", err)
		res.ErrKind = fetchErrorKind(err)
		return res
	}
	res.Fetched = len(raw)

	jobs := make([]normalize.Job, 0, len(raw))
	for _, rj := range raw {
		// Some APIs (Lever) do not name the company: the source's own name
		// from the sources table stands in, since one source is one company.
		if strings.TrimSpace(rj.Company) == "" {
			rj.Company = name
		}
		j, err := normalize.Normalize(rj)
		if err != nil {
			res.Skipped++
			r.logger.Warn("skipping listing", "source", res.Key, "external_id", rj.ExternalID, "error", err)
			continue
		}
		jobs = append(jobs, j)
	}
	if s, ok := src.(source.MaybeEmpty); ok {
		mayBeEmpty = mayBeEmpty || s.MayBeEmpty()
	}
	// Listings that were all rejected are a failure for every source.
	if len(jobs) == 0 && (len(raw) > 0 || !mayBeEmpty) {
		res.Err = ErrNoListings
		res.ErrKind = KindNoListings
		return res
	}

	res.Saved, err = r.store.SaveFetch(ctx, sourceID, startedAt, jobs)
	if err != nil {
		res.Err = fmt.Errorf("save: %w", err)
		res.ErrKind = KindSaveFailed
	}
	return res
}

func (r *Runner) record(ctx context.Context, sourceID int64, startedAt time.Time, res Result) {
	attrs := []any{
		"source", res.Key,
		"fetched", res.Fetched,
		"skipped", res.Skipped,
		"created", res.Saved.Created,
		"updated", res.Saved.Updated,
		"closed", res.Saved.Closed,
		"duration", res.Duration.Round(time.Millisecond),
	}
	if res.Err != nil {
		r.logger.Error("source failed", append(attrs, "error", res.Err)...)
	} else {
		r.logger.Info("source done", attrs...)
	}

	// Detached from ctx: a fetch cancelled by Ctrl+C should still be logged.
	logCtx, cancel := context.WithTimeout(context.WithoutCancel(ctx), logTimeout)
	defer cancel()
	err := r.store.LogFetch(logCtx, store.FetchLog{
		SourceID:  sourceID,
		StartedAt: startedAt,
		Duration:  res.Duration,
		Fetched:   res.Fetched,
		Result:    res.Saved,
		Err:       res.Err,
		ErrKind:   res.ErrKind,
	})
	if err != nil {
		r.logger.Error("could not write fetch log", "source", res.Key, "error", err)
	}
}
