package runner

import (
	"context"
	"errors"
	"fmt"
	"net"
	"net/http"
	"net/http/httptest"
	"testing"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

// Real errors from net/http, so the test follows what the HTTP client
// actually returns rather than what we assume it returns.
func clientError(t *testing.T, timeout time.Duration, handler http.HandlerFunc, closeFirst bool) error {
	t.Helper()
	srv := httptest.NewServer(handler)
	if closeFirst {
		srv.Close()
	} else {
		t.Cleanup(srv.Close)
	}
	client := &http.Client{Timeout: timeout}
	resp, err := client.Get(srv.URL)
	if err == nil {
		resp.Body.Close()
		t.Fatal("expected the request to fail")
	}
	return fmt.Errorf("greenhouse acme: request: %w", err)
}

func TestFetchErrorKind(t *testing.T) {
	slow := func(w http.ResponseWriter, r *http.Request) { time.Sleep(200 * time.Millisecond) }
	wrap := func(err error) error { return fmt.Errorf("workable acme: %w", err) }

	tests := []struct {
		name string
		err  error
		want string
	}{
		{"client timeout", clientError(t, 20*time.Millisecond, slow, false), KindTimeout},
		{"connection refused", clientError(t, time.Second, slow, true), KindUnreachable},
		{"context deadline", wrap(context.DeadlineExceeded), KindTimeout},
		// A network timeout that is not a context deadline, e.g. a slow DNS server.
		{"dns timeout", wrap(&net.DNSError{Err: "i/o timeout", Name: "boards-api.greenhouse.io", IsTimeout: true}), KindTimeout},
		{"unknown host", wrap(&net.DNSError{Err: "no such host", Name: "boards-api.greenhouse.io", IsNotFound: true}), KindUnreachable},
		{"cancelled by shutdown", wrap(context.Canceled), KindCancelled},
		{"rate limited", wrap(&source.StatusError{Code: 429}), KindRateLimited},
		{"server error", wrap(&source.StatusError{Code: 503}), KindServerError},
		{"board not found", wrap(&source.StatusError{Code: 404}), KindHTTPError},
		{"format changed", fmt.Errorf("remotive: decode response: %w: %w", source.ErrBadResponse, errors.New("invalid character '<'")), KindBadResponse},
		{"anything else", errors.New("something odd"), KindUnknown},
	}

	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			if got := fetchErrorKind(tt.err); got != tt.want {
				t.Errorf("fetchErrorKind(%v) = %q, want %q", tt.err, got, tt.want)
			}
		})
	}
}
