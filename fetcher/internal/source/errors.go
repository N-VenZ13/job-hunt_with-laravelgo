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

// ErrNoITRoles says that a company board answered normally and has postings,
// but none of them is an IT role. Like io.EOF it is a signal rather than a
// failure: the runner saves an empty batch, which closes the old listings.
//
// Adapters return it only when every posting was read and rejected by title.
// An empty board, or one unreadable posting, looks too much like an outage
// or a format change to close listings over.
var ErrNoITRoles = errors.New("no IT roles on the board")
