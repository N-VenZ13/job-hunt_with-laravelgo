// Package smartrecruiters reads a company's public postings through the
// SmartRecruiters Posting API. One adapter instance serves one company.
//
// The list endpoint has no descriptions, so each IT posting is fetched
// once more for its detail. Non-IT postings (often most of a board) are
// skipped before that second request.
package smartrecruiters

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
	DefaultBaseURL = "https://api.smartrecruiters.com"

	pageSize = 100
	// A server that keeps sending pages must not keep us busy forever.
	maxPages = 20

	maxBodyBytes = 20 << 20 // 20 MiB
)

type Adapter struct {
	client    *http.Client
	baseURL   string
	userAgent string
	company   string

	// The API allows 10 requests a second; a pause between requests keeps
	// us far below that. Tests set it to zero.
	pause time.Duration
}

var _ source.Source = (*Adapter)(nil)

func New(client *http.Client, baseURL, userAgent, company string) (*Adapter, error) {
	if err := source.ValidateBoard(company); err != nil {
		return nil, fmt.Errorf("smartrecruiters: %w", err)
	}
	return &Adapter{
		client:    client,
		baseURL:   strings.TrimRight(baseURL, "/"),
		userAgent: userAgent,
		company:   company,
		pause:     150 * time.Millisecond,
	}, nil
}

// Postings change slowly; four times a day per company is plenty.
func (a *Adapter) MinInterval() time.Duration { return 6 * time.Hour }

type listResponse struct {
	TotalFound int       `json:"totalFound"`
	Content    []posting `json:"content"`
}

type posting struct {
	ID      string `json:"id"`
	Name    string `json:"name"`
	Company struct {
		Identifier string `json:"identifier"`
		Name       string `json:"name"`
	} `json:"company"`
	ReleasedDate string `json:"releasedDate"`
	Location     struct {
		FullLocation string `json:"fullLocation"`
		City         string `json:"city"`
		Country      string `json:"country"`
		Remote       bool   `json:"remote"`
		Hybrid       bool   `json:"hybrid"`
	} `json:"location"`
	TypeOfEmployment struct {
		Label string `json:"label"`
	} `json:"typeOfEmployment"`
	Function struct {
		Label string `json:"label"`
	} `json:"function"`
}

type detail struct {
	posting
	PostingURL string `json:"postingUrl"`
	JobAd      struct {
		Sections map[string]struct {
			Title string `json:"title"`
			Text  string `json:"text"`
		} `json:"sections"`
	} `json:"jobAd"`
}

// The parts of a job ad that describe the role. The company description is
// left out: it is the same boilerplate on every posting and would add its
// technologies to every listing's tags.
var roleSections = []string{"jobDescription", "qualifications", "additionalInformation"}

func (a *Adapter) Fetch(ctx context.Context) ([]source.RawJob, error) {
	postings, total, err := a.list(ctx)
	if err != nil {
		return nil, err
	}

	var jobs []source.RawJob
	otherRoles := 0
	for _, p := range postings {
		if p.ID == "" || p.Name == "" {
			continue
		}
		if !source.LooksLikeITRole(p.Name) {
			otherRoles++
			continue
		}
		// All or nothing: a posting silently left out would look like it
		// disappeared from the board, and the store would close it.
		d, raw, err := a.detail(ctx, p.ID)
		if err != nil {
			return nil, err
		}
		jobs = append(jobs, a.toRawJob(d, raw))
	}
	// Compared with the total the API reports, not with what was read: a
	// page that came back empty too early may have held the IT roles.
	if otherRoles > 0 && otherRoles == total {
		return nil, fmt.Errorf("smartrecruiters %s: %w", a.company, source.ErrNoITRoles)
	}
	return jobs, nil
}

// list returns the postings and how many the API says there are.
func (a *Adapter) list(ctx context.Context) ([]posting, int, error) {
	var all []posting
	total := 0
	for page := 0; page < maxPages; page++ {
		endpoint := fmt.Sprintf("%s/v1/companies/%s/postings?limit=%d&offset=%d",
			a.baseURL, url.PathEscape(a.company), pageSize, page*pageSize)
		var body listResponse
		if _, err := a.get(ctx, endpoint, &body); err != nil {
			return nil, 0, err
		}
		all = append(all, body.Content...)
		total = body.TotalFound
		if len(body.Content) == 0 || len(all) >= total {
			break
		}
	}
	return all, total, nil
}

func (a *Adapter) detail(ctx context.Context, id string) (detail, json.RawMessage, error) {
	endpoint := fmt.Sprintf("%s/v1/companies/%s/postings/%s",
		a.baseURL, url.PathEscape(a.company), url.PathEscape(id))
	var d detail
	raw, err := a.get(ctx, endpoint, &d)
	return d, raw, err
}

// get waits for the pause, then decodes one JSON response into v and also
// returns its raw bytes, which are stored with the listing.
func (a *Adapter) get(ctx context.Context, endpoint string, v any) (json.RawMessage, error) {
	if a.pause > 0 {
		select {
		case <-ctx.Done():
			return nil, fmt.Errorf("smartrecruiters %s: %w", a.company, ctx.Err())
		case <-time.After(a.pause):
		}
	}

	req, err := http.NewRequestWithContext(ctx, http.MethodGet, endpoint, nil)
	if err != nil {
		return nil, fmt.Errorf("smartrecruiters %s: build request: %w", a.company, err)
	}
	req.Header.Set("Accept", "application/json")
	req.Header.Set("User-Agent", a.userAgent)

	resp, err := a.client.Do(req)
	if err != nil {
		return nil, fmt.Errorf("smartrecruiters %s: request: %w", a.company, err)
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		// 404 on the list usually means the company identifier changed.
		return nil, fmt.Errorf("smartrecruiters %s: %w", a.company, &source.StatusError{Code: resp.StatusCode})
	}

	raw, err := io.ReadAll(io.LimitReader(resp.Body, maxBodyBytes))
	if err != nil {
		return nil, fmt.Errorf("smartrecruiters %s: read response: %w", a.company, err)
	}
	if err := json.Unmarshal(raw, v); err != nil {
		return nil, fmt.Errorf("smartrecruiters %s: decode response: %w: %w", a.company, source.ErrBadResponse, err)
	}
	return raw, nil
}

func (a *Adapter) toRawJob(d detail, raw json.RawMessage) source.RawJob {
	company := d.Company.Name
	if company == "" {
		company = a.company
	}

	postingURL := d.PostingURL
	if postingURL == "" {
		identifier := d.Company.Identifier
		if identifier == "" {
			identifier = a.company
		}
		postingURL = "https://jobs.smartrecruiters.com/" + url.PathEscape(identifier) + "/" + url.PathEscape(d.ID)
	}

	location := d.Location.FullLocation
	if location == "" {
		location = d.Location.City
	}
	// The normalizer reads "hybrid" from the text, as for other sources.
	if d.Location.Hybrid {
		location = strings.TrimSpace(location + " (Hybrid)")
	}
	remote := d.Location.Remote

	var description strings.Builder
	for _, key := range roleSections {
		section, ok := d.JobAd.Sections[key]
		if !ok || strings.TrimSpace(section.Text) == "" {
			continue
		}
		if section.Title != "" {
			description.WriteString("<h3>" + section.Title + "</h3>")
		}
		description.WriteString(section.Text)
	}

	var tags []string
	if d.Function.Label != "" {
		tags = append(tags, d.Function.Label)
	}

	rj := source.RawJob{
		ExternalID:      d.ID,
		URL:             postingURL,
		Title:           d.Name,
		Company:         company,
		Location:        location,
		Remote:          &remote,
		JobType:         d.TypeOfEmployment.Label,
		Tags:            tags,
		DescriptionHTML: description.String(),
		Raw:             raw,
	}
	// "2021-11-04T07:26:05.000Z": RFC 3339 with milliseconds, which Go accepts.
	if t, err := time.Parse(time.RFC3339, d.ReleasedDate); err == nil {
		utc := t.UTC()
		rj.PostedAt = &utc
	}
	return rj
}
