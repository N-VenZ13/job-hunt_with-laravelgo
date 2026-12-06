package source

import "testing"

func TestLooksLikeITRole(t *testing.T) {
	tests := []struct {
		title string
		want  bool
	}{
		// Titles seen on real Greenhouse boards.
		{"Backend Engineer, Card Issuing", true},
		{"Software Engineer Intern - Card Issuing Team", true},
		{"Senior Site Reliability Engineer", true},
		{"Engineering Manager, Unified API", true},
		{"Salesforce Engineer", true},
		{"Sales Intern", false},
		{"KYB Specialist", false},
		{"StraitsX Talent Community", false},
		{"Senior Product Manager - Cards", false},
		{"UX Researcher", false},

		// Other spellings.
		{"Junior Laravel Developer", true},
		{"Full-Stack Developer", true},
		{"Fullstack Engineer", true},
		{"iOS Engineer", true},
		{"QA Automation", true},
		{"Data Scientist Intern - KYC", true},
		{"Data Analyst", true},
		{"Machine Learning Researcher", true},
		{"Cloud Architect", true},

		// Words that only contain a keyword must not match.
		{"Biostatistician", false}, // "ios" inside a word
		{"Data Entry Clerk", false},
		{"Quality Control Supervisor", false},

		// A tech word in a non-IT role (real titles from Xendit and Ninja Van).
		{"Product Manager - Developer Experience", false},
		{"Equipment Technician, Operations Engineering", false},
		{"Sales Engineer", false},
		{"Technical Account Manager", false},
		{"Business Development Manager, Cloud", false},
		{"Technical Recruiter - Engineering", false},
		{"Marketing Engineer", false},
		{"Customer Success Engineer", false},
		{"Senior Product Owner, Mobile", false},

		// Engineering outside software (real titles from a staffing agency board).
		{"Civil Engineering", false},
		{"Geotech Engineer", false},
		{"Mine Plan Engineer Section Head", false},
		{"Sr. Electrical Engineer", false},
		{"Infrastructure & Support Services Superintendent", false},
		{"Mechanical Engineer", false},
		{"Process Engineer, Refinery", false},

		// Exclusion words are whole words too, and only exclude IT matches.
		{"Penetration Tester", true},
		{"Web Programmer / Application Developer", true},
		{"Determine Pipeline Engineer", true}, // "mine" inside a word
		{"Engineering Manager, Payments", true},
		{"Developer Advocate", true},
		{"Data Engineer, Marketing Analytics", false}, // honest trade-off: excluded
	}

	for _, tt := range tests {
		t.Run(tt.title, func(t *testing.T) {
			if got := LooksLikeITRole(tt.title); got != tt.want {
				t.Errorf("LooksLikeITRole(%q) = %v, want %v", tt.title, got, tt.want)
			}
		})
	}
}
