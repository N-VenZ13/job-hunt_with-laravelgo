package workable

import (
	"context"
	"encoding/json"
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

const account = "acmefinance"

// newServer starts a fake Workable endpoint that answers with the given handler.
func newServer(t *testing.T, handler http.HandlerFunc) *Adapter {
	t.Helper()
	srv := httptest.NewServer(handler)
	t.Cleanup(srv.Close)
	a, err := New(srv.Client(), srv.URL, "test-agent", account)
	if err != nil {
		t.Fatal(err)
	}
	return a
}

func serveFile(t *testing.T, path string) http.HandlerFunc {
	t.Helper()
	body, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	return func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/v1/widget/accounts/"+account || r.URL.Query().Get("details") != "true" {
			http.NotFound(w, r)
			return
		}
		if got := r.Header.Get("User-Agent"); got != "test-agent" {
			t.Errorf("User-Agent = %q, want %q", got, "test-agent")
		}
		w.Header().Set("Content-Type", "application/json")
		w.Write(body)
	}
}

func TestFetchMapsAndFiltersJobs(t *testing.T) {
	a := newServer(t, serveFile(t, "testdata/account.json"))

	jobs, err := a.Fetch(context.Background())
	if err != nil {
		t.Fatalf("Fetch: %v", err)
	}

	// 6 items: sales and mining roles are not IT, the empty shortcode and
	// the malformed item are skipped.
	if len(jobs) != 2 {
		t.Fatalf("got %d jobs, want 2: %+v", len(jobs), jobs)
	}

	got := jobs[0]
	if got.ExternalID != "AB12CD34EF" || got.Title != "Junior Backend Engineer" || got.Company != "Acme Finance" {
		t.Errorf("unexpected identity fields: %+v", got)
	}
	if got.URL != "https://apply.workable.com/j/AB12CD34EF" || got.Location != "Jakarta, Indonesia" {
		t.Errorf("URL = %q, Location = %q", got.URL, got.Location)
	}
	if got.Remote == nil || !*got.Remote {
		t.Errorf("telecommuting=true should mean remote, got %v", got.Remote)
	}
	// "Mid-Senior level" is ignored: the job type stays the employment type.
	if got.JobType != "Full-time" {
		t.Errorf("JobType = %q", got.JobType)
	}
	if len(got.Tags) != 2 || got.Tags[0] != "Engineering" {
		t.Errorf("Tags = %v, want department and function", got.Tags)
	}
	want := time.Date(2026, 11, 2, 0, 0, 0, 0, time.UTC)
	if got.PostedAt == nil || !got.PostedAt.Equal(want) {
		t.Errorf("PostedAt = %v, want %v", got.PostedAt, want)
	}
	var raw map[string]any
	if err := json.Unmarshal(got.Raw, &raw); err != nil || raw["industry"] != "Financial Services" {
		t.Errorf("Raw should hold the original item, got %s", got.Raw)
	}

	intern := jobs[1]
	if intern.Remote != nil {
		t.Errorf("telecommuting=false does not say on-site or hybrid; Remote should be nil, got %v", *intern.Remote)
	}
	if intern.JobType != "Internship" {
		t.Errorf("experience=Internship should reach the job type, got %q", intern.JobType)
	}
	// Hidden locations are left out; an unparseable date leaves PostedAt empty.
	if intern.Location != "Bandung, Indonesia; Singapore, Singapore" || intern.PostedAt != nil {
		t.Errorf("Location = %q, PostedAt = %v", intern.Location, intern.PostedAt)
	}
}

// The whole path down to what gets stored: description, place, level, remote.
func TestJobsNormalizeAsExpected(t *testing.T) {
	a := newServer(t, serveFile(t, "testdata/account.json"))
	jobs, err := a.Fetch(context.Background())
	if err != nil {
		t.Fatal(err)
	}

	backend, err := normalize.Normalize(jobs[0])
	if err != nil {
		t.Fatal(err)
	}
	if backend.Description != "Build payment APIs in Go.\n\n- Write tests" {
		t.Errorf("Description = %q", backend.Description)
	}
	if backend.City != "Jakarta" || backend.CountryCode != "ID" || backend.RemoteType != "remote" || backend.Level != "junior" {
		t.Errorf("city=%q country=%q remote=%q level=%q", backend.City, backend.CountryCode, backend.RemoteType, backend.Level)
	}

	intern, err := normalize.Normalize(jobs[1])
	if err != nil {
		t.Fatal(err)
	}
	if intern.Level != "intern" || intern.RemoteType != "unknown" {
		t.Errorf("level=%q remote=%q", intern.Level, intern.RemoteType)
	}
}

func TestNewValidatesBoard(t *testing.T) {
	for _, b := range []string{"", "acme/../admin", "acme finance"} {
		if _, err := New(http.DefaultClient, DefaultBaseURL, "test-agent", b); err == nil {
			t.Errorf("New(board=%q) should fail", b)
		}
	}
}

func TestFetchErrors(t *testing.T) {
	tests := []struct {
		name    string
		handler http.HandlerFunc
		wantErr string
	}{
		{
			name:    "unknown account",
			handler: func(w http.ResponseWriter, r *http.Request) { http.NotFound(w, r) },
			wantErr: "workable acmefinance: unexpected status 404",
		},
		{
			name: "rate limited",
			handler: func(w http.ResponseWriter, r *http.Request) {
				w.WriteHeader(http.StatusTooManyRequests)
			},
			wantErr: "unexpected status 429",
		},
		{
			name: "invalid json",
			handler: func(w http.ResponseWriter, r *http.Request) {
				w.Write([]byte("<html>maintenance</html>"))
			},
			wantErr: "decode response",
		},
	}

	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			a := newServer(t, tt.handler)
			_, err := a.Fetch(context.Background())
			if err == nil || !strings.Contains(err.Error(), tt.wantErr) {
				t.Fatalf("err = %v, want it to contain %q", err, tt.wantErr)
			}
		})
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
		t.Fatalf("err = %v, want context.DeadlineExceeded", err)
	}
}

func TestMinIntervalIsAtMostFourTimesADay(t *testing.T) {
	a, _ := New(http.DefaultClient, DefaultBaseURL, "test-agent", "ajaib")
	if perDay := 24 * time.Hour / a.MinInterval(); perDay > 4 {
		t.Errorf("MinInterval allows %d requests a day, want at most 4", perDay)
	}
}

func TestFetchTellsABoardWithoutITRolesFromAnEmptyOne(t *testing.T) {
	const sales = `{"shortcode":"A1","title":"Account Manager","url":"https://example.com/1"}`
	tests := []struct {
		name, body string
		noITRoles  bool
	}{
		{"only other roles", `{"name":"Acme","jobs":[` + sales + `,` + sales + `]}`, true},
		{"empty board", `{"name":"Acme","jobs":[]}`, false},
		{"one posting is unreadable", `{"name":"Acme","jobs":[` + sales + `,{"broken":true}` + `]}`, false},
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
