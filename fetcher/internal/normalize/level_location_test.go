package normalize

import (
	"testing"

	"github.com/N-VenZ13/job-hunt_with-laravelgo/fetcher/internal/source"
)

func TestDetectLevel(t *testing.T) {
	tests := []struct {
		title, jobType, want string
	}{
		{"Junior Backend Developer (Go)", "", "junior"},
		{"Jr. Frontend Engineer", "", "junior"},
		{"Entry-Level Data Analyst", "", "junior"},
		{"Fresh Graduate Programmer", "", "junior"},
		{"Quality Assurance Team Leader", "", "lead"},
		{"Developer, Leadership Tools", "", "unknown"},
		{"Software Engineering Intern", "", "intern"},
		{"Werkstudent Softwareentwicklung (m/w/d)", "", "intern"},
		{"Magang Web Developer", "", "intern"},
		{"Senior PHP Developer", "", "senior"},
		{"Sr Platform Engineer", "", "senior"},
		{"Mid-Level Laravel Developer", "", "mid"},
		{"Tech Lead", "", "lead"},
		{"Principal Engineer", "", "lead"},
		{"Engineering Manager, Unified API", "", "lead"},
		{"Junior/Mid Fullstack Developer", "", "junior"},
		{"Backend Developer", "internship", "intern"},
		{"Backend Developer", "full_time", "unknown"},
		// Word boundaries: these must not match a level.
		{"Internal Tools Engineer", "", "unknown"},
		{"Leading-edge AI Developer", "", "unknown"},
		{"Undergraduate Recruiter Platform", "", "unknown"},
	}

	for _, tt := range tests {
		t.Run(tt.title, func(t *testing.T) {
			if got := DetectLevel(tt.title, tt.jobType); got != tt.want {
				t.Errorf("DetectLevel(%q, %q) = %q, want %q", tt.title, tt.jobType, got, tt.want)
			}
		})
	}
}

func TestParseLocation(t *testing.T) {
	tests := []struct {
		in, city, country string
	}{
		{"Jakarta, Indonesia", "Jakarta", "ID"},
		{"Jakarta Selatan", "Jakarta", "ID"},
		{"Palembang, Sumatera Selatan", "Palembang", "ID"},
		{"Bali (Remote-friendly)", "Denpasar", "ID"},
		{"Indonesia", "", "ID"},
		{"Berlin", "Berlin", "DE"},
		{"München", "Munich", "DE"},
		{"London, United Kingdom", "London", "GB"},
		{"Singapore", "Singapore", "SG"},
		{"USA", "", "US"},
		// Several countries or a region: no single country is honest.
		{"USA, Canada", "", ""},
		{"LATAM, Europe, USA, Canada, APAC", "", ""},
		{"Worldwide", "", ""},
		{"APAC", "", ""},
		{"", "", ""},
		// Whole words only: "Malang" must not match inside "Malangbong".
		{"Malangbong", "", ""},
	}

	for _, tt := range tests {
		t.Run(tt.in, func(t *testing.T) {
			city, country := ParseLocation(tt.in)
			if city != tt.city || country != tt.country {
				t.Errorf("ParseLocation(%q) = (%q, %q), want (%q, %q)", tt.in, city, country, tt.city, tt.country)
			}
		})
	}
}

func TestTidyLocation(t *testing.T) {
	tests := []struct{ in, want string }{
		{"Jakarta, Jakarta, Indonesia", "Jakarta, Indonesia"},
		{"Singapore, Singapore", "Singapore"},
		{"Cebu, Cebu, Philippines", "Cebu, Philippines"}, // not in our list of cities
		{"SOUTH JAKARTA, Jakarta, jakarta, INDONESIA", "SOUTH JAKARTA, INDONESIA"},
		{"Jakarta, , Indonesia", "Jakarta, Indonesia"},
		{"Kecamatan Setiabudi, Daerah Khusus Ibukota Jakarta, Indonesia", "Setiabudi, Jakarta, Indonesia"},
		{"Kembangan, DKI Jakarta, Indonesia", "Kembangan, Jakarta, Indonesia"},
		{"Central Jakarta, Jakarta, Indonesia", "Central Jakarta, Indonesia"},
		{"Singapore (Hybrid)", "Singapore"},
		{"(Hybrid)", ""},
		// Offices stay apart, and each is listed once.
		{"Kuala Lumpur, Kuala Lumpur, Malaysia; Taichung, Taiwan; Taipei, Taiwan", "Kuala Lumpur, Malaysia; Taichung, Taiwan; Taipei, Taiwan"},
		{"Jakarta, Indonesia; Jakarta, Jakarta, Indonesia", "Jakarta, Indonesia"},
		// Nothing to shorten: every word here names another place.
		{"Jakarta, Indonesia", "Jakarta, Indonesia"},
		{"South Africa, Africa", "South Africa, Africa"},
		{"Malangbong, Malang, Indonesia", "Malangbong, Malang, Indonesia"},
		{"Bengaluru, KA, India", "Bengaluru, KA, India"},
		{"USA, Canada, USA timezones", "USA, Canada, USA timezones"},
		{"Indonesia and 53 other countries", "Indonesia and 53 other countries"},
		{"Jakarta (Hybrid); Bandung", "Jakarta (Hybrid); Bandung"},
		{"", ""},
	}

	for _, tt := range tests {
		t.Run(tt.in, func(t *testing.T) {
			got := TidyLocation(tt.in)
			if got != tt.want {
				t.Errorf("TidyLocation(%q) = %q, want %q", tt.in, got, tt.want)
			}
			// It runs again on every start of the fetcher.
			if again := TidyLocation(got); again != got {
				t.Errorf("tidying twice gives %q, then %q", got, again)
			}
			// Searching by city must find the same listings as before.
			city, country := ParseLocation(tt.in)
			if c, cc := ParseLocation(got); c != city || cc != country {
				t.Errorf("place changed from (%q, %q) to (%q, %q)", city, country, c, cc)
			}
		})
	}
}

func TestNormalizeReadsHybridBeforeTidyingTheLocation(t *testing.T) {
	onsite := false
	j, err := Normalize(source.RawJob{
		ExternalID: "1", URL: "https://example.com/1", Title: "Engineer", Company: "Acme",
		Location: "Jakarta, Jakarta, Indonesia (Hybrid)", Remote: &onsite,
	})
	if err != nil {
		t.Fatal(err)
	}
	if j.Location != "Jakarta, Indonesia" || j.RemoteType != "hybrid" || j.City != "Jakarta" || j.CountryCode != "ID" {
		t.Errorf("got %q, %q, %q, %q", j.Location, j.RemoteType, j.City, j.CountryCode)
	}
}

func TestRemoteType(t *testing.T) {
	yes, no := true, false
	tests := []struct {
		name   string
		remote *bool
		texts  []string
		want   string
	}{
		{"flag true", &yes, []string{"Backend Developer", "Worldwide"}, "remote"},
		{"flag false", &no, []string{"Backend Developer", "Berlin"}, "onsite"},
		{"hybrid wins over flag", &no, []string{"Backend Developer (Hybrid)", "Munich"}, "hybrid"},
		{"hybrid wins over remote flag", &yes, []string{"Engineer", "Hybrid - Jakarta"}, "hybrid"},
		{"remote word without flag", nil, []string{"Remote Go Developer", ""}, "remote"},
		{"onsite word without flag", nil, []string{"Developer (On-site)", "Bandung"}, "onsite"},
		{"no signal", nil, []string{"Developer", "Jakarta"}, "unknown"},
	}

	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			if got := RemoteType(tt.remote, tt.texts...); got != tt.want {
				t.Errorf("RemoteType = %q, want %q", got, tt.want)
			}
		})
	}
}
