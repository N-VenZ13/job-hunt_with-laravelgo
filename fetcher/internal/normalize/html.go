package normalize

import (
	"regexp"
	"strings"

	"golang.org/x/net/html"
	"golang.org/x/net/html/atom"
)

// Tags whose content is never visible text.
var skipTags = map[atom.Atom]bool{
	atom.Script:   true,
	atom.Style:    true,
	atom.Noscript: true,
	atom.Template: true,
}

// Block tags are surrounded by line breaks, so two paragraphs end up
// separated by a blank line.
var blockTags = map[atom.Atom]bool{
	atom.P: true, atom.Div: true, atom.Ul: true, atom.Ol: true, atom.Table: true,
	atom.H1: true, atom.H2: true, atom.H3: true, atom.H4: true, atom.H5: true, atom.H6: true,
	atom.Blockquote: true, atom.Pre: true, atom.Section: true, atom.Article: true,
}

// Line tags only start a new line, so list items stay on consecutive lines.
var lineTags = map[atom.Atom]bool{
	atom.Br: true, atom.Li: true, atom.Tr: true,
}

var (
	spaceRun   = regexp.MustCompile(`[ \t\f\r\x{00a0}]+`)
	blankLines = regexp.MustCompile(`\n{3,}`)
)

// HTMLToText turns an HTML fragment into plain text. The result is meant to
// be rendered escaped, so no markup from a source ever reaches the browser.
func HTMLToText(s string) string {
	if strings.TrimSpace(s) == "" {
		return ""
	}

	doc, err := html.Parse(strings.NewReader(s))
	if err != nil {
		// html.Parse is very forgiving and practically never fails;
		// if it does, dropping the description is safer than storing markup.
		return ""
	}

	var b strings.Builder

	// How many <li> we are inside. Many sources wrap each item's text in a
	// <p>; if that <p> broke the line, the dash would end up on a line of its
	// own. Inside an item, block tags are only separated by a space.
	liDepth := 0
	blockBreak := func() string {
		if liDepth > 0 {
			return " "
		}
		return "\n"
	}

	var walk func(n *html.Node)
	walk = func(n *html.Node) {
		switch n.Type {
		case html.TextNode:
			// Entities like &amp; are already decoded by the parser. Newlines inside
			// text are just source formatting; only block tags should break lines.
			b.WriteString(strings.ReplaceAll(n.Data, "\n", " "))
			return
		case html.ElementNode:
			if skipTags[n.DataAtom] {
				return
			}
			switch {
			case lineTags[n.DataAtom]:
				b.WriteString("\n")
			case blockTags[n.DataAtom]:
				b.WriteString(blockBreak())
			}
			if n.DataAtom == atom.Li {
				b.WriteString("- ")
				liDepth++
				defer func() { liDepth-- }()
			}
		}
		for c := n.FirstChild; c != nil; c = c.NextSibling {
			walk(c)
		}
		if n.Type == html.ElementNode && blockTags[n.DataAtom] {
			b.WriteString(blockBreak())
		}
	}
	walk(doc)

	lines := strings.Split(b.String(), "\n")
	for i, line := range lines {
		lines[i] = strings.TrimSpace(spaceRun.ReplaceAllString(line, " "))
	}
	text := strings.Join(lines, "\n")
	text = blankLines.ReplaceAllString(text, "\n\n")
	return strings.TrimSpace(text)
}
