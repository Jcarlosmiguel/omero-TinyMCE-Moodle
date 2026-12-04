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
 * Records, once, where every connection is already in use.
 *
 * From 1.9.0 a connection is only usable in a course it is recorded as in
 * use in (see subject_repository::resolve_for_course()). Content that
 * existed before that has no record, so the upgrade runs this: it finds
 * every embed and hotspot question already on the site and records the
 * (connection, course) pairs they use - but only the ones the rule being
 * replaced would have allowed, so the upgrade can never make a connection
 * usable somewhere it was not usable the day before.
 *
 * Embeds are found by their URL, /local/omeroembed/proxy.php/{courseid}/
 * {subject}, in every text column of every table rather than in a list of
 * known places: the URL names its own course, so where it was found does
 * not matter, and content in a module this plugin has never heard of is
 * covered the same as a Page. Hotspot questions carry no URL - their
 * connection is a column - so those are found through the quizzes that use
 * them and the question banks that hold them.
 *
 * Also runnable by hand, with a dry run: cli/record_existing_use.php.
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class existing_use_scanner {
    /**
     * Tables that cannot hold course content and can be very large - logs,
     * caches, backup and task bookkeeping, sent messages - or are this
     * plugin's own per-student data. Skipped for speed only.
     */
    private const SKIP = '/^(logstore_|backup_|task_|cache_|config|log$|upgrade_log|events_|analytics_|search_|sessions$|' .
        'files|message|notifications$|question_attempt|grade_|stats_|tool_recyclebin|' .
        'local_omeroembed_(view_samples|annotations|heatmap_frames|hotspot|subject))/';

    /**
     * Tables whose text is written by students as much as by teachers:
     * profiles, submissions, comments, blog and chat entries, database and
     * wiki entries, workshop and feedback answers.
     *
     * SECURITY: never scanned. An address typed into one of these by a
     * student is not a teacher's embed, and counting it would let a
     * student have a connection recorded for their course just by writing
     * its address somewhere before the scan runs. Found by the December
     * 2026 audit.
     */
    private const USER_WRITTEN = '/^(user$|user_|post$|comments$|notes$|assignsubmission_|assignfeedback_|assign_|chat_|' .
        'data_content|wiki_|workshop_|feedback_value|quiz_attempts|lesson_attempts|lesson_branch|choice_answers|' .
        'survey_|h5pactivity_attempts|scorm_scoes_|question_response|block_recent|badge_|competency_|customfield_data)/';

    /**
     * Tables written by teachers and students alike, where each row names
     * its author: a row counts only if its author can add content to the
     * course the address names. Table name => author column.
     */
    private const AUTHORED = ['forum_posts' => 'userid', 'glossary_entries' => 'userid'];

    /** @var array (courseid, subject segment) pairs found, keyed "courseid/segment". */
    private $pairs = [];

    /** @var array "subjectid/courseid" keys recorded (or, in a dry run, that would be) so far in this run. */
    private $done = [];

    /** @var array What the last run() did - see run()'s return value. */
    private $report = [];

    /**
     * Finds existing use and (unless $dryrun) records it.
     *
     * @param bool $dryrun Report only, write nothing.
     * @return array{found: int, recorded: int, already: int, skipped: array} 'skipped' lists, as
     *         "course N: connection X - reason", every use that was found but not recorded.
     */
    public function run(bool $dryrun = false): array {
        $this->report = ['found' => 0, 'recorded' => 0, 'already' => 0, 'skipped' => []];
        $this->pairs = [];
        $this->done = [];

        $this->scan_content();
        $this->scan_questions();

        foreach ($this->pairs as $pair) {
            $this->report['found']++;
            $this->record((int) $pair[0], (string) $pair[1], $dryrun);
        }
        return $this->report;
    }

    /**
     * Whether a user can add content to a course - see AUTHORED.
     *
     * @param int $userid
     * @param int $courseid
     * @return bool
     */
    private static function can_author(int $userid, int $courseid): bool {
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        return $context && $userid > 0 && has_capability(subject_repository::OWNER_CAPABILITY, $context, $userid);
    }

    /**
     * Every embed URL in every text column on the site that holds content
     * a teacher wrote - see USER_WRITTEN and AUTHORED.
     *
     * @return void
     */
    private function scan_content(): void {
        global $DB;

        $like = $DB->sql_like_escape('local/omeroembed/proxy.php');
        // Also matches the JSON-escaped form (local\/omeroembed\/proxy.php\/3\/1)
        // a few modules store content in.
        $pattern = '#local\\\\?/omeroembed\\\\?/proxy\.php\\\\?/(\d+)\\\\?/([^/?\#"\'&\s<>\\\\]+)#';
        foreach ($DB->get_tables(false) as $table) {
            if (preg_match(self::SKIP, $table) || preg_match(self::USER_WRITTEN, $table)) {
                continue;
            }
            $authorcolumn = self::AUTHORED[$table] ?? null;
            foreach ($DB->get_columns($table) as $name => $column) {
                if ($column->meta_type !== 'X') {
                    continue;
                }
                $rs = $DB->get_recordset_select(
                    $table,
                    $DB->sql_like($name, ':a', false, false) . ' OR ' . $DB->sql_like($name, ':b', false, false),
                    ['a' => "%$like%", 'b' => '%' . $DB->sql_like_escape('omeroembed\\/proxy.php') . '%'],
                    '',
                    $authorcolumn ? "id, $name, $authorcolumn" : "id, $name"
                );
                foreach ($rs as $row) {
                    if (preg_match_all($pattern, (string) $row->$name, $matches, PREG_SET_ORDER)) {
                        foreach ($matches as $match) {
                            if ($authorcolumn && !self::can_author((int) $row->$authorcolumn, (int) $match[1])) {
                                continue;
                            }
                            $segment = rawurldecode($match[2]);
                            $this->pairs[$match[1] . '/' . $segment] = [(int) $match[1], $segment];
                        }
                    }
                }
                $rs->close();
            }
        }
    }

    /**
     * Hotspot questions: the courses whose quizzes use them, and the
     * course their question bank belongs to (which is what covers a quiz
     * drawing random questions from that bank).
     *
     * @return void
     */
    private function scan_questions(): void {
        global $DB;

        $dbman = $DB->get_manager();
        foreach (['qtype_omerohotspot_options', 'qtype_omerohotspotmulti_options'] as $table) {
            if (!$dbman->table_exists($table)) {
                continue;
            }
            $sqls = [
                "SELECT DISTINCT o.subjectid, qz.course AS courseid
                   FROM {{$table}} o
                   JOIN {question_versions} qv ON qv.questionid = o.questionid
                   JOIN {question_references} qr ON qr.questionbankentryid = qv.questionbankentryid
                        AND qr.component = 'mod_quiz' AND qr.questionarea = 'slot'
                   JOIN {quiz_slots} qs ON qs.id = qr.itemid
                   JOIN {quiz} qz ON qz.id = qs.quizid",
                "SELECT DISTINCT o.subjectid, ctx.instanceid AS courseid
                   FROM {{$table}} o
                   JOIN {question_versions} qv ON qv.questionid = o.questionid
                   JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                   JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                   JOIN {context} ctx ON ctx.id = qc.contextid AND ctx.contextlevel = " . CONTEXT_COURSE,
                "SELECT DISTINCT o.subjectid, cm.course AS courseid
                   FROM {{$table}} o
                   JOIN {question_versions} qv ON qv.questionid = o.questionid
                   JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                   JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                   JOIN {context} ctx ON ctx.id = qc.contextid AND ctx.contextlevel = " . CONTEXT_MODULE . "
                   JOIN {course_modules} cm ON cm.id = ctx.instanceid",
            ];
            foreach ($sqls as $sql) {
                $rs = $DB->get_recordset_sql($sql);
                foreach ($rs as $row) {
                    $this->pairs[$row->courseid . '/' . $row->subjectid] = [(int) $row->courseid, (string) $row->subjectid];
                }
                $rs->close();
            }
        }
    }

    /**
     * Records one found use, if the rule in force before 1.9.0 allowed it:
     * the connection's owner can author in that course, or the course
     * already holds a grant for it.
     *
     * @param int $courseid
     * @param string $segment A connection id, or a legacy plain name.
     * @param bool $dryrun
     * @return void
     */
    private function record(int $courseid, string $segment, bool $dryrun): void {
        global $DB;

        if ($courseid == SITEID || !$DB->record_exists('course', ['id' => $courseid])) {
            $this->report['skipped'][] = "course $courseid: connection $segment - that course no longer exists";
            return;
        }
        $conditions = ctype_digit($segment) ? ['id' => (int) $segment] : ['name' => $segment];
        $candidates = $DB->get_records('local_omeroembed_subjects', $conditions, 'id ASC', 'id, userid');
        if (!$candidates) {
            $this->report['skipped'][] = "course $courseid: connection $segment - no such connection";
            return;
        }

        $context = \context_course::instance($courseid);
        foreach ($candidates as $candidate) {
            if (
                isset($this->done[$candidate->id . '/' . $courseid]) ||
                $DB->record_exists('local_omeroembed_subject_grants', ['subjectid' => $candidate->id, 'courseid' => $courseid])
            ) {
                $this->report['already']++;
                return;
            }
        }
        foreach ($candidates as $candidate) {
            if (!has_capability(subject_repository::OWNER_CAPABILITY, $context, (int) $candidate->userid)) {
                continue;
            }
            if (!$dryrun) {
                $DB->insert_record('local_omeroembed_subject_grants', (object) [
                    'subjectid' => $candidate->id,
                    'courseid' => $courseid,
                    'origin' => subject_repository::ORIGIN_UPGRADE,
                    'sourcecourseid' => null,
                    'grantedby' => $candidate->userid,
                    'revoked' => 0,
                    'timecreated' => time(),
                ]);
            }
            $this->done[$candidate->id . '/' . $courseid] = true;
            $this->report['recorded']++;
            return;
        }
        $this->report['skipped'][] = "course $courseid: connection $segment - its owner does not teach that course," .
            ' so it was not loading there before this upgrade either';
    }
}
