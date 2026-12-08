package source

import (
	"errors"
	"fmt"
)

// StatusError is a non-200 HTTP answer from a source. Adapters wrap it
// with %w, so callers can read the code with errors.As instead of parsing
// the message.
type StatusError struct {
	Code int
}

func (e *StatusError) Error() string {
	return fmt.Sprintf("unexpected status %d", e.Code)
}

// ErrBadResponse marks an answer that arrived but could not be decoded,
// usually because the source changed its format.
var ErrBadResponse = errors.New("bad response")
