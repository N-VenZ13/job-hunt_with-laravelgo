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
