package normalize

import (
	"crypto/sha256"
	"encoding/hex"
	"regexp"
	"strings"
	"unicode"
)

// Legal-entity words that say nothing about which company it is.
// "PT Maju Jaya Tbk" and "Maju Jaya" should produce the same key.
var companySuffixes = map[string]bool{
	"pt": true, "cv": true, "tbk": true, "persero": true,
	"inc": true, "incorporated": true, "llc": true, "ltd": true, "limited": true,
	"corp": true, "corporation": true, "co": true, "company": true, "plc": true,
	"gmbh": true, "ag": true, "se": true, "kg": true, "sa": true, "sas": true, "sarl": true,
	"bv": true, "nv": true, "pte": true, "sdn": true, "bhd": true,
}

// German postings add a gender marker such as "(m/w/d)" or "(f/m/x)";
// the same job elsewhere often has none.
var genderMarker = regexp.MustCompile(`\(?\s*\b[mwfdx]\s*/\s*[mwfdx]\s*/\s*[mwfdx]\b\s*\)?`)

// DedupHash identifies a vacancy across sources: sha256 of the normalized
// title and company, as 64 hex characters (job_listings.dedup_hash).
func DedupHash(title, company string) string {
	key := TitleKey(title) + "|" + CompanyKey(company)
	sum := sha256.Sum256([]byte(key))
	return hex.EncodeToString(sum[:])
}

func TitleKey(title string) string {
	title = genderMarker.ReplaceAllString(strings.ToLower(title), " ")
	return strings.Join(words(title), " ")
}

func CompanyKey(company string) string {
	ws := words(strings.ToLower(company))

	kept := make([]string, 0, len(ws))
	for _, w := range ws {
		if !companySuffixes[w] {
			kept = append(kept, w)
		}
	}
	// A company named only by suffix-like words ("AG") must not become empty,
	// or unrelated companies would all share one key.
	if len(kept) == 0 {
		kept = ws
	}
	return strings.Join(kept, " ")
}

// words splits on anything that is not a letter or digit, so punctuation
// and repeated spaces do not change the key.
func words(s string) []string {
	return strings.FieldsFunc(s, func(r rune) bool {
		return !unicode.IsLetter(r) && !unicode.IsDigit(r)
	})
}
