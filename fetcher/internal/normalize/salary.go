package normalize

import (
	"math"
	"regexp"
	"strconv"
	"strings"
)

type Salary struct {
	Min, Max *int64
	Currency string // ISO 4217, empty when unknown
	Period   string // "hour", "month", "year", empty when unknown
}

var (
	// A number like 40, 3.5, 40,000 or 8.000.000, optionally followed by a
	// multiplier. Word boundary after the suffix so "k" in "kantor" is not taken.
	amountPattern = regexp.MustCompile(`(\d+(?:[.,]\d+)*)\s*(k|m|jt|juta)?\b`)

	periodPatterns = []struct {
		period  string
		pattern *regexp.Regexp
	}{
		{"hour", regexp.MustCompile(`/\s*h(ou)?r\b|per hour|hourly|per jam|/\s*jam`)},
		{"month", regexp.MustCompile(`/\s*mo(nth)?\b|per month|monthly|per bulan|/\s*bulan|\bbulan\b`)},
		{"year", regexp.MustCompile(`/\s*y(ea)?r\b|per year|yearly|annual|per annum|\bp\.?a\b\.?|per tahun|/\s*tahun`)},
	}

	currencyPatterns = []struct {
		code    string
		pattern *regexp.Regexp
	}{
		{"IDR", regexp.MustCompile(`\brp\.?|\bidr\b`)},
		{"EUR", regexp.MustCompile(`€|\beur\b`)},
		{"GBP", regexp.MustCompile(`£|\bgbp\b`)},
		{"SGD", regexp.MustCompile(`\bs\$|\bsgd\b`)},
		{"AUD", regexp.MustCompile(`\ba\$|\baud\b`)},
		{"INR", regexp.MustCompile(`₹|\binr\b`)},
		{"PHP", regexp.MustCompile(`₱|\bphp\b`)},
		// A bare "$" is assumed to be USD; checked last so "S$" and "A$" win above.
		{"USD", regexp.MustCompile(`\$|\busd\b`)},
	}
)

// ParseSalary reads free-text salaries such as "$40k - $55k", "$14/hour" or
// "Rp 8.000.000 - 12.000.000 / bulan". ok is false when no amount is found
// ("Competitive", "") so the caller stores NULLs instead of a guess.
func ParseSalary(s string) (sal Salary, ok bool) {
	s = strings.ToLower(strings.TrimSpace(s))
	if s == "" {
		return Salary{}, false
	}

	var amounts []int64
	for _, m := range amountPattern.FindAllStringSubmatch(s, -1) {
		v, valid := parseAmount(m[1], m[2])
		if valid && v > 0 {
			amounts = append(amounts, v)
		}
		if len(amounts) == 2 {
			break
		}
	}
	if len(amounts) == 0 {
		return Salary{}, false
	}

	lo, hi := amounts[0], amounts[0]
	if len(amounts) == 2 {
		lo, hi = min(amounts[0], amounts[1]), max(amounts[0], amounts[1])
	}
	sal.Min, sal.Max = &lo, &hi

	for _, c := range currencyPatterns {
		if c.pattern.MatchString(s) {
			sal.Currency = c.code
			break
		}
	}
	for _, p := range periodPatterns {
		if p.pattern.MatchString(s) {
			sal.Period = p.period
			break
		}
	}

	// Remotive documents its salaries as "usually yearly". Without an explicit
	// period, a figure of 10,000 or more in a non-IDR currency is treated as
	// yearly; anything else stays unknown rather than guessed.
	if sal.Period == "" && sal.Currency != "IDR" && hi >= 10_000 {
		sal.Period = "year"
	}
	return sal, true
}

// parseAmount handles both separator styles: "40,000" / "8.000.000" use the
// separator for thousands (groups of exactly three digits), while "3.5" or
// "3,5" is a decimal.
func parseAmount(num, suffix string) (int64, bool) {
	parts := strings.FieldsFunc(num, func(r rune) bool { return r == '.' || r == ',' })

	var value float64
	switch {
	case len(parts) == 1:
		value, _ = strconv.ParseFloat(parts[0], 64)
	case allThousandGroups(parts[1:]):
		value, _ = strconv.ParseFloat(strings.Join(parts, ""), 64)
	case len(parts) == 2:
		value, _ = strconv.ParseFloat(parts[0]+"."+parts[1], 64)
	default:
		return 0, false
	}

	switch suffix {
	case "k":
		value *= 1_000
	case "m", "jt", "juta":
		value *= 1_000_000
	}
	return int64(math.Round(value)), true
}

func allThousandGroups(groups []string) bool {
	for _, g := range groups {
		if len(g) != 3 {
			return false
		}
	}
	return true
}
