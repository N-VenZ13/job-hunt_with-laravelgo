package store

import (
	"context"
	"encoding/json"
	"fmt"
	"slices"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
)

type Store struct {
	pool *pgxpool.Pool
}

func New(pool *pgxpool.Pool) *Store {
	return &Store{pool: pool}
}

type Source struct {
	ID  int64
	Key string
	// Display name, used as the company for sources whose API has none (Lever).
	Name string
	// Adapter names the fetcher code for this source ("remotive",
	// "greenhouse"); Board tells a shared adapter which company to read.
	Adapter string
	Board   string
	// Start time of the last successful fetch; nil if it never succeeded.
	LastFetchedAt *time.Time
	// Start time of the last attempt, failed or not; nil if never tried.
	// Scheduling uses this one, so a source that keeps failing (for example
	// with 429 Too Many Requests) is not retried more often than allowed.
	LastAttemptAt *time.Time
}

// ActiveSources lists the sources the scheduler should consider.
func (s *Store) ActiveSources(ctx context.Context) ([]Source, error) {
	rows, err := s.pool.Query(ctx, `
		SELECT s.id, s.key, s.name, s.adapter, coalesce(s.board, ''), s.last_fetched_at,
		       (SELECT max(f.started_at) FROM fetch_logs f WHERE f.source_id = s.id)
		FROM sources s
		WHERE s.is_active
		ORDER BY s.id`)
	if err != nil {
		return nil, fmt.Errorf("query sources: %w", err)
	}
	return pgx.CollectRows(rows, func(row pgx.CollectableRow) (Source, error) {
		var src Source
		err := row.Scan(&src.ID, &src.Key, &src.Name, &src.Adapter, &src.Board, &src.LastFetchedAt, &src.LastAttemptAt)
		return src, err
	})
}

type SaveResult struct {
	Created int // listings seen for the first time
	Updated int // listings that already existed (from this or another source)
	Closed  int // listings no source lists anymore
}

// A later sighting moves last_seen_at forward and reopens the listing if it
// had been closed. Its text is up to updateListingText.
// (xmax = 0) is true only for a freshly inserted row, which tells us whether
// ON CONFLICT took the insert or the update path.
const upsertListing = `
INSERT INTO job_listings (
	title, company, location, city, country_code, remote_type, level,
	salary_min, salary_max, salary_currency, salary_period, description,
	dedup_hash, posted_at, first_seen_at, last_seen_at, min_experience_years,
	created_at, updated_at
) VALUES (
	$1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, $14, $15, $15, $16, now(), now()
)
ON CONFLICT (dedup_hash) DO UPDATE SET
	last_seen_at = GREATEST(job_listings.last_seen_at, EXCLUDED.last_seen_at),
	closed_at    = NULL,
	-- Recomputed on every save (like the tags), so a fixed or improved rule
	-- also corrects listings saved before.
	level                = EXCLUDED.level,
	min_experience_years = EXCLUDED.min_experience_years,
	updated_at   = now()
RETURNING id, (xmax = 0) AS inserted`

// Companies edit their postings, and an applicant should not read yesterday's
// requirements, so the saved text follows the source. Not while another
// source carries the same vacancy: the two would overwrite each other on
// every fetch, so then the text stays as it is.
//
// posted_at is left alone. Some sources refresh it all the time, which would
// make old listings look new.
const updateListingText = `
UPDATE job_listings jl SET
	title = $3, company = $4, location = $5, city = $6, country_code = $7, remote_type = $8,
	salary_min = $9, salary_max = $10, salary_currency = $11, salary_period = $12, description = $13
WHERE jl.id = $1
  AND NOT EXISTS (
	SELECT 1
	FROM job_listing_sources s
	JOIN sources src ON src.id = s.source_id
	WHERE s.job_listing_id = jl.id AND s.source_id <> $2
	  AND (src.last_fetched_at IS NULL OR s.last_seen_at >= src.last_fetched_at)
  )`

// TidyLocations applies the current rules of normalize.TidyLocation to the
// listings already saved, and returns how many changed. SaveFetch only
// reaches the listings a source still sends, not the closed ones that people
// may have in their application tracker.
func (s *Store) TidyLocations(ctx context.Context) (int, error) {
	rows, err := s.pool.Query(ctx, `SELECT DISTINCT location FROM job_listings WHERE location IS NOT NULL`)
	if err != nil {
		return 0, fmt.Errorf("query locations: %w", err)
	}
	saved, err := pgx.CollectRows(rows, pgx.RowTo[string])
	if err != nil {
		return 0, fmt.Errorf("read locations: %w", err)
	}

	var before, after []string
	for _, location := range saved {
		if tidy := normalize.TidyLocation(location); tidy != location {
			before = append(before, location)
			after = append(after, tidy)
		}
	}
	if len(before) == 0 {
		return 0, nil
	}

	tag, err := s.pool.Exec(ctx, `
		UPDATE job_listings jl SET location = nullif(t.after, ''), updated_at = now()
		FROM unnest($1::text[], $2::text[]) AS t(before, after)
		WHERE jl.location = t.before`,
		before, after)
	if err != nil {
		return 0, fmt.Errorf("update locations: %w", err)
	}
	return int(tag.RowsAffected()), nil
}

// The source row always follows the latest data from that source, including
// which listing it belongs to, in case the title changed at the source.
const upsertListingSource = `
INSERT INTO job_listing_sources (
	job_listing_id, source_id, external_id, url, raw, position,
	first_seen_at, last_seen_at, created_at, updated_at
) VALUES ($1, $2, $3, $4, $5, $6, $7, $7, now(), now())
ON CONFLICT (source_id, external_id) DO UPDATE SET
	job_listing_id = EXCLUDED.job_listing_id,
	url            = EXCLUDED.url,
	raw            = EXCLUDED.raw,
	position       = EXCLUDED.position,
	last_seen_at   = EXCLUDED.last_seen_at,
	updated_at     = now()`

// A listing is closed once every source that carries it has had a successful
// fetch (sources.last_fetched_at) that no longer included it. A source that
// never succeeded counts as still listing it.
//
// This also closes a listing with no source row left: when a title changes
// at the source, upsertListingSource moves the row to the listing with the
// new title. That is why all open listings are checked, not only those that
// still belong to the current source.
const closeStaleListings = `
UPDATE job_listings jl
SET closed_at = $1, updated_at = now()
WHERE jl.closed_at IS NULL
  AND NOT EXISTS (
	SELECT 1
	FROM job_listing_sources s
	JOIN sources src ON src.id = s.source_id
	WHERE s.job_listing_id = jl.id
	  AND (src.last_fetched_at IS NULL OR s.last_seen_at >= src.last_fetched_at)
  )`

// SaveFetch stores the result of one successful fetch of one source. Jobs
// with the same dedup hash become one listing (see normalize.Combine).
// Everything happens in a single transaction: either the whole batch is
// saved, or nothing is, and last_fetched_at is left untouched.
//
// startedAt must be the moment the fetch began. It is stored as
// last_seen_at and as sources.last_fetched_at, which is what makes the
// stale-listing check above work.
func (s *Store) SaveFetch(ctx context.Context, sourceID int64, startedAt time.Time, jobs []normalize.Job) (SaveResult, error) {
	var res SaveResult
	startedAt = startedAt.UTC()

	tx, err := s.pool.Begin(ctx)
	if err != nil {
		return res, fmt.Errorf("begin: %w", err)
	}
	// Rollback after a successful Commit is a no-op, so this is always safe.
	defer tx.Rollback(ctx)

	// Sources are saved in parallel. If two transactions lock the same rows in
	// a different order they can deadlock, so always go in dedup_hash order.
	sorted := slices.Clone(jobs)
	slices.SortFunc(sorted, func(a, b normalize.Job) int { return strings.Compare(a.DedupHash, b.DedupHash) })

	for len(sorted) > 0 {
		n := 1
		for n < len(sorted) && sorted[n].DedupHash == sorted[0].DedupHash {
			n++
		}
		postings := sorted[:n]
		sorted = sorted[n:]
		j := normalize.Combine(postings)

		var listingID int64
		var inserted bool
		err := tx.QueryRow(ctx, upsertListing,
			j.Title, j.Company, nullIfEmpty(j.Location), nullIfEmpty(j.City), nullIfEmpty(j.CountryCode),
			j.RemoteType, j.Level,
			j.Salary.Min, j.Salary.Max, nullIfEmpty(j.Salary.Currency), nullIfEmpty(j.Salary.Period),
			nullIfEmpty(j.Description), j.DedupHash, j.PostedAt, startedAt, j.MinExperienceYears,
		).Scan(&listingID, &inserted)
		if err != nil {
			return SaveResult{}, fmt.Errorf("upsert listing %q (external id %s): %w", j.Title, j.ExternalID, err)
		}

		// Workable repeats an id per office; the first one is the main one.
		linked := map[string]bool{}
		for _, p := range normalize.MainFirst(postings) {
			if linked[p.ExternalID] {
				continue
			}
			if _, err := tx.Exec(ctx, upsertListingSource,
				listingID, sourceID, p.ExternalID, p.URL, rawJSON(p.Raw), len(linked), startedAt,
			); err != nil {
				return SaveResult{}, fmt.Errorf("upsert listing source (external id %s): %w", p.ExternalID, err)
			}
			linked[p.ExternalID] = true
		}

		if !inserted {
			if _, err := tx.Exec(ctx, updateListingText, listingID, sourceID,
				j.Title, j.Company, nullIfEmpty(j.Location), nullIfEmpty(j.City), nullIfEmpty(j.CountryCode), j.RemoteType,
				j.Salary.Min, j.Salary.Max, nullIfEmpty(j.Salary.Currency), nullIfEmpty(j.Salary.Period), nullIfEmpty(j.Description),
			); err != nil {
				return SaveResult{}, fmt.Errorf("update listing text (external id %s): %w", j.ExternalID, err)
			}
		}

		// A listing merged from several sources gets the tags of whichever
		// source saved it last; their texts rarely differ much.
		if _, err := tx.Exec(ctx, replaceListingTags, listingID, j.Tags); err != nil {
			return SaveResult{}, fmt.Errorf("replace tags (external id %s): %w", j.ExternalID, err)
		}

		if inserted {
			res.Created++
		} else {
			res.Updated++
		}
	}

	if _, err := tx.Exec(ctx,
		`UPDATE sources SET last_fetched_at = $2, updated_at = now() WHERE id = $1`,
		sourceID, startedAt,
	); err != nil {
		return SaveResult{}, fmt.Errorf("update source: %w", err)
	}

	tag, err := tx.Exec(ctx, closeStaleListings, startedAt)
	if err != nil {
		return SaveResult{}, fmt.Errorf("close stale listings: %w", err)
	}
	res.Closed = int(tag.RowsAffected())

	if err := tx.Commit(ctx); err != nil {
		return SaveResult{}, fmt.Errorf("commit: %w", err)
	}
	return res, nil
}

type FetchLog struct {
	SourceID  int64
	StartedAt time.Time
	Duration  time.Duration
	Fetched   int
	Result    SaveResult
	Err       error  // nil means success
	ErrKind   string // short category for the public status page
}

// LogFetch records one attempt, successful or not. It runs outside the
// SaveFetch transaction so failures are logged even when nothing was saved.
func (s *Store) LogFetch(ctx context.Context, l FetchLog) error {
	status := "success"
	var errText *string
	if l.Err != nil {
		status = "failed"
		msg := l.Err.Error()
		errText = &msg
	}

	_, err := s.pool.Exec(ctx, `
		INSERT INTO fetch_logs (
			source_id, status, fetched_count, created_count, updated_count,
			duration_ms, error, error_kind, started_at
		) VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9)`,
		l.SourceID, status, l.Fetched, l.Result.Created, l.Result.Updated,
		l.Duration.Milliseconds(), errText, nullIfEmpty(l.ErrKind), l.StartedAt.UTC(),
	)
	if err != nil {
		return fmt.Errorf("insert fetch log: %w", err)
	}
	return nil
}

// Empty strings from the normalizer mean "unknown" and are stored as NULL,
// so queries like "WHERE city IS NULL" mean what they say.
func nullIfEmpty(s string) *string {
	if s == "" {
		return nil
	}
	return &s
}

func rawJSON(raw json.RawMessage) any {
	if len(raw) == 0 {
		return nil // untyped nil, so pgx sends SQL NULL rather than JSON null
	}
	return raw
}
