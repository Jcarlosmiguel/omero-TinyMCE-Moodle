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
 * Question type class for the OMERO hotspot question type.
 *
 * @package    qtype_omerohotspot
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/type/omerohotspot/lib.php');

/**
 * The OMERO hotspot question type class - no question_answers involved
 * (unlike qtype_truefalse), this qtype's entire "answer" is the one row in
 * qtype_omerohotspot_options, so save/load/initialise are simpler than
 * truefalse's own equivalents, not because less care is needed but because
 * there's genuinely only one thing to persist.
 */
class qtype_omerohotspot extends question_type {
    /**
     * Validates and persists the drawn geometry alongside the subject/
     * image/dataset selection.
     *
     * @param object $question
     * @return bool
     */
    public function save_question_options($question) {
        global $DB, $USER;

        // The edit form's own subject picker only ever lists the current
        // user's own subjects (see edit_omerohotspot_form.php's own
        // qtypeobj_userid()), but that's a client-side restriction only -
        // nothing previously stopped a submitted subjectid from naming a
        // different user's subject entirely. If that other user's subject
        // happens to teach the same course, proxy.php's own
        // resolve_for_course() check (added for the same underlying
        // concern) would pass, silently attaching their OMERO connection
        // to this question without their knowledge or consent. Confirmed
        // real via a security review (Ferenc Lengyel/VLE-265,
        // GitHub Copilot finding). Reusing the same ownership check
        // mysubjects.php's own edit form already relies on, rather than
        // inventing a second one.
        if (!\local_omeroembed\subject_repository::get_by_id_for_user((int) $question->subjectid, (int) $USER->id)) {
            throw new \moodle_exception('subjectnotowned', 'qtype_omerohotspot');
        }

        $decodedgeometry = json_decode($question->geometry ?? '', true);
        if (!is_array($decodedgeometry)) {
            // The edit form's own JS is what normally populates this -
            // refuse rather than silently save a question with no real
            // answer region, same "never trust the client, even our own
            // form's hidden field" stance local_omeroembed's ajax.php
            // already takes for its own hotspot_save action.
            throw new \moodle_exception('missinggeometry', 'qtype_omerohotspot');
        }
        // Same shared rule the edit form's validation() already applied -
        // repeated here because save_question_options() is also reachable
        // without that form (question import, generators, web services).
        $geometry = qtype_omerohotspot_clean_geometry($decodedgeometry);
        if ($geometry === null) {
            throw new \moodle_exception('invalidgeometry', 'qtype_omerohotspot');
        }

        // Optional, unlike $geometry above - a fresh question with no
        // opening view set yet, or an invalid/tampered-with hidden field
        // value, both just mean "no opening view", not a save failure.
        $openingview = '';
        $decodedopeningview = qtype_omerohotspot_clean_openingview(json_decode($question->openingview ?? '', true));
        if ($decodedopeningview !== null) {
            $openingview = json_encode($decodedopeningview);
        }

        $options = $DB->get_record('qtype_omerohotspot_options', ['questionid' => $question->id]);
        $record = new \stdClass();
        $record->questionid = $question->id;
        $record->subjectid = (int) $question->subjectid;
        // Ownership was checked at the top of this method, so this row's
        // subject is now known to be its owner's own choice - what lets a
        // question shared through a question bank authorise the
        // connection for the course it is used in (see renderer.php).
        $record->subjectverified = 1;
        // Saving a question with your own connection, from a question bank
        // that belongs to a course, records the connection as in use in
        // that course - see subject_repository::record_owner_use(). A bank
        // above course level has no course to record; there the
        // connection is recorded when the question is used (renderer.php).
        $coursecontext = !empty($question->context) ? $question->context->get_course_context(false) : null;
        if ($coursecontext) {
            \local_omeroembed\subject_repository::record_owner_use(
                (int) $question->subjectid,
                (int) $USER->id,
                (int) $coursecontext->instanceid
            );
        }
        $record->imageid = $question->imageid ?? '';
        $record->datasetid = $question->datasetid ?? '';
        $record->geometry = json_encode($geometry);
        $record->openingview = $openingview;

        if ($options) {
            $record->id = $options->id;
            $DB->update_record('qtype_omerohotspot_options', $record);
        } else {
            $DB->insert_record('qtype_omerohotspot_options', $record);
        }

        $this->save_hints($question);

        return true;
    }

    /**
     * Loads the saved options row for this question.
     *
     * @param object $question
     * @return bool
     */
    public function get_question_options($question) {
        global $DB, $OUTPUT;
        parent::get_question_options($question);

        if (
            !$question->options = $DB->get_record(
                'qtype_omerohotspot_options',
                ['questionid' => $question->id]
            )
        ) {
            echo $OUTPUT->notification('Error: Missing question options for omerohotspot question ' .
                    $question->id . '!');
            return false;
        }

        return true;
    }

    /**
     * Copies the saved subject/image/dataset/geometry onto the runtime
     * question instance.
     *
     * @param question_definition $question
     * @param object $questiondata
     */
    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);

        /** @var qtype_omerohotspot_question $question */
        $question->subjectid = (int) $questiondata->options->subjectid;
        $question->subjectverified = !empty($questiondata->options->subjectverified);
        $question->imageid = $questiondata->options->imageid;
        $question->datasetid = $questiondata->options->datasetid;
        // Both run through the same shared validation as saving/restoring,
        // so a row stored before that validation existed (or edited
        // directly in the DB) loads as "no usable region"/"no opening
        // view" - graded as a miss and OMERO's own default view - rather
        // than reaching the hit-test or moodle_url malformed.
        $question->geometry = qtype_omerohotspot_clean_geometry(json_decode($questiondata->options->geometry ?? '', true));
        $question->openingview = !empty($questiondata->options->openingview)
            ? qtype_omerohotspot_clean_openingview(json_decode($questiondata->options->openingview, true))
            : null;
    }

    /**
     * Deletes this question's saved options alongside the base question.
     *
     * @param int $questionid
     * @param int $contextid
     */
    public function delete_question($questionid, $contextid) {
        global $DB;
        $DB->delete_records('qtype_omerohotspot_options', ['questionid' => $questionid]);

        parent::delete_question($questionid, $contextid);
    }

    // No question_answers involved, so move_files()/delete_files() need no
    // override beyond the parent's own handling of the standard question
    // text/generalfeedback file areas - unlike truefalse, which also has
    // to move/delete its per-answer feedback file areas.

    /**
     * A click anywhere on a whole-slide image landing inside a small
     * marked region by pure chance is negligible - reported as 0 rather
     * than attempting a genuine area-ratio estimate (which would need the
     * full slide's real pixel dimensions, not available here), matching
     * how question_type's own default already treats "true random-guess
     * score genuinely unknown" for other free-response qtypes such as
     * shortanswer.
     *
     * @param object $questiondata
     * @return float
     */
    public function get_random_guess_score($questiondata) {
        return 0;
    }

    /**
     * The set of possible response classifications for reports.
     *
     * @param object $questiondata
     * @return array
     */
    public function get_possible_responses($questiondata) {
        return [
            $questiondata->id => [
                1 => new question_possible_response(get_string('clickedinregion', 'qtype_omerohotspot'), 1),
                0 => new question_possible_response(get_string('clickedoutsideregion', 'qtype_omerohotspot'), 0),
                null => question_possible_response::no_response(),
            ],
        ];
    }
}
