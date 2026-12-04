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
 * Plugin upgrade code.
 *
 * @package    qtype_omerohotspotmulti
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Function to upgrade qtype_omerohotspotmulti.
 *
 * @param int $oldversion the version we are upgrading from
 * @return bool result
 */
function xmldb_qtype_omerohotspotmulti_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026092600) {
        // Optional opening-view position - see db/install.xml's own
        // COMMENT on this field for what it's for.
        $table = new xmldb_table('qtype_omerohotspotmulti_options');
        $field = new xmldb_field('openingview', XMLDB_TYPE_TEXT, null, null, null, null, null, 'geometry');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026092600, 'qtype', 'omerohotspotmulti');
    }

    if ($oldversion < 2026120300) {
        // Whether subjectid was chosen by the connection's own owner - see
        // db/install.xml's own COMMENT on this field.
        $table = new xmldb_table('qtype_omerohotspotmulti_options');
        $field = new xmldb_field('subjectverified', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'openingview');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Questions saved before this field existed: verified only where
        // the connection's owner is the person who created or last edited
        // the question. Anything else stays unverified and simply keeps
        // today's behaviour (the owner must teach the course) until it is
        // next saved.
        $rs = $DB->get_recordset_sql(
            "SELECT o.id
               FROM {qtype_omerohotspotmulti_options} o
               JOIN {question} q ON q.id = o.questionid
               JOIN {local_omeroembed_subjects} s ON s.id = o.subjectid
              WHERE s.userid = q.createdby OR s.userid = q.modifiedby"
        );
        foreach ($rs as $row) {
            $DB->set_field('qtype_omerohotspotmulti_options', 'subjectverified', 1, ['id' => $row->id]);
        }
        $rs->close();

        upgrade_plugin_savepoint(true, 2026120300, 'qtype', 'omerohotspotmulti');
    }

    return true;
}
