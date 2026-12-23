package smartrecruiters

import (
	"context"
	"errors"
	"fmt"
	"net/http"
	"net/http/httptest"
	"os"
	"strconv"
	"strings"
	"sync/atomic"
	"testing"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

const company = "alodokter"

func newServer(t *testing.T, handler http.HandlerFunc) *Adapter {
	t.Helper()
	srv := httptest.NewServer(handler)
	t.Cleanup(srv.Close)
	a, err := New(srv.Client(), srv.URL, "test-agent", company)
	if err != nil {
		t.Fatal(err)
	}
	a.pause = 0
	return a
}

func readFile(t *testing.T, name string) []byte {
	t.Helper()
	b, err := os.ReadFile("testdata/" + name)
	if err != nil {
		t.Fatal(err)
	}
	return b
}

// fixtures serves the list and the detail of every posting in testdata,
// and counts the detail requests.
func fixtures(t *testing.T, details *atomic.Int32) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		if got := r.Header.Get("User-Agent"); got != "test-agent" {
			t.Errorf("User-Agent = %q", got)
		}
		w.Header().Set("Content-Type", "application/json")
		prefix := "/v1/companies/" + company + "/postings"
		switch {
		case r.URL.Path == prefix:
			w.Write(readFile(t, "list.json"))
		case strings.HasPrefix(r.URL.Path, prefix+"/"):
			details.Add(1)
			id := strings.TrimPrefix(r.URL.Path, prefix+"/")
			body, err := os.ReadFile("testdata/detail-" + id + ".json")
			if err != nil {
				http.NotFound(w, r)
				return
			}
			w.Write(body)
		default:
			http.NotFound(w, r)
		}
	}
}

func TestFetchMapsITPostingsAndSkipsTheRest(t *testing.T) {
	var details atomic.Int32
	a := newServer(t, fixtures(t, &details))

	jobs, err := a.Fetch(context.Background())
	if err != nil {
		t.Fatalf("Fetch: %v", err)
	}

	// The sales role is not fetched in detail at all.
	if len(jobs) != 2 || details.Load() != 2 {
		t.Fatalf("got %d jobs with %d detail requests, want 2 and 2", len(jobs), details.Load())
	}

	android := jobs[0]
	checks := []struct{ field, got, want string }{
		{"ExternalID", android.ExternalID, "743999784211417"},
		{"Title", android.Title, "Android Engineer - Freshgraduate"},
		{"Company", android.Company, "Alodokter"},
		{"URL", android.URL, "https://jobs.smartrecruiters.com/Alodokter/743999784211417-android-engineer-freshgraduate"},
		{"Location", android.Location, "Kecamatan Setiabudi, Daerah Khusus Ibukota Jakarta, Indonesia"},
		{"JobType", android.JobType, "Full-time"},
	}
	for _, c := range checks {
		if c.got != c.want {
			t.Errorf("%s = %q, want %q", c.field, c.got, c.want)
		}
	}
	if android.PostedAt == nil || !android.PostedAt.Equal(time.Date(2021, 11, 4, 7, 26, 5, 0, time.UTC)) {
		t.Errorf("PostedAt = %v", android.PostedAt)
	}
	if android.Remote == nil || *android.Remote {
		t.Errorf("Remote = %v, want false", android.Remote)
	}
	if !strings.Contains(android.DescriptionHTML, "Work with Kotlin") || !strings.Contains(android.DescriptionHTML, "Fresh graduates are welcome") {
		t.Errorf("description misses the role sections: %q", android.DescriptionHTML)
	}
	// The company boilerplate is left out, so its technologies do not become tags.
	if strings.Contains(android.DescriptionHTML, "Kafka") {
		t.Errorf("description includes the company description: %q", android.DescriptionHTML)
	}

	// Without postingUrl the public job page is built from the company and id.
	backend := jobs[1]
	if backend.URL != "https://jobs.smartrecruiters.com/Alodokter/744000000000002" {
		t.Errorf("fallback URL = %q", backend.URL)
	}
	if backend.Location != "Jakarta, Indonesia (Hybrid)" {
		t.Errorf("Location = %q, want the hybrid hint", backend.Location)
	}
}

// Through the real normalizer, so city, level and work type come out as
// the website shows them.
func TestFetchedPostingsNormalizeAsExpected(t *testing.T) {
	var details atomic.Int32
	jobs, err := newServer(t, fixtures(t, &details)).Fetch(context.Background())
	if err != nil {
		t.Fatal(err)
	}

	android, err := normalize.Normalize(jobs[0])
	if err != nil {
		t.Fatal(err)
	}
	if android.City != "Jakarta" || android.CountryCode != "ID" || android.Level != "junior" || android.RemoteType != "onsite" {
		t.Errorf("android: city %q, country %q, level %q, remote %q", android.City, android.CountryCode, android.Level, android.RemoteType)
	}

	backend, err := normalize.Normalize(jobs[1])
	if err != nil {
		t.Fatal(err)
	}
	if backend.RemoteType != "hybrid" || backend.MinExperienceYears == nil || *backend.MinExperienceYears != 2 {
		t.Errorf("backend: remote %q, years %v", backend.RemoteType, backend.MinExperienceYears)
	}
}

func TestFetchFollowsPages(t *testing.T) {
	var offsets []string
	a := newServer(t, func(w http.ResponseWriter, r *http.Request) {
		if strings.Count(r.URL.Path, "/") > 4 { // a detail request
			fmt.Fprint(w, `{"id":"x","name":"Data Engineer","company":{"name":"Acme"},"jobAd":{"sections":{}}}`)
			return
		}
		offset := r.URL.Query().Get("offset")
		offsets = append(offsets, offset)
		if r.URL.Query().Get("limit") != "100" {
			t.Errorf("limit = %q", r.URL.Query().Get("limit"))
		}
		n, _ := strconv.Atoi(offset)
		count := min(100, 150-n)
		items := make([]string, count)
		for i := range items {
			items[i] = fmt.Sprintf(`{"id":"%d","name":"Sales %d"}`, n+i, n+i)
		}
		if n+count == 150 { // the only IT role is the very last posting
			items[count-1] = `{"id":"x","name":"Data Engineer"}`
		}
		fmt.Fprintf(w, `{"totalFound":150,"content":[%s]}`, strings.Join(items, ","))
	})

	jobs, err := a.Fetch(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if len(jobs) != 1 || jobs[0].Title != "Data Engineer" {
		t.Errorf("jobs = %+v, want the one from the second page", jobs)
	}
	if strings.Join(offsets, ",") != "0,100" {
		t.Errorf("offsets requested = %v, want 0 then 100", offsets)
	}
}

func TestAFailedDetailFailsTheWholeFetch(t *testing.T) {
	a := newServer(t, func(w http.ResponseWriter, r *http.Request) {
		if strings.HasSuffix(r.URL.Path, "/postings") {
			fmt.Fprint(w, `{"totalFound":1,"content":[{"id":"1","name":"Backend Engineer"}]}`)
			return
		}
		w.WriteHeader(http.StatusTooManyRequests)
	})

	jobs, err := a.Fetch(context.Background())
	var status *source.StatusError
	if !errors.As(err, &status) || status.Code != http.StatusTooManyRequests || jobs != nil {
		t.Errorf("got %d jobs, err %v; want no jobs and the 429", len(jobs), err)
	}
}

func TestFetchErrorsAreTyped(t *testing.T) {
	a := newServer(t, func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusServiceUnavailable)
	})
	_, err := a.Fetch(context.Background())
	var status *source.StatusError
	if !errors.As(err, &status) || status.Code != http.StatusServiceUnavailable {
		t.Errorf("err = %v, want a *source.StatusError with code 503", err)
	}

	a = newServer(t, func(w http.ResponseWriter, r *http.Request) {
		w.Write([]byte("<html>maintenance</html>"))
	})
	_, err = a.Fetch(context.Background())
	if !errors.Is(err, source.ErrBadResponse) {
		t.Errorf("err = %v, want it to wrap source.ErrBadResponse", err)
	}
}

func TestFetchStopsWhenTheContextEnds(t *testing.T) {
	a := newServer(t, func(w http.ResponseWriter, r *http.Request) {
		t.Error("no request should be sent once the context has ended")
	})
	a.pause = time.Hour // the context ends while waiting

	ctx, cancel := context.WithTimeout(context.Background(), 20*time.Millisecond)
	defer cancel()
	if _, err := a.Fetch(ctx); !errors.Is(err, context.DeadlineExceeded) {
		t.Errorf("err = %v, want context.DeadlineExceeded", err)
	}
}

func TestNewRejectsInvalidCompanies(t *testing.T) {
	for _, c := range []string{"", "../admin", "a b"} {
		if _, err := New(http.DefaultClient, DefaultBaseURL, "ua", c); err == nil {
			t.Errorf("New(%q) should fail", c)
		}
	}
}

func TestFetchTellsABoardWithoutITRolesFromAnEmptyOne(t *testing.T) {
	const sales = `{"id":"1","name":"Account Manager"}`
	tests := []struct {
		name, body string
		noITRoles  bool
	}{
		{"only other roles", `{"totalFound":2,"content":[` + sales + `,` + sales + `]}`, true},
		{"empty board", `{"totalFound":0,"content":[]}`, false},
		{"one posting is unreadable", `{"totalFound":2,"content":[` + sales + `,{"broken":true}]}`, false},
		{"the total is gone", `{"content":[` + sales + `]}`, false},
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

func TestABoardReadOnlyInPartIsNotCalledFreeOfITRoles(t *testing.T) {
	a := newServer(t, func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Query().Get("offset") == "0" {
			w.Write([]byte(`{"totalFound":2,"content":[{"id":"1","name":"Account Manager"}]}`))
			return
		}
		w.Write([]byte(`{"totalFound":2,"content":[]}`)) // the second posting never arrives
	})

	if _, err := a.Fetch(context.Background()); errors.Is(err, source.ErrNoITRoles) {
		t.Errorf("err = %v, but one of the two postings was never seen", err)
	}
}
