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

namespace tiny_omeroembed;

use context;
use editor_tiny\plugin;
use editor_tiny\plugin_with_buttons;
use editor_tiny\plugin_with_menuitems;

/**
 * Tiny OMERO Embed plugin for Moodle.
 *
 * Adds a toolbar/menu button that opens local_omeroembed's own author.php
 * (subject/image picker, live pan-zoom preview, view-link insertion) inside a
 * modal, and inserts the resulting embed HTML into the editor - see
 * amd/src/ui.js for the actual modal + postMessage handoff.
 *
 * @package    tiny_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugininfo extends plugin implements
    plugin_with_buttons,
    plugin_with_menuitems {
    /**
     * Whether the button/menu item should be offered in this context.
     *
     * Originally just the capability check below. A later report showed
     * the button appearing on a hotspot question's own "Question text" and
     * "General feedback" fields - traced to those being ordinary editor
     * fields core's own question_edit_form adds to every question type,
     * which this plugin had no concept of at all (its only existing
     * exclusion, in amd/src/commands.js, is keyed on one specific editor
     * element id, id_introeditor). Rather than keep adding one-off field
     * ids to a client-side exclusion list - fragile against however core
     * names fields, and something this plugin can't audit every time core
     * changes - this checks the admin's own allowedmodules setting
     * against two things core itself sets, not against a field id:
     *
     * - A real activity's course-module context has a modname
     *   (mdl_modules.name) - a stable, documented concept.
     * - Editing a question is NOT reliably CONTEXT_MODULE, though -
     *   confirmed live, this site's own course-level (pre-5.3 flat)
     *   question bank puts it at CONTEXT_COURSE, the same level as other
     *   course-level forms, so modname can't distinguish it. What core
     *   does set unconditionally, for every question type, is
     *   $PAGE->pagetype = 'question-type-' . $qtype (see
     *   question/bank/editquestion/question.php) - checked against the
     *   same setting's pseudo-key 'questionbank' instead.
     *
     * @param context $context
     * @param array $options
     * @param array $fpoptions
     * @param \editor_tiny\editor|null $editor
     * @return bool
     */
    public static function is_enabled(
        context $context,
        array $options,
        array $fpoptions,
        ?\editor_tiny\editor $editor = null
    ): bool {
        global $PAGE;

        // Course-level access is still enforced for real by author.php itself
        // (moodle/course:manageactivities) - this only controls whether the
        // button/menu item is offered at all, same defense-in-depth pattern
        // local_omeroembed already uses elsewhere.
        if (!has_capability('tiny/omeroembed:embed', $context)) {
            return false;
        }

        $allowed = (string) get_config('tiny_omeroembed', 'allowedmodules');
        $allowedmodules = array_filter(explode(',', $allowed));

        if (strpos($PAGE->pagetype, 'question-type-') === 0) {
            return in_array('questionbank', $allowedmodules, true);
        }

        // Only restricts an *existing* activity's own content editor. A
        // non-module context (course context when creating a brand new
        // activity, before it has a cmid; system context; etc.) has no
        // modname to check against at all, and is left exactly as before -
        // this setting narrows down an existing activity type, it doesn't
        // additionally gate anything else.
        if ($context->contextlevel == CONTEXT_MODULE) {
            $cm = get_coursemodule_from_id('', $context->instanceid, 0, false, IGNORE_MISSING);
            if ($cm && !in_array($cm->modname, $allowedmodules, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The list of toolbar buttons this plugin provides.
     *
     * @return string[]
     */
    public static function get_available_buttons(): array {
        return [
            'tiny_omeroembed/omeroembed',
        ];
    }

    /**
     * The list of menu items this plugin provides.
     *
     * @return string[]
     */
    public static function get_available_menuitems(): array {
        return [
            'tiny_omeroembed/omeroembed',
        ];
    }
}
