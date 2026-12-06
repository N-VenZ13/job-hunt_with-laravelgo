package normalize

import (
	"regexp"
	"strings"
)

// Tag is one technology the fetcher recognises. Slug is the stable key
// stored in the tags table; Category matches the column's allowed values.
type Tag struct {
	Slug     string
	Name     string
	Category string // language, framework, database, cloud, tool
}

type tagRule struct {
	Tag
	matches func(text string) bool
}

// term matches any of the spellings case-insensitively as a whole name.
// \b cannot be used because names contain symbols (C#, C++, Node.js, .NET):
// instead a match must not touch a letter, digit or a symbol that continues
// a name. A trailing "." is allowed when it ends a sentence ("... Laravel.")
// but not when more of a name follows: "vue" does not match "vue.js" (that
// is its own spelling), and "kafka" does not match the host "kafka.acme.io".
func term(spellings ...string) func(string) bool {
	quoted := make([]string, len(spellings))
	for i, s := range spellings {
		quoted[i] = regexp.QuoteMeta(s)
	}
	re := regexp.MustCompile(`(?i)(?:^|[^a-z0-9_#+])(?:` + strings.Join(quoted, "|") +
		`)(?:$|[^a-z0-9_#+.]|\.(?:$|[^a-z0-9]))`)
	return re.MatchString
}

// caseSensitive is for names that are also ordinary words: "Swift" the
// language but not "SWIFT" bank transfers, "Rails" but not "guard rails".
func caseSensitive(word string) func(string) bool {
	return regexp.MustCompile(`\b` + regexp.QuoteMeta(word) + `\b`).MatchString
}

func anyOf(fs ...func(string) bool) func(string) bool {
	return func(text string) bool {
		for _, f := range fs {
			if f(text) {
				return true
			}
		}
		return false
	}
}

// "Go" is also an English word ("go live", "go-to person") and part of
// company names (Go-Jek, GoTo). Outside "Golang" it only counts in a clear
// technology context: in a list ("Go, Python", "Go/Rust", "(Go)"), at the
// end of a title ("Backend Engineer - Go"), or before a role word. This
// misses "experience with Go and ...": precision over recall.
// (?m) lets $ match at the end of the title line, not only of the text.
var goContext = regexp.MustCompile(
	`(?m)(?:^|[\s(/,;:])Go(?:[ \t]*(?:$|[,/);:])|\s+(?i:developers?|engineers?|programming|language|backend|services|microservices)\b)`)

var isGolang = term("golang")

func matchesGo(text string) bool {
	return isGolang(text) || goContext.MatchString(text)
}

var (
	reactNative = regexp.MustCompile(`(?i)react[\s-]+native`)
	isReact     = term("react", "react.js", "reactjs")
)

// "React Native" is its own tag; it must not also count as React.
func matchesReact(text string) bool {
	return isReact(reactNative.ReplaceAllString(text, " "))
}

// The dictionary. Ambiguous one-letter names (C, R) are left out on purpose:
// they cannot be told apart from ordinary text reliably.
var tagRules = []tagRule{
	// Languages
	{Tag{"php", "PHP", "language"}, term("php")},
	{Tag{"go", "Go", "language"}, matchesGo},
	{Tag{"python", "Python", "language"}, term("python")},
	{Tag{"java", "Java", "language"}, term("java")},
	{Tag{"javascript", "JavaScript", "language"}, term("javascript", "ecmascript")},
	{Tag{"typescript", "TypeScript", "language"}, term("typescript")},
	{Tag{"kotlin", "Kotlin", "language"}, term("kotlin")},
	{Tag{"swift", "Swift", "language"}, caseSensitive("Swift")},
	{Tag{"dart", "Dart", "language"}, term("dart")},
	{Tag{"ruby", "Ruby", "language"}, term("ruby")},
	{Tag{"rust", "Rust", "language"}, term("rust")},
	{Tag{"scala", "Scala", "language"}, term("scala")},
	{Tag{"csharp", "C#", "language"}, term("c#", "csharp")},
	{Tag{"cpp", "C++", "language"}, term("c++", "cpp")},
	{Tag{"sql", "SQL", "language"}, term("sql")},

	// Frameworks
	{Tag{"laravel", "Laravel", "framework"}, term("laravel")},
	{Tag{"symfony", "Symfony", "framework"}, term("symfony")},
	{Tag{"django", "Django", "framework"}, term("django")},
	{Tag{"flask", "Flask", "framework"}, term("flask")},
	{Tag{"fastapi", "FastAPI", "framework"}, term("fastapi")},
	{Tag{"spring", "Spring", "framework"}, term("spring boot", "spring framework", "spring mvc", "spring cloud")},
	{Tag{"rails", "Ruby on Rails", "framework"}, anyOf(term("ruby on rails"), caseSensitive("Rails"))},
	{Tag{"dotnet", ".NET", "framework"}, term(".net", "asp.net", "dotnet")},
	{Tag{"nodejs", "Node.js", "framework"}, term("node.js", "nodejs")},
	{Tag{"react", "React", "framework"}, matchesReact},
	{Tag{"react-native", "React Native", "framework"}, reactNative.MatchString},
	{Tag{"vue", "Vue.js", "framework"}, term("vue", "vue.js", "vuejs")},
	{Tag{"angular", "Angular", "framework"}, term("angular", "angularjs")},
	{Tag{"nextjs", "Next.js", "framework"}, term("next.js", "nextjs")},
	{Tag{"flutter", "Flutter", "framework"}, term("flutter")},

	// Databases
	{Tag{"postgresql", "PostgreSQL", "database"}, term("postgresql", "postgres")},
	{Tag{"mysql", "MySQL", "database"}, term("mysql")},
	{Tag{"mongodb", "MongoDB", "database"}, term("mongodb", "mongo")},
	{Tag{"redis", "Redis", "database"}, term("redis")},
	{Tag{"elasticsearch", "Elasticsearch", "database"}, term("elasticsearch")},

	// Cloud
	{Tag{"aws", "AWS", "cloud"}, term("aws", "amazon web services")},
	{Tag{"gcp", "Google Cloud", "cloud"}, term("gcp", "google cloud")},
	{Tag{"azure", "Azure", "cloud"}, term("azure")},

	// Tools
	{Tag{"docker", "Docker", "tool"}, term("docker")},
	{Tag{"kubernetes", "Kubernetes", "tool"}, term("kubernetes", "k8s")},
	{Tag{"terraform", "Terraform", "tool"}, term("terraform")},
	{Tag{"kafka", "Kafka", "tool"}, term("kafka")},
	{Tag{"graphql", "GraphQL", "tool"}, term("graphql")},
	{Tag{"spark", "Apache Spark", "tool"}, anyOf(term("apache spark", "pyspark"), caseSensitive("Spark"))},
	{Tag{"airflow", "Airflow", "tool"}, term("airflow")},
}

// Tags returns the whole dictionary, for keeping the tags table in step.
func Tags() []Tag {
	tags := make([]Tag, len(tagRules))
	for i, r := range tagRules {
		tags[i] = r.Tag
	}
	return tags
}

// More technologies than this in one listing is a pasted list, such as a
// recruiting agency's "we place React & Python, Vue & .NET, ... engineers",
// not the stack of the role. Real listings in our data name at most 13.
const MaxTags = 15

// DetectTags returns the slugs of the technologies named in a listing's
// title or description, in dictionary order. When the text names more
// than MaxTags, only the title is trusted. Like the rest of this package
// it is pure, so every rule is cheap to test.
func DetectTags(title, description string) []string {
	if slugs := detect(title + "\n" + description); len(slugs) <= MaxTags {
		return slugs
	}
	return detect(title)
}

func detect(text string) []string {
	var slugs []string
	for _, r := range tagRules {
		if r.matches(text) {
			slugs = append(slugs, r.Slug)
		}
	}
	return slugs
}
