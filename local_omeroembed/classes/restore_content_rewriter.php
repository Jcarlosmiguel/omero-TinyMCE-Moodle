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
 * Points a restored course's embeds at the course they now live in.
 *
 * Every embed is an iframe (or view link) onto
 * /local/omeroembed/proxy.php/{courseid}/{subject}, written into ordinary
 * course content. A restore copies that HTML verbatim, so the copy still
 * names the course it was backed up from, and proxy.php's require_login()
 * then turns away anyone who is only enrolled in the new one. Core's own
 * link decoder cannot do this for a local plugin
 * (restore_decode_processor::register_link_decoders() only collects from
 * activity/block tasks and qtype plugins), so it is done here, from
 * restore_local_omeroembed_plugin's after_restore_module() and
 * after_restore_course(), once everything has been restored.
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_content_rewriter {
    /**
     * Content that lives in a table of its own rather than on the
     * activity's main row: module name => [table, column holding the
     * activity instance id, text columns]. An activity's main table needs
     * no entry - every text column on it is covered generically.
     */
    private const CHILD_TABLES = [
        'book' => [['book_chapters', 'bookid', ['content']]],
        'lesson' => [
            ['lesson_pages', 'lessonid', ['contents']],
            ['lesson_answers', 'lessonid', ['answer', 'response']],
        ],
        'glossary' => [['glossary_entries', 'glossaryid', ['definition']]],
        'quiz' => [['quiz_feedback', 'quizid', ['feedbacktext']]],
    ];

    /** @var int */
    private $oldcourseid;

    /** @var int */
    private $newcourseid;

    /** @var string[] Subject path segments seen in rewritten content, as keys. */
    private $subjects = [];

    /** @var int How many rows were changed. */
    private $rewritten = 0;

    /**
     * Constructor.
     *
     * @param int $oldcourseid The course id the backup was made from.
     * @param int $newcourseid The course being restored into.
     */
    public function __construct(int $oldcourseid, int $newcourseid) {
        $this->oldcourseid = $oldcourseid;
        $this->newcourseid = $newcourseid;
    }

    /**
     * Rewrites every embed URL in the restored course that still names the
     * old course - for a restore that brings the course itself (a new
     * course, or one overwriting an existing course's settings).
     *
     * @return string[] The {subject} path segments those embeds use.
     */
    public function run(): array {
        global $DB;

        if (!$this->needed()) {
            return [];
        }

        $this->rewrite_table('course_sections', ['summary'], 'course = :scope', ['scope' => $this->newcourseid]);
        $this->rewrite_table(
            'local_omeroembed_embed_tracking',
            ['sourceurl'],
            'courseid = :scope',
            ['scope' => $this->newcourseid]
        );
        $this->rewrite_questions([\context_course::instance($this->newcourseid)->id]);

        foreach ($DB->get_fieldset_select('course_modules', 'id', 'course = :c', ['c' => $this->newcourseid]) as $cmid) {
            $this->run_module((int) $cmid);
        }

        return array_keys($this->subjects);
    }

    /**
     * The same, for one restored activity. This is the path every restore
     * takes, including the ones that never touch course-level data at all:
     * Import, and merging a backup into an existing course.
     *
     * @param int $cmid
     * @return string[] The {subject} path segments seen so far.
     */
    public function run_module(int $cmid): array {
        global $DB;

        if (!$this->needed()) {
            return [];
        }
        $cm = $DB->get_record_sql(
            "SELECT cm.id, cm.instance, m.name AS modname
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module
              WHERE cm.id = :cmid AND cm.course = :courseid",
            ['cmid' => $cmid, 'courseid' => $this->newcourseid]
        );
        $dbman = $DB->get_manager();
        if (!$cm || !$dbman->table_exists($cm->modname)) {
            return array_keys($this->subjects);
        }

        $this->rewrite_table($cm->modname, $this->text_columns($cm->modname), 'id = :scope', ['scope' => $cm->instance]);
        foreach (self::CHILD_TABLES[$cm->modname] ?? [] as [$table, $instancecolumn, $columns]) {
            if ($dbman->table_exists($table)) {
                $this->rewrite_table($table, $columns, "$instancecolumn = :scope", ['scope' => $cm->instance]);
            }
        }
        $this->rewrite_questions([\context_module::instance($cm->id)->id]);

        return array_keys($this->subjects);
    }

    /**
     * Nothing to do when the content already names the course it is in -
     * duplicating an activity, or restoring a course over itself.
     *
     * @return bool
     */
    private function needed(): bool {
        return $this->oldcourseid > 0 && $this->oldcourseid !== $this->newcourseid;
    }

    /**
     * How many rows run() changed, for the restore log.
     *
     * @return int
     */
    public function get_rewritten_count(): int {
        return $this->rewritten;
    }

    /**
     * The text (not char) columns of a table - where editor content lives.
     *
     * @param string $table
     * @return string[]
     */
    private function text_columns(string $table): array {
        global $DB;

        $columns = [];
        foreach ($DB->get_columns($table) as $name => $column) {
            if ($column->meta_type === 'X') {
                $columns[] = $name;
            }
        }
        return $columns;
    }

    /**
     * Rewrites the given columns of the rows a WHERE clause selects.
     *
     * @param string $table
     * @param string[] $columns
     * @param string $where
     * @param array $params
     * @return void
     */
    private function rewrite_table(string $table, array $columns, string $where, array $params): void {
        global $DB;

        $needle = '%' . $DB->sql_like_escape('/local/omeroembed/proxy.php/' . $this->oldcourseid . '/') . '%';
        foreach ($columns as $column) {
            $like = $DB->sql_like($column, ':needle', false, false);
            $rows = $DB->get_records_select($table, "$where AND $like", $params + ['needle' => $needle], '', "id, $column");
            foreach ($rows as $row) {
                $updated = $this->rewrite_text($row->$column);
                if ($updated !== $row->$column) {
                    $DB->set_field($table, $column, $updated, ['id' => $row->id]);
                    $this->rewritten++;
                }
            }
        }
    }

    /**
     * Question text and general feedback for questions banked in the given
     * contexts (the restored course, or one of its activities). A question
     * the restore reused from a bank elsewhere is deliberately left alone -
     * it is shared with whichever course it came from.
     *
     * @param int[] $contextids
     * @return void
     */
    private function rewrite_questions(array $contextids): void {
        global $DB;

        [$insql, $inparams] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED, 'ctx');
        $scope = "id IN (SELECT qv.questionid
                           FROM {question_versions} qv
                           JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                           JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                          WHERE qc.contextid $insql)";
        $this->rewrite_table('question', ['questiontext', 'generalfeedback'], $scope, $inparams);
    }

    /**
     * Swaps the old course id for the new one in every proxy URL in a piece
     * of content, noting which subject each one uses.
     *
     * @param string|null $text
     * @return string|null
     */
    private function rewrite_text(?string $text): ?string {
        if ($text === null || $text === '') {
            return $text;
        }
        $pattern = '#(/local/omeroembed/proxy\.php/)' . $this->oldcourseid . '/([^/?\#"\'&\s<>]+)#';
        return preg_replace_callback($pattern, function (array $match): string {
            $this->subjects[rawurldecode($match[2])] = true;
            return $match[1] . $this->newcourseid . '/' . $match[2];
        }, $text);
    }
}
