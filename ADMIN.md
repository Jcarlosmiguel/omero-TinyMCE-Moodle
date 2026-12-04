# Administering "OMERO slide embed" - a guide for administrators

This is for Site administrators configuring the plugin. If you're a
teacher wanting to embed a slide, see [USAGE.md](USAGE.md) instead. For
installation, see [README.md](README.md).

## Finding the settings page

**Site administration > Plugins > Local plugins > OMERO slide embed.**
This is the only settings page this plugin has (as of 1.7.0) - it's
deliberately Site-administrator-only, with exactly two settings.

*(In earlier versions there was a second, capability-gated settings page
reachable by non-administrators, plus several more settings than the two
below - both were removed. Every one of the removed settings was really
just a site-wide *default* for something a teacher already chooses
per-embed in the authoring tool directly, e.g. which viewer controls are
visible, or whether hotspot questions are available - real feedback
found this genuinely confusing to a site administrator with no obvious
reason to expect two settings pages for the same plugin, so it was
simplified rather than re-explained. None of the underlying features
went away - see [USAGE.md](USAGE.md) for how a teacher controls them.)*

## What each setting does

### OMERO base URL

The real OMERO.web server this plugin talks to, e.g.
`https://your-omero-server.example.org`. Students never see this - every
request is proxied through Moodle, so this address (and the credentials
below) never reach a student's browser.

### Let guests and non-enrolled visitors load slides

Off by default, and new in 1.10.0. Slides load only for people who are
enrolled in the course, or who can see it without enrolling (managers and
administrators). Before 1.10.0, if a course had Moodle's guest access
switched on, guests and signed-in users who were not enrolled could also
load its slides through the teacher's OMERO connection. If you have
open-access courses where that is what you want, switch this on. Guests can
never annotate, and their viewing is never recorded for heatmaps.

### Data retention

How long gathered heatmap viewing data (and the periodic heatmap video
frames generated from it) is kept before a daily scheduled task deletes
it automatically. See "Performance overhead" below for the real numbers
behind why this matters - it's the only thing keeping the tracking
feature's storage bounded over time, not a fixed cap on any individual
class.

### Subject accounts - not an admin setting

Subject accounts (the shared OMERO service-account credentials teachers
pick from a dropdown when embedding a slide) are **not** configured on
this page - each teacher adds, edits, and deletes their own from
**local/omeroembed/mysubjects.php** (linked from the authoring tool),
gated by the same `moodle/course:manageactivities` capability that
already lets them edit that course. There is no site-wide subject-account
list for an administrator to maintain, and nothing here needs updating
when a teacher rotates a password or adds a new one themselves.

If a teacher reports a subject they need isn't available, the fix is for
them (or another teacher in that course) to add it themselves via
`mysubjects.php` - not something an admin needs to do on their behalf. A
"connection no longer exists" message on an embed whose connection does
exist means it is not in use in that course - see the next section.

### Where a connection can be used

A connection is usable in a course only where it is recorded as **in use**
there. Owning a connection and teaching a course is not enough: a teacher
with separate connections for two year groups can rely on students of one
course not reaching the other's slides. (Before `local_omeroembed` 1.9.0
any connection could be reached from any course its owner taught, by
changing the id in an embed's address.)

A connection becomes in use in a course when:

- **its owner uses it there** - pressing "Load slide" with it in the
  authoring tool, or saving a hotspot question with it in that course's
  question bank. Until then only the owner can preview it;
- **content using it is restored, copied or imported there.** Every course
  backup carries a sealed authorisation for each connection in use in the
  course, whoever makes the backup. On restore the embeds are re-pointed at
  the new course and the connections they actually use are recorded for it.
  The authorisation is sealed with this site's own encryption key: it
  contains no OMERO credentials, cannot be produced by editing a backup
  file, and means nothing on another site;
- **a hotspot question using it is shown there**, where the connection was
  chosen for that question by the connection's own owner - which is how a
  question from a shared question bank works in someone else's course.

Once recorded, a connection keeps working in that course even if its owner
later leaves the course or the university, so archived courses that
students return to in later years are not affected by staff changes. It
stops when the owner removes the course or deletes the connection.

The owner always knows: `mysubjects.php` lists every course that can use
each of their connections ("Courses that can use your connections") with a
**Remove** button, and they get a Moodle notification the first time a
connection is recorded for a course they do not teach. A removed course
stays removed - a later restore or view of the question does not bring it
back - until the owner chooses **Allow again** or uses the connection
there again themselves.

Worth knowing when deciding who gets backup permission in a course: anyone
who can back up a course can carry the connections in use in it to another
course they can restore into. That was a deliberate choice, so a colleague
can reuse a course without asking each connection's owner to re-author it;
the notification and the Remove button are the owner's control over it.

Teachers have their own explanation of all this, with advice on how to
split slides across connections, in the built-in guide ("Organising your
OMERO connections") and in [USAGE.md](USAGE.md).

### Upgrading to 1.9.0: existing content

Content created before 1.9.0 has no "in use" record, so the upgrade makes
them: it searches every text field on the site for embed addresses, and
every hotspot question, and records each connection for the course that
uses it. It only records what was already working - a connection whose
owner teaches that course - so the upgrade cannot make a connection usable
anywhere it was not the day before.

What it found is kept, and can be read with:

    php admin/cli/cfg.php --component=local_omeroembed --name=existinguse_report

`skipped` lists embeds it found but did not record, each with the reason.
These were not loading before the upgrade either (their connection was
deleted, or its owner does not teach that course).

To see what the scan would do before upgrading a production site, install
the new code on a copy and run it as a dry run; the same script re-records
later if content has been added by a route that records nothing, such as
embed HTML pasted in by hand:

    php local/omeroembed/cli/record_existing_use.php --dry-run
    php local/omeroembed/cli/record_existing_use.php

The scan cannot see embeds stored in an encoded form - the classic HTML
block keeps its text base64-encoded, for example. An embed there stops
loading for students until its owner opens the authoring tool in that
course and presses "Load slide" with the same connection once.

## Restricting who sees the "OMERO embed" button in TinyMCE

This plugin is a niche one - most teachers on a given site may never use
it, so you may not want its button cluttering every TinyMCE toolbar. You
already have three levers for this, all built on Moodle's own permission
system - no plugin setting to configure.

**The default**: the button is already teacher/manager-only. It's gated
by a dedicated capability, `tiny/omeroembed:embed`, which by default is
allowed only for the Teacher (editing) and Manager roles - students never
see it, out of the box.

**Narrowing to specific courses or categories**: `tiny/omeroembed:embed`
is checked at the course-module context, so a permission override applied
at a category or course context (that category/course's own
**Permissions** page, or Site administration's own permissions screen for
that context) hides the button everywhere below it, without touching the
Teacher role site-wide. Useful for e.g. "only courses in the Pathology
category should ever see this."

**Narrowing to specific people**: create a new role built on Moodle's own
permission system rather than editing the Teacher role directly:

1. Site administration > Users > Permissions > Define roles > Add a new
   role, based on **"No roles"** (starts with zero inherited
   capabilities, so this person gets *only* what you explicitly allow).
2. Set `tiny/omeroembed:embed` to **Allow**.
3. Site administration > Users > Permissions > Assign system roles (or
   the equivalent category/course-level permissions page) > pick the new
   role > add that person. This capability can be assigned at **system,
   category, or course** context, whichever is appropriate.

**Turning it off entirely**: if you want the button gone for absolutely
everyone, including Managers, that's a plugin-level toggle rather than a
permission - Site administration > Plugins > Text editors > TinyMCE
editor > General settings lists every installed TinyMCE subplugin with
an enable/disable switch; "OMERO embed" is one of them.

**What restricting the button does and doesn't affect**: this only
controls who can *author new* embeds via the toolbar. It has no effect on
embeds already published - those keep rendering for every student exactly
as before, regardless of who can currently see the authoring button. It's
also cosmetic decluttering, not this plugin's actual security boundary:
the authoring tool the button opens independently requires
`moodle/course:manageactivities` regardless of `tiny/omeroembed:embed`,
so there's no risk of under-restricting by adjusting this capability
alone.

## Browsers, tablets and phones

The plugins use no browser-specific features and need no app or
extension: any current version of Chrome, Edge, Firefox or Safari works,
on a computer, a tablet or a phone.

### What was tested (December 2026, `local_omeroembed` 1.10.1)

An automated run drove every page in real browser engines and took a
screenshot of every step: 2,968 checks in all, none failing.

| Browser | Screens |
|---|---|
| Chrome and Edge (Chromium) | Desktop 1366x768 and 1920x1080 |
| Firefox | Desktop 1366x768 and 1920x1080 |
| Safari (WebKit) | Desktop 1440x900 and 1280x720 |
| Safari on iPad (WebKit, touch) | iPad Mini, iPad, iPad Pro 11 and iPad Pro 12.9, each in portrait and landscape |
| Safari on iPhone (WebKit, touch) | iPhone 14 |
| Chrome on Android (Chromium, touch) | Galaxy Tab S4 and Pixel 7 |

All 17 combinations were run on Moodle 4.5.16 and 5.3.1. The three
desktop browsers and an iPad in both orientations were run on 5.0.12,
5.1.9 and 5.2.5.

On each combination:

- **As a student:** open an embedded slide, pan, zoom, place a pin, draw
  an ellipse and a rectangle, select and delete an annotation, open the
  help, and answer both kinds of hotspot activity.
- **As a teacher:** answer both hotspot question types in a quiz preview,
  open the heatmap page, the built-in guide and "Manage your OMERO
  connections", insert a slide from the editor button's dialog, and open
  a hotspot question for editing.
- **On every page:** the slide and its controls fit the screen with no
  sideways scrolling, and the browser reports no script errors.

Tablets and phones were emulated: the device's screen size, pixel density
and touch input, in the same browser engine the device uses. No physical
tablet or phone was used, and two-finger pinch zoom was not part of the
run. Safari was tested through its engine, WebKit, on Linux, which is not
identical to Safari on macOS or iPadOS.

### What the run found, fixed in `local_omeroembed` 1.10.1 and the question types 1.2.3

- **Tapping the slide did nothing on a touch screen in Safari's engine.**
  A hotspot question could not be answered and a pin could not be placed.
  The slide viewer handles touches itself, and the browser then sent no
  "click" for the plugin to act on. Taps are now recognised directly from
  the touch itself. Mouse use is unchanged.
- **Every click on a hotspot question's slide caused a script error, in
  every browser.** The answer was still saved with the page, but the
  attempt page was never told there were unsaved changes, so Moodle
  could not warn a student leaving the page with an unsaved answer.
- **The heatmap page's slide was blank after a site's address changed**
  (for example from http to https, or a new host name), for tracking set
  up before the change. The address is now rebuilt for the current site
  each time the page is opened.

### What it noted, not changed

- **The annotation toolbar is small for fingers.** Its buttons are 24
  pixels and its colour dots 12 pixels; the usual guideline for touch is
  44. They work on a tablet but need a careful tap.
- **A 4-pixel sideways scroll on the quiz page on a phone, Moodle 5.3
  only.** It comes from Moodle's own quiz navigation row, not from anything
  these plugins add to the page.

## Performance overhead

Measured directly (2026-08-05, re-verified as still valid 2026-08-06 after
the privacy fix, the `$plugin->supported`/`$plugin->dependencies`
declarations, and the 4.5/5.2 branch collapse - none of that touches page
rendering, only install/upgrade-time checks and GDPR export/delete
requests): the cost of rendering a page containing the OMERO `<iframe>`
tag, versus an otherwise-identical page without one.

| | Overhead | 95% CI | Page weight | Paired samples |
|---|---|---|---|---|
| Moodle 4.5.12 | +0.3ms (not significant) | [-0.2, +0.9] | +0.7KB | 45 |
| Moodle 5.2.1  | +1.0ms (barely significant) | [+0.1, +1.6] | +0.7KB | 45 |

Both negligible, and statistically indistinguishable from each other (the
two confidence intervals overlap) - no evidence the plugin got more
expensive on 5.2. Method: paired A/B on the same course, interleaved
sampling, bootstrap confidence intervals (5000 iterations), each Moodle
instance isolated with 8 CPU / 16GB pinned to its webserver and 4 CPU /
8GB to its database, tested one at a time (the other instance's
containers fully paused) to rule out resource contention as a confound.

**What this figure doesn't cover, and why - two separate things, not one:**

- `proxy.php`'s own round-trip cost to the real OMERO server. A page's
  initial load never fetches its own `<iframe>`'s `src` - only a real
  browser does, once the page is in front of a student. No local test
  environment could reach the real OMERO server to measure that half
  separately (network topology, not a plugin limitation).
- **Viewport tracking (the heatmap feature's sampling).** For the same
  reason as the OMERO round-trip: `js/track.js` runs *inside* the
  `<iframe>`, posting samples via the browser during an open viewing
  session - never triggered by a page's initial render, on or off. Unlike
  the OMERO round-trip, this half genuinely is measurable locally - it's
  a plain Moodle-side DB write, no external server involved - and it's
  the number that matters most for capacity planning, since it scales
  directly with concurrent students, not with page views.

  Measured directly (as a real student account, not a Manager - tracking
  intentionally never records for anyone with
  `moodle/course:manageactivities`, so testing as a teacher/manager
  account would silently hit the no-op path instead of the real write):
  one `action=sample` POST, tracking genuinely active, real `INSERT` into
  `local_omeroembed_view_samples` confirmed (`recorded: true` on every
  request) - **median 25.0ms** (30 samples, stdev 0.4ms). Sampling runs
  every `SAMPLE_INTERVAL_MS` (5000ms) while a student's tab is visible and
  tracking is active for that embed - **12 rows per actively-tracked
  student per minute**. For a class of 50 students all viewing a tracked
  embed simultaneously for a 10-minute session, that's 6,000 rows and
  roughly 150 seconds of aggregate write time spread across that window -
  what the `retentionperiod` setting is actually holding back from
  accumulating indefinitely.

## Security

A per-file audit of every web-reachable entry point ahead of Marketplace
submission, 2026-08-06, plus a follow-up review. Three real issues were
found and fixed; two broader checks came back clean.

**If you're running a version older than `2026080307`, upgrade** - all
three fixes below landed in that release.

**Fixed - a content-injection issue in the slide-embedding flow.** Certain
input to the authoring tool could end up persisted into course content and
rendered back out without being properly escaped. Fixed with proper
escaping plus stricter server-side validation, verified against a real
attack payload before and after the fix.

**Fixed - a cross-course access control gap affecting hotspot and heatmap
data.** A capability check against one course didn't guarantee the data
being acted on actually belonged to that course, which could expose or
allow modification of another course's hidden hotspot answers or gathered
tracking data. Fixed by verifying the data's real owning course before any
operation proceeds, with automated regression tests added specifically to
stop this recurring, and verified end-to-end against real cross-course
test data - the exploit attempt, the read case, and the
sabotage-by-overwrite case were all confirmed blocked, with legitimate
same-course access continuing to work normally throughout.

**Fixed - a concurrency issue affecting slide-loading performance.** Every
request through the plugin held Moodle's session lock longer than
necessary, causing concurrent requests from the same session - notably
the many parallel tile fetches a student's browser issues while panning
or zooming a slide - to queue behind each other instead of running in
parallel, regardless of server capacity. Fixed by releasing the lock as
soon as it's no longer needed. Verified directly: a controlled test of
the exact mechanism went from serialised to fully parallel once fixed.

**Checked, no issues found - SQL injection.** Every database interaction
in the codebase (90 call sites across 14 files) goes through Moodle's
parameterised DML API or, in the Privacy API implementation, raw SQL with
named placeholders - the sanctioned pattern for that specific API. Zero
instances of a variable concatenated directly into a query string.

**Checked, no issues found - encryption at rest.** OMERO subject account
passwords (`local_omeroembed_subjects.omeropassword`) are encrypted via
Moodle core's `\core\encryption` class, which uses libsodium. The key is
a 32-byte file stored entirely outside the database
(`$CFG->dataroot/secret/key/sodium.key`), permissioned `-r--------`
(owner-only, not even writable after creation) - a database-only
compromise (a leaked backup, a leaked DB credential) is not sufficient on
its own to decrypt any stored password; separate filesystem access to the
Moodle dataroot is required too.

### December 2026 audit (release 1.10.0)

A second full audit, of every web-reachable file and of backup and
restore, by two independent reviews, with each proxy finding reproduced
against a test OMERO server before and after its fix. **If you are running
a version older than `2026120402`, upgrade.**

**Fixed - the proxy could be made to request OMERO paths outside the four
it allows.** An encoded `..` in the requested path passed the check and
was decoded by the OMERO web server. Such paths are now refused.

**Fixed - content from OMERO other than the viewer could run as part of
the Moodle site.** An HTML or SVG file reachable under an allowed path was
passed on with its own type and ran with the viewer's session. Every
response now tells the browser not to guess its type, and any document
other than the viewer page itself is sandboxed.

**Fixed - guests could load slides.** See "Let guests and non-enrolled
visitors load slides" above.

**Fixed - heatmap data could be read or polluted across courses.** A
student could add viewport samples to an embed in another course, and once
the nightly cleanup had retired an embed, its remaining samples and video
frames could be downloaded by a teacher of any course who knew its id. All
heatmap data is now tied to its course on every read, write and delete.

**Fixed - the nightly cleanup switched tracking off for embeds in section
summaries and questions,** because it did not look there.

**Fixed - a kept backup could authorise a connection after its owner had
removed it.** An authorisation in a backup is now honoured only while the
connection is still in use in the course the backup was made from (or that
course no longer exists). Backups made with 1.8.0 to 1.9.1 restore like a
backup with no authorisation; make a fresh backup after upgrading.

**Fixed - a hand-edited backup could insert unchecked data.** Every row
read from a backup is now validated like a web request, tracking always
comes back switched off, and heatmap data is not restored under an embed
that belongs to another course.

**Fixed - missing limits.** Annotations (count, size, note length),
viewport samples (rate, range), logged hotspot attempts, heatmap video
frames and the gather window all now have one. A crafted number could
previously blank a stored annotation.

**Fixed - the scan of existing content counted text written by students**
(forum posts, profiles, submissions). It now reads only content a teacher
wrote.

**Hardened - the editor button's dialog (`tiny_omeroembed` 1.1.4).** The
dialog accepted the finished embed from any frame on the editing page
that shared the site's address. It now accepts it only from its own
authoring frame. This could not be used on its own; it needed hostile
script already running in another frame of the same page.

**What this plugin trusts.** The OMERO server named in "OMERO base URL" is
trusted: its viewer page and scripts run inside Moodle pages for signed-in
users. Use `https`, and point it only at a server you control or trust as
you would any other code installed on the site. A connection gives
everyone who can load slides in a course the same view of OMERO that its
account has, not only the embedded slide - which is why the built-in
guide recommends a dedicated account per course or year group and a
separate one for exam material.

## Known limitations

### A stale session costs one extra request, not more than that

Every request to OMERO is made using a cached, shared session (per
subject, not per student). If that session has quietly expired on OMERO's
own side, the plugin detects this and automatically re-authenticates once
before giving up - this is transparent to students (they'd never see an
error from it), but the *very first* request after a long idle period
pays the cost of that extra round trip. This is a self-contained
behaviour of the plugin itself - nothing needs to be changed on the OMERO
server for it to work correctly.

### New settings need a first save before their defaults apply

This matters most right after installing or upgrading the plugin. Moodle
only reads a setting's value from what's actually saved in the database -
a checkbox's "default" only exists to pre-fill the form the very first
time you look at it, not something the plugin reads on its own if nobody
has ever saved that page. **After installing or upgrading, open the
settings page and click Save changes once, even without changing
anything** - this is what actually writes the current defaults into the
database.

### omero-iviewer version compatibility

This plugin works around a real bug in the specific omero-iviewer release
it was built and tested against (see [README.md](README.md)'s
Requirements section for the exact version and technical detail) - a
mechanism iviewer is *meant* to support for exactly this reverse-proxy
scenario silently does nothing due to a bug in iviewer itself, so the
plugin achieves the same result a different way. If OMERO or iviewer gets
upgraded on the server side, it's worth re-confirming slides still load
correctly - if a future iviewer release fixes that upstream bug, this
plugin's workaround is harmless either way, but the viewer overlay
checkboxes above (which target specific CSS class names) are the more
likely thing to need a small update if a much newer iviewer changes its
own internal structure.

### No custom display name for a duplicated/re-used slide

Not something this plugin adds a workaround for - the embed shows the
image's own name from OMERO, whatever it was named there.

### Hotspot questions always get their own quiz page by default

Not a bug if a quiz's page layout changes on its own after adding,
moving, or repaginating a `qtype_omerohotspot`/`qtype_omerohotspotmulti`
question - an event observer (`local_omeroembed\observer`, hooked onto
`mod_quiz`'s own slot/repagination events) keeps every hotspot question
on a page by itself by default, splitting it away from whatever else
would otherwise share that page, even overriding a teacher's own
"Repaginate" choice for those specific questions. Each hotspot question
loads a full slide viewer with its own click/drawing surface, which is
genuinely confusing to share a page with another question rather than
just untidy.

This is only a default, not a lock: a teacher can still manually join a
hotspot question back onto a shared page afterward, the same way they'd
join any other two pages (the "join with previous page" arrow next to
that slot on the quiz's Questions tab) - that specific action isn't one
of the events the observer reacts to, so it sticks. It's only re-split
apart the next time something else changes that quiz's structure (adding
another question, deleting one, dragging a slot, or repaginating).

### The annotation toolbar is small on a touch screen

The student annotation toolbar was designed for a mouse: its buttons are
24 pixels and its colour dots 12 pixels, below the 44 pixels usually
recommended for fingers. Everything on it works on a tablet or phone, but
it needs a careful tap. See "Browsers, tablets and phones" above.

### Connections do not follow content to another site, or out of an old backup

Content that moves to another course on this site keeps working - see
"Where a connection can be used" above. Two cases are outside that:

- **A backup made before `local_omeroembed` 1.8.0** carries no
  authorisation. Restoring one behaves as it did before: the embed is
  re-pointed at the new course, but its slide does not load until the
  connection is in use there. Make a fresh backup of the original
  course, or have a teacher of the new course re-save the embed with one
  of their own connections.
- **A backup made with `local_omeroembed` 1.8.0 to 1.9.1** carries an
  older form of authorisation that 1.10.0 and later do not accept (it
  could not be withdrawn by the connection's owner). It restores exactly
  like the older backup above. If you kept course backups made with
  those versions and expect to restore them, make fresh ones after
  upgrading, or expect a teacher of the restored course to re-save the
  embeds and questions.
- **Restoring on a different Moodle site.** Connections (and their OMERO
  credentials) are never included in a backup, and another site cannot
  read this site's authorisations. A teacher there re-saves the content
  with a connection of their own.

A hotspot question restored without a valid authorisation behaves the
same way: it still grades correctly, and its slide loads once a teacher
of that course re-saves the question with their own connection.

## Troubleshooting

**"Image not found" when loading a slide.** Usually resolves itself
automatically (see "stale session" above) - if it persists after a
refresh, check: the Image ID/Dataset ID actually exist and are correct,
the subject account still has permission to view them in OMERO, and its
username/password (in that teacher's own **mysubjects.php**, not a
site-wide setting) are still correct.

**A subject doesn't appear in the authoring tool's dropdown, or shows an
"unknown subject" error.** Subject accounts are teacher-owned, not
something to look for here - the teacher (or another teacher in that
course) needs to add it themselves via **mysubjects.php**, linked from
the authoring tool.

**A setting doesn't seem to be taking effect right after install/upgrade.**
See "New settings need a first save" above - open the settings page and
save once.
