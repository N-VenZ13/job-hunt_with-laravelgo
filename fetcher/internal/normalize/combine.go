package normalize

import (
	"cmp"
	"slices"
	"strings"
	"unicode/utf8"
)

// What the job_listings.location column can hold.
const maxLocationLength = 255

// Combine turns the postings of one vacancy (same DedupHash) into one job
// that names every office. Companies open a role in several offices and send
// one posting for each; Workable even repeats the same id per office.
//
// Everything else comes from the main posting, see MainFirst.
func Combine(postings []Job) Job {
	sorted := MainFirst(postings)

	var offices []string
	for _, p := range sorted {
		for _, office := range splitOffices(p.Location) {
			if !slices.Contains(offices, office) {
				offices = append(offices, office)
			}
		}
	}
	slices.SortStableFunc(offices, func(a, b string) int { return cmp.Compare(officeRank(a), officeRank(b)) })

	j := sorted[0]
	if len(offices) == 0 {
		return j
	}
	// Read as a whole, "Indonesia; Singapore" would be filed under Singapore.
	place := strings.Join(offices, "; ")
	if officeRank(offices[0]) < abroad {
		place = offices[0]
	}
	j.City, j.CountryCode = ParseLocation(place)

	// Better to miss the last offices than to have the database refuse the
	// whole batch.
	for len(offices) > 1 && utf8.RuneCountInString(strings.Join(offices, "; ")) > maxLocationLength {
		offices = offices[:len(offices)-1]
	}
	j.Location = strings.Join(offices, "; ")
	return j
}

// MainFirst sorts the postings of one vacancy. The one for Indonesia goes
// first, because that is the one our visitors apply to. Otherwise the lowest
// id does, so the result never depends on the order in which a source
// happens to send them.
func MainFirst(postings []Job) []Job {
	sorted := slices.Clone(postings)
	slices.SortStableFunc(sorted, func(a, b Job) int {
		return cmp.Or(
			cmp.Compare(postingRank(a), postingRank(b)),
			cmp.Compare(a.ExternalID, b.ExternalID),
			cmp.Compare(a.Location, b.Location),
		)
	})
	return sorted
}

const (
	indonesianCity = iota
	indonesia
	abroad // or unknown
)

func officeRank(office string) int {
	switch city, country := ParseLocation(office); {
	case country != "ID":
		return abroad
	case city == "":
		return indonesia
	default:
		return indonesianCity
	}
}

func postingRank(j Job) int {
	best := abroad
	for _, office := range splitOffices(j.Location) {
		best = min(best, officeRank(office))
	}
	return best
}

func splitOffices(location string) []string {
	if location == "" {
		return nil
	}
	return strings.Split(location, "; ") // as TidyLocation joins them
}
