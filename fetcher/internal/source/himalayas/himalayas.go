// Package himalayas fetches entry-level remote jobs open to candidates in
// Indonesia from the public Himalayas search API.
//
// Terms (https://himalayas.app/terms#api, clause 113):
//   - the apply link must be the applicationLink from the API, unchanged
//   - show Himalayas as the source, with a visible link
//   - show the jobs only on our own site, not in feeds or JobPosting data
//   - remove jobs once they expire
package himalayas

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"slices"
	"strconv"
	"strings"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

const (
	DefaultBaseURL = "https://himalayas.app"

	countryCode = "ID"
	countryName = "Indonesia"

	// The search needs about 7 pages today. Reaching this many means the
	// filters stopped working, not that there are suddenly 600 junior jobs.
	maxPages = 30

	// Some jobs name 50 or more countries; a longer list than this is summed up.
	maxListedCountries = 5

	maxBodyBytes = 20 << 20 // 20 MiB
)

type Adapter struct {
	client    *http.Client
	baseURL   string
	userAgent string
	now       func() time.Time

	// The limit for requests without an API key is not published, only that
	// it is below 60 a minute. Tests set the pause to zero.
	pause time.Duration
}

var _ source.Source = (*Adapter)(nil)

func New(client *http.Client, baseURL, userAgent string) *Adapter {
	return &Adapter{
		client:    client,
		baseURL:   strings.TrimRight(baseURL, "/"),
		userAgent: userAgent,
		now:       time.Now,
		pause:     1500 * time.Millisecond,
	}
}

// Responses are cached for hours on their side, so asking more often gains nothing.
func (a *Adapter) MinInterval() time.Duration { return 6 * time.Hour }

type response struct {
	Jobs []json.RawMessage `json:"jobs"`
}

type job struct {
	GUID                 string   `json:"guid"`
	ApplicationLink      string   `json:"applicationLink"`
	Title                string   `json:"title"`
	CompanyName          string   `json:"companyName"`
	EmploymentType       string   `json:"employmentType"`
	Seniority            []string `json:"seniority"`
	LocationRestrictions []string `json:"locationRestrictions"`
	Categories           []string `json:"categories"`
	MinSalary            *float64 `json:"minSalary"`
	MaxSalary            *float64 `json:"maxSalary"`
	SalaryPeriod         string   `json:"salaryPeriod"`
	Currency             string   `json:"currency"`
	Description          string   `json:"description"`
	PubDate              int64    `json:"pubDate"`    // Unix seconds, last update
	ExpiryDate           int64    `json:"expiryDate"` // Unix seconds
}

func (a *Adapter) Fetch(ctx context.Context) ([]source.RawJob, error) {
	var jobs []source.RawJob
	// Results can shift between pages while we read them, so the same job
	// may come back on the next page.
	seen := map[string]bool{}

	for page := 1; page <= maxPages; page++ {
		if page > 1 {
			if err := a.wait(ctx); err != nil {
				return nil, err
			}
		}
		// All or nothing: with a page missing, the store would close every
		// listing that was on it.
		items, err := a.page(ctx, page)
		if err != nil {
			return nil, err
		}
		// totalCount is only an estimate and pages can be short; the docs say
		// an empty page is the one reliable end.
		if len(items) == 0 {
			return jobs, nil
		}

		for _, raw := range items {
			var j job
			if err := json.Unmarshal(raw, &j); err != nil {
				continue
			}
			if j.GUID == "" || j.Title == "" || j.ApplicationLink == "" || seen[j.GUID] {
				continue
			}
			seen[j.GUID] = true
			if !source.LooksLikeITRole(j.Title) || a.expired(j) {
				continue
			}
			jobs = append(jobs, toRawJob(j, raw))
		}
	}
	return nil, fmt.Errorf("himalayas: no end after %d pages: %w", maxPages, source.ErrBadResponse)
}

func (a *Adapter) wait(ctx context.Context) error {
	select {
	case <-ctx.Done():
		return fmt.Errorf("himalayas: %w", ctx.Err())
	case <-time.After(a.pause):
		return nil
	}
}

func (a *Adapter) page(ctx context.Context, page int) ([]json.RawMessage, error) {
	query := url.Values{
		"country":     {countryCode},
		"seniority":   {"Entry-level"},
		"ai_training": {"hide"}, // data annotation gigs, not IT jobs
		// Ordering by name instead of by recent activity keeps jobs from
		// moving between pages just because one was updated.
		"sort": {"nameAToZ"},
		"page": {strconv.Itoa(page)},
	}
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, a.baseURL+"/jobs/api/search?"+query.Encode(), nil)
	if err != nil {
		return nil, fmt.Errorf("himalayas: build request: %w", err)
	}
	req.Header.Set("Accept", "application/json")
	req.Header.Set("User-Agent", a.userAgent)

	resp, err := a.client.Do(req)
	if err != nil {
		return nil, fmt.Errorf("himalayas: request page %d: %w", page, err)
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		return nil, fmt.Errorf("himalayas: page %d: %w", page, &source.StatusError{Code: resp.StatusCode})
	}

	var body response
	if err := json.NewDecoder(io.LimitReader(resp.Body, maxBodyBytes)).Decode(&body); err != nil {
		return nil, fmt.Errorf("himalayas: decode page %d: %w: %w", page, source.ErrBadResponse, err)
	}
	// A response without "jobs" must not be mistaken for the empty last page.
	if body.Jobs == nil {
		return nil, fmt.Errorf("himalayas: page %d: %w: %w", page, source.ErrBadResponse, errors.New(`no "jobs" list`))
	}
	return body.Jobs, nil
}

func (a *Adapter) expired(j job) bool {
	return j.ExpiryDate > 0 && !a.now().Before(time.Unix(j.ExpiryDate, 0))
}

func toRawJob(j job, raw json.RawMessage) source.RawJob {
	remote := true // Himalayas only lists remote jobs.

	rj := source.RawJob{
		ExternalID:      j.GUID,
		URL:             j.ApplicationLink,
		Title:           j.Title,
		Company:         j.CompanyName,
		Location:        location(j.LocationRestrictions),
		Remote:          &remote,
		JobType:         j.EmploymentType,
		Level:           strings.Join(j.Seniority, ", "),
		Tags:            j.Categories,
		Salary:          salary(j),
		DescriptionHTML: j.Description,
		Raw:             raw,
	}
	if j.PubDate > 0 {
		t := time.Unix(j.PubDate, 0).UTC()
		rj.PostedAt = &t
	}
	return rj
}

// location turns the allowed countries into one short line. Listing all of
// them would not fit the location column (255 characters) nor help a reader.
func location(countries []string) string {
	if len(countries) == 0 {
		return "Worldwide"
	}
	if len(countries) <= maxListedCountries {
		return strings.Join(countries, ", ")
	}
	first := countries[0]
	if slices.Contains(countries, countryName) {
		first = countryName
	}
	return fmt.Sprintf("%s and %d other countries", first, len(countries)-1)
}

// salary writes the structured amounts as text, because the normalizer is
// the one place that decides what a salary means.
func salary(j job) string {
	var amounts []string
	for _, v := range []*float64{j.MinSalary, j.MaxSalary} {
		if v != nil && *v > 0 {
			// Two decimals, so 12.125 cannot be read as 12,125.
			amounts = append(amounts, strconv.FormatFloat(*v, 'f', 2, 64))
		}
	}
	if len(amounts) == 0 {
		return ""
	}
	switch j.SalaryPeriod {
	case "hourly", "monthly", "annual":
		return j.Currency + " " + strings.Join(amounts, " - ") + " " + j.SalaryPeriod
	default:
		// Weekly and fortnightly pay has no column value to map to, and
		// without a period it could pass for a yearly salary.
		return ""
	}
}
