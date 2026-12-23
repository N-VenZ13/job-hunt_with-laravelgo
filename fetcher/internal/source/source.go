// Package source defines the contract every job source adapter implements.
// Adding a new source means writing a new adapter; the pipeline does not change.
package source

import (
	"context"
	"encoding/json"
	"time"
)

// Source fetches listings from one place. Which source it is (its key, name
// and, for shared adapters, which company board) lives in the sources table,
// not in the adapter.
type Source interface {
	// MinInterval is the shortest allowed gap between two fetches,
	// taken from the source's own usage terms.
	MinInterval() time.Duration

	// Fetch returns the current listings. It must respect ctx cancellation.
	// A company board without any IT role returns ErrNoITRoles.
	Fetch(ctx context.Context) ([]RawJob, error)
}

// MaybeEmpty is an optional extra for a Source that can truly have no
// listings. For any other source, an empty result is treated as a failure.
type MaybeEmpty interface {
	MayBeEmpty() bool
}

// RawJob is a listing mapped into common field names but not cleaned up yet.
// Turning free text (location, salary, HTML) into structured data is the
// normalizer's job, so that logic is shared instead of repeated per adapter.
type RawJob struct {
	ExternalID string
	URL        string
	Title      string
	Company    string

	Location string // free text as given by the source
	Remote   *bool  // nil when the source does not say
	JobType  string
	Level    string // seniority label such as "Entry-level", empty when the source has none
	Tags     []string
	Salary   string // free text, e.g. "$50k - $70k"

	DescriptionHTML string
	PostedAt        *time.Time // nil when missing or unparseable

	// Curated marks a listing typed in by a person on our own website. Its
	// Level is a decision rather than a guess, and later edits to its text
	// replace what was saved before.
	Curated bool

	// Original item as returned by the source, stored in job_listing_sources.raw.
	Raw json.RawMessage
}
