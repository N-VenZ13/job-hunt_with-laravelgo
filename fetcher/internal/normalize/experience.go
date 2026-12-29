package normalize

import (
	"regexp"
	"strconv"
	"strings"
)

// Numbers written as words ("seven years of experience", "dua tahun").
var numberWords = map[string]int{
	"one": 1, "two": 2, "three": 3, "four": 4, "five": 5, "six": 6, "seven": 7,
	"eight": 8, "nine": 9, "ten": 10, "eleven": 11, "twelve": 12, "fifteen": 15,
	"satu": 1, "dua": 2, "tiga": 3, "empat": 4, "lima": 5, "enam": 6, "tujuh": 7,
	"delapan": 8, "sembilan": 9, "sepuluh": 10,
}

const number = `(\d{1,2}|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|fifteen|satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan|sepuluh)`

// A number or a range of years: "3", "3+", "2-3", "2–3", "3 to 5", "3 sampai 5".
const yearsRange = number + `\s*\+?\s*(?:(?:-|–|—|to|sampai|hingga)\s*\d{1,2}\s*\+?\s*)?`

// Ways a requirement states experience, checked case-insensitively. The
// patterns need a requirement context ("of", "in", "experience",
// "minimum", "pengalaman") so that "for 10 years" or "a 4-year degree"
// do not count. Group 1 is the minimum.
var experiencePatterns = []*regexp.Regexp{
	// "5+ years of backend engineering", "4+ years in a technical role", "2 years experience"
	regexp.MustCompile(`(?i)\b` + yearsRange + `(?:years?|yrs?)['’]?\s+(?:of|in|experience)\b`),
	// "at least 3 years", "minimum 5 years", "minimal 1 tahun",
	// "minimum experience 1 year"
	regexp.MustCompile(`(?i)\b(?:at\s+least|minimum|min\.|minimal)\s+(?:experience\s+(?:of\s+)?)?` + yearsRange + `(?:years?|yrs?|tahun)\b`),
	// "pengalaman minimal 3-5 tahun", "pengalaman 2 tahun"
	regexp.MustCompile(`(?i)\bpengalaman\b[^.\n]{0,30}?\b` + yearsRange + `tahun\b`),
	// "2 tahun pengalaman"
	regexp.MustCompile(`(?i)\b` + yearsRange + `tahun\s+pengalaman\b`),
}

// Phrases that mean no prior experience is needed. "Freshgraduate" is a
// common spelling in Indonesian titles.
var noExperience = regexp.MustCompile(
	`(?i)\b(?:recent\s+|fresh[\s-]?)grad(?:uate)?s?\b|\bentry[\s-]level\b|\bno\s+(?:prior\s+)?experience\s+(?:is\s+)?required\b|\blulusan\s+baru\b`)

// Anything above this is a misread ("2026 years"), not a requirement.
const maxExperienceYears = 30

// DetectExperience returns the minimum years of experience a title or
// description asks for. When it states several, the first one counts: it is
// nearly always the main requirement ("8+ years ..., with 3+ years
// managing"). ok is false when the text does not say.
func DetectExperience(description string) (years int, ok bool) {
	first := -1
	for _, re := range experiencePatterns {
		m := re.FindStringSubmatchIndex(description)
		if m == nil || (first != -1 && m[0] >= first) {
			continue
		}
		// Not "n, ok :=": that would declare a new ok inside the loop and
		// leave the ok this function returns untouched.
		n, valid := parseNumber(description[m[2]:m[3]])
		if !valid || n > maxExperienceYears {
			continue
		}
		first, years, ok = m[0], n, true
	}

	if loc := noExperience.FindStringIndex(description); loc != nil && (first == -1 || loc[0] < first) {
		return 0, true
	}
	return years, ok
}

func parseNumber(s string) (int, bool) {
	if n, ok := numberWords[strings.ToLower(s)]; ok {
		return n, true
	}
	n, err := strconv.Atoi(s)
	return n, err == nil
}

// LevelFromExperience maps a minimum of years to a level, for listings whose
// title does not say. It never returns "lead": that is about the role, not
// the years.
func LevelFromExperience(years int) string {
	switch {
	case years <= 2:
		return "junior"
	case years <= 4:
		return "mid"
	default:
		return "senior"
	}
}
