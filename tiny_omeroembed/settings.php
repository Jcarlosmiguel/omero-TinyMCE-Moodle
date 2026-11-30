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
 * Settings for tiny_omeroembed.
 *
 * Which activity/resource types offer the toolbar button - see
 * classes/plugininfo.php's is_enabled() for how this is enforced. Built as
 * an admin-configured allowlist of modules rather than hardcoding an
 * exclusion list of editor field names (questiontext, generalfeedback,
 * ...): a module's own name (mdl_modules.name) is a stable, documented
 * Moodle concept, where editor field ids/names are an internal rendering
 * detail core is free to change - confirmed against core's own
 * question/type/edit_question_form.php, which is where the questiontext/
 * generalfeedback fields this was originally reported against actually
 * come from (every question type inherits them, not just this site's own
 * qtype_omerohotspot/qtype_omerohotspotmulti).
 *
 * @package    tiny_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    if ($ADMIN->fulltree) {
        $choices = [];
        foreach (core_component::get_plugin_list('mod') as $modname => $notused) {
            if (get_string_manager()->string_exists('pluginname', 'mod_' . $modname)) {
                $choices[$modname] = get_string('pluginname', 'mod_' . $modname);
            } else {
                $choices[$modname] = $modname;
            }
        }
        asort($choices);
        // Not a real module - the question bank's own edit form isn't tied
        // to a module context at all on a site still using the pre-5.3 flat
        // question bank (confirmed live: editing a question there is
        // CONTEXT_COURSE, the same level as several other course-level
        // forms, so modname can't distinguish it the way it can for a real
        // activity). $PAGE->set_pagetype('question-type-' . $qtype) is set
        // unconditionally by core's own question/bank/editquestion/
        // question.php for every question type, so that's what
        // plugininfo.php actually checks against this key - not a modname.
        // "questionbank" can't collide with a real modname (module
        // component names are a single plugin's own folder name, and no
        // core or this site's own module is named that).
        $choices = ['questionbank' => get_string('questionbank', 'question')] + $choices;

        // Opt-out, not opt-in: every real module defaults to ON, so a site
        // upgrading onto this setting for the first time sees no change in
        // behaviour anywhere it's already using the button today - this
        // plugin has no way to know whether some other course is relying on
        // it inside a Forum post, an Assignment description, or anywhere
        // else. Only the one confirmed problem spot, the question bank
        // (not a real module at all - see is_enabled()'s own comment),
        // defaults to off.
        $default = [];
        foreach (array_keys($choices) as $key) {
            if ($key !== 'questionbank') {
                $default[$key] = 1;
            }
        }

        $setting = new admin_setting_configmulticheckbox(
            'tiny_omeroembed/allowedmodules',
            get_string('allowedmodules', 'tiny_omeroembed'),
            get_string('allowedmodules_desc', 'tiny_omeroembed'),
            $default,
            $choices
        );
        $settings->add($setting);
    }
}
