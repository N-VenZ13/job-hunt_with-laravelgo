package normalize

import (
	"encoding/json"
	"errors"
	"strconv"
	"strings"
	"testing"
	"time"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

func TestDedupHashSameJob(t *testing.T) {
	// Each pair is the same vacancy written differently by two sources.
	pairs := []struct {
		name             string
		title1, company1 string
		title2, company2 string
	}{
		{"case and spacing", "Backend  Developer", "Maju Jaya", "backend developer", "MAJU JAYA"},
		{"indonesian legal form", "Backend Developer", "PT Maju Jaya Tbk", "Backend Developer", "Maju Jaya"},
		{"punctuation", "Back-end Developer", "Acme, Inc.", "Back end Developer", "Acme Inc"},
		{"german gender marker", "Backend Developer (m/w/d)", "Acme GmbH", "Backend Developer", "Acme"},
		{"other marker order", "Backend Developer (f/m/x)", "Acme", "Backend Developer", "Acme"},
	}

	for _, p := range pairs {
		t.Run(p.name, func(t *testing.T) {
			h1, h2 := DedupHash(p.title1, p.company1), DedupHash(p.title2, p.company2)
			if h1 != h2 {
				t.Errorf("expected equal hashes\n %q|%q -> %s|%s\n %q|%q -> %s|%s",
					p.title1, p.company1, TitleKey(p.title1), CompanyKey(p.company1),
					p.title2, p.company2, TitleKey(p.title2), CompanyKey(p.company2))
			}
			if len(h1) != 64 {
				t.Errorf("hash length = %d, want 64 (char(64) column)", len(h1))
			}
		})
	}
}

func TestDedupHashDifferentJob(t *testing.T) {
	pairs := [][4]string{
		{"Backend Developer", "Acme", "Frontend Developer", "Acme"},
		{"Backend Developer", "Acme", "Backend Developer", "Globex"},
		{"Junior Backend Developer", "Acme", "Senior Backend Developer", "Acme"},
		// A company named only with a suffix-like word must not collapse to "".
		{"Developer", "AG", "Developer", "SE"},
	}
	for _, p := range pairs {
		if DedupHash(p[0], p[1]) == DedupHash(p[2], p[3]) {
			t.Errorf("%q|%q and %q|%q should not collide", p[0], p[1], p[2], p[3])
		}
	}
}

func TestNormalize(t *testing.T) {
	remote := true
	posted := time.Date(2026, 12, 2, 20, 2, 27, 0, time.FixedZone("WIB", 7*3600))
	raw := json.RawMessage(`{"id":1001}`)

	got, err := Normalize(source.RawJob{
		ExternalID:      " 1001 ",
		URL:             "https://remotive.com/remote-jobs/1001",
		Title:           "  Junior  Backend Developer &amp; DevOps ",
		Company:         "PT Acme Labs",
		Location:        "Worldwide",
		Remote:          &remote,
		JobType:         "full_time",
		Salary:          "$40k - $55k",
		DescriptionHTML: "<p>Build <b>APIs</b>.</p><script>x()</script>",
		PostedAt:        &posted,
		Raw:             raw,
	})
	if err != nil {
		t.Fatalf("Normalize: %v", err)
	}

	checks := []struct{ field, got, want string }{
		{"Title", got.Title, "Junior Backend Developer & DevOps"},
		{"Company", got.Company, "PT Acme Labs"}, // display name keeps the legal form
		{"Location", got.Location, "Worldwide"},
		{"RemoteType", got.RemoteType, "remote"},
		{"Level", got.Level, "junior"},
		{"Description", got.Description, "Build APIs."},
		{"ExternalID", got.ExternalID, "1001"},
		{"Currency", got.Salary.Currency, "USD"},
		{"DedupHash", got.DedupHash, DedupHash("Junior Backend Developer & DevOps", "Acme Labs")},
	}
	for _, c := range checks {
		if c.got != c.want {
			t.Errorf("%s = %q, want %q", c.field, c.got, c.want)
		}
	}
	if got.PostedAt == nil || got.PostedAt.Location() != time.UTC || !got.PostedAt.Equal(posted) {
		t.Errorf("PostedAt = %v, want %v in UTC", got.PostedAt, posted)
	}
	if string(got.Raw) != string(raw) {
		t.Errorf("Raw = %s, want %s", got.Raw, raw)
	}
}

func TestNormalizeMissingFields(t *testing.T) {
	_, err := Normalize(source.RawJob{Title: "   ", Company: "Acme", URL: "https://x"})
	if !errors.Is(err, ErrMissingField) {
		t.Fatalf("err = %v, want ErrMissingField", err)
	}
	if !strings.Contains(err.Error(), "title") || !strings.Contains(err.Error(), "external_id") {
		t.Errorf("error should name the missing fields, got %q", err)
	}
}

func TestNormalizeLevelFromExperience(t *testing.T) {
	job := func(title, description string) Job {
		t.Helper()
		j, err := Normalize(source.RawJob{
			ExternalID: "1", URL: "https://example.com/1", Title: title, Company: "Acme",
			DescriptionHTML: "<p>" + description + "</p>",
		})
		if err != nil {
			t.Fatal(err)
		}
		return j
	}
	years := func(j Job) string {
		if j.MinExperienceYears == nil {
			return "none"
		}
		return strconv.Itoa(*j.MinExperienceYears)
	}

	tests := []struct {
		title, description, wantLevel, wantYears string
	}{
		// The title names no level: the description decides.
		{"Software Engineer, Trading Desk", "1+ years of professional software engineering experience", "junior", "1"},
		{"Backend Engineer - Money", "Experience: 2+ years of professional backend engineering", "junior", "2"},
		{"Integration Engineer", "4+ years in a technical client-facing role", "mid", "4"},
		{"QA Engineer", "5+ years of hands-on QA experience", "senior", "5"},
		// The title wins, but the years are still kept for display.
		{"Senior Security Engineer", "with at least 3 years focused on cloud security", "senior", "3"},
		{"Software Engineer Intern", "Fresh graduates welcome", "intern", "0"},
		// The title can name the experience too, and then it decides.
		{"iOS Engineer - Freshgraduate", "Graduated with minimal GPA 3", "junior", "0"},
		{"Fresh Graduate Engineer", "At least 2 years of experience", "junior", "0"},
		// An internship that asks for nothing is open to beginners.
		{"Engineering Intern (January Intake)", "Build payment services.", "intern", "0"},
		{"Data Intern", "At least 1 year of experience with SQL", "intern", "1"},
		// Nothing said anywhere, also when title and text look like a number of years together.
		{"Software Engineer", "Build payment services.", "unknown", "none"},
		{"Junior Developer", "Build payment services.", "junior", "none"},
		{"Software Engineer 2", "Years of experience do not matter", "unknown", "none"},
	}
	for _, tt := range tests {
		j := job(tt.title, tt.description)
		if j.Level != tt.wantLevel || years(j) != tt.wantYears {
			t.Errorf("%q: level %q, years %s; want %q, %s", tt.title, j.Level, years(j), tt.wantLevel, tt.wantYears)
		}
	}
}

func TestNormalizeKnowsAnInternshipBySourceToo(t *testing.T) {
	for name, raw := range map[string]source.RawJob{
		"job type": {JobType: "Internship"},
		"label":    {Level: "Internship"},
	} {
		raw.ExternalID, raw.URL, raw.Title, raw.Company = "1", "https://example.com/1", "Data Analyst", "Acme"
		j, err := Normalize(raw)
		if err != nil {
			t.Fatal(err)
		}
		if j.Level != "intern" || j.MinExperienceYears == nil || *j.MinExperienceYears != 0 {
			t.Errorf("%s: level %q, years %v; want an internship that asks for none", name, j.Level, j.MinExperienceYears)
		}
	}
}

// The source's label only fills the gap when the title and the text are silent.
func TestNormalizeLevelFromSourceLabel(t *testing.T) {
	tests := []struct {
		title, description, label, want string
	}{
		{"Technical Support Engineer", "Help customers.", "Entry-level", "junior"},
		{"Technical Support Engineer", "Help customers.", "Entry-level, Mid-level", "junior"},
		{"Technical Support Engineer", "Help customers.", "Manager", "lead"},
		{"Technical Support Engineer", "At least 5+ years of experience", "Entry-level", "senior"},
		{"Senior Support Engineer", "Help customers.", "Entry-level", "senior"},
		{"Technical Support Engineer", "Help customers.", "", "unknown"},
	}
	for _, tt := range tests {
		j, err := Normalize(source.RawJob{
			ExternalID: "1", URL: "https://example.com/1", Title: tt.title, Company: "Acme",
			DescriptionHTML: "<p>" + tt.description + "</p>", Level: tt.label,
		})
		if err != nil {
			t.Fatal(err)
		}
		if j.Level != tt.want {
			t.Errorf("%q, %q, label %q: level %q, want %q", tt.title, tt.description, tt.label, j.Level, tt.want)
		}
	}
}
