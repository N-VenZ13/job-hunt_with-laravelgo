package store

import (
	"context"
	"fmt"
	"time"

	"github.com/jackc/pgx/v5"
)

// ManualListing is a row an admin typed in on the website. The website owns
// the table; the fetcher only reads it.
type ManualListing struct {
	ID          int64      `json:"id"`
	Title       string     `json:"title"`
	Company     string     `json:"company"`
	Location    string     `json:"location"`
	RemoteType  string     `json:"remote_type"` // empty when not stated
	Level       string     `json:"level"`       // empty when not stated
	Salary      string     `json:"salary"`
	Description string     `json:"description"` // plain text
	URL         string     `json:"url"`
	ExpiresAt   time.Time  `json:"expires_at"`
	CreatedAt   *time.Time `json:"created_at"`
}

// OpenManualListings returns the listings that have not expired yet.
func (s *Store) OpenManualListings(ctx context.Context) ([]ManualListing, error) {
	rows, err := s.pool.Query(ctx, `
		SELECT id, title, company, location, coalesce(remote_type, ''), coalesce(level, ''),
		       coalesce(salary, ''), description, url, expires_at, created_at
		FROM manual_listings
		WHERE expires_at > now()
		ORDER BY id`)
	if err != nil {
		return nil, fmt.Errorf("query manual listings: %w", err)
	}
	return pgx.CollectRows(rows, pgx.RowToStructByPos[ManualListing])
}
