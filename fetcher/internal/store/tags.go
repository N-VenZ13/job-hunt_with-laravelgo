package store

import (
	"context"
	"fmt"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
)

// Makes a listing's tags exactly the given slugs: tags no longer detected
// are removed, new ones added, unchanged ones left alone. Slugs missing from
// the tags table are ignored, which is why SyncTags runs at start-up.
//
// One statement with data-modifying CTEs, because pgx sends one statement
// per call. The DELETE and the INSERT touch different rows, so running them
// on the same snapshot is safe. A nil slice arrives as NULL: nothing is
// "wanted" and every tag of the listing is removed.
const replaceListingTags = `
WITH wanted AS (
	SELECT id FROM tags WHERE slug = ANY($2::text[])
), removed AS (
	DELETE FROM job_listing_tags
	WHERE job_listing_id = $1 AND tag_id NOT IN (SELECT id FROM wanted)
)
INSERT INTO job_listing_tags (job_listing_id, tag_id)
SELECT $1, id FROM wanted
ON CONFLICT DO NOTHING`

// SyncTags makes the tags table match the dictionary in code: new tags are
// added and renamed ones updated. Tags dropped from the dictionary stay in
// the table, but listings lose them on their next fetch.
func (s *Store) SyncTags(ctx context.Context, tags []normalize.Tag) error {
	slugs := make([]string, len(tags))
	names := make([]string, len(tags))
	categories := make([]string, len(tags))
	for i, t := range tags {
		slugs[i], names[i], categories[i] = t.Slug, t.Name, t.Category
	}

	// unnest turns the three arrays into rows, so the whole dictionary is
	// one statement instead of one round trip per tag.
	_, err := s.pool.Exec(ctx, `
		INSERT INTO tags (slug, name, category, created_at, updated_at)
		SELECT slug, name, category, now(), now()
		FROM unnest($1::text[], $2::text[], $3::text[]) AS t(slug, name, category)
		ON CONFLICT (slug) DO UPDATE SET
			name = EXCLUDED.name,
			category = EXCLUDED.category,
			updated_at = now()
		WHERE (tags.name, tags.category) IS DISTINCT FROM (EXCLUDED.name, EXCLUDED.category)`,
		slugs, names, categories)
	if err != nil {
		return fmt.Errorf("sync tags: %w", err)
	}
	return nil
}
