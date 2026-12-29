// Package normalize turns raw listings from any source into one consistent
// shape that matches the job_listings and job_listing_sources tables.
package normalize

import (
	"encoding/json"
	"errors"
	"html"
	"strings"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

var ErrMissingField = errors.New("missing required field")

type Job struct {
	// job_listings
	Title       string
	Company     string
	Location    string // tidied text, empty when the source gave none
	City        string
	CountryCode string
	RemoteType  string // remote, hybrid, onsite, unknown
	Level       string // intern, junior, mid, senior, lead, unknown
	// Minimum years of experience asked for; nil when the listing does not say.
	MinExperienceYears *int
	Salary             Salary
	Description        string // plain text
	DedupHash          string
	PostedAt           *time.Time

	// See source.RawJob.Curated.
	Curated bool

	// job_listing_tags: slugs from the tag dictionary
	Tags []string

	// job_listing_sources
	ExternalID string
	URL        string
	Raw        json.RawMessage
}

// Normalize is a pure function: no network, no database, no clock.
// That makes every rule here cheap to test.
func Normalize(r source.RawJob) (Job, error) {
	j := Job{
		Title:      cleanLine(r.Title),
		Company:    cleanLine(r.Company),
		Location:   cleanLine(r.Location),
		ExternalID: strings.TrimSpace(r.ExternalID),
		URL:        strings.TrimSpace(r.URL),
		Raw:        r.Raw,
		Curated:    r.Curated,
	}

	var missing []string
	for _, f := range []struct{ name, value string }{
		{"title", j.Title}, {"company", j.Company}, {"external_id", j.ExternalID}, {"url", j.URL},
	} {
		if f.value == "" {
			missing = append(missing, f.name)
		}
	}
	if len(missing) > 0 {
		return Job{}, errors.Join(ErrMissingField, errors.New(strings.Join(missing, ", ")))
	}

	j.City, j.CountryCode = ParseLocation(j.Location)
	j.RemoteType = RemoteType(r.Remote, j.Title, j.Location)
	j.Location = TidyLocation(j.Location) // last: it drops "(Hybrid)"
	j.Salary, _ = ParseSalary(r.Salary)
	j.Description = HTMLToText(r.DescriptionHTML)

	// The title decides the level when it names one ("Senior ..."); only
	// otherwise do the years asked for in the text decide. The title goes
	// first there too, and on its own: read as one text, "Engineer 2"
	// followed by "Years of experience" would ask for two years.
	j.Level = DetectLevel(j.Title, r.JobType)
	years, ok := DetectExperience(j.Title)
	if !ok {
		years, ok = DetectExperience(j.Description)
	}
	if ok {
		j.MinExperienceYears = &years
		if j.Level == "unknown" {
			j.Level = LevelFromExperience(years)
		}
	}
	// The source's own label comes last: aggregators often assign it
	// automatically, so what the employer wrote is the better evidence.
	// A level chosen by a person is the exception and wins.
	if label := DetectLevel(r.Level, ""); j.Level == "unknown" || (r.Curated && label != "unknown") {
		j.Level = label
	}
	// Internships are where experience starts, so one that names no
	// requirement asks for none. For any other level silence stays unknown.
	if j.Level == "intern" && j.MinExperienceYears == nil {
		none := 0
		j.MinExperienceYears = &none
	}
	j.DedupHash = DedupHash(j.Title, j.Company)
	j.Tags = DetectTags(j.Title, j.Description)

	if r.PostedAt != nil {
		t := r.PostedAt.UTC()
		j.PostedAt = &t
	}
	return j, nil
}

// cleanLine decodes entities ("R&amp;D") and collapses whitespace for
// single-line fields like title and company.
func cleanLine(s string) string {
	return strings.Join(strings.Fields(html.UnescapeString(s)), " ")
}
