package store

import (
	"context"
	"slices"
	"testing"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/normalize"
)

func (f fixture) tagsOf(t *testing.T, title string) []string {
	t.Helper()
	rows, err := f.pool.Query(context.Background(), `
		SELECT tg.slug FROM job_listing_tags jt
		JOIN tags tg ON tg.id = jt.tag_id
		JOIN job_listings jl ON jl.id = jt.job_listing_id
		WHERE jl.title = $1 ORDER BY tg.slug`, title)
	if err != nil {
		t.Fatal(err)
	}
	var slugs []string
	for rows.Next() {
		var s string
		if err := rows.Scan(&s); err != nil {
			t.Fatal(err)
		}
		slugs = append(slugs, s)
	}
	if err := rows.Err(); err != nil {
		t.Fatal(err)
	}
	return slugs
}

func TestSyncTagsIsIdempotentAndFollowsRenames(t *testing.T) {
	f := setup(t)
	ctx := context.Background()
	dict := normalize.Tags()

	for range 2 {
		if err := f.store.SyncTags(ctx, dict); err != nil {
			t.Fatal(err)
		}
	}
	if got := f.count(t, `SELECT count(*) FROM tags`); got != len(dict) {
		t.Fatalf("tags = %d, want %d", got, len(dict))
	}

	renamed := []normalize.Tag{{Slug: "go", Name: "Golang", Category: "language"}}
	if err := f.store.SyncTags(ctx, renamed); err != nil {
		t.Fatal(err)
	}
	if got := f.count(t, `SELECT count(*) FROM tags WHERE slug = 'go' AND name = 'Golang'`); got != 1 {
		t.Errorf("renamed tag not updated")
	}
}

func TestSaveFetchReplacesTags(t *testing.T) {
	f := setup(t)
	ctx := context.Background()
	if err := f.store.SyncTags(ctx, normalize.Tags()); err != nil {
		t.Fatal(err)
	}

	save := func(hour int, tags []string) {
		t.Helper()
		j := job("1", "Backend Developer", "Acme")
		j.Tags = tags
		if _, err := f.store.SaveFetch(ctx, f.srcA, at(hour), []normalize.Job{j}); err != nil {
			t.Fatal(err)
		}
	}

	save(1, []string{"php", "laravel"})
	if got := f.tagsOf(t, "Backend Developer"); !slices.Equal(got, []string{"laravel", "php"}) {
		t.Fatalf("first save: tags = %v", got)
	}

	// The description changed: Laravel is gone, Go is new, PHP stays.
	save(2, []string{"php", "go"})
	if got := f.tagsOf(t, "Backend Developer"); !slices.Equal(got, []string{"go", "php"}) {
		t.Fatalf("second save: tags = %v", got)
	}

	// A slug the tags table does not know is skipped, not an error.
	save(3, []string{"php", "not-a-tag"})
	if got := f.tagsOf(t, "Backend Developer"); !slices.Equal(got, []string{"php"}) {
		t.Fatalf("unknown slug: tags = %v", got)
	}

	save(4, nil)
	if got := f.tagsOf(t, "Backend Developer"); len(got) != 0 {
		t.Fatalf("no tags detected: tags = %v, want none", got)
	}
}
