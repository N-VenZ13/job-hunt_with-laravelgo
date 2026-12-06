package normalize

import "testing"

func TestHTMLToText(t *testing.T) {
	tests := []struct {
		name string
		in   string
		want string
	}{
		{"empty", "", ""},
		{"plain text stays", "Hello world", "Hello world"},
		{"inline tags removed", "<p>Build <strong>APIs</strong> in Go.</p>", "Build APIs in Go."},
		{"paragraphs become lines", "<p>One</p><p>Two</p>", "One\n\nTwo"},
		{"line break", "Line one<br>Line two", "Line one\nLine two"},
		{"list items get dashes", "<ul><li>Go</li><li>SQL</li></ul>", "- Go\n- SQL"},
		// Real Remotive descriptions wrap list items in <p>.
		{"paragraph inside list item", "<ul><li><p>Go</p></li><li><p>SQL</p></li></ul>", "- Go\n- SQL"},
		{"two paragraphs in one item", "<ul><li><p>Go</p><p>Docker</p></li></ul>", "- Go Docker"},
		{"paragraph before list", "<p>Intro</p><ul><li><p>Go</p></li></ul>", "Intro\n\n- Go"},
		{"nested list", "<ul><li><p>Backend</p><ul><li>Go</li><li>SQL</li></ul></li></ul>", "- Backend\n- Go\n- SQL"},
		{"entities decoded", "<p>R&amp;D &lt;team&gt; &nbsp;café</p>", "R&D <team> café"},
		{"script and style dropped", "<p>Hi</p><script>alert('x')</script><style>p{}</style>", "Hi"},
		{"source newlines are not breaks", "<p>Build\n   great\n things</p>", "Build great things"},
		{"broken markup tolerated", "<p>Unclosed <b>bold", "Unclosed bold"},
		{"event handler attributes gone", `<img src=x onerror="alert(1)">Text`, "Text"},
	}

	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			if got := HTMLToText(tt.in); got != tt.want {
				t.Errorf("HTMLToText(%q)\n got: %q\nwant: %q", tt.in, got, tt.want)
			}
		})
	}
}
