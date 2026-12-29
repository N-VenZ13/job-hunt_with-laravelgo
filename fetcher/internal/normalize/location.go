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
	// The province's official name, spelled out by SmartRecruiters.
	jakartaProvince = regexp.MustCompile(`(?i)\b(daerah khusus (ibukota )?|dki )jakarta\b`)
	districtPrefix  = regexp.MustCompile(`(?i)^kecamatan `)
	// Adapters add this so RemoteType can see it; the website shows the work
	// type on its own.
	hybridSuffix = regexp.MustCompile(`(?i)\s*\(hybrid\)$`)
)

// TidyLocation shortens the location text for display without losing a place:
// "Jakarta, Jakarta, Indonesia" becomes "Jakarta, Indonesia". Offices are
// separated by ";" and handled one by one.
//
// Tidying a tidy text changes nothing, so it is safe to run again on what is
// already saved (see store.TidyLocations).
func TidyLocation(location string) string {
	location = hybridSuffix.ReplaceAllString(location, "")
	location = jakartaProvince.ReplaceAllString(location, "Jakarta")

	var offices []string
	for office := range strings.SplitSeq(location, ";") {
		var parts []string
		for part := range strings.SplitSeq(office, ",") {
			part = districtPrefix.ReplaceAllString(strings.TrimSpace(part), "")
			if part != "" && !alreadyNamed(parts, part) {
				parts = append(parts, part)
			}
		}
		if office = strings.Join(parts, ", "); office != "" && !slices.Contains(offices, office) {
			offices = append(offices, office)
		}
	}
	return strings.Join(offices, "; ")
}

// alreadyNamed reports whether an earlier part is the same, or is a district
// that carries the city's name ("Central Jakarta, Jakarta"). The second rule
// is for known cities only: "South Africa, Africa" names two places.
func alreadyNamed(parts []string, part string) bool {
	part = strings.ToLower(part)
	_, isCity := cities[part]
	return slices.ContainsFunc(parts, func(earlier string) bool {
		earlier = strings.ToLower(earlier)
		return earlier == part || isCity && strings.Contains(" "+earlier+" ", " "+part+" ")
	})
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
