// Package lever reads a company's published postings through the Lever
// Postings API. One adapter instance serves one Lever site (company); the
// same code serves every company on Lever.
//
// The API does not include the company's name, so RawJob.Company is left
// empty and the runner fills in the source's name from the sources table.
package lever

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
	DefaultBaseURL = "https://api.lever.co"

	maxBodyBytes = 20 << 20 // 20 MiB
)

type Adapter struct {
	client    *http.Client
	baseURL   string
	userAgent string
	site      string
}

var _ source.Source = (*Adapter)(nil)

// site is case-sensitive in Lever URLs ("GoToGroup", not "gotogroup").
func New(client *http.Client, baseURL, userAgent, site string) (*Adapter, error) {
	if err := source.ValidateBoard(site); err != nil {
		return nil, fmt.Errorf("lever: %w", err)
	}
	return &Adapter{
		client:    client,
		baseURL:   strings.TrimRight(baseURL, "/"),
		userAgent: userAgent,
		site:      site,
	}, nil
}

// The README documents no limit for reading postings; four times a day per
// company is plenty.
func (a *Adapter) MinInterval() time.Duration { return 6 * time.Hour }

type posting struct {
	ID         string `json:"id"`
	Text       string `json:"text"`
	HostedURL  string `json:"hostedUrl"`
	Country    string `json:"country"`
	Workplace  string `json:"workplaceType"`
	CreatedAt  int64  `json:"createdAt"` // Unix milliseconds
	Categories struct {
		Location     string   `json:"location"`
		AllLocations []string `json:"allLocations"`
		Commitment   string   `json:"commitment"`
		Department   string   `json:"department"`
		Team         string   `json:"team"`
	} `json:"categories"`
	Description string `json:"description"`
	Lists       []struct {
		Text    string `json:"text"`
		Content string `json:"content"` // <li> items without the surrounding <ul>
	} `json:"lists"`
}

func (a *Adapter) Fetch(ctx context.Context) ([]source.RawJob, error) {
	endpoint := fmt.Sprintf("%s/v0/postings/%s?mode=json", a.baseURL, url.PathEscape(a.site))
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, endpoint, nil)
	if err != nil {
		return nil, fmt.Errorf("lever %s: build request: %w", a.site, err)
	}
	req.Header.Set("Accept", "application/json")
	req.Header.Set("User-Agent", a.userAgent)

	resp, err := a.client.Do(req)
	if err != nil {
		return nil, fmt.Errorf("lever %s: request: %w", a.site, err)
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		// 404 usually means the site name changed or its case is wrong.
		return nil, fmt.Errorf("lever %s: %w", a.site, &source.StatusError{Code: resp.StatusCode})
	}

	var items []json.RawMessage
	if err := json.NewDecoder(io.LimitReader(resp.Body, maxBodyBytes)).Decode(&items); err != nil {
		return nil, fmt.Errorf("lever %s: decode response: %w: %w", a.site, source.ErrBadResponse, err)
	}

	jobs := make([]source.RawJob, 0, len(items))
	otherRoles := 0
	for _, raw := range items {
		var p posting
		// One malformed item should not throw away the rest of the batch.
		if err := json.Unmarshal(raw, &p); err != nil {
			continue
		}
		if p.ID == "" || p.Text == "" || p.HostedURL == "" {
			continue
		}
		if !source.LooksLikeITRole(p.Text) {
			otherRoles++
			continue
		}
		jobs = append(jobs, toRawJob(p, raw))
	}
	if otherRoles > 0 && otherRoles == len(items) {
		return nil, fmt.Errorf("lever %s: %w", a.site, source.ErrNoITRoles)
	}
	return jobs, nil
}

// Country names for the codes Lever sends, so the normalizer can place a
// listing whose city it does not know. Codes outside the list are left out
// rather than guessed.
var countryNames = map[string]string{
	"ID": "Indonesia", "SG": "Singapore", "MY": "Malaysia", "TH": "Thailand",
	"VN": "Vietnam", "PH": "Philippines", "IN": "India", "AU": "Australia",
	"US": "United States", "GB": "United Kingdom",
}

func toRawJob(p posting, raw json.RawMessage) source.RawJob {
	locations := p.Categories.AllLocations
	if len(locations) == 0 && p.Categories.Location != "" {
		locations = []string{p.Categories.Location}
	}
	// Several offices are joined with "; ", like Greenhouse.
	location := strings.Join(locations, "; ")
	if name, ok := countryNames[p.Country]; ok && !strings.Contains(strings.ToLower(location), strings.ToLower(name)) {
		location = strings.TrimPrefix(location+", "+name, ", ")
	}

	// The documentation says "on-site", the API sends "onsite"; both mean
	// the same. "unspecified" stays unknown.
	var remote *bool
	switch strings.ToLower(p.Workplace) {
	case "remote":
		t := true
		remote = &t
	case "onsite", "on-site":
		f := false
		remote = &f
	case "hybrid":
		f := false
		remote = &f
		location = strings.TrimSpace(location + " (Hybrid)")
	}

	// The role text and its lists (what you will do, what you will need).
	// "additional" is left out: it is mostly about the company and team,
	// whose technologies would otherwise become tags of every posting.
	var description strings.Builder
	description.WriteString(p.Description)
	for _, l := range p.Lists {
		if strings.TrimSpace(l.Content) == "" {
			continue
		}
		description.WriteString("<h3>" + l.Text + "</h3><ul>" + l.Content + "</ul>")
	}

	var tags []string
	for _, t := range []string{p.Categories.Department, p.Categories.Team} {
		if t != "" && t != "-" {
			tags = append(tags, t)
		}
	}

	rj := source.RawJob{
		ExternalID:      p.ID,
		URL:             p.HostedURL,
		Title:           p.Text,
		Location:        location,
		Remote:          remote,
		JobType:         p.Categories.Commitment, // "Internship" makes the normalizer say intern
		Tags:            tags,
		DescriptionHTML: description.String(),
		Raw:             raw,
	}
	if p.CreatedAt > 0 {
		t := time.UnixMilli(p.CreatedAt).UTC()
		rj.PostedAt = &t
	}
	return rj
}
