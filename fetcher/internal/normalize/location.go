package normalize

import (
	"regexp"
	"slices"
	"strings"
)

type place struct {
	city    string // display name, empty for a country-only match
	country string // ISO 3166-1 alpha-2
}

// Small on purpose: Indonesian cities first (the target audience), plus the
// cities that dominate the current sources. Unknown places keep the raw
// location text and leave city/country empty.
var cities = map[string]place{
	"jakarta":      {"Jakarta", "ID"},
	"bandung":      {"Bandung", "ID"},
	"surabaya":     {"Surabaya", "ID"},
	"yogyakarta":   {"Yogyakarta", "ID"},
	"jogja":        {"Yogyakarta", "ID"},
	"jogjakarta":   {"Yogyakarta", "ID"},
	"semarang":     {"Semarang", "ID"},
	"medan":        {"Medan", "ID"},
	"palembang":    {"Palembang", "ID"},
	"makassar":     {"Makassar", "ID"},
	"malang":       {"Malang", "ID"},
	"denpasar":     {"Denpasar", "ID"},
	"bali":         {"Denpasar", "ID"},
	"tangerang":    {"Tangerang", "ID"},
	"bekasi":       {"Bekasi", "ID"},
	"depok":        {"Depok", "ID"},
	"bogor":        {"Bogor", "ID"},
	"batam":        {"Batam", "ID"},
	"singapore":    {"Singapore", "SG"},
	"kuala lumpur": {"Kuala Lumpur", "MY"},
	"berlin":       {"Berlin", "DE"},
	"munich":       {"Munich", "DE"},
	"münchen":      {"Munich", "DE"},
	"hamburg":      {"Hamburg", "DE"},
	"frankfurt":    {"Frankfurt", "DE"},
	"cologne":      {"Cologne", "DE"},
	"köln":         {"Cologne", "DE"},
	"london":       {"London", "GB"},
	"manchester":   {"Manchester", "GB"},
	"paris":        {"Paris", "FR"},
	"amsterdam":    {"Amsterdam", "NL"},
}

var countries = map[string]string{
	"indonesia":      "ID",
	"singapore":      "SG",
	"malaysia":       "MY",
	"germany":        "DE",
	"deutschland":    "DE",
	"united kingdom": "GB",
	"uk":             "GB",
	"france":         "FR",
	"netherlands":    "NL",
	"usa":            "US",
	"united states":  "US",
	"canada":         "CA",
	"australia":      "AU",
}

var locationSeparators = regexp.MustCompile(`[,;/|()\-–]+`)

// Map iteration order in Go is random; checking names in a fixed order keeps
// the result deterministic when one text mentions two cities.
var cityNames = sortedKeys(cities)

func sortedKeys(m map[string]place) []string {
	keys := make([]string, 0, len(m))
	for k := range m {
		keys = append(keys, k)
	}
	slices.Sort(keys)
	return keys
}

// ParseLocation finds a known city or a single country in free text like
// "Jakarta Selatan, Indonesia". Text naming several countries
// ("USA, Canada") gets no country, since one value would be misleading.
func ParseLocation(location string) (city, country string) {
	parts := locationSeparators.Split(strings.ToLower(location), -1)

	found := map[string]bool{}
	for _, part := range parts {
		part = " " + strings.Join(strings.Fields(part), " ") + " "
		for _, name := range cityNames {
			if city == "" && strings.Contains(part, " "+name+" ") {
				city, country = cities[name].city, cities[name].country
			}
		}
		for name, code := range countries {
			if strings.Contains(part, " "+name+" ") {
				found[code] = true
			}
		}
	}

	if city != "" {
		return city, country
	}
	if len(found) == 1 {
		for code := range found {
			return "", code
		}
	}
	return "", ""
}

var (
	hybridWord = regexp.MustCompile(`\bhybrid\b`)
	remoteWord = regexp.MustCompile(`\b(remote|work from home|wfh|anywhere)\b`)
	onsiteWord = regexp.MustCompile(`\b(on[- ]?site|in[- ]office|wfo)\b`)
)

// RemoteType combines the source's remote flag with words in the title and
// location. An explicit "hybrid" wins, because sources often flag hybrid
// jobs as simply remote or not remote.
func RemoteType(remote *bool, texts ...string) string {
	text := strings.ToLower(strings.Join(texts, " "))
	switch {
	case hybridWord.MatchString(text):
		return "hybrid"
	case remote != nil && *remote:
		return "remote"
	case remoteWord.MatchString(text):
		return "remote"
	case remote != nil && !*remote, onsiteWord.MatchString(text):
		return "onsite"
	default:
		return "unknown"
	}
}
