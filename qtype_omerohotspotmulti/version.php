<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Version information.
 *
 * @package    qtype_omerohotspotmulti
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'qtype_omerohotspotmulti';
// 2026092600 (1.1.0): adds an optional opening-view position (pan/zoom) a
// teacher can set on the edit form's own live preview, forwarded to the
// student-facing embed the same way local_omeroembed's own "Set as
// opening view" feature already works, and identical to
// qtype_omerohotspot's own 1.1.0 change - previously there was no way to
// define what position the slide opened on for a student at all, always
// OMERO's own default (whole slide, default zoom). New DB field
// (openingview), new edit-form button, new AMD editform.js logic,
// renderer.php now forwards x/y/zm to proxy.php when set. Purely
// additive/optional - an existing question with no opening view set keeps
// behaving exactly as before.
//
// 2026092601 (still 1.1.0): documentation only, no code changes. README.md
// now covers rotate/resize, the opening-view feature, and the
// one-hotspot-per-quiz-page-by-default behaviour local_omeroembed's own
// event observer added - all real, already-shipped features that were
// never written up here.
//
// 2026092602 (still 1.1.0): same as qtype_omerohotspot's own 2026092602 -
// see that plugin's own version.php for the full writeup. README.md's
// rotate/resize bullet now covers the centre-out draw gesture and the
// mode-must-be-off-to-select detail, with a link to local_omeroembed's
// own fuller walkthrough; edit_omerohotspotmulti_form.php gained the
// same "See how to draw and adjust a region" link beside its own live
// preview.
//
// 2026092603 (still 1.1.0): same as qtype_omerohotspot's own 2026092603 -
// window.alert() replaced with Moodle's core/notification alert (ESLint
// no-alert, failing CI's grunt step), and the local_omeroembed dependency
// pin brought up to the build these components now ship with.
//
// 2026092604 (still 1.1.0): a real data-loss bug in this release's own new
// opening-view feature, found while preparing the Marketplace update by
// running an actual course backup and restore: the backup class listed the
// option fields explicitly (subjectid, imageid, datasetid, geometry) and had
// never been told about the new openingview field, so a backed-up, copied
// or migrated course silently lost every question's opening view - the
// restored questions all came back with it empty. Fixed by adding
// openingview to the backup element. Verified with real round trips on the
// dev site: before the fix the restored copies had no opening view at all;
// after it they carry the exact same values as the originals, questions
// without one stay empty, and a backup made before this fix (which has no
// such field) still restores cleanly, since the column is nullable.
//
// 2026100500 (still 1.1.0): no code change. Moodle 5.3.0 released
// 2026-10-05; tested directly against the real release - see
// local_omeroembed's own version.php for the full writeup, including
// this qtype's own edit form going through Moodle 5.3's new mod_qbank
// question bank with every field present and no errors. $plugin->
// supported extended to include 503, and the local_omeroembed dependency
// pin brought up to the build this component now ships with.
//
// 2026112500 (1.1.1): Security fix pack, following a Moodle Marketplace
// review - same pass as qtype_omerohotspot's identical version bump, see
// that plugin's own entry for the full explanation. Every fix applies
// here too: clickx/clicky validation (an out-of-range or empty value
// could crash summarise_response() and, worse, poison the site-wide
// overdue-quiz auto-submit cron), degenerate-region validation at save/
// restore/hit-test time (a zero-width region, reachable through the
// normal authoring UI, caused the same fatal/cron-poisoning effect),
// and format_string() on the subject name in the edit form.
//
// 2026112501 (1.1.2): no behaviour change of its own - same pin
// correction as qtype_omerohotspot's own identical 2026112501 entry, see
// that plugin's own version.php for the full explanation. Bumped to a
// new release rather than silently editing the already tagged/released
// 1.1.1, since that build is already public.
//
// Verified directly: the corrected pin resolves cleanly through a real
// admin/cli/upgrade.php run on both Moodle 4.5.16 and 5.3.1 (the latest
// point releases as of 2026-11-25), with no dependency/version-mismatch
// error.
//
// 2026120100 (1.1.3): same security fix as qtype_omerohotspot's own
// identical 2026120100 entry - see that plugin's own version.php for the
// full explanation (a security review, Ferenc Lengyel/VLE-265, GitHub
// Copilot finding: save_question_options() trusted a submitted subjectid
// with no ownership check). Verified live the same way: a tampered
// subjectid belonging to a different user is rejected, the current
// user's own subjects save exactly as before.
//
// 2026120300 (1.2.0): a question reused in a course its connection's
// owner does not teach (shared question bank, or a restored course) no
// longer loses its slide - see local_omeroembed's own 2026120300 entry
// for the full design. This plugin's part: a new options field,
// subjectverified, set when the question is saved (ownership is already
// checked there) or on restore from a backup carrying a valid token for
// the connection; renderer.php authorises a verified question's
// connection for the course it is shown in. Existing questions are
// marked verified on upgrade only where the connection's owner created
// or last edited them.
//
// 2026120400 (1.2.1): part of local_omeroembed's 2026120400 security fix
// (a connection is now usable only in courses it is recorded as in use
// in - see that plugin's own entry). Saving a question with your own
// connection, in a question bank that belongs to a course, now records
// the connection as in use in that course; a verified question shown in
// any course records it there, where before that only happened in
// courses its owner did not teach.
// 2026120401 (1.2.2): hardening from the December 2026 audit. On restore,
// the question's connection, image and dataset ids are cleaned before
// they are stored, and the number of regions is capped at 500, so an
// edited backup file cannot make a restore fail part-way.
//
// 2026120402 (1.2.3): amd/src/question.js imported core_form/changechecker
// as a default export, which that module does not have, so every click on
// the slide threw a script error after the answer position had been
// written. The answer was still submitted with the page; the attempt page
// was just never told it had unsaved changes. Found by the December 2026
// cross-browser run; it happened in every browser.
$plugin->version   = 2026120402;
$plugin->requires  = 2024100100;
$plugin->maturity  = MATURITY_STABLE;
$plugin->release   = '1.2.3';
$plugin->supported = [405, 503]; // Inclusive range (4.5-5.3) - core requires exactly [min, max], not a discrete list.

// A sibling of qtype_omerohotspot, not a mode of it - a click is correct
// against ANY one of several teacher-marked regions instead of one single
// shape (see local_omeroembed's classes/hotspot_multi_repository.php's own
// docblock). Reuses local_omeroembed's proxy.php (the entire locked-down
// OMERO-embedding mechanism) and subject_repository.php (OMERO connections)
// rather than duplicating either. Can never be installed without it.
// Pinned to the build carrying the matching proxy.php access-control and
// write-up sanitisation fixes (2026112500, release 1.7.1).
// Raised to 2026120400 (release 1.9.0): the course records this plugin
// writes to, and relies on, when a question is saved or shown.
$plugin->dependencies = [
    'local_omeroembed' => 2026120400,
];
