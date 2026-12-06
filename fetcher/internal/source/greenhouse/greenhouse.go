// Package greenhouse reads a company's public job board through the
// Greenhouse Job Board API. One adapter instance serves one company board;
// the same code serves every company that uses Greenhouse.
package greenhouse

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"html"
	"io"
	"net/http"
	"net/url"
	"regexp"
	"strconv"
	"strings"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

const (
	DefaultBaseURL = "https://boards-api.greenhouse.io"

	// Guard against a broken or hostile response filling up memory.
	maxBodyBytes = 20 << 20 // 20 MiB
)

// Board tokens are the slug in a careers URL, e.g. "straitsx". Checking the
// shape keeps a bad value in the database from building a strange URL.
var boardPattern = regexp.MustCompile(`^[A-Za-z0-9_-]+$`)

type Adapter struct {
	client    *http.Client
	baseURL   string
	userAgent string
	board     string
}

var _ source.Source = (*Adapter)(nil)

// New takes the HTTP client and base URL as parameters so tests can point
// the adapter at an httptest server instead of the real API.
func New(client *http.Client, baseURL, userAgent, board string) (*Adapter, error) {
	if board == "" {
		return nil, errors.New("greenhouse: board is required")
	}
	if !boardPattern.MatchString(board) {
		return nil, fmt.Errorf("greenhouse: invalid board %q", board)
	}
	return &Adapter{
		client:    client,
		baseURL:   strings.TrimRight(baseURL, "/"),
		userAgent: userAgent,
		board:     board,
	}, nil
}

// The API documents no numeric limit, only that requests "may be rate
// limited". Four times a day per board is plenty for job postings.
func (a *Adapter) MinInterval() time.Duration { return 6 * time.Hour }

type response struct {
	Jobs []json.RawMessage `json:"jobs"`
}

type job struct {
	ID          int64  `json:"id"`
	Title       string `json:"title"`
	AbsoluteURL string `json:"absolute_url"`
	CompanyName string `json:"company_name"`
	Location    struct {
		Name string `json:"name"`
	} `json:"location"`
	Content     string `json:"content"`
	Departments []struct {
		Name string `json:"name"`
	} `json:"departments"`
	FirstPublished string `json:"first_published"`
	UpdatedAt      string `json:"updated_at"`
}

func (a *Adapter) Fetch(ctx context.Context) ([]source.RawJob, error) {
	// content=true adds the description and departments to every job.
	endpoint := fmt.Sprintf("%s/v1/boards/%s/jobs?content=true", a.baseURL, url.PathEscape(a.board))
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, endpoint, nil)
	if err != nil {
		return nil, fmt.Errorf("greenhouse %s: build request: %w", a.board, err)
	}
	req.Header.Set("Accept", "application/json")
	req.Header.Set("User-Agent", a.userAgent)

	resp, err := a.client.Do(req)
	if err != nil {
		return nil, fmt.Errorf("greenhouse %s: request: %w", a.board, err)
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		// 404 usually means the company left Greenhouse or renamed its board.
		return nil, fmt.Errorf("greenhouse %s: unexpected status %d", a.board, resp.StatusCode)
	}

	var body response
	if err := json.NewDecoder(io.LimitReader(resp.Body, maxBodyBytes)).Decode(&body); err != nil {
		return nil, fmt.Errorf("greenhouse %s: decode response: %w", a.board, err)
	}

	jobs := make([]source.RawJob, 0, len(body.Jobs))
	for _, raw := range body.Jobs {
		var j job
		// One malformed item should not throw away the rest of the batch.
		if err := json.Unmarshal(raw, &j); err != nil {
			continue
		}
		if j.ID == 0 || j.Title == "" || j.AbsoluteURL == "" {
			continue
		}
		if !source.LooksLikeITRole(j.Title) {
			continue
		}
		jobs = append(jobs, a.toRawJob(j, raw))
	}
	return jobs, nil
}

func (a *Adapter) toRawJob(j job, raw json.RawMessage) source.RawJob {
	company := j.CompanyName
	if company == "" {
		company = a.board
	}

	tags := make([]string, 0, len(j.Departments))
	for _, d := range j.Departments {
		tags = append(tags, d.Name)
	}

	rj := source.RawJob{
		ExternalID: strconv.FormatInt(j.ID, 10),
		URL:        j.AbsoluteURL,
		Title:      j.Title,
		Company:    company,
		// Several offices are joined with "; ". The normalizer then finds more
		// than one country and leaves the country empty instead of guessing.
		Location: j.Location.Name,
		Tags:     tags,
		// The API sends HTML as entities ("&lt;p&gt;"). Decoding once gives
		// real markup, which the normalizer turns into plain text.
		DescriptionHTML: html.UnescapeString(j.Content),
		Raw:             raw,
	}

	// Greenhouse dates carry their offset ("2026-11-30T03:49:00-05:00").
	for _, s := range []string{j.FirstPublished, j.UpdatedAt} {
		if t, err := time.Parse(time.RFC3339, s); err == nil {
			utc := t.UTC()
			rj.PostedAt = &utc
			break
		}
	}
	return rj
}
