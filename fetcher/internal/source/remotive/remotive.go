// Package remotive fetches remote jobs from the public Remotive API.
//
// Terms (from the API README and the legal notice in every response):
//   - link back to the Remotive job URL and mention Remotive as the source
//   - at most 4 requests a day; more than 2 per minute gets blocked
//   - no showing these jobs behind a signup or email wall
package remotive

import (
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

const (
	DefaultBaseURL = "https://remotive.com"

	// Guard against a broken or hostile response filling up memory.
	maxBodyBytes = 20 << 20 // 20 MiB

	// publication_date has no timezone ("2026-12-02T20:02:27").
	// The docs do not say which zone it is in; we assume UTC.
	dateLayout = "2006-01-02T15:04:05"
)

// Only IT-related categories are kept. Names come from
// GET /api/remote-jobs/categories and are compared case-insensitively.
var itCategories = map[string]bool{
	"software development":    true,
	"information technology":  true,
	"artificial intelligence": true,
	"data and analytics":      true,
	"devops":                  true,
	"quality assurance":       true,
	"engineering":             true,
}

type Adapter struct {
	client    *http.Client
	baseURL   string
	userAgent string
}

var _ source.Source = (*Adapter)(nil)

// New takes the HTTP client and base URL as parameters so tests can point
// the adapter at an httptest server instead of the real API.
func New(client *http.Client, baseURL, userAgent string) *Adapter {
	return &Adapter{
		client:    client,
		baseURL:   strings.TrimRight(baseURL, "/"),
		userAgent: userAgent,
	}
}

func (a *Adapter) Key() string { return "remotive" }

// Six hours keeps us at 4 requests a day, the maximum the terms advise.
func (a *Adapter) MinInterval() time.Duration { return 6 * time.Hour }

type response struct {
	Jobs []json.RawMessage `json:"jobs"`
}

type job struct {
	ID                        int64    `json:"id"`
	URL                       string   `json:"url"`
	Title                     string   `json:"title"`
	CompanyName               string   `json:"company_name"`
	Category                  string   `json:"category"`
	Tags                      []string `json:"tags"`
	JobType                   string   `json:"job_type"`
	PublicationDate           string   `json:"publication_date"`
	CandidateRequiredLocation string   `json:"candidate_required_location"`
	Salary                    string   `json:"salary"`
	Description               string   `json:"description"`
}

func (a *Adapter) Fetch(ctx context.Context) ([]source.RawJob, error) {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, a.baseURL+"/api/remote-jobs", nil)
	if err != nil {
		return nil, fmt.Errorf("remotive: build request: %w", err)
	}
	req.Header.Set("Accept", "application/json")
	req.Header.Set("User-Agent", a.userAgent)

	resp, err := a.client.Do(req)
	if err != nil {
		return nil, fmt.Errorf("remotive: request: %w", err)
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		return nil, fmt.Errorf("remotive: unexpected status %d", resp.StatusCode)
	}

	var body response
	if err := json.NewDecoder(io.LimitReader(resp.Body, maxBodyBytes)).Decode(&body); err != nil {
		return nil, fmt.Errorf("remotive: decode response: %w", err)
	}

	jobs := make([]source.RawJob, 0, len(body.Jobs))
	for _, raw := range body.Jobs {
		var j job
		// One malformed item should not throw away the rest of the batch.
		if err := json.Unmarshal(raw, &j); err != nil {
			continue
		}
		if j.ID == 0 || j.Title == "" || j.URL == "" {
			continue
		}
		if !itCategories[strings.ToLower(strings.TrimSpace(j.Category))] {
			continue
		}
		jobs = append(jobs, toRawJob(j, raw))
	}
	return jobs, nil
}

func toRawJob(j job, raw json.RawMessage) source.RawJob {
	remote := true // Remotive only lists remote jobs.

	rj := source.RawJob{
		ExternalID:      strconv.FormatInt(j.ID, 10),
		URL:             j.URL,
		Title:           j.Title,
		Company:         j.CompanyName,
		Location:        j.CandidateRequiredLocation,
		Remote:          &remote,
		JobType:         j.JobType,
		Tags:            j.Tags,
		Salary:          j.Salary,
		DescriptionHTML: j.Description,
		Raw:             raw,
	}
	if t, err := time.ParseInLocation(dateLayout, j.PublicationDate, time.UTC); err == nil {
		rj.PostedAt = &t
	}
	return rj
}
