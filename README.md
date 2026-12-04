# omero-TinyMCE-Moodle

A Moodle plugin that lets teachers embed enrolment-gated OMERO.iviewer
slides directly into course content - Labels, Pages, Books, anywhere the
normal Moodle content editor works - with no HTML or URL typing, no OMERO
account for students, and no public/unauthenticated OMERO access.

## Why

The previous approach (OMERO's own public-account iframe embeds) meant
anyone with the URL could view course slide material, whether enrolled or
not. This plugin reverse-proxies OMERO.iviewer through Moodle itself: every
request re-checks the student's real Moodle session and course enrolment
server-side, and no OMERO credentials, session cookies, or direct OMERO
URLs are ever exposed to the browser.

## Features

- **No HTML or URLs to hand-type.** The "Embed an OMERO slide" authoring
  tool (`author.php`) gives teachers a live, pannable/zoomable preview next
  to a write-up box, and generates ready-to-paste embed HTML.
- **Multi-view slides.** Select text in the write-up, click "Insert view
  link", and that text becomes a link that jumps the slide to the exact
  pan/zoom position it was at - the same "named iframe + side-by-side
  write-up" pattern already used for teaching, just without needing to
  hand-build the HTML/URLs.
- **A settable opening view**, independent of any inserted links - choose
  what position the embed first loads on.
- **Three layout modes**: slide-left/text-right, text-left/slide-right, or
  slide-only (no write-up). Switching between them is non-destructive -
  nothing already written is ever lost.
- **Preview width matches reality.** The live preview (and the generated
  embed) are constrained to a configurable max-width approximating a real
  course page's content column, not the authoring tool's own (much wider)
  page - so a view chosen while authoring looks right once published.
- **Individually hideable viewer overlays** (overview map, rotate, zoom
  controls, scale bar, coordinate readout, full-screen) to reduce clutter
  for students - purely cosmetic, no effect on pan/zoom or view-links.
- **One settings page, Site administrator only** - just the OMERO server
  URL and how long gathered heatmap data is retained; every other former
  setting was a site-wide *default* for something a teacher already
  chooses per-embed in the authoring tool directly, and was removed as a
  real source of confusion rather than re-explained (see
  [ADMIN.md](ADMIN.md)). Subject accounts are separate from this - every
  teacher adds and manages their own (`mysubjects.php`), no admin step
  required.
- **Self-healing OMERO sessions.** If a cached session has quietly expired
  on OMERO's side, the proxy detects it and transparently re-authenticates
  once before giving up, rather than surfacing a confusing error.
- **Discoverable, not just URL-only.** `author.php` is linked from
  Moodle's own course navigation, gated by the exact same capability
  check the page itself makes.
- **Click-to-answer hotspot questions**, single- or multi-region, as both a
  standalone embed feature and two Moodle quiz question types - see
  [Hotspot questions](#hotspot-questions) below.
- **Student point/shape annotations** on an embed (pins, ellipses,
  rectangles, free-form shapes) - see [Student
  annotations](#student-annotations) below.
- **A heatmap of where students actually looked**, built from periodic
  viewport samples while tracking is on - see [Heatmap of student
  viewing](#heatmap-of-student-viewing) below.

## Subject accounts, not personal OMERO logins

Students never authenticate to OMERO at all - every embed is served using
one of a small number of shared "subject" service accounts (e.g. one per
department/subject area). Each teacher adds and manages their own subject
accounts directly (**local/omeroembed/mysubjects.php**, linked from the
authoring tool) - no site administrator or Manager involvement needed for
this at all, and no site-wide credential list to maintain. Access control
is entirely on the Moodle side: `proxy.php` re-derives the real, current
Moodle session and checks enrolment against the real course on every
single request - it cannot be bypassed by editing the embed's URL, since
the course ID only selects *which* course to check enrolment against, not
whether that check happens.

## Hotspot questions

A student answers by clicking directly on the whole-slide image, not by
picking from a list - the correct region is a shape the teacher drew, never
revealed to the student, including in review. This mirrors a real feature
from Leica/Slidepath's discontinued Digital Image Hub, and exists because
picking from a list doesn't test whether a student can actually *find* the
thing on a real slide.

Two independent modes, both available in two forms:

- **Single-region** - one correct region; a click anywhere inside it is
  correct, everywhere else is not.
- **Multi-region** - one or more acceptable regions; a click inside *any*
  of them is correct. Built for cases where a single "one true spot" answer
  is unfair - e.g. asking a student to find a cell with carcinogenic
  characteristics on a slide that legitimately contains several equally
  correct examples. No partial credit either way - a click is simply
  correct or not.

**As a standalone embed feature** - needs only `local_omeroembed` itself,
nothing else installed. In the authoring tool, choose the "Image with a
short question below" layout, then Single region or Multiple regions from
the Hotspot question dropdown that appears (mutually exclusive with student
annotations for that embed, since a hidden-answer region and free student
markup on the same image don't mix). The teacher draws the region(s)
directly on the live preview; a small drawing toolbar appears while either
mode is active. Once a region is drawn, it can be fine-tuned in place -
drag the round handle above it to rotate, or any of its 4 square corner
handles to resize, both staying centred on where it was originally
drawn - but not moved; a region drawn in the wrong place has to be
deleted and redrawn, not dragged elsewhere. Feedback is intentionally
simple - "Correct!" or "Not quite - try again,"
no score or partial credit - since this is a quick embedded check, not a
graded assessment. Works the same way inside a Label, Page, Lesson content
page, or anywhere else an embed can go.

**As a quiz question type** - `qtype_omerohotspot` (single-region) and
`qtype_omerohotspotmulti` (multi-region) plug into Moodle's normal question
bank, gradebook, and quiz review flow like any other question type, with
the same region-drawing (including rotate/resize) authoring UI embedded in
the question editing form. Two things beyond the standalone feature above:

- **Opening view** - pan/zoom the slide to a starting position in the
  question editing form and click **Set as opening view**; a student then
  sees that position rather than the whole slide at default zoom when they
  reach the question. The same idea as the standalone embed's own opening
  view, independent of the hidden answer region. Optional - skip it and
  the question just opens at OMERO's own default view.
- **Its own quiz page by default** - adding, moving, or repaginating
  questions in a quiz automatically keeps every hotspot question on a
  page by itself, separate from whatever else is in the quiz (a full
  slide viewer with its own click/drawing surface reads as genuinely
  confusing sharing a page with another question, not just untidy). Only
  a default, not a lock - a teacher can still manually join it back onto
  a shared page afterward via the normal "join with previous page"
  control; it's only re-split the next time the quiz's structure changes
  again.

## Student annotations

Students can mark up an embed themselves - pins, ellipses, rectangles, and
free-form shapes (`local/omeroembed:annotate`) - useful for asking a
student to point out or outline something on their own copy of the view,
independent of any teacher-authored hotspot. Automatically disabled
whenever hotspot mode is active on the same embed, since a real hidden
answer region and free-form student drawing on top of it don't mix.

## Heatmap of student viewing

Turn on viewport tracking for an embed and Moodle periodically records
where each student's view was centred while they had it open (roughly
every 5 minutes) - not clicks or annotations, just where they actually
looked. Students see a small on-screen notice while tracking is active.
Once you've gathered enough, an aggregate heatmap shows what parts of the
slide actually got attention versus what didn't, gated by
`local/omeroembed:viewheatmap`. Tracking continues even if the teacher
closes the page - it's driven by the embed's own setting, not by keeping a
browser tab open. Gathered data has a configurable retention period
(`retentionperiod` setting) and can be deleted per-embed at any time.

## Requirements

- Moodle 4.5+ (developed and tested against 4.5.12)
- OMERO.web with omero-iviewer installed (developed and tested against
  OMERO 5.22.1 / omero-iviewer v0.17.0)
- PHP curl extension (used for all server-to-server OMERO requests)
- Any current browser: Chrome, Edge, Firefox or Safari, on a computer,
  tablet or phone. Nothing to install on the student's side.

**Browsers and devices tested.** In December 2026 every student and
teacher page was run automatically in Chrome/Edge, Firefox and Safari's
engine (WebKit), at desktop sizes and on emulated iPads (Mini, standard,
Pro 11 and Pro 12.9, portrait and landscape), an emulated iPhone and an
emulated Android tablet and phone, across Moodle 4.5 to 5.3: 2,968
checks, none failing. Three bugs it found are fixed in `local_omeroembed`
1.10.1 and the question types 1.2.3, including taps on the slide not
registering on a touch screen in Safari's engine. Tablets and phones were
emulated, not physical devices. See
[ADMIN.md](ADMIN.md#browsers-tablets-and-phones) for the full list and
what the run does not cover.

**Compatibility note on omero-iviewer:** this plugin works around a real
bug in the exact iviewer version above - its own
`Context.processInitialParameters()` reads a `REQUEST_PARAMS.HOST` key that
doesn't actually exist in `REQUEST_PARAMS` (confirmed directly against that
release's source), so a mechanism iviewer is *meant* to support for exactly
this reverse-proxy scenario silently does nothing. `proxy.php` works around
it entirely from the Moodle side (see `inject_server_workaround()` and its
docblock) - if a future iviewer release fixes this upstream, the workaround
is inert (it just sets an unused property) rather than harmful, but the
overlay-hiding CSS selectors (OpenLayers' own standard control classes) are
worth re-confirming against any significantly newer iviewer version.

## Installing

This one repository bundles **four** separate Moodle plugins, as four
sibling directories - the local plugin itself (`local_omeroembed/`), a
TinyMCE editor button (`tiny_omeroembed/`), and two quiz question types
(`qtype_omerohotspot/`, `qtype_omerohotspotmulti/`) - each of which Moodle
requires in its own fixed location elsewhere in your codebase. Clone once
to a staging directory, then copy each of the four to where Moodle
actually expects it:

```bash
# 1. Clone to a staging checkout - not directly into your Moodle install.
git clone https://github.com/Jcarlosmiguel/omero-TinyMCE-Moodle.git omero-tinymce-moodle
cd omero-tinymce-moodle

# 2. Copy each of the four plugins to its real location under your
#    Moodle codebase ($MOODLE_DIR below - adjust to your actual path).
MOODLE_DIR=/path/to/your/moodle

cp -r local_omeroembed        "$MOODLE_DIR/local/omeroembed"
cp -r tiny_omeroembed         "$MOODLE_DIR/lib/editor/tiny/plugins/omeroembed"
cp -r qtype_omerohotspot      "$MOODLE_DIR/question/type/omerohotspot"
cp -r qtype_omerohotspotmulti "$MOODLE_DIR/question/type/omerohotspotmulti"

# 3. Install all four in one pass.
cd "$MOODLE_DIR"
php admin/cli/upgrade.php --non-interactive
```

**Moodle 5.1+**: the web-servable code lives under `public/` - each `cp`
target above needs a `public/` prefix (e.g.
`"$MOODLE_DIR/public/local/omeroembed"`). See
[MOODLE_5.2_COMPAT.md](MOODLE_5.2_COMPAT.md) for the full detail.

Confirm all four actually installed before moving on - each of these
should print a version number, not "NOT INSTALLED":

```bash
php -r '
define("CLI_SCRIPT", true);
require(__DIR__ . "/config.php");
foreach (["local_omeroembed", "tiny_omeroembed", "qtype_omerohotspot", "qtype_omerohotspotmulti"] as $c) {
    echo "$c: " . (get_config($c, "version") ?: "NOT INSTALLED") . "\n";
}
'
```

Then configure the plugin (one-time, site-wide) as a Site administrator:
Site administration > Plugins > Local plugins > OMERO slide embed. Just
two settings, deliberately - see [ADMIN.md](ADMIN.md) for why.

- **OMERO base URL** - the real OMERO.web server, e.g.
  `https://your-omero-server.example.org`.

**Subject accounts are not configured here.** Each teacher adds their own
OMERO service-account credentials directly, from a link on the authoring
tool (**local/omeroembed/mysubjects.php**) - no Site administrator step
needed, and nothing for an admin to maintain on a teacher's behalf. See
[USAGE.md](USAGE.md).

## Usage

See [USAGE.md](USAGE.md) for a teacher-facing walkthrough with more context
on *why* each step matters. Quick version:

1. In any course you can edit, open the secondary navigation's **"More"**
   dropdown and click **"Embed an OMERO slide"** (or go directly to
   `local/omeroembed/author.php?courseid=<id>`). Only visible to accounts
   with edit rights in that course - students never see this link.
2. Pick a subject account and an image ID and/or dataset ID, choose a
   layout, and click **Load slide**.
3. Pan/zoom the live preview to a view worth calling out, select the
   relevant text in the write-up box, and click **Insert view link**.
   Repeat for as many views as needed on the same image.
4. Optionally pan/zoom to a starting position and click **Set as opening
   view** - independent of any inserted links, this is just what the
   embed shows when it first loads.
5. Click **Generate embed HTML**, then **Copy to clipboard**.
6. Paste into any Moodle content editor (a Label, a Page, a Book chapter,
   ...) and save. Clicking a view-link reloads only that slide, not the
   whole page.

## Known limitations

See [ADMIN.md](ADMIN.md) for the full list with explanations and what to
do about each one - briefly: a stale OMERO session costs one extra request
on self-heal rather than failing outright, new settings need a first save
before their defaults take effect, there's no way to give a
duplicated/re-used slide a different display name beyond OMERO's own,
the student annotation toolbar is small for fingers on a touch screen,
and a connection does not follow content to a different Moodle site or
out of a backup made before `local_omeroembed` 1.10.0 (within one site,
restored, copied, imported and question-bank-shared content keeps
working - see ADMIN.md's "Where a connection can be used").

## License

GNU General Public License v3 or later (GPL-3.0-or-later) - see
[LICENSE](LICENSE). Required for any plugin distributed via the official
Moodle plugins directory.

## Copyright

Copyright (C) 2026 University of Glasgow MVLS.
