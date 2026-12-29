package store

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"os"
	"strings"
	"testing"
	"time"

	"github.com/jackc/pgx/v5/pgxpool"
	"github.com/joho/godotenv"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/config"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
)

// These are integration tests against a real PostgreSQL database, because
// the behaviour under test (ON CONFLICT, constraints, transactions) lives in
// the database. They are skipped when TEST_DB_DATABASE is not set.

type fixture struct {
	store *Store
	pool  *pgxpool.Pool
	srcA  int64
	srcB  int64
}

func setup(t *testing.T) fixture {
	t.Helper()
	_ = godotenv.Load("../../.env") // fetcher/.env, relative to this package

	testDB := os.Getenv("TEST_DB_DATABASE")
	if testDB == "" {
		t.Skip("TEST_DB_DATABASE not set; skipping database tests")
	}
	// These tests wipe tables. Refuse anything that looks like a real database.
	if !strings.HasSuffix(testDB, "_test") || testDB == os.Getenv("DB_DATABASE") {
		t.Fatalf("refusing to run: TEST_DB_DATABASE=%q must end with _test and differ from DB_DATABASE", testDB)
	}

	cfg, err := config.Load(func(key string) string {
		if key == "DB_DATABASE" {
			return testDB
		}
		return os.Getenv(key)
	})
	if err != nil {
		t.Fatal(err)
	}

	ctx := context.Background()
	pool, err := Connect(ctx, cfg.DatabaseURL())
	if err != nil {
		t.Fatalf("connect to %s: %v", testDB, err)
	}
	t.Cleanup(pool.Close)

	var hasTables bool
	if err := pool.QueryRow(ctx, `SELECT to_regclass('public.job_listings') IS NOT NULL`).Scan(&hasTables); err != nil || !hasTables {
		t.Fatalf("%s has no schema; run the Laravel migrations against it first (see README)", testDB)
	}

	if _, err := pool.Exec(ctx,
		`TRUNCATE fetch_logs, job_listing_sources, job_listings, manual_listings, sources, tags RESTART IDENTITY CASCADE`); err != nil {
		t.Fatal(err)
	}

	f := fixture{store: New(pool), pool: pool}
	for key, id := range map[string]*int64{"source-a": &f.srcA, "source-b": &f.srcB} {
		err := pool.QueryRow(ctx,
			`INSERT INTO sources (key, name, type, adapter, board, created_at, updated_at)
			 VALUES ($1, $1, 'ats', 'greenhouse', $1, now(), now()) RETURNING id`, key).Scan(id)
		if err != nil {
			t.Fatal(err)
		}
	}
	return f
}

func job(externalID, title, company string) normalize.Job {
	min, max := int64(40_000), int64(55_000)
	return normalize.Job{
		Title:       title,
		Company:     company,
		RemoteType:  "remote",
		Level:       "junior",
		Salary:      normalize.Salary{Min: &min, Max: &max, Currency: "USD", Period: "year"},
		Description: "Build APIs.",
		DedupHash:   normalize.DedupHash(title, company),
		ExternalID:  externalID,
		URL:         "https://example.com/jobs/" + externalID,
		Raw:         json.RawMessage(`{"id":"` + externalID + `"}`),
	}
}

func at(hour int) time.Time {
	return time.Date(2026, 12, 5, hour, 0, 0, 0, time.UTC)
}

func (f fixture) count(t *testing.T, query string, args ...any) int {
	t.Helper()
	var n int
	if err := f.pool.QueryRow(context.Background(), query, args...).Scan(&n); err != nil {
		t.Fatal(err)
	}
	return n
}

func (f fixture) isClosed(t *testing.T, title string) bool {
	t.Helper()
	var closed bool
	err := f.pool.QueryRow(context.Background(),
		`SELECT closed_at IS NOT NULL FROM job_listings WHERE title = $1`, title).Scan(&closed)
	if err != nil {
		t.Fatalf("listing %q: %v", title, err)
	}
	return closed
}

func TestSaveFetchIsIdempotent(t *testing.T) {
	f := setup(t)
	ctx := context.Background()
	jobs := []normalize.Job{job("1", "Backend Developer", "Acme"), job("2", "Frontend Developer", "Acme")}

	res, err := f.store.SaveFetch(ctx, f.srcA, at(1), jobs)
	if err != nil {
		t.Fatal(err)
	}
	if res != (SaveResult{Created: 2}) {
		t.Errorf("first run = %+v, want 2 created", res)
	}

	res, err = f.store.SaveFetch(ctx, f.srcA, at(2), jobs)
	if err != nil {
		t.Fatal(err)
	}
	if res != (SaveResult{Updated: 2}) {
		t.Errorf("second run = %+v, want 2 updated", res)
	}

	if n := f.count(t, `SELECT count(*) FROM job_listings`); n != 2 {
		t.Errorf("job_listings = %d rows, want 2", n)
	}
	if n := f.count(t, `SELECT count(*) FROM job_listing_sources`); n != 2 {
		t.Errorf("job_listing_sources = %d rows, want 2", n)
	}
	if n := f.count(t, `SELECT count(*) FROM job_listings WHERE last_seen_at = $1 AND first_seen_at = $2`, at(2), at(1)); n != 2 {
		t.Errorf("expected first_seen_at kept and last_seen_at moved forward on %d rows, got %d", 2, n)
	}
	if n := f.count(t, `SELECT count(*) FROM job_listing_sources WHERE raw->>'id' = '1'`); n != 1 {
		t.Errorf("raw JSON not stored as jsonb")
	}
	if n := f.count(t, `SELECT count(*) FROM sources WHERE id = $1 AND last_fetched_at = $2`, f.srcA, at(2)); n != 1 {
		t.Errorf("sources.last_fetched_at not updated")
	}
}

func TestSaveFetchDedupAcrossSources(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	if _, err := f.store.SaveFetch(ctx, f.srcA, at(1), []normalize.Job{job("a-1", "Backend Developer", "Acme")}); err != nil {
		t.Fatal(err)
	}
	// Same vacancy, different source and id, slightly different spelling.
	res, err := f.store.SaveFetch(ctx, f.srcB, at(1), []normalize.Job{job("b-9", "backend developer", "PT Acme Tbk")})
	if err != nil {
		t.Fatal(err)
	}

	if res != (SaveResult{Updated: 1}) {
		t.Errorf("second source = %+v, want 1 updated", res)
	}
	if n := f.count(t, `SELECT count(*) FROM job_listings`); n != 1 {
		t.Errorf("job_listings = %d, want 1 (deduplicated)", n)
	}
	if n := f.count(t, `SELECT count(DISTINCT source_id) FROM job_listing_sources`); n != 2 {
		t.Errorf("listing should be linked to both sources, got %d", n)
	}
}

func TestSaveFetchKeepsFirstSeenContent(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	first := job("1", "Backend Developer", "Acme")
	if _, err := f.store.SaveFetch(ctx, f.srcA, at(1), []normalize.Job{first}); err != nil {
		t.Fatal(err)
	}
	changed := first
	changed.Description = "Completely different text"
	if _, err := f.store.SaveFetch(ctx, f.srcA, at(2), []normalize.Job{changed}); err != nil {
		t.Fatal(err)
	}

	if n := f.count(t, `SELECT count(*) FROM job_listings WHERE description = 'Build APIs.'`); n != 1 {
		t.Errorf("first-seen description should be kept")
	}
}

func TestSaveFetchClosesAndReopens(t *testing.T) {
	f := setup(t)
	ctx := context.Background()
	x, y := job("x", "Backend Developer", "Acme"), job("y", "Data Engineer", "Acme")

	if _, err := f.store.SaveFetch(ctx, f.srcA, at(1), []normalize.Job{x, y}); err != nil {
		t.Fatal(err)
	}

	res, err := f.store.SaveFetch(ctx, f.srcA, at(2), []normalize.Job{x})
	if err != nil {
		t.Fatal(err)
	}
	if res.Closed != 1 || !f.isClosed(t, "Data Engineer") || f.isClosed(t, "Backend Developer") {
		t.Errorf("only the missing listing should close, result %+v", res)
	}

	if _, err := f.store.SaveFetch(ctx, f.srcA, at(3), []normalize.Job{x, y}); err != nil {
		t.Fatal(err)
	}
	if f.isClosed(t, "Data Engineer") {
		t.Errorf("listing that came back should be reopened")
	}
}

func TestSaveFetchClosesOnlyWhenAllSourcesDropIt(t *testing.T) {
	f := setup(t)
	ctx := context.Background()
	shared := job("1", "Backend Developer", "Acme")

	for _, src := range []int64{f.srcA, f.srcB} {
		if _, err := f.store.SaveFetch(ctx, src, at(1), []normalize.Job{shared}); err != nil {
			t.Fatal(err)
		}
	}

	// Source A no longer lists it, but B's latest fetch still did.
	if _, err := f.store.SaveFetch(ctx, f.srcA, at(2), nil); err != nil {
		t.Fatal(err)
	}
	if f.isClosed(t, "Backend Developer") {
		t.Fatal("closed while source B still lists it")
	}

	// Now B drops it too.
	if _, err := f.store.SaveFetch(ctx, f.srcB, at(2), nil); err != nil {
		t.Fatal(err)
	}
	if !f.isClosed(t, "Backend Developer") {
		t.Error("should close once every source dropped it")
	}
}

// A new title gives a new dedup hash, so the posting moves to a new listing
// and the old one is left without any source.
func TestSaveFetchClosesListingRenamedAtTheSource(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	if _, err := f.store.SaveFetch(ctx, f.srcA, at(1), []normalize.Job{job("x", "Backend Developer", "Acme")}); err != nil {
		t.Fatal(err)
	}
	res, err := f.store.SaveFetch(ctx, f.srcA, at(2), []normalize.Job{job("x", "Senior Backend Developer", "Acme")})
	if err != nil {
		t.Fatal(err)
	}
	if res.Created != 1 || res.Closed != 1 || !f.isClosed(t, "Backend Developer") || f.isClosed(t, "Senior Backend Developer") {
		t.Errorf("only the old title should close, result %+v", res)
	}

	// Renamed back: the first listing is used again.
	if _, err := f.store.SaveFetch(ctx, f.srcA, at(3), []normalize.Job{job("x", "Backend Developer", "Acme")}); err != nil {
		t.Fatal(err)
	}
	if f.isClosed(t, "Backend Developer") || !f.isClosed(t, "Senior Backend Developer") {
		t.Error("after renaming back, only the first title should be open")
	}
}

func TestSaveFetchKeepsRenamedListingOpenWhenAnotherSourceHasIt(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	if _, err := f.store.SaveFetch(ctx, f.srcA, at(1), []normalize.Job{job("x", "Backend Developer", "Acme")}); err != nil {
		t.Fatal(err)
	}
	if _, err := f.store.SaveFetch(ctx, f.srcB, at(1), []normalize.Job{job("b-1", "Backend Developer", "Acme")}); err != nil {
		t.Fatal(err)
	}
	if _, err := f.store.SaveFetch(ctx, f.srcA, at(2), []normalize.Job{job("x", "Senior Backend Developer", "Acme")}); err != nil {
		t.Fatal(err)
	}
	if f.isClosed(t, "Backend Developer") {
		t.Error("source B still lists the old title, so it should stay open")
	}
}

// Source B dropped the listing first and source A still had it. Once A
// renames it, nobody lists the old title, whichever source is saved.
func TestSaveFetchClosesRenamedListingAnotherSourceAlreadyDropped(t *testing.T) {
	f := setup(t)
	ctx := context.Background()
	old, other := job("b-1", "Backend Developer", "Acme"), job("b-2", "Data Engineer", "Acme")

	for _, step := range []struct {
		source int64
		hour   int
		jobs   []normalize.Job
	}{
		{f.srcA, 1, []normalize.Job{job("x", "Backend Developer", "Acme")}},
		{f.srcB, 1, []normalize.Job{old, other}},
		{f.srcB, 2, []normalize.Job{other}},
		{f.srcA, 3, []normalize.Job{job("x", "Senior Backend Developer", "Acme")}},
	} {
		if _, err := f.store.SaveFetch(ctx, step.source, at(step.hour), step.jobs); err != nil {
			t.Fatal(err)
		}
	}
	if !f.isClosed(t, "Backend Developer") {
		t.Error("no source lists the old title anymore, so it should be closed")
	}
	if f.isClosed(t, "Data Engineer") {
		t.Error("source B still lists this one, so it should stay open")
	}
}

// The website shows this date, so later fetches must not move it.
func TestSaveFetchKeepsTheClosingDate(t *testing.T) {
	f := setup(t)
	ctx := context.Background()
	x, y := job("x", "Backend Developer", "Acme"), job("y", "Data Engineer", "Acme")

	var last SaveResult
	if _, err := f.store.SaveFetch(ctx, f.srcA, at(1), []normalize.Job{x, y}); err != nil {
		t.Fatal(err)
	}
	for _, hour := range []int{2, 3} {
		var err error
		if last, err = f.store.SaveFetch(ctx, f.srcA, at(hour), []normalize.Job{x}); err != nil {
			t.Fatal(err)
		}
	}
	if n := f.count(t, `SELECT count(*) FROM job_listings WHERE title = 'Data Engineer' AND closed_at = $1`, at(2)); n != 1 || last.Closed != 0 {
		t.Errorf("closing date moved, last result %+v", last)
	}
}

// Without a successful fetch to compare with, nothing proves the listing is gone.
func TestSaveFetchKeepsListingsOfNeverFetchedSourceOpen(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	if _, err := f.store.SaveFetch(ctx, f.srcB, at(1), []normalize.Job{job("b", "Data Engineer", "Acme")}); err != nil {
		t.Fatal(err)
	}
	if _, err := f.pool.Exec(ctx, `UPDATE sources SET last_fetched_at = NULL WHERE id = $1`, f.srcB); err != nil {
		t.Fatal(err)
	}
	if _, err := f.store.SaveFetch(ctx, f.srcA, at(2), []normalize.Job{job("x", "Backend Developer", "Acme")}); err != nil {
		t.Fatal(err)
	}
	if f.isClosed(t, "Data Engineer") {
		t.Error("listing of a source without a successful fetch should stay open")
	}
}

func TestSaveFetchRollsBackWholeBatch(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	bad := job("2", "Frontend Developer", "Acme")
	bad.Level = "Junior " // violates the CHECK constraint on job_listings.level

	_, err := f.store.SaveFetch(ctx, f.srcA, at(1), []normalize.Job{job("1", "Backend Developer", "Acme"), bad})
	if err == nil || !strings.Contains(err.Error(), "external id 2") {
		t.Fatalf("err = %v, want an error naming external id 2", err)
	}

	if n := f.count(t, `SELECT count(*) FROM job_listings`); n != 0 {
		t.Errorf("job_listings = %d rows, want 0 after rollback", n)
	}
	if n := f.count(t, `SELECT count(*) FROM sources WHERE last_fetched_at IS NOT NULL`); n != 0 {
		t.Errorf("last_fetched_at must not move when the save fails")
	}
}

func TestLogFetch(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	ok := FetchLog{SourceID: f.srcA, StartedAt: at(1), Duration: 1500 * time.Millisecond, Fetched: 3, Result: SaveResult{Created: 2, Updated: 1}}
	failed := FetchLog{SourceID: f.srcB, StartedAt: at(1), Duration: 15 * time.Second, Err: errors.New("remotive: unexpected status 429"), ErrKind: "rate_limited"}
	for _, l := range []FetchLog{ok, failed} {
		if err := f.store.LogFetch(ctx, l); err != nil {
			t.Fatal(err)
		}
	}

	if n := f.count(t, `SELECT count(*) FROM fetch_logs
		WHERE status = 'success' AND fetched_count = 3 AND created_count = 2 AND updated_count = 1
		  AND duration_ms = 1500 AND error IS NULL AND error_kind IS NULL`); n != 1 {
		t.Error("success log not stored as expected")
	}
	if n := f.count(t, `SELECT count(*) FROM fetch_logs
		WHERE status = 'failed' AND error LIKE '%429%' AND error_kind = 'rate_limited' AND duration_ms = 15000`); n != 1 {
		t.Error("failure log not stored as expected")
	}
}

func TestActiveSources(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	if _, err := f.pool.Exec(ctx, `UPDATE sources SET is_active = false WHERE id = $1`, f.srcB); err != nil {
		t.Fatal(err)
	}
	srcs, err := f.store.ActiveSources(ctx)
	if err != nil {
		t.Fatal(err)
	}
	if len(srcs) != 1 || srcs[0].Key != "source-a" || srcs[0].Name != "source-a" || srcs[0].Adapter != "greenhouse" || srcs[0].Board != "source-a" ||
		srcs[0].LastFetchedAt != nil || srcs[0].LastAttemptAt != nil {
		t.Fatalf("ActiveSources = %+v, want only source-a, never tried", srcs)
	}

	// A failed attempt counts as an attempt, but not as a successful fetch.
	for _, started := range []time.Time{at(1), at(3)} {
		if err := f.store.LogFetch(ctx, FetchLog{SourceID: f.srcA, StartedAt: started, Err: errors.New("timeout")}); err != nil {
			t.Fatal(err)
		}
	}
	srcs, err = f.store.ActiveSources(ctx)
	if err != nil {
		t.Fatal(err)
	}
	if srcs[0].LastAttemptAt == nil || !srcs[0].LastAttemptAt.Equal(at(3)) || srcs[0].LastFetchedAt != nil {
		t.Errorf("after two failed attempts: %+v, want LastAttemptAt = %v and no LastFetchedAt", srcs[0], at(3))
	}
}

func TestTidyLocationsFixesWhatWasSavedBefore(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	var jobs []normalize.Job
	for title, location := range map[string]string{
		"One": "Jakarta, Jakarta, Indonesia", "Two": "Jakarta, Jakarta, Indonesia",
		"Tidy": "Palembang, Indonesia", "Only Hybrid": "(Hybrid)", "Silent": "",
	} {
		j := job(title, title, "Acme")
		j.Location = location
		jobs = append(jobs, j)
	}
	if _, err := f.store.SaveFetch(ctx, f.srcA, at(1), jobs); err != nil {
		t.Fatal(err)
	}

	// The second run has nothing left to do.
	for _, want := range []int{3, 0} {
		if got, err := f.store.TidyLocations(ctx); err != nil || got != want {
			t.Fatalf("changed %d listings (err %v), want %d", got, err, want)
		}
	}
	for location, want := range map[string]int{"Jakarta, Indonesia": 2, "Palembang, Indonesia": 1} {
		if got := f.count(t, `SELECT count(*) FROM job_listings WHERE location = $1`, location); got != want {
			t.Errorf("%d listings in %q, want %d", got, location, want)
		}
	}
	if got := f.count(t, `SELECT count(*) FROM job_listings WHERE location IS NULL`); got != 2 {
		t.Errorf("%d listings without a location, want 2: never an empty text", got)
	}
}

func TestSaveFetchRecomputesDerivedFields(t *testing.T) {
	f := setup(t)
	ctx := context.Background()
	years := func(n int) *int { return &n }

	save := func(hour int, level string, minYears *int, description string) {
		t.Helper()
		j := job("1", "Software Engineer", "Acme")
		j.Level, j.MinExperienceYears, j.Description = level, minYears, description
		if _, err := f.store.SaveFetch(ctx, f.srcA, at(hour), []normalize.Job{j}); err != nil {
			t.Fatal(err)
		}
	}
	stored := func() (level, years, description string) {
		t.Helper()
		var minYears *int
		if err := f.pool.QueryRow(ctx, `SELECT level, min_experience_years, description FROM job_listings`).Scan(&level, &minYears, &description); err != nil {
			t.Fatal(err)
		}
		years = "NULL"
		if minYears != nil {
			years = fmt.Sprint(*minYears)
		}
		return level, years, description
	}

	save(1, "unknown", nil, "First text")
	if level, y, _ := stored(); level != "unknown" || y != "NULL" {
		t.Fatalf("first save: %s, %s", level, y)
	}

	// A fixed rule reads the same listing differently: the derived fields
	// follow, also from a known value to another one...
	save(2, "junior", years(2), "Second text")
	save(3, "lead", years(7), "Third text")
	level, y, description := stored()
	if level != "lead" || y != "7" {
		t.Errorf("derived fields not recomputed: %s, %s", level, y)
	}
	// ...while the text from the source stays as first seen.
	if description != "First text" {
		t.Errorf("description = %q, want the first-seen text", description)
	}
}
