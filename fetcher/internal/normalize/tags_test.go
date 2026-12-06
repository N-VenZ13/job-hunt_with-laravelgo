package normalize

import (
	"slices"
	"testing"
)

func TestDetectTags(t *testing.T) {
	tests := []struct {
		name        string
		title, desc string
		want        []string
	}{
		{"plain names in a list", "Backend Developer", "We use PHP, Laravel, MySQL and Redis.", []string{"php", "laravel", "mysql", "redis"}},
		{"case does not matter", "Fullstack Engineer", "stack: LARAVEL + vue + postgresql", []string{"laravel", "vue", "postgresql"}},
		{"sentence end after a name", "Engineer", "Our services run on Kubernetes.", []string{"kubernetes"}},
		{"alternative spellings", "DevOps", "Postgres, k8s, Amazon Web Services, Google Cloud", []string{"postgresql", "aws", "gcp", "kubernetes"}},

		// Names with symbols, where \b would fail.
		{"c sharp and c++", "Engineer", "Experience with C# or C++ is required", []string{"csharp", "cpp"}},
		{"dotnet", "Backend Engineer (.NET)", "ASP.NET Core APIs", []string{"dotnet"}},
		{"node and vue spelled with .js", "Frontend", "Node.js and Vue.js", []string{"nodejs", "vue"}},
		{"a domain is not .NET", "Engineer", "Apply at careers.example.net today", nil},
		{"a domain part is not a technology", "Engineer", "Questions: talent@acme.io or kafka.acme.io/jobs", nil},

		// Names inside longer words or other names.
		{"java is not javascript", "Frontend Developer", "Strong JavaScript skills", []string{"javascript"}},
		{"javascript is not java", "Backend Developer", "Java 17, Spring Boot", []string{"java", "spring"}},
		{"react native is not react", "Mobile Engineer", "React Native and TypeScript", []string{"typescript", "react-native"}},
		{"react and react native both named", "Engineer", "React for web, React-Native for mobile", []string{"react", "react-native"}},
		{"nosql and mysql are not sql", "Engineer", "NoSQL stores and MySQL", []string{"mysql"}},
		{"sql on its own", "Data Analyst", "Advanced SQL, PL/SQL a plus", []string{"sql"}},
		{"scalable is not scala", "Engineer", "Build scalable systems", nil},
		{"trust is not rust", "Engineer", "Earn the trust of customers", nil},
		{"spring the season is not the framework", "Intern", "Starts in spring 2027", nil},

		// Words that are also technologies.
		{"go in the title", "Backend Engineer - Go", "Build payment services.", []string{"go"}},
		{"go in parentheses", "Software Engineer (Go)", "", []string{"go"}},
		{"go in a list", "Backend Engineer", "Go, Python or Java", []string{"go", "python", "java"}},
		{"go before a role word", "Senior Go Developer", "", []string{"go"}},
		{"golang", "Backend Engineer", "golang microservices", []string{"go"}},
		{"go as an english verb", "Engineer", "Ready to Go live next month. Go-Jek alumni welcome. The go-to person.", nil},
		{"goto the company", "Data Scientist", "Join GoTo Financial", nil},
		{"lower-case go is a word", "Release Manager", "Own go/no-go decisions, then let's go, team", nil},
		{"swift the language", "iOS Engineer", "Swift and SwiftUI", []string{"swift"}},
		{"SWIFT bank transfers", "Payments Engineer", "Integrate SWIFT and SEPA transfers", nil},
		{"rails", "Backend Developer", "Ruby on Rails", []string{"ruby", "rails"}},
		{"guard rails are not rails", "Engineer", "security guard rails", nil},
		{"spark", "Data Engineer", "Spark, Airflow and PySpark", []string{"spark", "airflow"}},
		{"to spark is not spark", "Engineer", "ideas that spark change", nil},

		{"nothing technical", "Sales Associate", "Talk to customers every day.", nil},
	}

	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			got := DetectTags(tt.title, tt.desc)
			if !slices.Equal(got, tt.want) {
				t.Errorf("DetectTags(%q, %q) = %v, want %v", tt.title, tt.desc, got, tt.want)
			}
		})
	}
}

func TestDetectTagsIgnoresPastedTechnologyLists(t *testing.T) {
	// Sixteen names, like a recruiting agency's list of every stack it places.
	pasted := "We match engineers in PHP & Laravel, React & Python, Golang, Java & Spring Boot, " +
		"Ruby, Vue & Node.js, iOS & Swift, Flutter, Angular, .NET & C#, Scala, C++ and Rust."
	if n := len(detect(pasted)); n <= MaxTags {
		t.Fatalf("test text names %d technologies, it must name more than %d", n, MaxTags)
	}

	if got := DetectTags("Senior React Full-stack Developer", pasted); !slices.Equal(got, []string{"react"}) {
		t.Errorf("pasted list: got %v, want only the title's [react]", got)
	}
	if got := DetectTags("Senior Data Engineer", pasted); got != nil {
		t.Errorf("pasted list, nothing in the title: got %v, want none", got)
	}

	// Exactly at the limit is still a real stack and is kept whole.
	stack := "PHP, Laravel, MySQL, Redis, Docker, Kubernetes, AWS, Terraform, Kafka, " +
		"Vue, TypeScript, JavaScript, GraphQL, PostgreSQL, Elasticsearch"
	if got := DetectTags("Backend Engineer", stack); len(got) != MaxTags {
		t.Errorf("a %d-technology stack: got %d tags %v, want all", MaxTags, len(got), got)
	}
}

// The tags table has a unique slug and a CHECK on category, so a typo here
// would only show up as a database error at runtime.
func TestTagDictionaryIsValid(t *testing.T) {
	categories := []string{"language", "framework", "database", "cloud", "tool"}
	seen := map[string]bool{}

	for _, tag := range Tags() {
		if seen[tag.Slug] {
			t.Errorf("duplicate slug %q", tag.Slug)
		}
		seen[tag.Slug] = true

		if !slices.Contains(categories, tag.Category) {
			t.Errorf("tag %q has unknown category %q", tag.Slug, tag.Category)
		}
		if tag.Name == "" || len(tag.Slug) > 50 || len(tag.Name) > 50 {
			t.Errorf("tag %+v does not fit the tags table", tag)
		}
	}
}
