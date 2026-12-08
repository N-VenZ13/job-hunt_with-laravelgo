package greenhouse

import (
	"context"
	"errors"
	"net/http"
	"testing"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

// The runner classifies failures by type for the status page, so the
// adapter must wrap them, not only mention them in the message.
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
