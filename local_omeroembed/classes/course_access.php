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

namespace local_omeroembed;

/**
 * Who, beyond "allowed to open the course", may load OMERO content in it.
 *
 * SECURITY: require_login($course) is the right first check, but it is
 * wider than "enrolled". When a course has guest access switched on it
 * also lets in the guest account (signed in or not, depending on the site)
 * and any signed-in user who is not enrolled at all. proxy.php and ajax.php
 * relied on require_login() alone, so on such a course those visitors could
 * load slides through a teacher's OMERO connection, which is not what
 * "only people in the course" means anywhere in this plugin's own
 * documentation. Found during the December 2026 audit.
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_access {
    /**
     * Whether the current user is a real member of the course: actively
     * enrolled, or allowed to see it without enrolment (managers,
     * administrators and anyone else holding moodle/course:view). Guests
     * never are, unless the administrator has switched "allowguests" on.
     *
     * @param \context_course $context
     * @return bool
     */
    public static function is_member(\context_course $context): bool {
        global $USER;

        if (get_config('local_omeroembed', 'allowguests')) {
            return true;
        }
        if (!isloggedin() || isguestuser()) {
            return false;
        }
        return is_enrolled($context, $USER, '', true) || is_viewing($context, $USER);
    }

    /**
     * Stops the request unless is_member() holds.
     *
     * @param \context_course $context
     * @throws \moodle_exception
     */
    public static function require_member(\context_course $context): void {
        if (!self::is_member($context)) {
            throw new \moodle_exception('notcoursemember', 'local_omeroembed');
        }
    }
}
