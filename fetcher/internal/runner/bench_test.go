package runner

import (
	"fmt"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"os"
	"testing"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source/greenhouse"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/store"
)

// Response times of the real sources on the status page (0.4 s to 3.3 s),
// divided by ten so the benchmark finishes quickly. Source i gets
// latencies[i % len(latencies)].
var latencies = []time.Duration{
	40 * time.Millisecond, 60 * time.Millisecond, 90 * time.Millisecond,
	110 * time.Millisecond, 160 * time.Millisecond, 330 * time.Millisecond,
}

// BenchmarkRunOnce fetches n fake Greenhouse boards through the real
// adapter, normalizer and runner, one after the other (concurrency 1),
// with a limit, and without one. Only the network wait is simulated; the
// store is the in-memory fake, so database time is not part of the result.
//
//	go test ./internal/runner -run '^$' -bench RunOnce -benchtime 3x
func BenchmarkRunOnce(b *testing.B) {
	body, err := os.ReadFile("../source/greenhouse/testdata/jobs.json")
	if err != nil {
		b.Fatal(err)
	}

	for _, n := range []int{6, 24} {
		for _, limit := range []int{1, 4, 8, 0} {
			name := fmt.Sprintf("sources=%d/concurrency=%d", n, limit)
			if limit == 0 {
				name = fmt.Sprintf("sources=%d/concurrency=unlimited", n)
			}
			b.Run(name, func(b *testing.B) {
				r, st := benchRunner(b, n, body)
				r.WithConcurrency(limit)

				for b.Loop() {
					results, err := r.RunOnce(b.Context())
					if err != nil {
						b.Fatal(err)
					}
					if len(results) != n || len(st.saved) != n {
						b.Fatalf("%d results, %d saved; want %d", len(results), len(st.saved), n)
					}
				}
			})
		}
	}
}

// benchRunner starts one slow fake board per source and a runner over them.
func benchRunner(b *testing.B, n int, body []byte) (*Runner, *fakeStore) {
	b.Helper()
	st := &fakeStore{}
	boards := make(map[string]string, n) // board -> server URL

	for i := range n {
		delay := latencies[i%len(latencies)]
		srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			time.Sleep(delay)
			w.Header().Set("Content-Type", "application/json")
			w.Write(body)
		}))
		b.Cleanup(srv.Close)

		board := fmt.Sprintf("board%d", i)
		boards[board] = srv.URL
		st.sources = append(st.sources, store.Source{ID: int64(i + 1), Key: board, Adapter: "greenhouse", Board: board})
	}

	client := &http.Client{Timeout: 5 * time.Second}
	r := New(st, slog.New(slog.DiscardHandler), map[string]Factory{
		"greenhouse": func(board string) (source.Source, error) {
			return greenhouse.New(client, boards[board], "bench-agent", board)
		},
	})
	return r, st
}
