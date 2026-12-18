package manual

import (
	"context"
	"encoding/json"
	"errors"
	"testing"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/store"
)

// No database needed: the adapter only knows the Reader interface.
type fakeReader struct {
	listings []store.ManualListing
	err      error
}

func (f fakeReader) OpenManualListings(context.Context) ([]store.ManualListing, error) {
	return f.listings, f.err
}

var created = time.Date(2026, 12, 18, 3, 0, 0, 0, time.UTC)

func listing() store.ManualListing {
	return store.ManualListing{
		ID: 7, Title: "Web Developer", Company: "PT Contoh Digital", Location: "Palembang, Indonesia",
		RemoteType: "onsite", Level: "mid", Salary: "Rp 5.000.000 - 7.000.000 / bulan",
		Description: "Membuat website dengan Laravel & Vue.js.\nMinimal 1 tahun pengalaman, <b>bukan</b> magang.",
		URL:         "https://example.com/karier/web",
		ExpiresAt:   created.AddDate(0, 0, 30), CreatedAt: &created,
	}
}

func fetchOne(t *testing.T, l store.ManualListing) normalize.Job {
	t.Helper()
	jobs, err := New(fakeReader{listings: []store.ManualListing{l}}).Fetch(t.Context())
	if err != nil || len(jobs) != 1 {
		t.Fatalf("jobs = %+v, err = %v", jobs, err)
	}
	j, err := normalize.Normalize(jobs[0])
	if err != nil {
		t.Fatal(err)
	}
	return j
}

func TestFetchedListingNormalizesAsExpected(t *testing.T) {
	j := fetchOne(t, listing())

	checks := []struct{ field, got, want string }{
		{"ExternalID", j.ExternalID, "7"},
		{"URL", j.URL, "https://example.com/karier/web"},
		{"Title", j.Title, "Web Developer"},
		{"Company", j.Company, "PT Contoh Digital"},
		{"City", j.City, "Palembang"},
		{"CountryCode", j.CountryCode, "ID"},
		{"RemoteType", j.RemoteType, "onsite"},
		// One year would mean junior, but the admin chose mid.
		{"Level", j.Level, "mid"},
		{"Currency", j.Salary.Currency, "IDR"},
		{"Period", j.Salary.Period, "month"},
		// Typed text stays as typed, line breaks and "<b>" included.
		{"Description", j.Description, "Membuat website dengan Laravel & Vue.js.\nMinimal 1 tahun pengalaman, <b>bukan</b> magang."},
	}
	for _, c := range checks {
		if c.got != c.want {
			t.Errorf("%s = %q, want %q", c.field, c.got, c.want)
		}
	}
	if j.Salary.Min == nil || *j.Salary.Min != 5_000_000 || *j.Salary.Max != 7_000_000 {
		t.Errorf("Salary = %+v", j.Salary)
	}
	if j.PostedAt == nil || !j.PostedAt.Equal(created) {
		t.Errorf("PostedAt = %v, want %v", j.PostedAt, created)
	}
	if !j.Curated || !json.Valid(j.Raw) {
		t.Errorf("Curated = %v, Raw = %s", j.Curated, j.Raw)
	}
}

func TestFetchMapsRemoteTypes(t *testing.T) {
	for given, want := range map[string]string{
		"remote": "remote", "hybrid": "hybrid", "onsite": "onsite", "": "unknown",
	} {
		l := listing()
		l.RemoteType = given
		if got := fetchOne(t, l).RemoteType; got != want {
			t.Errorf("remote type %q became %q, want %q", given, got, want)
		}
	}
}

func TestLevelIsDetectedWhenTheAdminLeavesItOpen(t *testing.T) {
	l := listing()
	l.Level = ""
	if got := fetchOne(t, l).Level; got != "junior" {
		t.Errorf("level = %q, want junior from the year of experience", got)
	}
}

func TestFetchPassesOnDatabaseErrors(t *testing.T) {
	broken := errors.New("connection lost")
	if _, err := New(fakeReader{err: broken}).Fetch(t.Context()); !errors.Is(err, broken) {
		t.Errorf("err = %v, want it to wrap %v", err, broken)
	}
}
