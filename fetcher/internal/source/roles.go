package source

import "regexp"

// Company boards (Greenhouse, Lever) list every department, so adapters for
// them keep only IT roles. Departments are named differently by every
// company, which is why the title is used instead.
var itRolePattern = regexp.MustCompile(`(?i)\b(` +
	`engineers?|engineering|developers?|programmers?|software|` +
	`back-?end|front-?end|full[- ]?stack|mobile|android|ios|` +
	`devops|sre|site reliability|qa|quality assurance|testers?|` +
	`data (scientists?|engineers?|analysts?)|machine learning|` +
	`architects?|infrastructure|cloud` +
	`)\b`)

// Roles that mention a tech word but are not IT jobs: "Product Manager -
// Developer Experience", "Sales Engineer", "Equipment Technician, Operations
// Engineering", and engineering outside software ("Geotech Engineer",
// "Mine Plan Engineer"), common on staffing agency boards. These words win
// over the list above.
//
// Trade-off: a real IT role that names a non-IT team, such as "Data
// Engineer, Marketing Analytics", is dropped too.
var nonITRolePattern = regexp.MustCompile(`(?i)\b(` +
	`product (managers?|owners?|directors?|leads?)|` +
	`sales|account (managers?|executives?)|business development|` +
	`recruit(ers?|ment|ing)|marketing|customer success|technicians?|` +
	`civil|electrical|mechanical|mine|mining|geotech(nical)?|chemical|structural|` +
	`petroleum|metallurg(y|ical|ists?)|process engineers?|surveyors?|superintendents?` +
	`)\b`)

// LooksLikeITRole reports whether a job title is a software, data, QA or
// infrastructure role.
func LooksLikeITRole(title string) bool {
	return itRolePattern.MatchString(title) && !nonITRolePattern.MatchString(title)
}
