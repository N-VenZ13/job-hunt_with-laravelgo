{{-- Laravel's own email styles with the site's colours on top. Written as hex
     values because email clients do not know CSS variables; keep them in step
     with resources/css/app.css. --}}
{!! view('mail::themes.default')->render() !!}

body, p, li { color: #11131f; }
h1 { color: #11131f; font-size: 24px; }
h2 { color: #11131f; font-size: 18px; }
a { color: #1b36d6; }
.wrapper, .body { background-color: #eceffc; border-color: #eceffc; }
.header { background-color: #1b36d6; }
.header a { color: #ffffff; font-size: 22px; }
.inner-body { border-radius: 16px; margin-top: 24px; }
.button { border-radius: 999px; font-weight: bold; }
.button-primary { background-color: #1b36d6; border-color: #1b36d6; }
.footer p { color: #555a6e; }
