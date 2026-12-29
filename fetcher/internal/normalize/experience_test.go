package normalize

import "testing"

// Most cases are sentences from real listings in the database.
func TestDetectExperience(t *testing.T) {
	tests := []struct {
		name   string
		text   string
		want   int
		wantOK bool
	}{
		{"plus", "- Experience: 2+ years of professional backend engineering", 2, true},
		{"range with hyphen", "- Experience: 2-3 years of experience in software development", 2, true},
		{"range with en dash", "- Minimum 2–3 years of professional experience in cybersecurity", 2, true},
		{"range with to", "- 3 to 5 years of hands-on Salesforce engineering", 3, true},
		{"at least", "- At least 3 years of experience in backend software engineering", 3, true},
		{"in a role", "- 4+ years in a technical client-facing role", 4, true},
		{"years experience without of", "2 years experience with Laravel", 2, true},
		{"indonesian minimal", "- Memiliki pengalaman minimal 3–5 tahun sebagai IT Support", 3, true},
		{"indonesian years first", "Minimal 1 tahun pengalaman sebagai web developer", 1, true},
		{"recent graduate", "This is an opportunity for a recent graduate or an engineer at the beginning of their career", 0, true},
		{"fresh graduate in indonesian", "Terbuka untuk lulusan baru (fresh graduate)", 0, true},
		{"graduate in one word", "Android Engineer - Freshgraduate", 0, true},
		{"minimum experience first", "- Minimum experience 1 year as Supervisor", 1, true},
		{"minimum experience of", "Minimal experience of 2 years", 2, true},
		{"entry level", "An entry-level role for new developers", 0, true},
		{"number as a word", "approximately seven years of software engineering experience, with at least 2 years managing engineers", 7, true},
		{"indonesian number as a word", "Pengalaman minimal dua tahun di bidang backend", 2, true},
		{"first requirement wins", "- The Track Record: 8+ years in software engineering with 3+ years managing teams", 8, true},
		{"earlier graduate phrase wins", "Fresh graduates welcome. Nice to have: 2+ years of experience with Go.", 0, true},
		{"earlier number wins over later graduate phrase", "- 5+ years of experience. We also hire fresh graduates for other teams.", 5, true},

		// Not requirements.
		{"company age", "We have been in business for 10 years and serve 3 countries.", 0, false},
		{"degree length", "A 4-year degree in Computer Science or similar.", 0, false},
		{"contract length", "This is a 2 years contract based in Jakarta.", 0, false},
		{"past years", "Over the past 5 years, our engineering team grew tenfold.", 0, false},
		{"impossible number", "Join 2026 years of tradition... at least 45 years of experience", 0, false},
		{"nothing said", "Build and run payment services.", 0, false},
	}

	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			got, ok := DetectExperience(tt.text)
			if got != tt.want || ok != tt.wantOK {
				t.Errorf("DetectExperience(%q) = %d, %v; want %d, %v", tt.text, got, ok, tt.want, tt.wantOK)
			}
		})
	}
}

func TestLevelFromExperience(t *testing.T) {
	for years, want := range map[int]string{0: "junior", 2: "junior", 3: "mid", 4: "mid", 5: "senior", 12: "senior"} {
		if got := LevelFromExperience(years); got != want {
			t.Errorf("LevelFromExperience(%d) = %q, want %q", years, got, want)
		}
	}
}
