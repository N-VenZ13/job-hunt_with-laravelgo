package source

import "testing"

func TestValidateBoard(t *testing.T) {
	for _, b := range []string{"straitsx", "ajaib", "botsync-1", "Acme_Pay"} {
		if err := ValidateBoard(b); err != nil {
			t.Errorf("ValidateBoard(%q) = %v, want nil", b, err)
		}
	}
	// Anything that could change the URL path or query is rejected.
	for _, b := range []string{"", "acme/../admin", "acme pay", "acme?x=1", "acme#top", "acme%2F"} {
		if err := ValidateBoard(b); err == nil {
			t.Errorf("ValidateBoard(%q) = nil, want an error", b)
		}
	}
}
