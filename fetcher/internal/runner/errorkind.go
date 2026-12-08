package runner

import (
	"context"
	"errors"
	"net"
	"net/http"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

// Kinds of failure stored in fetch_logs.error_kind. The public status page
// shows only these; the full message can contain internal details.
const (
	KindTimeout     = "timeout"      // the source did not answer in time
	KindUnreachable = "unreachable"  // DNS, refused connection, TLS, ...
	KindRateLimited = "rate_limited" // HTTP 429
	KindServerError = "server_error" // HTTP 5xx
	KindHTTPError   = "http_error"   // other HTTP codes, e.g. 404 for a renamed board
	KindBadResponse = "bad_response" // the answer could not be decoded
	KindNoListings  = "no_listings"  // nothing usable came back
	KindSaveFailed  = "save_failed"  // the database refused the batch
	KindCancelled   = "cancelled"    // the fetcher was stopped mid-fetch
	KindInternal    = "internal"     // a bug: an adapter panicked
	KindUnknown     = "unknown"
)

// fetchErrorKind names a failure of src.Fetch from the error's type, never
// from its message, so rewording a message cannot break the status page.
// Order matters: a timeout is also a *url.Error, so it is checked first.
func fetchErrorKind(err error) string {
	var status *source.StatusError
	var netErr net.Error

	switch {
	case errors.Is(err, context.Canceled):
		return KindCancelled
	case errors.Is(err, context.DeadlineExceeded),
		errors.As(err, &netErr) && netErr.Timeout():
		return KindTimeout
	case errors.As(err, &status):
		switch {
		case status.Code == http.StatusTooManyRequests:
			return KindRateLimited
		case status.Code >= 500:
			return KindServerError
		default:
			return KindHTTPError
		}
	case errors.Is(err, source.ErrBadResponse):
		return KindBadResponse
	case errors.As(err, &netErr):
		// Any other network failure from the HTTP client (*url.Error).
		return KindUnreachable
	default:
		return KindUnknown
	}
}
