package normalize

import (
	"regexp"
	"strings"
)

// Checked in order; the first match wins. Junior comes before senior so a
// "Junior/Mid" title still shows up for junior seekers, the main audience.
var levelPatterns = []struct {
	level   string
	pattern *regexp.Regexp
}{
	{"intern", regexp.MustCompile(`\b(intern|internship|magang|werkstudent|working student|praktikant|praktikum)\b`)},
	{"junior", regexp.MustCompile(`\b(junior|jr|entry[- ]level|graduate|fresh ?grad(uate)?|trainee)\b`)},
	{"mid", regexp.MustCompile(`\b(mid|mid[- ]level|intermediate)\b`)},
	{"senior", regexp.MustCompile(`\b(senior|sr)\b`)},
	// Managers are never junior, whatever years the text mentions.
	{"lead", regexp.MustCompile(`\b(lead|leader|principal|staff|head of|architect|manager)\b`)},
}

// DetectLevel guesses the seniority from the title, falling back to the
// source's job type ("internship"). It returns "unknown" instead of guessing
// when nothing matches.
func DetectLevel(title, jobType string) string {
	t := strings.ToLower(title)
	for _, lp := range levelPatterns {
		if lp.pattern.MatchString(t) {
			return lp.level
		}
	}
	if strings.Contains(strings.ToLower(jobType), "intern") {
		return "intern"
	}
	return "unknown"
}
