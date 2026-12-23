package runner

import (
	"context"
	"errors"
	"fmt"
	"log/slog"
	"sync"
	"sync/atomic"
	"testing"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/store"
)

// fakeStore is called from several goroutines at once, hence the mutex.
type fakeStore struct {
	mu      sync.Mutex
	sources []store.Source
	saved   map[int64][]normalize.Job
	logs    map[int64]store.FetchLog
	saveErr error
}

func (f *fakeStore) ActiveSources(context.Context) ([]store.Source, error) {
	// Most tests have one adapter per source; let them leave Adapter out.
	rows := make([]store.Source, len(f.sources))
	for i, s := range f.sources {
		if s.Adapter == "" {
			s.Adapter = s.Key
		}
		rows[i] = s
	}
	return rows, nil
}

func (f *fakeStore) SaveFetch(_ context.Context, id int64, _ time.Time, jobs []normalize.Job) (store.SaveResult, error) {
	f.mu.Lock()
	defer f.mu.Unlock()
	if f.saveErr != nil {
		return store.SaveResult{}, f.saveErr
	}
	if f.saved == nil {
		f.saved = map[int64][]normalize.Job{}
	}
	f.saved[id] = jobs
	return store.SaveResult{Created: len(jobs)}, nil
}

func (f *fakeStore) LogFetch(_ context.Context, l store.FetchLog) error {
	f.mu.Lock()
	defer f.mu.Unlock()
	if f.logs == nil {
		f.logs = map[int64]store.FetchLog{}
	}
	f.logs[l.SourceID] = l
	return nil
}

type fakeSource struct {
	key   string
	every time.Duration
	calls atomic.Int32
	fetch func(ctx context.Context) ([]source.RawJob, error)

	mayBeEmpty bool
}

func (s *fakeSource) MinInterval() time.Duration { return s.every }
func (s *fakeSource) MayBeEmpty() bool           { return s.mayBeEmpty }
func (s *fakeSource) Fetch(ctx context.Context) ([]source.RawJob, error) {
	s.calls.Add(1)
	return s.fetch(ctx)
}

func returns(jobs ...source.RawJob) func(context.Context) ([]source.RawJob, error) {
	return func(context.Context) ([]source.RawJob, error) { return jobs, nil }
}

func raw(id string) source.RawJob {
	return source.RawJob{ExternalID: id, URL: "https://example.com/" + id, Title: "Developer " + id, Company: "Acme"}
}

var now = time.Date(2026, 12, 5, 12, 0, 0, 0, time.UTC)

// newRunner registers every fake as its own adapter, named after its key.
func newRunner(st *fakeStore, srcs ...*fakeSource) *Runner {
	factories := make(map[string]Factory, len(srcs))
	for _, s := range srcs {
		factories[s.key] = func(string) (source.Source, error) { return s, nil }
	}
	r := New(st, slog.New(slog.DiscardHandler), factories)
	r.now = func() time.Time { return now }
	return r
}

func ago(d time.Duration) *time.Time {
	t := now.Add(-d)
	return &t
}

func byKey(results []Result) map[string]Result {
	m := make(map[string]Result, len(results))
	for _, r := range results {
		m[r.Key] = r
	}
	return m
}

func TestRunOnceFetchesSourcesInParallel(t *testing.T) {
	// Each fetch waits until both have started. Run one after the other,
	// the first would wait forever, so this only passes when they overlap.
	var arrived sync.WaitGroup
	arrived.Add(2)
	bothStarted := make(chan struct{})
	go func() { arrived.Wait(); close(bothStarted) }()

	fetch := func(ctx context.Context) ([]source.RawJob, error) {
		arrived.Done()
		select {
		case <-bothStarted:
			return []source.RawJob{raw("1")}, nil
		case <-time.After(2 * time.Second):
			return nil, errors.New("the other source never started: fetches are not parallel")
		}
	}
	a := &fakeSource{key: "a", every: time.Hour, fetch: fetch}
	b := &fakeSource{key: "b", every: time.Hour, fetch: fetch}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "a"}, {ID: 2, Key: "b"}}}

	results, err := newRunner(st, a, b).RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	for _, res := range results {
		if res.Err != nil {
			t.Errorf("%s: %v", res.Key, res.Err)
		}
	}
}

func TestRunOnceRespectsMinInterval(t *testing.T) {
	never := &fakeSource{key: "never", every: 6 * time.Hour, fetch: returns(raw("1"))}
	recent := &fakeSource{key: "recent", every: 6 * time.Hour, fetch: returns(raw("1"))}
	onTime := &fakeSource{key: "on-time", every: 6 * time.Hour, fetch: returns(raw("1"))}
	st := &fakeStore{sources: []store.Source{
		{ID: 1, Key: "never"},
		{ID: 2, Key: "recent", LastAttemptAt: ago(time.Hour)},
		// A few milliseconds short of 6h, as an hourly ticker produces.
		{ID: 3, Key: "on-time", LastAttemptAt: ago(6*time.Hour - 3*time.Millisecond)},
	}}

	if _, err := newRunner(st, never, recent, onTime).RunOnce(t.Context()); err != nil {
		t.Fatal(err)
	}
	for src, want := range map[*fakeSource]int32{never: 1, recent: 0, onTime: 1} {
		if got := src.calls.Load(); got != want {
			t.Errorf("%s fetched %d times, want %d", src.key, got, want)
		}
	}
}

func TestRunOnceOneFailureDoesNotStopOthers(t *testing.T) {
	broken := &fakeSource{key: "broken", every: time.Hour, fetch: func(context.Context) ([]source.RawJob, error) {
		return nil, &source.StatusError{Code: 429}
	}}
	healthy := &fakeSource{key: "healthy", every: time.Hour, fetch: returns(raw("1"), raw("2"))}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "broken"}, {ID: 2, Key: "healthy"}}}

	results, err := newRunner(st, broken, healthy).RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	got := byKey(results)
	if got["broken"].Err == nil || got["healthy"].Err != nil {
		t.Fatalf("results = %+v", results)
	}
	if len(st.saved[2]) != 2 || st.saved[1] != nil {
		t.Errorf("saved = %v, want only the healthy source", st.saved)
	}
	if st.logs[1].Err == nil || st.logs[2].Err != nil {
		t.Errorf("both attempts should be logged, with the error only on the broken one: %+v", st.logs)
	}
	if st.logs[1].ErrKind != KindRateLimited || st.logs[2].ErrKind != "" {
		t.Errorf("error kinds = %q / %q, want %q / none", st.logs[1].ErrKind, st.logs[2].ErrKind, KindRateLimited)
	}
}

func TestRunOnceRecoversFromPanic(t *testing.T) {
	buggy := &fakeSource{key: "buggy", every: time.Hour, fetch: func(context.Context) ([]source.RawJob, error) {
		var m map[string]int
		m["boom"] = 1 // nil map write: a typical adapter bug
		return nil, nil
	}}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "buggy"}}}

	results, err := newRunner(st, buggy).RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	if results[0].Err == nil || st.logs[1].Err == nil || st.logs[1].ErrKind != KindInternal {
		t.Errorf("panic should become a logged internal error, got %+v", results[0])
	}
}

func TestRunOnceSkipsInvalidListings(t *testing.T) {
	noTitle := raw("2")
	noTitle.Title = "  "
	src := &fakeSource{key: "a", every: time.Hour, fetch: returns(raw("1"), noTitle)}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "a"}}}

	results, err := newRunner(st, src).RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	res := results[0]
	if res.Err != nil || res.Fetched != 2 || res.Skipped != 1 || len(st.saved[1]) != 1 {
		t.Errorf("result = %+v, saved %d", res, len(st.saved[1]))
	}
}

func TestRunOnceRefusesToSaveEmptyResult(t *testing.T) {
	empty := &fakeSource{key: "a", every: time.Hour, fetch: returns()}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "a"}}}

	results, err := newRunner(st, empty).RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	if !errors.Is(results[0].Err, ErrNoListings) || st.logs[1].ErrKind != KindNoListings {
		t.Errorf("err = %v (kind %q), want ErrNoListings", results[0].Err, st.logs[1].ErrKind)
	}
	if _, saved := st.saved[1]; saved {
		t.Error("an empty batch must not be saved, it would close every listing")
	}
}

func TestRunOnceReportsSaveErrors(t *testing.T) {
	src := &fakeSource{key: "a", every: time.Hour, fetch: returns(raw("1"))}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "a"}}, saveErr: errors.New("deadlock detected")}

	results, err := newRunner(st, src).RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	if results[0].Err == nil || st.logs[1].Err == nil || st.logs[1].Fetched != 1 || st.logs[1].ErrKind != KindSaveFailed {
		t.Errorf("save error should be returned and logged, got %+v / %+v", results[0], st.logs[1])
	}
}

func TestRunOnceIgnoresSourcesWithoutAdapter(t *testing.T) {
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "not-written-yet"}}}

	results, err := newRunner(st).RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	if len(results) != 0 || len(st.logs) != 0 {
		t.Errorf("unknown source should be skipped quietly, got %+v", results)
	}
}

func TestRunOnceBuildsOneAdapterPerBoard(t *testing.T) {
	// Two companies on the same shared adapter, like two Greenhouse boards.
	var mu sync.Mutex
	var boards []string
	factories := map[string]Factory{
		"greenhouse": func(board string) (source.Source, error) {
			mu.Lock()
			boards = append(boards, board)
			mu.Unlock()
			return &fakeSource{key: board, every: time.Hour, fetch: returns(raw(board))}, nil
		},
	}
	st := &fakeStore{sources: []store.Source{
		{ID: 1, Key: "greenhouse-acme", Adapter: "greenhouse", Board: "acme"},
		{ID: 2, Key: "greenhouse-globex", Adapter: "greenhouse", Board: "globex"},
	}}
	r := New(st, slog.New(slog.DiscardHandler), factories)
	r.now = func() time.Time { return now }

	results, err := r.RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	got := byKey(results)
	if len(results) != 2 || got["greenhouse-acme"].Err != nil || got["greenhouse-globex"].Err != nil {
		t.Fatalf("results = %+v", results)
	}
	if st.saved[1][0].ExternalID != "acme" || st.saved[2][0].ExternalID != "globex" {
		t.Errorf("each source should be saved from its own board, got %v", st.saved)
	}
	if len(boards) != 2 {
		t.Errorf("factory called for boards %v, want acme and globex", boards)
	}
}

func TestRunOnceSkipsMisconfiguredSources(t *testing.T) {
	factories := map[string]Factory{
		"greenhouse": func(board string) (source.Source, error) {
			return nil, errors.New("greenhouse: board is required")
		},
	}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "greenhouse-missing", Adapter: "greenhouse"}}}
	r := New(st, slog.New(slog.DiscardHandler), factories)

	results, err := r.RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	if len(results) != 0 || len(st.logs) != 0 {
		t.Errorf("a misconfigured source must be skipped without a fetch log, got %+v", results)
	}
}

func TestRunStopsWhenContextIsCancelled(t *testing.T) {
	src := &fakeSource{key: "a", every: time.Nanosecond, fetch: returns(raw("1"))}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "a"}}}
	ctx, cancel := context.WithCancel(t.Context())

	done := make(chan struct{})
	go func() {
		newRunner(st, src).Run(ctx, time.Hour)
		close(done)
	}()

	// The first run happens right away, without waiting for a tick.
	deadline := time.After(2 * time.Second)
	for src.calls.Load() == 0 {
		select {
		case <-deadline:
			t.Fatal("Run did not fetch on start")
		case <-time.After(time.Millisecond):
		}
	}
	cancel()
	select {
	case <-done:
	case <-time.After(2 * time.Second):
		t.Fatal("Run did not return after cancel")
	}
}

func TestRunOnceRespectsTheConcurrencyLimit(t *testing.T) {
	for _, limit := range []int{1, 2} {
		t.Run(fmt.Sprintf("limit %d", limit), func(t *testing.T) {
			var inFlight, peak atomic.Int32
			fetch := func(context.Context) ([]source.RawJob, error) {
				n := inFlight.Add(1)
				for {
					p := peak.Load()
					if n <= p || peak.CompareAndSwap(p, n) {
						break
					}
				}
				time.Sleep(30 * time.Millisecond) // long enough for the others to pile up
				inFlight.Add(-1)
				return []source.RawJob{raw("1")}, nil
			}

			var srcs []*fakeSource
			st := &fakeStore{}
			for i := range 6 {
				key := fmt.Sprintf("s%d", i)
				srcs = append(srcs, &fakeSource{key: key, every: time.Hour, fetch: fetch})
				st.sources = append(st.sources, store.Source{ID: int64(i + 1), Key: key})
			}

			results, err := newRunner(st, srcs...).WithConcurrency(limit).RunOnce(t.Context())
			if err != nil {
				t.Fatal(err)
			}
			if len(results) != 6 || len(st.saved) != 6 {
				t.Fatalf("every source should still run: %d results, %d saved", len(results), len(st.saved))
			}
			if got := int(peak.Load()); got != limit {
				t.Errorf("at most %d fetches should overlap, saw %d", limit, got)
			}
		})
	}
}

func TestRunOnceUsesTheSourceNameWhenTheAPINamesNoCompany(t *testing.T) {
	unnamed := raw("1")
	unnamed.Company = ""
	named := raw("2") // "Acme", as the API sent it
	src := &fakeSource{key: "a", every: time.Hour, fetch: returns(unnamed, named)}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "a", Name: "GoTo Group"}}}

	if _, err := newRunner(st, src).RunOnce(t.Context()); err != nil {
		t.Fatal(err)
	}
	saved := st.saved[1]
	if len(saved) != 2 || saved[0].Company != "GoTo Group" || saved[1].Company != "Acme" {
		t.Errorf("companies = %q, %q; want the source name only where the API had none", saved[0].Company, saved[1].Company)
	}
}

func TestRunOnceSavesAnEmptyResultWhenTheSourceMayBeEmpty(t *testing.T) {
	empty := &fakeSource{key: "a", every: time.Hour, fetch: returns(), mayBeEmpty: true}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "a"}}}

	results, err := newRunner(st, empty).RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	if _, saved := st.saved[1]; results[0].Err != nil || !saved {
		t.Errorf("err = %v, saved = %v, want the empty batch saved", results[0].Err, saved)
	}

	// Listings that exist but are all unusable still point to a bug.
	noTitle := raw("1")
	noTitle.Title = ""
	bad := &fakeSource{key: "a", every: time.Hour, fetch: returns(noTitle), mayBeEmpty: true}
	st = &fakeStore{sources: []store.Source{{ID: 1, Key: "a"}}}
	results, err = newRunner(st, bad).RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	if _, saved := st.saved[1]; !errors.Is(results[0].Err, ErrNoListings) || saved {
		t.Errorf("err = %v, saved = %v, want ErrNoListings and nothing saved", results[0].Err, saved)
	}
}

func TestRunOnceClosesListingsOfABoardWithoutITRoles(t *testing.T) {
	src := &fakeSource{key: "a", every: time.Hour, fetch: func(context.Context) ([]source.RawJob, error) {
		return nil, fmt.Errorf("greenhouse acme: %w", source.ErrNoITRoles)
	}}
	st := &fakeStore{sources: []store.Source{{ID: 1, Key: "a"}}}

	results, err := newRunner(st, src).RunOnce(t.Context())
	if err != nil {
		t.Fatal(err)
	}
	// Saving the empty batch is what closes the listings.
	if jobs, saved := st.saved[1]; !saved || len(jobs) != 0 {
		t.Errorf("saved = %v with %d jobs, want an empty batch", saved, len(jobs))
	}
	if results[0].Err != nil || st.logs[1].Err != nil || st.logs[1].ErrKind != "" {
		t.Errorf("err = %v, log = %+v, want a successful fetch", results[0].Err, st.logs[1])
	}
}
