package greenhouse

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
)

const board = "acmepay"

// newServer starts a fake Greenhouse API that answers with the given handler.
func newServer(t *testing.T, handler http.HandlerFunc) *Adapter {
	t.Helper()
	srv := httptest.NewServer(handler)
	t.Cleanup(srv.Close)
	a, err := New(srv.Client(), srv.URL, "test-agent", board)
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
		if r.URL.Path != "/v1/boards/"+board+"/jobs" || r.URL.Query().Get("content") != "true" {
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
	a := newServer(t, serveFile(t, "testdata/jobs.json"))

	jobs, err := a.Fetch(context.Background())
	if err != nil {
		t.Fatalf("Fetch: %v", err)
	}

	// 6 items in the fixture: the sales role is not IT, and the zero id,
	// missing URL and malformed item are skipped.
	if len(jobs) != 2 {
		t.Fatalf("got %d jobs, want 2: %+v", len(jobs), jobs)
	}

	got := jobs[0]
	if got.ExternalID != "5001" || got.Title != "Junior Backend Engineer" || got.Company != "Acme Pay" {
		t.Errorf("unexpected identity fields: %+v", got)
	}
	if got.URL != "https://job-boards.greenhouse.io/acmepay/jobs/5001" || got.Location != "Jakarta, Jakarta, Indonesia" {
		t.Errorf("URL = %q, Location = %q", got.URL, got.Location)
	}
	if got.Remote != nil {
		t.Errorf("Remote = %v, want nil: Greenhouse does not say", *got.Remote)
	}
	if len(got.Tags) != 1 || got.Tags[0] != "Engineering" {
		t.Errorf("Tags = %v, want the department", got.Tags)
	}
	if !strings.Contains(got.DescriptionHTML, "<strong>payment APIs</strong>") {
		t.Errorf("description entities should be decoded into markup, got %q", got.DescriptionHTML)
	}

	// first_published wins over updated_at, and is converted to UTC.
	want := time.Date(2026, 11, 30, 8, 49, 0, 0, time.UTC)
	if got.PostedAt == nil || !got.PostedAt.Equal(want) || got.PostedAt.Location() != time.UTC {
		t.Errorf("PostedAt = %v, want %v", got.PostedAt, want)
	}

	var raw map[string]any
	if err := json.Unmarshal(got.Raw, &raw); err != nil || raw["internal_job_id"] != float64(9001) {
		t.Errorf("Raw should hold the original item, got %s", got.Raw)
	}

	// No first_published: falls back to updated_at. No company_name: the board.
	second := jobs[1]
	wantSecond := time.Date(2026, 12, 2, 1, 0, 0, 0, time.UTC)
	if second.ExternalID != "5003" || second.Company != board || second.PostedAt == nil || !second.PostedAt.Equal(wantSecond) {
		t.Errorf("second job = %+v", second)
	}
}

// Content arrives escaped twice over (JSON string holding HTML entities);
// this checks the whole path down to the plain text that gets stored.
func TestDescriptionEndsUpAsCleanText(t *testing.T) {
	a := newServer(t, serveFile(t, "testdata/jobs.json"))
	jobs, err := a.Fetch(context.Background())
	if err != nil {
		t.Fatal(err)
	}

	n, err := normalize.Normalize(jobs[0])
	if err != nil {
		t.Fatal(err)
	}
	want := "About the Role\n\nBuild payment APIs in Go & PostgreSQL.\n\n- Write tests"
	if n.Description != want {
		t.Errorf("Description = %q, want %q", n.Description, want)
	}
	if n.City != "Jakarta" || n.CountryCode != "ID" || n.Level != "junior" {
		t.Errorf("city=%q country=%q level=%q", n.City, n.CountryCode, n.Level)
	}
}

func TestNewValidatesBoard(t *testing.T) {
	for _, b := range []string{"", "acme/../admin", "acme pay", "acme?x=1"} {
		if _, err := New(http.DefaultClient, DefaultBaseURL, "test-agent", b); err == nil {
			t.Errorf("New(board=%q) should fail", b)
		}
	}
	if _, err := New(http.DefaultClient, DefaultBaseURL, "test-agent", "straitsx"); err != nil {
		t.Errorf("valid board rejected: %v", err)
	}
}

func TestFetchErrors(t *testing.T) {
	tests := []struct {
		name    string
		handler http.HandlerFunc
		wantErr string
	}{
		{
			name:    "unknown board",
			handler: func(w http.ResponseWriter, r *http.Request) { http.NotFound(w, r) },
			wantErr: "greenhouse acmepay: unexpected status 404",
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

	_, err := a.Fetch(ctx)
	if !errors.Is(err, context.DeadlineExceeded) {
		t.Fatalf("err = %v, want context.DeadlineExceeded", err)
	}
}

func TestMinIntervalIsAtMostFourTimesADay(t *testing.T) {
	a, _ := New(http.DefaultClient, DefaultBaseURL, "test-agent", "straitsx")
	if perDay := 24 * time.Hour / a.MinInterval(); perDay > 4 {
		t.Errorf("MinInterval allows %d requests a day, want at most 4", perDay)
	}
}
