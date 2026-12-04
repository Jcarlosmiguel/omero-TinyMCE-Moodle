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
 * Restore code for local_omeroembed.
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restore counterpart of backup_local_omeroembed_plugin - see that class's
 * own docblock for the overall shape (8 tables, embedid always copied
 * through unchanged as an opaque grouping token - never a foreign key to any
 * Moodle entity, same rationale as local_omeroembed_embed_tracking's own
 * table comment - courseid always remapped to the restore target course,
 * userid/createdby remapped via get_mappingid('user', ...) and the row
 * skipped if that mapping can't be found, e.g. a personal-data row present
 * in a backup that excluded user data shouldn't ever happen, but skipping
 * defensively is safer than inserting a row with userid=0).
 *
 * Embed HTML itself: the <iframe src="…/proxy.php/{courseid}/{subject}?…">
 * a teacher inserted into a Label/Page is plain content core's own
 * link-decoder cannot rewrite for a local plugin, so it arrives still
 * naming the course it was backed up from. after_restore_module() and
 * after_restore_course() fix that (see classes/restore_content_rewriter.php),
 * and are also where a connection carried in by this backup is authorised
 * for the new course.
 */
class restore_local_omeroembed_plugin extends restore_local_plugin {
    /**
     * Returns the paths to be handled by this plugin at course level.
     *
     * @return array
     */
    protected function define_course_plugin_structure() {
        $paths = [];

        $paths[] = new restore_path_element(
            'local_omeroembed_subject_authorisation',
            $this->get_pathfor('/subject_authorisations/subject_authorisation')
        );
        $paths[] = new restore_path_element(
            'local_omeroembed_embed_tracking',
            $this->get_pathfor('/embed_trackings/embed_tracking')
        );
        $paths[] = new restore_path_element(
            'local_omeroembed_heatmap_frame',
            $this->get_pathfor('/heatmap_frames/heatmap_frame')
        );
        $paths[] = new restore_path_element('local_omeroembed_hotspot', $this->get_pathfor('/hotspots/hotspot'));
        $paths[] = new restore_path_element(
            'local_omeroembed_hotspot_multi',
            $this->get_pathfor('/hotspot_multis/hotspot_multi')
        );
        $paths[] = new restore_path_element('local_omeroembed_annotation', $this->get_pathfor('/annotations/annotation'));
        $paths[] = new restore_path_element(
            'local_omeroembed_view_sample',
            $this->get_pathfor('/view_samples/view_sample')
        );
        $paths[] = new restore_path_element(
            'local_omeroembed_hotspot_attempt',
            $this->get_pathfor('/hotspot_attempts/hotspot_attempt')
        );
        $paths[] = new restore_path_element(
            'local_omeroembed_hotspot_multi_attempt',
            $this->get_pathfor('/hotspot_multi_attempts/hotspot_multi_attempt')
        );

        return $paths;
    }

    /**
     * Returns the paths to be handled by this plugin at activity level -
     * only the connection authorisations, see the backup class's own
     * define_module_plugin_structure() for why they are repeated there.
     *
     * @return array
     */
    protected function define_module_plugin_structure() {
        return [
            new restore_path_element(
                'local_omeroembed_subject_authorisation',
                $this->get_pathfor('/subject_authorisations/subject_authorisation')
            ),
        ];
    }

    /** @var string backup_ids_temp item name for a connection this backup carries a valid token for. */
    const SUBJECTAUTH_MAPPING = 'local_omeroembed_subjectauth';

    /**
     * Process one sealed connection authorisation - see
     * subject_repository::issue_token(). Nothing is granted here: a token
     * only records that this backup may authorise the connection, and
     * after_restore_module()/after_restore_course() (and each hotspot
     * qtype's own after_restore_question()) then grant it only where
     * restored content actually uses it. A token that does not verify - hand-edited, from a
     * different site, or for a connection since deleted - is ignored, which
     * leaves that connection exactly as usable as it was without one.
     *
     * @param array|object $data
     */
    public function process_local_omeroembed_subject_authorisation($data) {
        $data = (object) $data;
        $verified = \local_omeroembed\subject_repository::verify_token($data->token ?? null);
        if ($verified === null || $verified['subjectid'] !== (int) $data->id) {
            return;
        }
        $this->set_mapping(
            self::SUBJECTAUTH_MAPPING,
            $verified['subjectid'],
            $verified['subjectid'],
            false,
            null,
            $verified['sourcecourseid']
        );
    }

    /**
     * Runs once everything has been restored, for a restore that brings
     * the course itself: re-points every embed at this course (see
     * restore_content_rewriter), then authorises the connections those
     * embeds use, where the backup carried a valid token for them. The
     * re-pointing happens for every backup, token or not.
     */
    public function after_restore_course() {
        $courseid = (int) $this->task->get_courseid();
        $rewriter = new \local_omeroembed\restore_content_rewriter((int) $this->task->get_old_courseid(), $courseid);
        $this->grant_for_segments($rewriter->run(), $rewriter->get_rewritten_count());
    }

    /**
     * The same for one restored activity - the only hook that runs for an
     * Import or a merge into an existing course, which never read the
     * course-level data.
     */
    public function after_restore_module() {
        $courseid = (int) $this->task->get_courseid();
        $rewriter = new \local_omeroembed\restore_content_rewriter((int) $this->task->get_old_courseid(), $courseid);
        $this->grant_for_segments($rewriter->run_module((int) $this->task->get_moduleid()), $rewriter->get_rewritten_count());
    }

    /**
     * Authorises, for the course being restored into, each connection the
     * re-pointed content uses and this backup carried a valid token for.
     *
     * @param string[] $segments {subject} path segments found in the content.
     * @param int $rewritten How many pieces of content were re-pointed, for the log.
     */
    private function grant_for_segments(array $segments, int $rewritten): void {
        global $DB;

        if ($rewritten > 0) {
            $this->task->log('local_omeroembed: re-pointed ' . $rewritten .
                ' piece(s) of content at this course', backup::LOG_INFO);
        }

        foreach ($segments as $segment) {
            // A segment is a connection id, or (embeds from before
            // connections were per-teacher) a plain name - see
            // subject_repository::resolve_for_course().
            $segment = (string) $segment;
            $conditions = ctype_digit($segment) ? ['id' => (int) $segment] : ['name' => $segment];
            foreach ($DB->get_records('local_omeroembed_subjects', $conditions, 'id ASC', 'id') as $subject) {
                $mapping = $this->get_mapping(self::SUBJECTAUTH_MAPPING, $subject->id);
                if (!$mapping) {
                    continue;
                }
                \local_omeroembed\subject_repository::grant_for_course(
                    (int) $subject->id,
                    (int) $this->task->get_courseid(),
                    \local_omeroembed\subject_repository::ORIGIN_RESTORE,
                    $mapping->parentitemid ? (int) $mapping->parentitemid : null,
                    (int) $this->task->get_userid()
                );
            }
        }
    }

    /**
     * Process one restored local_omeroembed_embed_tracking row.
     *
     * @param array|object $data
     */
    public function process_local_omeroembed_embed_tracking($data) {
        global $DB;

        $data = (object) $data;
        if ($DB->record_exists('local_omeroembed_embed_tracking', ['embedid' => $data->embedid])) {
            // Embedid has a site-wide UNIQUE index (one tracking row per
            // embed placement) - see this class's own SCOPE NOTE for why it
            // is never remapped. Confirmed live: restoring/duplicating a
            // course whose original (still-present) copy has the same
            // embedid throws an uncaught dml_write_exception here, which
            // aborts the *entire* course restore, not just this plugin's
            // own data - far worse than silently skipping one row. This
            // can only ever collide with the row this same embedid already
            // legitimately owns (embedid values are randomly-generated
            // per-placement tokens - see js/author.js's generateEmbed()),
            // so skipping is always the correct choice, never a
            // false-positive dedup against unrelated data.
            return;
        }
        $data->courseid = $this->task->get_courseid();
        $DB->insert_record('local_omeroembed_embed_tracking', $data);
    }

    /**
     * Process one restored local_omeroembed_heatmap_frames row.
     *
     * @param array|object $data
     */
    public function process_local_omeroembed_heatmap_frame($data) {
        global $DB;

        $data = (object) $data;
        $data->courseid = $this->task->get_courseid();
        $DB->insert_record('local_omeroembed_heatmap_frames', $data);
    }

    /**
     * Process one restored local_omeroembed_hotspots row.
     *
     * A backup file is just as untrusted as an ajax.php request (crafted,
     * corrupt, or made before this plugin validated hotspot geometry at
     * all), so the region goes through the same
     * hotspot_repository::clean_geometry() rule saving does. A failure
     * doesn't abort the restore - same "log a warning and carry on with
     * what's safe" approach qtype_omerohotspot's own restore class takes -
     * the row is simply skipped, which is this table's own documented
     * "no region defined yet" state (the attempt script isn't injected,
     * and the teacher can draw a fresh region in author.php).
     *
     * @param array|object $data
     */
    public function process_local_omeroembed_hotspot($data) {
        global $DB;

        $data = (object) $data;
        // See process_local_omeroembed_embed_tracking()'s own comment - same
        // site-wide UNIQUE-on-embedid collision risk, same defensive skip.
        if ($DB->record_exists('local_omeroembed_hotspots', ['embedid' => $data->embedid])) {
            return;
        }
        $newcreatedby = $this->get_mappingid('user', $data->createdby);
        if (!$newcreatedby) {
            return;
        }
        $geometry = \local_omeroembed\hotspot_repository::clean_geometry(json_decode($data->geometry ?? '', true));
        if ($geometry === null) {
            $this->task->log('local_omeroembed: invalid hotspot region for embed ' . $data->embedid .
                ' - not restored, redraw it before use', backup::LOG_WARNING);
            return;
        }
        $data->geometry = json_encode($geometry);
        $data->courseid = $this->task->get_courseid();
        $data->createdby = $newcreatedby;
        $DB->insert_record('local_omeroembed_hotspots', $data);
    }

    /**
     * Process one restored local_omeroembed_hotspot_multi row.
     *
     * Same "backup is untrusted input" validation and log-and-carry-on
     * fallback as process_local_omeroembed_hotspot() above, adapted for an
     * array of regions the same way qtype_omerohotspotmulti's own restore
     * class does: each region is checked individually and only the
     * unusable ones are dropped, so one bad region doesn't cost the
     * teacher every good one. If none survive, the row is skipped - the
     * same "no regions defined yet" state hotspot_multi_repository::exists()
     * already treats an empty set as.
     *
     * @param array|object $data
     */
    public function process_local_omeroembed_hotspot_multi($data) {
        global $DB;

        $data = (object) $data;
        // See process_local_omeroembed_embed_tracking()'s own comment - same
        // site-wide UNIQUE-on-embedid collision risk, same defensive skip.
        if ($DB->record_exists('local_omeroembed_hotspot_multi', ['embedid' => $data->embedid])) {
            return;
        }
        $newcreatedby = $this->get_mappingid('user', $data->createdby);
        if (!$newcreatedby) {
            return;
        }
        $decodedregions = json_decode($data->geometry ?? '', true);
        $cleanregions = [];
        $droppedcount = 0;
        if (is_array($decodedregions)) {
            foreach ($decodedregions as $region) {
                $cleanregion = \local_omeroembed\hotspot_repository::clean_geometry($region);
                if ($cleanregion === null) {
                    $droppedcount++;
                } else {
                    $cleanregions[] = $cleanregion;
                }
            }
        }
        if (!is_array($decodedregions) || $droppedcount > 0) {
            $this->task->log('local_omeroembed: multi-region hotspot for embed ' . $data->embedid . ' kept ' .
                count($cleanregions) . ' valid region(s), dropped ' .
                (is_array($decodedregions) ? $droppedcount : 'unreadable geometry') .
                ' - redraw any missing regions before use', backup::LOG_WARNING);
        }
        if (!$cleanregions) {
            return;
        }
        $data->geometry = json_encode($cleanregions);
        $data->courseid = $this->task->get_courseid();
        $data->createdby = $newcreatedby;
        $DB->insert_record('local_omeroembed_hotspot_multi', $data);
    }

    /**
     * Process one restored local_omeroembed_annotations row.
     *
     * @param array|object $data
     */
    public function process_local_omeroembed_annotation($data) {
        global $DB;

        $data = (object) $data;
        $newuserid = $this->get_mappingid('user', $data->userid);
        if (!$newuserid) {
            return;
        }
        $data->courseid = $this->task->get_courseid();
        $data->userid = $newuserid;
        $DB->insert_record('local_omeroembed_annotations', $data);
    }

    /**
     * Process one restored local_omeroembed_view_samples row.
     *
     * @param array|object $data
     */
    public function process_local_omeroembed_view_sample($data) {
        global $DB;

        $data = (object) $data;
        $newuserid = $this->get_mappingid('user', $data->userid);
        if (!$newuserid) {
            return;
        }
        $data->courseid = $this->task->get_courseid();
        $data->userid = $newuserid;
        $DB->insert_record('local_omeroembed_view_samples', $data);
    }

    /**
     * Process one restored local_omeroembed_hotspot_attempts row.
     *
     * @param array|object $data
     */
    public function process_local_omeroembed_hotspot_attempt($data) {
        global $DB;

        $data = (object) $data;
        $newuserid = $this->get_mappingid('user', $data->userid);
        if (!$newuserid) {
            return;
        }
        $data->courseid = $this->task->get_courseid();
        $data->userid = $newuserid;
        $DB->insert_record('local_omeroembed_hotspot_attempts', $data);
    }

    /**
     * Process one restored local_omeroembed_hotspot_multi_attempts row.
     *
     * @param array|object $data
     */
    public function process_local_omeroembed_hotspot_multi_attempt($data) {
        global $DB;

        $data = (object) $data;
        $newuserid = $this->get_mappingid('user', $data->userid);
        if (!$newuserid) {
            return;
        }
        $data->courseid = $this->task->get_courseid();
        $data->userid = $newuserid;
        $DB->insert_record('local_omeroembed_hotspot_multi_attempts', $data);
    }
}
