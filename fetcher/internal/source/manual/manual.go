// Package manual reads the listings an admin typed in on the website. It
// goes through the same pipeline as every other source, so normalizing,
// tagging and dedup stay in one place.
package manual

import (
	"context"
	"encoding/json"
	"fmt"
	"html"
	"strconv"
	"strings"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/store"
)

// Reader is the one thing this adapter needs from the database.
type Reader interface {
	OpenManualListings(ctx context.Context) ([]store.ManualListing, error)
}

var _ Reader = (*store.Store)(nil)

type Adapter struct {
	reader Reader
}

var (
	_ source.Source     = (*Adapter)(nil)
	_ source.MaybeEmpty = (*Adapter)(nil)
)

func New(reader Reader) *Adapter {
	return &Adapter{reader: reader}
}

// Our own database has no rate limit: read it on every run.
func (a *Adapter) MinInterval() time.Duration { return 0 }

// Having no manual listings is normal, and the last one must still be able
// to close once it expires.
func (a *Adapter) MayBeEmpty() bool { return true }

func (a *Adapter) Fetch(ctx context.Context) ([]source.RawJob, error) {
	listings, err := a.reader.OpenManualListings(ctx)
	if err != nil {
		return nil, fmt.Errorf("manual: %w", err)
	}

	// No IT filter here: an admin already decided the job belongs.
	jobs := make([]source.RawJob, 0, len(listings))
	for _, l := range listings {
		rj, err := toRawJob(l)
		if err != nil {
			return nil, fmt.Errorf("manual: listing %d: %w", l.ID, err)
		}
		jobs = append(jobs, rj)
	}
	return jobs, nil
}

func toRawJob(l store.ManualListing) (source.RawJob, error) {
	raw, err := json.Marshal(l)
	if err != nil {
		return source.RawJob{}, err
	}

	location := l.Location
	var remote *bool
	switch l.RemoteType {
	case "remote":
		yes := true
		remote = &yes
	case "onsite":
		no := false
		remote = &no
	case "hybrid":
		// The normalizer reads "hybrid" from the text, as for other sources.
		location += " (Hybrid)"
	}

	return source.RawJob{
		ExternalID: strconv.FormatInt(l.ID, 10),
		URL:        l.URL,
		Title:      l.Title,
		Company:    l.Company,
		Location:   location,
		Remote:     remote,
		Level:      l.Level,
		Salary:     l.Salary,
		Curated:    true,
		// The admin types plain text: "<" must stay a character, and line
		// breaks only survive as tags.
		DescriptionHTML: strings.ReplaceAll(html.EscapeString(l.Description), "\n", "<br>"),
		PostedAt:        l.CreatedAt,
		Raw:             raw,
	}, nil
}
