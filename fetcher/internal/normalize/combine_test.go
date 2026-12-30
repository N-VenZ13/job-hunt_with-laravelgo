package normalize

import (
	"slices"
	"strings"
	"testing"
)

func posting(id, location, description string) Job {
	j := Job{ExternalID: id, Location: location, Description: description, URL: "https://example.com/" + id}
	j.City, j.CountryCode = ParseLocation(location)
	return j
}

func TestCombineNamesEveryOffice(t *testing.T) {
	tests := []struct {
		name                    string
		locations               []string
		want, wantCity, wantCtr string
	}{
		{"one office", []string{"Bandung, Indonesia"}, "Bandung, Indonesia", "Bandung", "ID"},
		{"no location", []string{""}, "", "", ""},
		{"some without a location", []string{"", "Singapore"}, "Singapore", "Singapore", "SG"},
		{"indonesia goes first", []string{"Bangkok, Thailand", "Singapore", "Jakarta, Indonesia"}, "Jakarta, Indonesia; Bangkok, Thailand; Singapore", "Jakarta", "ID"},
		{"a city goes before the bare country", []string{"Indonesia", "Jakarta, Indonesia"}, "Jakarta, Indonesia; Indonesia", "Jakarta", "ID"},
		{"the bare country before abroad", []string{"Germany", "Indonesia"}, "Indonesia; Germany", "", "ID"},
		{"the same office once", []string{"Jakarta, Indonesia", "Jakarta, Indonesia"}, "Jakarta, Indonesia", "Jakarta", "ID"},
		{"postings that name several", []string{"Kuala Lumpur, Malaysia; Jakarta, Indonesia", "Vietnam; Jakarta, Indonesia"}, "Jakarta, Indonesia; Kuala Lumpur, Malaysia; Vietnam", "Jakarta", "ID"},
		{"indonesia before a known city abroad", []string{"Singapore", "Indonesia"}, "Indonesia; Singapore", "", "ID"},
		{"several countries abroad", []string{"Germany", "France"}, "France; Germany", "", ""},
		{"none in indonesia", []string{"Vietnam", "Singapore"}, "Singapore; Vietnam", "Singapore", "SG"},
	}
	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			// One id for all, as Workable sends them.
			var postings []Job
			for _, l := range tt.locations {
				postings = append(postings, posting("1", l, "Text"))
			}
			// The order in which they arrive must not matter.
			for range 2 {
				got := Combine(postings)
				if got.Location != tt.want || got.City != tt.wantCity || got.CountryCode != tt.wantCtr {
					t.Errorf("got %q (%q, %q), want %q (%q, %q)", got.Location, got.City, got.CountryCode, tt.want, tt.wantCity, tt.wantCtr)
				}
				slices.Reverse(postings)
			}
		})
	}
}

func TestCombineTakesTheTextOfTheIndonesianPosting(t *testing.T) {
	abroad, home := posting("1", "Singapore", "Five years"), posting("2", "Jakarta, Indonesia; Vietnam", "Three years")
	for _, postings := range [][]Job{{abroad, home}, {home, abroad}} {
		if got := Combine(postings); got.Description != "Three years" || got.ExternalID != "2" {
			t.Errorf("got the text of posting %s", got.ExternalID)
		}
	}

	// Without an Indonesian office the lowest id decides, in any order.
	first, second := posting("1", "Vietnam", "First"), posting("2", "Singapore", "Second")
	for _, postings := range [][]Job{{first, second}, {second, first}} {
		if got := Combine(postings); got.Description != "First" {
			t.Errorf("got the text %q, want that of the lowest id", got.Description)
		}
	}
}

func TestCombineLeavesItsInputAlone(t *testing.T) {
	postings := []Job{posting("1", "Singapore", ""), posting("2", "Jakarta, Indonesia", "")}
	Combine(postings)
	if postings[0].ExternalID != "1" || postings[0].Location != "Singapore" {
		t.Error("the caller still saves these postings one by one")
	}
}

func TestCombineFitsTheColumn(t *testing.T) {
	postings := []Job{posting("0", "Jakarta, Indonesia", "")}
	want := "Jakarta, Indonesia"
	for _, id := range []string{"a", "b", "c", "d", "e"} {
		office := id + strings.Repeat("é", 76)
		postings = append(postings, posting(id, office, ""))
		// 18 characters for Jakarta and 79 for each other office: three of
		// them fill the column exactly. PostgreSQL counts characters, not bytes.
		if id <= "c" {
			want += "; " + office
		}
	}
	if got := Combine(postings).Location; got != want {
		t.Errorf("got %q, want %q", got, want)
	}
}
