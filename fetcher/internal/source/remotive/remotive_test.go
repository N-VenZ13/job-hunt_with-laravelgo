package remotive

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
)

// newServer starts a fake Remotive API that answers with the given handler.
func newServer(t *testing.T, handler http.HandlerFunc) *Adapter {
	t.Helper()
	srv := httptest.NewServer(handler)
	t.Cleanup(srv.Close)
	return New(srv.Client(), srv.URL, "test-agent")
}

func serveFile(t *testing.T, path string) http.HandlerFunc {
	t.Helper()
	body, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	return func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/remote-jobs" {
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

	// 5 items in the fixture: customer service is filtered out,
	// the zero id and the malformed item are skipped.
	if len(jobs) != 2 {
		t.Fatalf("got %d jobs, want 2", len(jobs))
	}

	got := jobs[0]
	if got.ExternalID != "1001" || got.Title != "Junior Backend Developer (Go)" || got.Company != "Acme Labs" {
		t.Errorf("unexpected identity fields: %+v", got)
	}
	if got.URL != "https://remotive.com/remote-jobs/software-dev/backend-developer-1001" {
		t.Errorf("URL = %q", got.URL)
	}
	if got.Location != "Worldwide" || got.Salary != "$40k - $55k" || got.JobType != "full_time" {
		t.Errorf("unexpected text fields: location=%q salary=%q type=%q", got.Location, got.Salary, got.JobType)
	}
	if got.Remote == nil || !*got.Remote {
		t.Errorf("Remote = %v, want true", got.Remote)
	}
	if !strings.Contains(got.DescriptionHTML, "<strong>APIs</strong>") {
		t.Errorf("description HTML should be passed through untouched, got %q", got.DescriptionHTML)
	}

	want := time.Date(2026, 12, 2, 20, 2, 27, 0, time.UTC)
	if got.PostedAt == nil || !got.PostedAt.Equal(want) || got.PostedAt.Location() != time.UTC {
		t.Errorf("PostedAt = %v, want %v", got.PostedAt, want)
	}

	var raw map[string]any
	if err := json.Unmarshal(got.Raw, &raw); err != nil || raw["company_name"] != "Acme Labs" {
		t.Errorf("Raw should hold the original item, got %s", got.Raw)
	}

	// Category matching is case-insensitive ("DevOps" vs "Devops"),
	// and an unparseable date leaves PostedAt empty instead of failing.
	if jobs[1].ExternalID != "1003" || jobs[1].PostedAt != nil {
		t.Errorf("second job = %+v", jobs[1])
	}
}

func TestFetchErrors(t *testing.T) {
	tests := []struct {
		name    string
		handler http.HandlerFunc
		wantErr string
	}{
		{
			name: "rate limited",
			handler: func(w http.ResponseWriter, r *http.Request) {
				w.WriteHeader(http.StatusTooManyRequests)
			},
			wantErr: "unexpected status 429",
		},
		{
			name: "server error",
			handler: func(w http.ResponseWriter, r *http.Request) {
				w.WriteHeader(http.StatusInternalServerError)
			},
			wantErr: "unexpected status 500",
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
		// Simulate a source that hangs until the client gives up.
		select {
		case <-r.Context().Done():
		case <-release:
		}
	})
	// Cleanups run last-in first-out, so the handler is released
	// before the server shuts down and waits for it.
	t.Cleanup(func() { close(release) })

	ctx, cancel := context.WithTimeout(context.Background(), 50*time.Millisecond)
	defer cancel()

	start := time.Now()
	_, err := a.Fetch(ctx)
	if !errors.Is(err, context.DeadlineExceeded) {
		t.Fatalf("err = %v, want context.DeadlineExceeded", err)
	}
	if elapsed := time.Since(start); elapsed > time.Second {
		t.Errorf("Fetch took %v; it should stop soon after the deadline", elapsed)
	}
}

func TestMinIntervalFollowsTerms(t *testing.T) {
	// The terms advise at most 4 requests a day.
	a := New(http.DefaultClient, DefaultBaseURL, "test-agent")
	if perDay := 24 * time.Hour / a.MinInterval(); perDay > 4 {
		t.Errorf("MinInterval allows %d requests a day, terms allow 4", perDay)
	}
}
