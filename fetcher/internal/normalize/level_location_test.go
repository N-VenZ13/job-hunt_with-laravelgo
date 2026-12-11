package normalize

import "testing"

func TestDetectLevel(t *testing.T) {
	tests := []struct {
		title, jobType, want string
	}{
		{"Junior Backend Developer (Go)", "", "junior"},
		{"Jr. Frontend Engineer", "", "junior"},
		{"Entry-Level Data Analyst", "", "junior"},
		{"Fresh Graduate Programmer", "", "junior"},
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
