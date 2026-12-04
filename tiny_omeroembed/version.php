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
 * Tiny OMERO Embed plugin version file.
 *
 * @package    tiny_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// 2026081300 (1.0.2): patch only - lang.php re-sorted into strict
// alphabetical order (phpcs LangFilesOrdering cleanup). Same string
// keys, same string values, no behaviour change.
//
// 2026092300 (1.1.0): two real bugs found via an independent test pass
// (Ferenc Lengyel, University of Glasgow IT Services, VLE-265) - see
// local_omeroembed's own version.php for the fuller writeup of everything
// that landed in this same cycle. This component's own two:
// - handleAction()'s modal Cancel button had no click handler at all -
// modal.mustache used data-action="cancel", which only
// core/modal_save_cancel wires up; this modal extends the plain
// core/modal base class, confirmed against real Moodle core source to
// only ever wire up data-action="hide". Fixed to that instead - correct
// behaviour anyway, since this modal has no real save/cancel
// distinction, just close.
// - Reopening an existing embed never forwarded options_unlocked=1, so
// local_omeroembed's author.php (which gates every viewer-display
// checkbox on that flag, added in local_omeroembed 1.6.0 to stop a
// disabled-checkbox POST losing state) silently discarded every
// overlay/colour value this file's own readExistingEmbed() had
// correctly read out of the DOM, falling back to the site default
// instead. Minor, not patch - genuinely different behaviour on
// re-edit, not just a fix contained entirely within this file.
//
// 2026092301 (still 1.1.0 - not yet released): a second real bug found
// while going through Ferenc's full VLE-265 document a second time,
// personally reproduced live: the toolbar button's onAction had no guard
// against being invoked again while a modal was still opening - TinyMCE
// never disables a button while its action is pending, so two rapid
// clicks created two independent, fully-separate modal instances stacked
// on top of each other. Fixed with an open-state flag in handleAction(),
// cleared via the existing ModalEvents.hidden listener - and a real
// robustness gap closed alongside it: Modal.create() itself failing
// would otherwise have left that flag stuck forever, permanently
// disabling the button. Also: the "View heatmap" link this file's own
// readExistingEmbed() doesn't touch, but local_omeroembed's proxy.php/
// author.php do, changed from a literal target="_blank" (a fresh window
// every click) to a named target (repeat clicks reuse the same window) -
// noted here only because it's the same underlying UX area, no code in
// this component actually changed for it.
//
// 2026092700 (still 1.1.0 - not yet released): two real, related fixes
// found while looking into whether TinyMCE's own native Help dialog
// could surface this plugin's help, live-tested against a real Lesson
// content page editor:
// - A genuine bug: getPluginMetadata() (editor_tiny/utils) was called
// with no url override, so this plugin's entry in the Help dialog's own
// "Plugins" tab pointed at https://docs.moodle.org/en/editor_tiny/
// omeroembed - a page that doesn't exist (that convention is for
// plugins Moodle HQ documents itself, not third-party ones). Fixed with
// an explicit url override pointing at this plugin's own GitHub README
// instead.
// - New: a custom "OMERO slide embed" tab in that same Help dialog
// (TinyMCE's own bundled help plugin exposes a real, public
// editor.plugins.help.addTab() API for exactly this - see commands.js's
// own comment on where/why it's registered), explaining the toolbar
// button and linking to local_omeroembed's own guide.php. That link
// needed local_omeroembed's guide.php to accept a contextid param (the
// only thing a TinyMCE instance actually knows), the same dual
// courseid/contextid acceptance author.php already had - a real,
// coordinated small change on that side too (see its own version.php).
// Both live-verified: the tab renders with real content, and the link
// resolves to a real course's guide page via contextid alone.
//
// 2026092701 (still 1.1.0): no code change. The local_omeroembed
// dependency pin (which had fallen behind, 2026092605) now matches the
// build this component ships alongside.
//
// 2026100500 (still 1.1.0): no code change. Moodle 5.3.0 released
// 2026-10-05; tested directly against the real release alongside the
// other three components - see local_omeroembed's own version.php for
// the full writeup (a real embed through this plugin's own toolbar
// button and Help dialog tab, not just an install check). $plugin->
// supported extended to include 503, and the local_omeroembed dependency
// pin brought up to the build this component now ships with.
//
// 2026112500 (1.1.1): no code change in this plugin. Following the same
// Moodle Marketplace security review that produced local_omeroembed
// 1.7.1 - a subject access-control fix in proxy.php/author.php, and
// sanitisation of the write-up HTML this plugin's own ui.js receives
// over postMessage and writes into the editor via
// editor.insertContent()/setOuterHTML() - checked this plugin's own code
// directly: handleAction()/ui.js never builds that HTML itself, it only
// forwards what local_omeroembed's author.js already sanitises before
// posting it back, so there was nothing to fix here. The dependency pin
// below is bumped to require that build, so this plugin can never end up
// paired with the pre-fix local_omeroembed.
//
// Verified directly via real browser automation against both Moodle
// 4.5.16 and 5.3.1 (the latest point releases as of 2026-11-25): a real
// embed inserted and an existing one re-opened through this plugin's own
// toolbar button on each, with no console errors, and the write-up
// round trip (the WRITEUP_MESSAGE_TYPE postMessage into author.js's
// sanitizeHtml()) coming back correctly rather than reset to defaults.
//
// 2026112501 (1.1.2): no further code change - same Marketplace
// versioning requirement as local_omeroembed's own 2026112501 entry:
// release notes text changed (the testing confirmation above) after
// 1.1.1's zip had already been built once, and Marketplace needs a new
// version to carry updated release notes. Bumped solely for that; same
// as 1.1.1 otherwise.
//
// 2026113000 (1.1.3): real bug, caught during the post-demo review -
// the toolbar button was appearing on a hotspot question's own
// "Question text" and "General feedback" fields, traced to those being
// ordinary editor fields core's own question_edit_form adds to every
// question type (not something qtype_omerohotspot/qtype_omerohotspotmulti
// do themselves - confirmed directly against core). New admin setting,
// allowedmodules (settings.php), lets the site choose which activity/
// resource types actually offer this button; classes/plugininfo.php's
// is_enabled() checks a CONTEXT_MODULE context's own modname against it
// for a real activity. Deliberately not another entry in commands.js's
// existing id_introeditor-style exclusion list - that only ever covers
// whichever specific field id someone happens to notice next, where a
// module's own name is the stable, documented thing to check instead.
// Questions needed a second check, not just modname: live-verified this
// site's own course-level question bank puts a question's own editor at
// CONTEXT_COURSE, same level as other course-level forms, so modname
// alone doesn't catch it. Core does set $PAGE->pagetype unconditionally
// to 'question-type-' . $qtype for every question type though (see
// question/bank/editquestion/question.php) - checked against the same
// setting's own pseudo-key, 'questionbank'. Deliberately opt-out, not
// opt-in: every real module defaults to on, and only questionbank
// defaults to off - this plugin has no way to know whether some other
// site relies on the button somewhere other than Page/Lesson/Book/Label
// today, so defaulting to a short allowlist would have silently broken
// that on upgrade. An upgrading site sees no change in behaviour
// anywhere except the one confirmed problem spot.
//
// 2026120400 (1.1.4): hardening from the December 2026 audit. The modal's
// message listener checked only the origin of a message, so any other
// same-origin frame on the editing page could post one of the right type
// and have its html put into the editor. It now also requires the sender
// to be this modal's own authoring frame. Not exploitable on its own (it
// needs a same-origin frame already running hostile script). No database
// or settings change.
$plugin->version   = 2026120400;
$plugin->requires  = 2024100100;
$plugin->component = 'tiny_omeroembed';
$plugin->supported = [405, 503]; // Inclusive range (4.5-5.3) - core requires exactly [min, max], not a discrete list.
$plugin->release   = '1.1.4';
$plugin->maturity  = MATURITY_STABLE;
// Hard runtime dependency, not just thematic bundling - ui.js opens
// local_omeroembed's own author.php by URL directly (see amd/src/ui.js),
// the same way qtype_omerohotspot/qtype_omerohotspotmulti depend on it
// for rendering via local_omeroembed/proxy.php. Pinned to the build
// carrying the proxy.php access-control and write-up sanitisation fixes
// (2026112500, release 1.7.1) this plugin's own modal/postMessage flow
// depends on directly.
$plugin->dependencies = [
    'local_omeroembed' => 2026112500,
];
