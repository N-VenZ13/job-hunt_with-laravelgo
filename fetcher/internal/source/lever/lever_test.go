package lever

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

const site = "GoToGroup"

func newServer(t *testing.T, handler http.HandlerFunc) *Adapter {
	t.Helper()
	srv := httptest.NewServer(handler)
	t.Cleanup(srv.Close)
	a, err := New(srv.Client(), srv.URL, "test-agent", site)
	if err != nil {
		t.Fatal(err)
	}
	return a
}

func serveFixture(t *testing.T) http.HandlerFunc {
	t.Helper()
	body, err := os.ReadFile("testdata/postings.json")
	if err != nil {
		t.Fatal(err)
	}
	return func(w http.ResponseWriter, r *http.Request) {
		// Case matters: "gotogroup" would be a different (missing) site.
		if r.URL.Path != "/v0/postings/"+site || r.URL.Query().Get("mode") != "json" {
			http.NotFound(w, r)
			return
		}
		if got := r.Header.Get("User-Agent"); got != "test-agent" {
			t.Errorf("User-Agent = %q", got)
		}
		w.Header().Set("Content-Type", "application/json")
		w.Write(body)
	}
}

func TestFetchMapsAndFiltersPostings(t *testing.T) {
	jobs, err := newServer(t, serveFixture(t)).Fetch(context.Background())
	if err != nil {
		t.Fatalf("Fetch: %v", err)
	}

	// 6 items: the business role is not IT, one item is malformed and one
	// has no URL.
	if len(jobs) != 3 {
		t.Fatalf("got %d jobs, want 3: %+v", len(jobs), jobs)
	}

	backend := jobs[0]
	checks := []struct{ field, got, want string }{
		{"ExternalID", backend.ExternalID, "7a38f1fd-4450-4a83-a2be-55c4c5708513"},
		{"Title", backend.Title, "Software Engineer (Backend) - Growth Platform"},
		{"URL", backend.URL, "https://jobs.lever.co/GoToGroup/7a38f1fd-4450-4a83-a2be-55c4c5708513"},
		{"Location", backend.Location, "Jakarta, Indonesia"},
		{"JobType", backend.JobType, "Permanent"},
		// Lever sends no company name; the runner fills it in.
		{"Company", backend.Company, ""},
	}
	for _, c := range checks {
		if c.got != c.want {
			t.Errorf("%s = %q, want %q", c.field, c.got, c.want)
		}
	}
	if backend.Remote == nil || *backend.Remote {
		t.Errorf("Remote = %v, want false for onsite", backend.Remote)
	}
	if want := time.UnixMilli(1785827515972).UTC(); backend.PostedAt == nil || !backend.PostedAt.Equal(want) {
		t.Errorf("PostedAt = %v, want %v", backend.PostedAt, want)
	}
	if strings.Join(backend.Tags, ",") != "Engineering" {
		t.Errorf("Tags = %v, want the department without the \"-\" team", backend.Tags)
	}
	for _, part := range []string{"About the Role", "Design APIs in Go", "<ul><li>At least 2 years"} {
		if !strings.Contains(backend.DescriptionHTML, part) {
			t.Errorf("description misses %q: %s", part, backend.DescriptionHTML)
		}
	}
	if strings.Contains(backend.DescriptionHTML, "Kafka") || strings.Contains(backend.DescriptionHTML, "Empty list") {
		t.Errorf("description has the team blurb or an empty list: %s", backend.DescriptionHTML)
	}

	intern := jobs[1]
	if intern.Location != "Singapore; Jakarta (Hybrid)" || intern.JobType != "Internship" {
		t.Errorf("intern: location %q, job type %q", intern.Location, intern.JobType)
	}

	sre := jobs[2]
	if sre.Location != "Indonesia" || sre.Remote == nil || !*sre.Remote {
		t.Errorf("sre: location %q, remote %v", sre.Location, sre.Remote)
	}
}

// Through the real normalizer, as the website will show the postings.
// The company comes from the runner, so a placeholder is set here.
func TestFetchedPostingsNormalizeAsExpected(t *testing.T) {
	jobs, err := newServer(t, serveFixture(t)).Fetch(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	normalized := make([]normalize.Job, len(jobs))
	for i, rj := range jobs {
		rj.Company = "GoTo Group"
		if normalized[i], err = normalize.Normalize(rj); err != nil {
			t.Fatal(err)
		}
	}

	backend, intern, sre := normalized[0], normalized[1], normalized[2]
	if backend.City != "Jakarta" || backend.CountryCode != "ID" || backend.RemoteType != "onsite" || backend.Level != "junior" {
		t.Errorf("backend: %q %q %q %q", backend.City, backend.CountryCode, backend.RemoteType, backend.Level)
	}
	if intern.Level != "intern" || intern.RemoteType != "hybrid" {
		t.Errorf("intern: level %q, remote %q", intern.Level, intern.RemoteType)
	}
	if sre.CountryCode != "ID" || sre.RemoteType != "remote" {
		t.Errorf("sre: country %q, remote %q", sre.CountryCode, sre.RemoteType)
	}
}

func TestFetchErrorsAreTyped(t *testing.T) {
	a := newServer(t, func(w http.ResponseWriter, r *http.Request) { http.NotFound(w, r) })
	_, err := a.Fetch(context.Background())
	var status *source.StatusError
	if !errors.As(err, &status) || status.Code != http.StatusNotFound {
		t.Errorf("err = %v, want a *source.StatusError with code 404", err)
	}

	a = newServer(t, func(w http.ResponseWriter, r *http.Request) {
		w.Write([]byte(`{"ok":false,"error":"Document not found"}`)) // an object, not a list
	})
	if _, err := a.Fetch(context.Background()); !errors.Is(err, source.ErrBadResponse) {
		t.Errorf("err = %v, want it to wrap source.ErrBadResponse", err)
	}
}

func TestFetchRespectsContextTimeout(t *testing.T) {
	release := make(chan struct{})
	a := newServer(t, func(w http.ResponseWriter, r *http.Request) {
		select {
		case <-r.Context().Done():
		case <-release:
		}
	})
	t.Cleanup(func() { close(release) })

	ctx, cancel := context.WithTimeout(context.Background(), 50*time.Millisecond)
	defer cancel()
	if _, err := a.Fetch(ctx); !errors.Is(err, context.DeadlineExceeded) {
		t.Errorf("err = %v, want context.DeadlineExceeded", err)
	}
}

func TestNewRejectsInvalidSites(t *testing.T) {
	for _, s := range []string{"", "../admin", "Go To"} {
		if _, err := New(http.DefaultClient, DefaultBaseURL, "ua", s); err == nil {
			t.Errorf("New(%q) should fail", s)
		}
	}
}

func TestFetchTellsABoardWithoutITRolesFromAnEmptyOne(t *testing.T) {
	const sales = `{"id":"a1","text":"Account Manager","hostedUrl":"https://example.com/1"}`
	tests := []struct {
		name, body string
		noITRoles  bool
	}{
		{"only other roles", `[` + sales + `,` + sales + `]`, true},
		{"empty board", `[]`, false},
		{"one posting is unreadable", `[` + sales + `,{"broken":true}` + `]`, false},
	}
	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			a := newServer(t, func(w http.ResponseWriter, _ *http.Request) { w.Write([]byte(tt.body)) })

			jobs, err := a.Fetch(context.Background())
			if got := errors.Is(err, source.ErrNoITRoles); got != tt.noITRoles || len(jobs) != 0 {
				t.Errorf("jobs = %d, err = %v, want ErrNoITRoles: %v", len(jobs), err, tt.noITRoles)
			}
			if !tt.noITRoles && err != nil {
				t.Errorf("err = %v, want the runner to judge the empty result", err)
			}
		})
	}
}
