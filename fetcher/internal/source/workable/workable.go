// Package workable reads a company's published jobs through Workable's
// public account endpoint, the one Workable documents for building a
// careers page. One adapter instance serves one company account.
package workable

import (
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"strings"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

const (
	// The documented address, www.workable.com/api/accounts/{account},
	// redirects here; calling it directly saves a round trip.
	DefaultBaseURL = "https://apply.workable.com"

	// Guard against a broken or hostile response filling up memory.
	// Large accounts with descriptions run to a few MB.
	maxBodyBytes = 20 << 20 // 20 MiB

	dateLayout = "2006-01-02" // published_on has no time of day
)

type Adapter struct {
	client    *http.Client
	baseURL   string
	userAgent string
	account   string
}

var _ source.Source = (*Adapter)(nil)

// New takes the HTTP client and base URL as parameters so tests can point
// the adapter at an httptest server instead of the real API. board is the
// Workable account, the slug in apply.workable.com/{account}.
func New(client *http.Client, baseURL, userAgent, board string) (*Adapter, error) {
	if err := source.ValidateBoard(board); err != nil {
		return nil, fmt.Errorf("workable: %w", err)
	}
	return &Adapter{
		client:    client,
		baseURL:   strings.TrimRight(baseURL, "/"),
		userAgent: userAgent,
		account:   board,
	}, nil
}

// No limit is documented. Four times a day per account is plenty.
func (a *Adapter) MinInterval() time.Duration { return 6 * time.Hour }

type response struct {
	Name string            `json:"name"` // the company
	Jobs []json.RawMessage `json:"jobs"`
}

type location struct {
	Country     string `json:"country"`
	CountryCode string `json:"countryCode"`
	City        string `json:"city"`
	Hidden      bool   `json:"hidden"`
}

type job struct {
	Title          string     `json:"title"`
	Shortcode      string     `json:"shortcode"`
	URL            string     `json:"url"`
	City           string     `json:"city"`
	Country        string     `json:"country"`
	Locations      []location `json:"locations"`
	Telecommuting  bool       `json:"telecommuting"`
	Department     string     `json:"department"`
	Function       string     `json:"function"`
	EmploymentType string     `json:"employment_type"`
	Experience     string     `json:"experience"`
	PublishedOn    string     `json:"published_on"`
	Description    string     `json:"description"`
}

func (a *Adapter) Fetch(ctx context.Context) ([]source.RawJob, error) {
	// details=true adds the description to every job.
	endpoint := fmt.Sprintf("%s/api/v1/widget/accounts/%s?details=true", a.baseURL, url.PathEscape(a.account))
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, endpoint, nil)
	if err != nil {
		return nil, fmt.Errorf("workable %s: build request: %w", a.account, err)
	}
	req.Header.Set("Accept", "application/json")
	req.Header.Set("User-Agent", a.userAgent)

	resp, err := a.client.Do(req)
	if err != nil {
		return nil, fmt.Errorf("workable %s: request: %w", a.account, err)
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		// 404 means the account does not exist (any more).
		return nil, fmt.Errorf("workable %s: %w", a.account, &source.StatusError{Code: resp.StatusCode})
	}

	var body response
	if err := json.NewDecoder(io.LimitReader(resp.Body, maxBodyBytes)).Decode(&body); err != nil {
		return nil, fmt.Errorf("workable %s: decode response: %w: %w", a.account, source.ErrBadResponse, err)
	}

	company := strings.TrimSpace(body.Name)
	if company == "" {
		company = a.account
	}

	jobs := make([]source.RawJob, 0, len(body.Jobs))
	otherRoles := 0
	for _, raw := range body.Jobs {
		var j job
		// One malformed item should not throw away the rest of the batch.
		if err := json.Unmarshal(raw, &j); err != nil {
			continue
		}
		if j.Shortcode == "" || j.Title == "" || j.URL == "" {
			continue
		}
		if !source.LooksLikeITRole(j.Title) {
			otherRoles++
			continue
		}
		jobs = append(jobs, toRawJob(j, company, raw))
	}
	if otherRoles > 0 && otherRoles == len(body.Jobs) {
		return nil, fmt.Errorf("workable %s: %w", a.account, source.ErrNoITRoles)
	}
	return jobs, nil
}

func toRawJob(j job, company string, raw json.RawMessage) source.RawJob {
	rj := source.RawJob{
		ExternalID:      j.Shortcode,
		URL:             j.URL,
		Title:           j.Title,
		Company:         company,
		Location:        locationText(j),
		JobType:         j.EmploymentType,
		DescriptionHTML: j.Description,
		Raw:             raw,
	}

	// telecommuting=true means remote work is allowed. false does not say
	// whether the job is on-site or hybrid, so it stays unknown.
	if j.Telecommuting {
		remote := true
		rj.Remote = &remote
	}

	// "experience" is filled in by hand and often wrong ("Sr. Backend
	// Engineer I" marked "Entry level"), so it is not used for the level.
	// "Internship" is the exception: the normalizer only reads "intern" from
	// the job type, and a posting marked as an internship nearly always is one.
	if strings.EqualFold(j.Experience, "Internship") {
		rj.JobType = "Internship"
	}

	for _, t := range []string{j.Department, j.Function} {
		if t != "" {
			rj.Tags = append(rj.Tags, t)
		}
	}

	if t, err := time.ParseInLocation(dateLayout, j.PublishedOn, time.UTC); err == nil {
		rj.PostedAt = &t
	}
	return rj
}

// locationText builds "City, Country" for every visible location, joined
// with "; " like Greenhouse does, so the normalizer reads both the same way.
func locationText(j job) string {
	var parts []string
	for _, l := range j.Locations {
		if l.Hidden {
			continue
		}
		parts = append(parts, joinNonEmpty(l.City, l.Country))
	}
	if len(parts) == 0 {
		parts = append(parts, joinNonEmpty(j.City, j.Country))
	}
	return strings.Join(parts, "; ")
}

func joinNonEmpty(parts ...string) string {
	var kept []string
	for _, p := range parts {
		if p = strings.TrimSpace(p); p != "" {
			kept = append(kept, p)
		}
	}
	return strings.Join(kept, ", ")
}
