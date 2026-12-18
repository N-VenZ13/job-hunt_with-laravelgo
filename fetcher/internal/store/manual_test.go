package store

import (
	"context"
	"testing"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
)

func TestOpenManualListingsSkipsExpiredOnes(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	insert := `INSERT INTO manual_listings (title, company, location, description, url, expires_at, created_at, updated_at)
	           VALUES ($1, 'Contoh Digital', 'Palembang', 'Laravel', 'https://example.com', $2, now(), now())`
	for title, expires := range map[string]time.Time{
		"open": time.Now().Add(time.Hour), "expired": time.Now().Add(-time.Hour),
	} {
		if _, err := f.pool.Exec(ctx, insert, title, expires); err != nil {
			t.Fatal(err)
		}
	}

	got, err := f.store.OpenManualListings(ctx)
	if err != nil {
		t.Fatal(err)
	}
	if len(got) != 1 || got[0].Title != "open" {
		t.Fatalf("got %+v, want only the open listing", got)
	}
	// Empty optional columns come back as empty strings, not as an error.
	if l := got[0]; l.Location != "Palembang" || l.URL != "https://example.com" || l.Level != "" || l.Salary != "" || l.CreatedAt == nil {
		t.Errorf("listing = %+v", l)
	}
}

func TestSaveFetchFollowsEditsOfCuratedListings(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	first := job("1", "web developer", "Contoh Digital")
	first.Curated = true
	edited := first
	edited.Title, edited.Description, edited.City, edited.RemoteType = "Web Developer", "Fixed text.", "Palembang", "onsite"
	edited.Salary = normalize.Salary{}

	for hour, j := range []normalize.Job{first, edited} {
		if _, err := f.store.SaveFetch(ctx, f.srcA, at(hour+1), []normalize.Job{j}); err != nil {
			t.Fatal(err)
		}
	}
	if n := f.count(t, `SELECT count(*) FROM job_listings WHERE title = 'Web Developer' AND description = 'Fixed text.'
		AND city = 'Palembang' AND remote_type = 'onsite' AND salary_min IS NULL AND salary_period IS NULL`); n != 1 {
		t.Error("the edited text should replace the saved one")
	}

	// Once another source has the same vacancy, the saved text stays.
	if _, err := f.store.SaveFetch(ctx, f.srcB, at(3), []normalize.Job{job("b", "Web Developer", "Contoh Digital")}); err != nil {
		t.Fatal(err)
	}
	again := edited
	again.Description = "Edited again."
	if _, err := f.store.SaveFetch(ctx, f.srcA, at(4), []normalize.Job{again}); err != nil {
		t.Fatal(err)
	}
	if n := f.count(t, `SELECT count(*) FROM job_listings WHERE description = 'Fixed text.'`); n != 1 {
		t.Error("a listing shared with another source should keep its text")
	}
}

// The last manual listing expired: an empty batch is what closes it.
func TestSaveFetchOfAnEmptyBatchClosesTheRest(t *testing.T) {
	f := setup(t)
	ctx := context.Background()

	if _, err := f.store.SaveFetch(ctx, f.srcA, at(1), []normalize.Job{job("1", "Web Developer", "Contoh Digital")}); err != nil {
		t.Fatal(err)
	}
	res, err := f.store.SaveFetch(ctx, f.srcA, at(2), nil)
	if err != nil {
		t.Fatal(err)
	}
	if res.Closed != 1 || !f.isClosed(t, "Web Developer") {
		t.Errorf("result = %+v, want the listing closed", res)
	}
}
