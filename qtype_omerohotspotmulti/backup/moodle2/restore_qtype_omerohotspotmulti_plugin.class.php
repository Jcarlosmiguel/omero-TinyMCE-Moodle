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
 * Restore code for qtype_omerohotspotmulti.
 *
 * @package    qtype_omerohotspotmulti
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/question/type/omerohotspotmulti/lib.php');

/**
 * Restore plugin class for the omerohotspotmulti question type plugin -
 * identical pattern to qtype_omerohotspot's own restore class.
 */
class restore_qtype_omerohotspotmulti_plugin extends restore_qtype_plugin {
    /**
     * Returns the paths to be handled by the plugin at question level.
     *
     * @return array
     */
    protected function define_question_plugin_structure() {
        $paths = [];

        $elename = 'omerohotspotmulti';
        $elepath = $this->get_pathfor('/omerohotspotmulti');
        $paths[] = new restore_path_element($elename, $elepath);

        return $paths;
    }

    /**
     * Process the qtype/omerohotspotmulti element.
     *
     * Same "backup is untrusted input" validation and log-and-carry-on
     * fallback as qtype_omerohotspot's own restore class (see its
     * docblock), adapted for an array of regions: each region is checked
     * individually and only the unusable ones are dropped, so one bad
     * region doesn't cost the teacher every good one. If none survive,
     * an empty array is stored - the question then grades every click as
     * a miss until regions are redrawn.
     *
     * @param array|object $data
     */
    public function process_omerohotspotmulti($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;

        $newquestionid = $this->get_new_parentid('question');
        $questioncreated = $this->get_mappingid('question_created', $this->get_old_parentid('question')) ? true : false;

        if ($questioncreated) {
            $data->questionid = $newquestionid;

            $decodedregions = json_decode($data->geometry ?? '', true);
            $cleanregions = [];
            $droppedcount = 0;
            if (is_array($decodedregions)) {
                foreach ($decodedregions as $region) {
                    $cleanregion = qtype_omerohotspotmulti_clean_region($region);
                    if ($cleanregion === null) {
                        $droppedcount++;
                    } else {
                        $cleanregions[] = $cleanregion;
                    }
                }
            }
            if (!is_array($decodedregions) || $droppedcount > 0 || !$cleanregions) {
                $this->task->log('qtype_omerohotspotmulti: restored question ' . $newquestionid . ' kept ' .
                    count($cleanregions) . ' valid correct-answer region(s), dropped ' .
                    (is_array($decodedregions) ? $droppedcount : 'unreadable geometry') .
                    ' - redraw any missing regions before use', backup::LOG_WARNING);
            }
            // Same limit as the standalone multi-region activity.
            $cleanregions = array_slice($cleanregions, 0, 500);
            $data->geometry = json_encode($cleanregions);

            // Same "absent in older backups, left alone" handling as
            // qtype_omerohotspot's own restore class.
            if (!empty($data->openingview)) {
                $openingview = qtype_omerohotspotmulti_clean_openingview(json_decode($data->openingview, true));
                if ($openingview === null) {
                    $this->task->log('qtype_omerohotspotmulti: invalid opening view in restored question ' .
                        $newquestionid . ' - restored with none (OMERO default view)', backup::LOG_WARNING);
                    $data->openingview = '';
                } else {
                    $data->openingview = json_encode($openingview);
                }
            }

            // Never taken from the backup (it is not in one): a restored
            // subjectid is unproven until after_restore_question() finds
            // a valid local_omeroembed token for it.
            // The ids are plain values in the backup file: kept only in the
            // form this plugin itself stores them, so an edited file cannot
            // make the restore fail part-way.
            $data->subjectid = clean_param($data->subjectid ?? 0, PARAM_INT);
            foreach (['imageid', 'datasetid'] as $field) {
                $value = clean_param((string) ($data->$field ?? ''), PARAM_SEQUENCE);
                $data->$field = strlen($value) <= 32 ? $value : '';
            }
            $data->subjectverified = 0;
            $newitemid = $DB->insert_record('qtype_omerohotspotmulti_options', $data);
            $this->set_mapping('qtype_omerohotspotmulti_options', $oldid, $newitemid);
        }
    }

    /**
     * Runs after the whole restore: marks each question restored here as
     * verified, and authorises its connection for this course, when the
     * backup carried a valid local_omeroembed token for that connection
     * (see restore_local_omeroembed_plugin's own
     * process_local_omeroembed_subject_authorisation()). Done here rather
     * than in process_omerohotspotmulti() because questions are restored before the
     * course-level data that holds the tokens. Without a token - an older
     * backup, a hand-edited one, one from another site - the question
     * keeps today's behaviour: its slide loads only where the
     * connection's owner teaches.
     */
    public function after_restore_question() {
        global $DB;

        $restored = $DB->get_records('backup_ids_temp', [
            'backupid' => $this->get_restoreid(),
            'itemname' => 'qtype_omerohotspotmulti_options',
        ], '', 'id, newitemid');
        foreach ($restored as $item) {
            $options = $DB->get_record('qtype_omerohotspotmulti_options', ['id' => $item->newitemid], 'id, subjectid');
            if (!$options) {
                continue;
            }
            $mapping = $this->get_mapping('local_omeroembed_subjectauth', $options->subjectid);
            if (!$mapping) {
                continue;
            }
            $DB->set_field('qtype_omerohotspotmulti_options', 'subjectverified', 1, ['id' => $options->id]);
            \local_omeroembed\subject_repository::grant_for_course(
                (int) $options->subjectid,
                (int) $this->task->get_courseid(),
                \local_omeroembed\subject_repository::ORIGIN_RESTORE,
                $mapping->parentitemid ? (int) $mapping->parentitemid : null,
                (int) $this->task->get_userid()
            );
        }
    }
}
