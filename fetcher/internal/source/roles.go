package source

import "regexp"

// Company boards (Greenhouse, Lever) list every department, so adapters for
// them keep only IT roles. Departments are named differently by every
// company, which is why the title is used instead.
//
// Known weak spot: "engineer" also matches roles like "Sales Engineer".
var itRolePattern = regexp.MustCompile(`(?i)\b(` +
	`engineers?|engineering|developers?|programmers?|software|` +
	`back-?end|front-?end|full[- ]?stack|mobile|android|ios|` +
	`devops|sre|site reliability|qa|quality assurance|testers?|` +
	`data (scientists?|engineers?|analysts?)|machine learning|` +
	`architects?|infrastructure|cloud` +
	`)\b`)

// LooksLikeITRole reports whether a job title is a software, data, QA or
// infrastructure role.
func LooksLikeITRole(title string) bool {
	return itRolePattern.MatchString(title)
}
