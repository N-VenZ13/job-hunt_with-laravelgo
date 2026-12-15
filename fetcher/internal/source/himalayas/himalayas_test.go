package himalayas

import (
	"context"
	"errors"
	"net/http"
	"net/http/httptest"
	"os"
	"strings"
	"testing"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

// After the expired listing in the fixture ended, before the others do.
var testNow = time.Date(2026, 12, 15, 0, 0, 0, 0, time.UTC)

func newServer(t *testing.T, handler http.HandlerFunc) *Adapter {
	t.Helper()
	srv := httptest.NewServer(handler)
	t.Cleanup(srv.Close)
	a := New(srv.Client(), srv.URL, "test-agent")
	a.pause = 0
	a.now = func() time.Time { return testNow }
	return a
}

// servePages answers page 1, 2, ... with the given bodies and every later
// page with an empty list, like the real API.
func servePages(t *testing.T, bodies ...string) http.HandlerFunc {
	t.Helper()
	return func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/jobs/api/search" {
			http.NotFound(w, r)
			return
		}
		q := r.URL.Query()
		for key, want := range map[string]string{
			"country": "ID", "seniority": "Entry-level", "ai_training": "hide", "sort": "nameAToZ",
		} {
			if got := q.Get(key); got != want {
				t.Errorf("%s = %q, want %q", key, got, want)
			}
		}
		if got := r.Header.Get("User-Agent"); got != "test-agent" {
			t.Errorf("User-Agent = %q", got)
		}
		for i, body := range bodies {
			if q.Get("page") == string(rune('1'+i)) {
				w.Write([]byte(body))
				return
			}
		}
		w.Write([]byte(`{"totalCount":99,"jobs":[]}`))
	}
}

func fixture(t *testing.T, name string) string {
	t.Helper()
	body, err := os.ReadFile("testdata/" + name)
	if err != nil {
		t.Fatal(err)
	}
	return string(body)
}

func fetchFixtures(t *testing.T) []source.RawJob {
	t.Helper()
	jobs, err := newServer(t, servePages(t, fixture(t, "page1.json"), fixture(t, "page2.json"))).Fetch(context.Background())
	if err != nil {
		t.Fatalf("Fetch: %v", err)
	}
	// Dropped: the sales role, the expired one, the malformed item and the
	// support role that shows up again on page 2.
	if len(jobs) != 3 {
		t.Fatalf("got %d jobs, want 3: %+v", len(jobs), jobs)
	}
	return jobs
}

func TestFetchReadsAllPages(t *testing.T) {
	jobs := fetchFixtures(t)
	backend, support, mobile := jobs[0], jobs[1], jobs[2]

	checks := []struct{ field, got, want string }{
		{"ExternalID", backend.ExternalID, "https://himalayas.app/companies/contoh-teknologi/jobs/junior-backend-engineer"},
		// Their terms ask for this link unchanged, tracking parameter included.
		{"URL", backend.URL, "https://himalayas.app/companies/contoh-teknologi/jobs/junior-backend-engineer?utm_source=api"},
		{"Title", backend.Title, "Junior Backend Engineer"},
		{"Company", backend.Company, "Contoh Teknologi"},
		{"Location", backend.Location, "Worldwide"},
		{"Level", backend.Level, "Entry-level"},
		{"Salary", backend.Salary, "AUD 420.00 - 600.00 monthly"},
		{"support Location", support.Location, "Indonesia and 6 other countries"},
		{"support Salary", support.Salary, ""},
		{"mobile Location", mobile.Location, "Indonesia, Philippines"},
		{"mobile JobType", mobile.JobType, "Intern"},
		{"mobile Salary (weekly)", mobile.Salary, ""},
	}
	for _, c := range checks {
		if c.got != c.want {
			t.Errorf("%s = %q, want %q", c.field, c.got, c.want)
		}
	}
	if backend.Remote == nil || !*backend.Remote {
		t.Errorf("Remote = %v, want true", backend.Remote)
	}
	if want := time.Unix(1796167736, 0).UTC(); backend.PostedAt == nil || !backend.PostedAt.Equal(want) {
		t.Errorf("PostedAt = %v, want %v", backend.PostedAt, want)
	}
}

// Through the real normalizer, as the website will show the listings.
func TestFetchedJobsNormalizeAsExpected(t *testing.T) {
	var got []normalize.Job
	for _, rj := range fetchFixtures(t) {
		j, err := normalize.Normalize(rj)
		if err != nil {
			t.Fatal(err)
		}
		got = append(got, j)
	}
	backend, support, mobile := got[0], got[1], got[2]

	if backend.Level != "junior" || backend.RemoteType != "remote" || backend.CountryCode != "" {
		t.Errorf("backend: %q %q %q", backend.Level, backend.RemoteType, backend.CountryCode)
	}
	if s := backend.Salary; s.Min == nil || *s.Min != 420 || *s.Max != 600 || s.Currency != "AUD" || s.Period != "month" {
		t.Errorf("backend salary = %+v", s)
	}
	// Neither title nor text names a level; the label from the API does.
	if support.Level != "junior" || support.CountryCode != "ID" {
		t.Errorf("support: %q %q", support.Level, support.CountryCode)
	}
	if mobile.Level != "intern" {
		t.Errorf("mobile: level %q, want intern from the employment type", mobile.Level)
	}
}

func TestLocationFitsItsColumn(t *testing.T) {
	many := make([]string, 120)
	for i := range many {
		many[i] = strings.Repeat("x", 20)
	}
	if got := location(many); len(got) > 255 {
		t.Errorf("location has %d characters, the column holds 255", len(got))
	}
}

// A partial result would make the store close the listings that are missing.
func TestFetchFailsWhenAnyPageFails(t *testing.T) {
	page1 := fixture(t, "page1.json")
	onPage2 := func(answer http.HandlerFunc) http.HandlerFunc {
		return func(w http.ResponseWriter, r *http.Request) {
			if r.URL.Query().Get("page") == "1" {
				w.Write([]byte(page1))
				return
			}
			answer(w, r)
		}
	}

	jobs, err := newServer(t, onPage2(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusTooManyRequests)
	})).Fetch(context.Background())
	var status *source.StatusError
	if !errors.As(err, &status) || status.Code != http.StatusTooManyRequests || jobs != nil {
		t.Errorf("429: jobs %d, err = %v", len(jobs), err)
	}

	for name, body := range map[string]string{"not JSON": "<html>", "no jobs list": `{"error":"oops"}`} {
		jobs, err := newServer(t, onPage2(func(w http.ResponseWriter, r *http.Request) {
			w.Write([]byte(body))
		})).Fetch(context.Background())
		if !errors.Is(err, source.ErrBadResponse) || jobs != nil {
			t.Errorf("%s: jobs %d, err = %v, want source.ErrBadResponse", name, len(jobs), err)
		}
	}
}

func TestFetchGivesUpWhenPagesNeverEnd(t *testing.T) {
	requests := 0
	page1 := fixture(t, "page1.json")
	a := newServer(t, func(w http.ResponseWriter, r *http.Request) {
		requests++
		w.Write([]byte(page1))
	})
	if _, err := a.Fetch(context.Background()); !errors.Is(err, source.ErrBadResponse) {
		t.Errorf("err = %v, want source.ErrBadResponse", err)
	}
	if requests != maxPages {
		t.Errorf("made %d requests, want %d", requests, maxPages)
	}
}

func TestFetchStopsWaitingWhenCancelled(t *testing.T) {
	a := newServer(t, servePages(t, fixture(t, "page1.json")))
	a.pause = time.Minute

	ctx, cancel := context.WithTimeout(context.Background(), 200*time.Millisecond)
	defer cancel()
	if _, err := a.Fetch(ctx); !errors.Is(err, context.DeadlineExceeded) {
		t.Errorf("err = %v, want context.DeadlineExceeded", err)
	}
}
