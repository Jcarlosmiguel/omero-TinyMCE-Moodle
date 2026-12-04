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
 * Plain $DB wrapper for the teacher heatmap feature's two tables -
 * local_omeroembed_embed_tracking (a teacher's on/off + gather-window
 * setting for one embed placement) and local_omeroembed_view_samples (the
 * actual periodic viewport samples that setting produces). Kept separate
 * from annotations_repository since these are a genuinely different
 * feature with a different capability (local/omeroembed:viewheatmap, not
 * :annotate) - see db/access.php.
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tracking_repository {
    /** @var int Default gather window offered on a never-configured embed - a single class session. */
    const DEFAULT_GATHERMINUTES = 60;

    /** @var int Hard cap on how many samples heatmap.php ever renders/fetches in one go. */
    const MAX_SAMPLES = 5000;

    /** @var int Largest x or y (image pixels, either sign) a sample may carry. */
    const MAX_COORDINATE = 10000000;

    /** @var int Largest zoom percentage a sample may carry. */
    const MAX_ZOOMPERCENT = 100000;

    /** @var int Seconds that must pass between two samples from one user for one embed. */
    const MIN_SAMPLE_INTERVAL = 2;

    /** @var int Longest gather window a teacher can set, in minutes (30 days). */
    const MAX_GATHERMINUTES = 43200;

    /**
     * Confirms $embedid actually belongs to $courseid before any caller
     * proceeds to read/write/delete its tracking data.
     *
     * SECURITY: heatmap.php/export.php/video.php/proxy.php's heatmap mode
     * all require_capability() the *declared* $courseid, then every actual
     * data operation below looks records up by $embedid alone - without
     * this check, anyone holding local/omeroembed:viewheatmap in ANY
     * course (their own) could view, export, or delete another course's
     * gathered student viewport/behavioural data by supplying that
     * course's embedid alongside their own courseid. Confirmed exploitable
     * before this fix, found during a security audit ahead of Marketplace
     * submission.
     *
     * A never-before-seen embedid (no row yet) passes silently - nothing
     * exists yet to protect, matching heatmap.php's own existing
     * first-visit bootstrap semantics (see that file's $sourceurlparam
     * handling, itself sesskey + same-site-prefix gated already).
     *
     * @param string $embedid
     * @param int $courseid
     * @throws \moodle_exception if a tracking row exists for this embedid
     *                            under a *different* courseid.
     */
    public static function verify_course(string $embedid, int $courseid): void {
        global $DB;

        $record = $DB->get_record('local_omeroembed_embed_tracking', ['embedid' => $embedid], 'courseid');
        if ($record && (int) $record->courseid !== $courseid) {
            throw new \moodle_exception('embedcoursemismatch', 'local_omeroembed');
        }
    }

    /**
     * The current tracking configuration for one embed placement - the
     * defaults below (not a DB row at all) if a teacher has never touched
     * the tracking panel for it.
     *
     * @param string $embedid
     * @return array {enabled: bool, gatherminutes: int, trackinguntil: int|null, sourceurl: string}
     */
    public static function get_settings(string $embedid): array {
        global $DB;

        $record = $DB->get_record('local_omeroembed_embed_tracking', ['embedid' => $embedid]);
        if (!$record) {
            return [
                'enabled' => false,
                'gatherminutes' => self::DEFAULT_GATHERMINUTES,
                'trackinguntil' => null,
                'sourceurl' => '',
            ];
        }

        $gatherminutes = self::DEFAULT_GATHERMINUTES;
        if ($record->trackinguntil) {
            // The gatherminutes value itself isn't stored (only its consequence,
            // trackinguntil, is) - reconstructed here purely so the
            // tracking panel can show teachers roughly what they last
            // entered rather than always resetting the input back to the
            // default. Rounded, not exact, since it's derived from
            // timemodified rather than a stored value.
            $gatherminutes = max(1, (int) round(($record->trackinguntil - $record->timemodified) / MINSECS));
        }

        return [
            'enabled' => (bool) $record->enabled,
            'gatherminutes' => $gatherminutes,
            'trackinguntil' => $record->trackinguntil ? (int) $record->trackinguntil : null,
            'sourceurl' => (string) $record->sourceurl,
        ];
    }

    /**
     * Upserts a teacher's tracking configuration for one embed placement.
     * Every save recomputes trackinguntil fresh from "now" whenever
     * $enabled is true - so changing gatherminutes, or simply re-saving
     * while already enabled, always restarts the gather window from the
     * current moment rather than trying to reason about a partially-elapsed
     * one.
     *
     * @param int $courseid
     * @param string $embedid
     * @param bool $enabled
     * @param int $gatherminutes Must be >= 1 - caller (heatmap.php) validates this.
     * @param string $sourceurl config.baseProxyUrl (see author.js) - the
     *                          same base proxy.php URL the real embed's own
     *                          iframe src is built from. heatmap.php needs
     *                          this to build its own iframe, since nothing
     *                          else records which OMERO subject/image an
     *                          embedid points to - see this table's own
     *                          COMMENT in db/install.xml.
     * @return \stdClass The upserted row.
     */
    public static function set_settings(
        int $courseid,
        string $embedid,
        bool $enabled,
        int $gatherminutes,
        string $sourceurl
    ): \stdClass {
        global $DB;

        $now = time();
        $record = $DB->get_record('local_omeroembed_embed_tracking', ['embedid' => $embedid]);

        if (!$record) {
            $record = (object) [
                'courseid' => $courseid,
                'embedid' => $embedid,
                'enabled' => $enabled ? 1 : 0,
                'trackinguntil' => $enabled ? ($now + $gatherminutes * MINSECS) : null,
                'sourceurl' => $sourceurl,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $record->id = $DB->insert_record('local_omeroembed_embed_tracking', $record);
            return $record;
        }

        $record->enabled = $enabled ? 1 : 0;
        $record->trackinguntil = $enabled ? ($now + $gatherminutes * MINSECS) : $record->trackinguntil;
        // Only overwritten with a non-empty value - a re-save from a page
        // that, for whatever reason, didn't have config.baseProxyUrl handy
        // shouldn't blank out a previously-recorded one.
        if ($sourceurl !== '') {
            $record->sourceurl = $sourceurl;
        }
        $record->timemodified = $now;
        $DB->update_record('local_omeroembed_embed_tracking', $record);
        return $record;
    }

    /**
     * How many samples exist for one embed placement, without touching
     * them - used by heatmap.php to decide whether the download/delete
     * buttons should be enabled at all (confirmed with the user: an embed
     * that's stopped tracking but never actually gathered anything
     * shouldn't offer to download or delete nothing).
     *
     * @param string $embedid
     * @param int|null $courseid Also require the rows to belong to this course - see for_course().
     * @return int
     */
    public static function count_samples(string $embedid, ?int $courseid = null): int {
        global $DB;

        return $DB->count_records('local_omeroembed_view_samples', self::for_course($embedid, $courseid));
    }

    /**
     * Deletes all gathered samples for one embed placement and turns
     * tracking off for it (confirmed with the user - otherwise a forgotten
     * still-enabled embed would quietly start gathering fresh data again
     * right after being cleared). A single atomic action from the caller's
     * point of view - see heatmap.php's delete form, the only caller.
     *
     * @param string $embedid
     * @param int|null $courseid Also require the rows to belong to this course - see for_course().
     * @return int The number of sample rows deleted.
     */
    public static function delete_samples(string $embedid, ?int $courseid = null): int {
        global $DB;

        $count = $DB->count_records('local_omeroembed_view_samples', self::for_course($embedid, $courseid));
        $DB->delete_records('local_omeroembed_view_samples', self::for_course($embedid, $courseid));
        $DB->set_field('local_omeroembed_embed_tracking', 'enabled', 0, self::for_course($embedid, $courseid));
        return $count;
    }

    /**
     * Deletes all gathered samples for one embed placement and starts a
     * fresh gather window of the same length - "start again" in one step,
     * for a teacher who wants a clean heatmap for the next group without
     * stopping, deleting and starting by hand. Deliberately a separate
     * action from delete_samples(), which still turns tracking off: that
     * one is for finishing with an embed, and must not leave it gathering.
     * Only meaningful while tracking is active - the caller checks.
     *
     * @param int $courseid
     * @param string $embedid
     * @return array{deleted: int, gatherminutes: int}
     */
    public static function clear_and_restart(int $courseid, string $embedid): array {
        global $DB;

        $settings = self::get_settings($embedid);
        $count = $DB->count_records('local_omeroembed_view_samples', self::for_course($embedid, $courseid));
        $DB->delete_records('local_omeroembed_view_samples', self::for_course($embedid, $courseid));
        self::set_settings($courseid, $embedid, true, $settings['gatherminutes'], '');
        return ['deleted' => $count, 'gatherminutes' => $settings['gatherminutes']];
    }

    /**
     * All gathered samples for one embed placement, for export.php's CSV
     * download - deliberately uncapped, unlike get_samples() below (which
     * exists specifically to bound the heatmap *render*, not to be a
     * complete record). Ordered by userid then timecreated so export.php
     * can group consecutive rows into one "Student N" per userid in a
     * single pass.
     *
     * @param string $embedid
     * @param int|null $courseid Also require the rows to belong to this course - see for_course().
     * @return array Rows as stdClass (userid, x, y, zoompercent, timecreated).
     */
    public static function get_all_samples_for_export(string $embedid, ?int $courseid = null): array {
        global $DB;

        return array_values($DB->get_records(
            'local_omeroembed_view_samples',
            self::for_course($embedid, $courseid),
            'userid ASC, timecreated ASC',
            'id, userid, x, y, zoompercent, timecreated'
        ));
    }

    /**
     * Site-wide retention purge - deletes any view_samples row older than
     * $cutoff, regardless of embedid. Called by
     * \local_omeroembed\task\purge_view_samples on whatever schedule
     * db/tasks.php registers (admin-editable via Site administration >
     * Server > Scheduled tasks) - this is the backstop that keeps the
     * table bounded even if a teacher never manually deletes anything.
     *
     * @param int $cutoff Unix timestamp - rows older than this are deleted.
     * @return int The number of rows deleted.
     */
    public static function purge_older_than(int $cutoff): int {
        global $DB;

        $count = $DB->count_records_select('local_omeroembed_view_samples', 'timecreated < :cutoff', ['cutoff' => $cutoff]);
        $DB->delete_records_select('local_omeroembed_view_samples', 'timecreated < :cutoff', ['cutoff' => $cutoff]);
        return $count;
    }

    /**
     * Whether samples should currently be recorded for this embed placement -
     * the single source of truth checked both by proxy.php (to decide
     * whether to inject js/track.js at all) and ajax.php's action=sample
     * (re-checked server-side, never trusting that the client only calls
     * this because proxy.php injected the tracker - same "never trust the
     * client" posture the rest of this plugin already uses).
     *
     * @param string $embedid
     * @return bool
     */
    public static function is_active(string $embedid): bool {
        global $DB;

        $record = $DB->get_record('local_omeroembed_embed_tracking', ['embedid' => $embedid]);
        if (!$record || !$record->enabled || !$record->trackinguntil) {
            return false;
        }
        return $record->trackinguntil > time();
    }

    /**
     * The conditions that select one embed's rows - and, when a course is
     * given, only the ones recorded for that course.
     *
     * SECURITY: every page that reads or deletes heatmap data now passes
     * its course. verify_course() alone was not enough: it deliberately
     * lets through an embed with no tracking row, and the nightly cleanup
     * removes that row for an embed that is no longer in any content while
     * its samples and frames stay until the retention period ends. In
     * that window, anyone who could view heatmaps in any course could
     * read them by supplying the embed's id. Found by the December 2026
     * audit.
     *
     * @param string $embedid
     * @param int|null $courseid
     * @return array
     */
    public static function for_course(string $embedid, ?int $courseid): array {
        $conditions = ['embedid' => $embedid];
        if ($courseid !== null) {
            $conditions['courseid'] = $courseid;
        }
        return $conditions;
    }

    /**
     * Rebuilds the address of an embed's viewer from one supplied in a
     * request, keeping only what a genuine one contains: this site's own
     * proxy.php, the course it is being stored for, a connection name, and
     * the images / dataset / browsable choices. Anything else - another
     * site, another course, extra parameters - is dropped or refused.
     *
     * SECURITY: heatmap.php stores this value and later uses it as the
     * source of an iframe. Checking only that it started with the right
     * prefix (the rule before the December 2026 audit) let extra
     * parameters and another course's id through.
     *
     * @param string $url
     * @param int $courseid
     * @return string|null The rebuilt address, or null if $url is not one.
     */
    public static function canonical_sourceurl(string $url, int $courseid): ?string {
        $prefix = (new \moodle_url('/local/omeroembed/proxy.php'))->out(false) . '/';
        if (!str_starts_with($url, $prefix)) {
            return null;
        }
        $rest = substr($url, strlen($prefix));
        if (!preg_match('#^(\d+)/([A-Za-z0-9_-]+)(?:\?(.*))?$#s', $rest, $m) || (int) $m[1] !== $courseid) {
            return null;
        }
        $query = [];
        parse_str(str_replace('&amp;', '&', $m[3] ?? ''), $query);
        $params = [];
        $images = clean_param((string) ($query['images'] ?? ''), PARAM_SEQUENCE);
        if ($images !== '') {
            $params['images'] = $images;
        }
        $dataset = clean_param((string) ($query['dataset'] ?? ''), PARAM_INT);
        if ($dataset > 0) {
            $params['dataset'] = $dataset;
        }
        if (!$params) {
            return null;
        }
        if (!empty($query['browsable'])) {
            $params['browsable'] = 1;
        }
        return $prefix . $courseid . '/' . $m[2] . '?' . http_build_query($params, '', '&');
    }

    /**
     * The viewer address to use for an address that is already stored.
     *
     * A stored address begins with the address the site had when it was
     * saved. After the site moves (http to https, a new domain, a restore
     * onto another host) that beginning no longer matches, and using the
     * stored value as it stands points the heatmap viewer at the old
     * address, where it cannot load. Only the part after proxy.php/ is
     * kept, and the address is rebuilt for this site by
     * canonical_sourceurl(), with all of its checks.
     *
     * @param string $stored
     * @param int $courseid
     * @return string|null The rebuilt address, or null if $stored is not one.
     */
    public static function stored_sourceurl(string $stored, int $courseid): ?string {
        $marker = '/local/omeroembed/proxy.php/';
        $pos = strpos($stored, $marker);
        $query = strpos($stored, '?');
        if ($pos === false || ($query !== false && $query < $pos)) {
            return null;
        }
        $prefix = (new \moodle_url('/local/omeroembed/proxy.php'))->out(false) . '/';
        return self::canonical_sourceurl($prefix . substr($stored, $pos + strlen($marker)), $courseid);
    }

    /**
     * Whether a tracking row exists for this embed in this course. Unlike
     * verify_course(), an embed nobody has set up yet does not pass: there
     * is nothing to record a sample against.
     *
     * @param string $embedid
     * @param int $courseid
     * @return bool
     */
    public static function belongs_to_course(string $embedid, int $courseid): bool {
        global $DB;

        return $DB->record_exists('local_omeroembed_embed_tracking', ['embedid' => $embedid, 'courseid' => $courseid]);
    }

    /**
     * Whether a viewport sample's numbers are usable: finite, and inside
     * the range any real slide and zoom level could produce.
     *
     * @param float $x
     * @param float $y
     * @param float $zoompercent
     * @return bool
     */
    public static function is_valid_sample(float $x, float $y, float $zoompercent): bool {
        foreach ([$x, $y] as $value) {
            if (!is_finite($value) || abs($value) > self::MAX_COORDINATE) {
                return false;
            }
        }
        return is_finite($zoompercent) && $zoompercent > 0 && $zoompercent <= self::MAX_ZOOMPERCENT;
    }

    /**
     * Whether this user already has a sample for this embed within the
     * last MIN_SAMPLE_INTERVAL seconds.
     *
     * @param string $embedid
     * @param int $userid
     * @return bool
     */
    public static function sampled_recently(string $embedid, int $userid): bool {
        global $DB;

        return $DB->record_exists_select(
            'local_omeroembed_view_samples',
            'embedid = :embedid AND userid = :userid AND timecreated > :since',
            ['embedid' => $embedid, 'userid' => $userid, 'since' => time() - self::MIN_SAMPLE_INTERVAL]
        );
    }

    /**
     * Records one viewport sample, but only if tracking is actually active
     * for this embed right now - see is_active()'s own comment for why
     * this is re-checked here rather than trusted from the caller.
     *
     * @param int $courseid
     * @param string $embedid
     * @param int $userid
     * @param float $x Image-pixel x of the viewport centre.
     * @param float $y Image-pixel y of the viewport centre.
     * @param float $zoompercent
     * @return bool True if a sample was actually recorded.
     */
    public static function record_sample(
        int $courseid,
        string $embedid,
        int $userid,
        float $x,
        float $y,
        float $zoompercent
    ): bool {
        global $DB;

        if (!self::is_active($embedid)) {
            return false;
        }

        $DB->insert_record('local_omeroembed_view_samples', (object) [
            'courseid' => $courseid,
            'embedid' => $embedid,
            'userid' => $userid,
            'x' => $x,
            'y' => $y,
            'zoompercent' => $zoompercent,
            'timecreated' => time(),
        ]);
        return true;
    }

    /**
     * The most recent samples gathered for one embed placement, for
     * heatmap.php's density render - capped at MAX_SAMPLES rather than
     * returning an unbounded, potentially huge result set.
     *
     * @param string $embedid
     * @param int|null $courseid Also require the rows to belong to this course - see for_course().
     * @return array Rows as stdClass (id, x, y, zoompercent, timecreated).
     */
    public static function get_samples(string $embedid, ?int $courseid = null): array {
        global $DB;

        return array_values($DB->get_records(
            'local_omeroembed_view_samples',
            self::for_course($embedid, $courseid),
            'timecreated DESC',
            'id, x, y, zoompercent, timecreated',
            0,
            self::MAX_SAMPLES
        ));
    }
}
