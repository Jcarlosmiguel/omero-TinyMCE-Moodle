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
 * Plain $DB wrapper for local_omeroembed_annotations - kept separate from
 * ajax.php so the query logic (in particular, the "a student only ever
 * sees/touches their own rows" scoping) lives in one place, reusable by
 * anything else that needs it later (e.g. a future teacher/admin-only
 * cross-student heatmap view would deliberately bypass list_for_user()
 * below and query the table directly instead, aggregating by embedid
 * without a userid filter - see this plugin's own plan doc).
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class annotations_repository {
    /**
     * @var string[] The fixed set of colours a teacher can choose the
     * active annotation palette from - author.php's per-embed picker (the
     * only place this is configurable since 1.7.0, see that setting's own
     * removal note in settings.php) always picks a subset of (at most 4)
     * these, never an arbitrary hex value. Keeping the *set* fixed and only
     * letting the *selection* vary avoids ever ending up with a colour
     * that's unreadable against the slide or clashes with another selected
     * one.
     */
    const COLOUR_PALETTE = [
        '#e6194B', '#3cb44b', '#4363d8', '#f58231',
        '#911eb4', '#000000', '#ffe119', '#42d4f4',
    ];

    /** @var string[] The site's own out-of-the-box default, before any admin/teacher has chosen otherwise. */
    const DEFAULT_COLOURS = ['#e6194B', '#3cb44b', '#4363d8', '#f58231'];

    /** @var int The maximum number of colours offered on the annotation toolbar at once. */
    const MAX_COLOURS = 4;

    /** @var int Most annotations one user may keep on one embed. */
    const MAX_PER_USER_PER_EMBED = 200;

    /** @var int Most corner points one polygon may have. */
    const MAX_POLYGON_POINTS = 500;

    /** @var int Longest note (characters) an annotation may carry. */
    const MAX_LABEL_LENGTH = 1000;

    /** @var int Largest coordinate or radius (image pixels, either sign) a shape may use. */
    const MAX_COORDINATE = 10000000;

    /** @var string A fixed-screen-size pin, Google Maps style - geometry {x,y}. */
    const TYPE_POINT = 'point';

    /**
     * @var string A real region of the slide, scales with zoom - geometry
     * {x,y,rx,ry,rotation}, x/y/rx/ry in image-pixel units, rotation in
     * radians (0 if never rotated - see js/annotate.js's rotate handle).
     * A circle is simply the rx === ry case (drawn by holding Shift while
     * dragging) rather than its own separate type.
     */
    const TYPE_ELLIPSE = 'ellipse';

    /**
     * @var string Same geometry shape as TYPE_ELLIPSE - {x,y,rx,ry,rotation},
     * rx/ry are half-width/half-height rather than radii, but otherwise
     * identical (drawn/rotated/hit-tested the same way, just with square
     * corners instead of round - see js/annotate.js's isShapeType()). A
     * square is simply the rx === ry case (Shift while dragging), same as
     * a circle is for TYPE_ELLIPSE.
     */
    const TYPE_RECTANGLE = 'rectangle';

    /**
     * @var string A free-form region, for anything an ellipse/rectangle
     * can't represent well - geometry {points: [[x1,y1], [x2,y2], ...]},
     * absolute image-pixel coordinates, at least 3 points. Unlike
     * TYPE_ELLIPSE/TYPE_RECTANGLE's centre+radius shape, there's no
     * rotation field - each point is independently correct under pan/zoom/
     * view rotation once projected (see js/annotate.js's redraw()), and
     * this first pass doesn't support rotating or reshaping a polygon
     * after it's drawn (see this plugin's own plan doc for why that's a
     * deliberate scope line, not an oversight).
     */
    const TYPE_POLYGON = 'polygon';

    /**
     * Parses and validates a comma-separated colour list - as submitted by
     * author.php's own per-embed colour picker, or a re-edit's forwarded
     * annotationcolours param. Anything not actually in COLOUR_PALETTE is
     * silently dropped (never trusted as an arbitrary hex value), and the
     * result is capped at MAX_COLOURS. Falls back to DEFAULT_COLOURS if
     * nothing valid survives, so callers never have to separately handle
     * ending up with an empty list.
     *
     * @param string $raw Comma-separated hex colours, e.g. "#e6194B,#3cb44b".
     * @return string[]
     */
    public static function parse_colours(string $raw): array {
        $colours = array_values(array_intersect(
            array_map('trim', explode(',', $raw)),
            self::COLOUR_PALETTE
        ));
        $colours = array_slice(array_unique($colours), 0, self::MAX_COLOURS);
        return $colours ?: self::DEFAULT_COLOURS;
    }

    /**
     * COLOUR_PALETTE as a hex => human-readable-name map, for building
     * author.php's own colour-swatch checkbox list.
     *
     * @return array<string, string>
     */
    public static function get_colour_choices(): array {
        $choices = [];
        foreach (self::COLOUR_PALETTE as $hex) {
            $key = 'colour_' . strtolower(ltrim($hex, '#'));
            $choices[$hex] = get_string($key, 'local_omeroembed');
        }
        return $choices;
    }

    /**
     * The current user's own annotations for one specific embed placement -
     * never another user's, regardless of who's asking. This is the only
     * read path ajax.php's `list` action uses.
     *
     * @param string $embedid
     * @param int $userid
     * @return array Rows as stdClass, geometry still JSON-encoded (callers
     *               that need it decoded, e.g. ajax.php's JSON response,
     *               decode it themselves - kept as a plain passthrough here
     *               rather than guessing what shape the caller wants).
     */
    public static function list_for_user(string $embedid, int $userid): array {
        global $DB;

        return array_values($DB->get_records('local_omeroembed_annotations', [
            'embedid' => $embedid,
            'userid' => $userid,
        ], 'timecreated ASC'));
    }

    /**
     * How many annotations a user already has on one embed.
     *
     * @param string $embedid
     * @param int $userid
     * @return int
     */
    public static function count_for_user(string $embedid, int $userid): int {
        global $DB;

        return $DB->count_records('local_omeroembed_annotations', ['embedid' => $embedid, 'userid' => $userid]);
    }

    /**
     * Whether a value is a usable coordinate: a finite number inside
     * MAX_COORDINATE. "1e999" is numeric but becomes INF, which
     * json_encode() cannot store.
     *
     * @param mixed $value
     * @return bool
     */
    public static function is_coordinate($value): bool {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            return false;
        }
        $number = (float) $value;
        return is_finite($number) && abs($number) <= self::MAX_COORDINATE;
    }

    /**
     * Checks a shape that did not come through ajax.php (a row read from a
     * backup file) against the same rules, returning it in stored form.
     *
     * @param string $type
     * @param mixed $geometry Decoded JSON.
     * @return array|null Null if the shape is not one this plugin could have stored.
     */
    public static function clean_geometry(string $type, $geometry): ?array {
        if (!is_array($geometry)) {
            return null;
        }
        if ($type === self::TYPE_POLYGON) {
            $points = $geometry['points'] ?? null;
            if (!is_array($points) || count($points) < 3 || count($points) > self::MAX_POLYGON_POINTS) {
                return null;
            }
            $clean = [];
            foreach ($points as $point) {
                if (
                    !is_array($point) || count($point) !== 2
                        || !self::is_coordinate($point[0] ?? null) || !self::is_coordinate($point[1] ?? null)
                ) {
                    return null;
                }
                $clean[] = [(float) $point[0], (float) $point[1]];
            }
            return ['points' => $clean];
        }
        if ($type === self::TYPE_POINT) {
            $keys = ['x', 'y'];
        } else if ($type === self::TYPE_ELLIPSE || $type === self::TYPE_RECTANGLE) {
            $keys = ['x', 'y', 'rx', 'ry', 'rotation'];
            $geometry['rotation'] = $geometry['rotation'] ?? 0;
        } else {
            return null;
        }
        $clean = [];
        foreach ($keys as $key) {
            if (!self::is_coordinate($geometry[$key] ?? null)) {
                return null;
            }
            $clean[$key] = (float) $geometry[$key];
        }
        if (isset($clean['rx']) && ($clean['rx'] <= 0 || $clean['ry'] <= 0)) {
            return null;
        }
        return $clean;
    }

    /**
     * Creates a new annotation row.
     *
     * @param int $courseid
     * @param int $userid
     * @param string $embedid
     * @param string $type
     * @param array $geometry Shape-specific coordinates, e.g. ['x' => .., 'y' => ..]
     *                        for TYPE_POINT - in real OMERO image-pixel coordinates.
     * @param string $colour Hex string, e.g. '#ff0000'.
     * @param string $label Optional short note shown when the annotation is clicked - '' for none.
     * @return \stdClass The newly-created row, geometry re-decoded back to an array
     *                   for the caller's convenience (ajax.php echoes it straight
     *                   back as part of its JSON response).
     */
    public static function create(
        int $courseid,
        int $userid,
        string $embedid,
        string $type,
        array $geometry,
        string $colour,
        string $label = ''
    ): \stdClass {
        global $DB;

        // Enforced here as well as in ajax.php, so no future caller can
        // store a shape that cannot be read back or that has no size limit.
        $encoded = json_encode($geometry);
        $pointcount = isset($geometry['points']) && is_array($geometry['points']) ? count($geometry['points']) : 0;
        if (
            $encoded === false || $pointcount > self::MAX_POLYGON_POINTS
                || \core_text::strlen($label) > self::MAX_LABEL_LENGTH
        ) {
            throw new \moodle_exception('annotationtoolarge', 'local_omeroembed');
        }
        if (self::count_for_user($embedid, $userid) >= self::MAX_PER_USER_PER_EMBED) {
            throw new \moodle_exception('annotationlimitreached', 'local_omeroembed', '', self::MAX_PER_USER_PER_EMBED);
        }

        $now = time();
        $record = (object) [
            'courseid' => $courseid,
            'userid' => $userid,
            'embedid' => $embedid,
            'type' => $type,
            'geometry' => $encoded,
            'colour' => $colour,
            'label' => $label,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $record->id = $DB->insert_record('local_omeroembed_annotations', $record);
        $record->geometry = $geometry;
        return $record;
    }

    /**
     * Updates just the rotation of an existing ellipse/rectangle (the only
     * thing the rotate handle can change so far) - but only if it actually
     * belongs to $userid, same ownership check as delete_owned().
     *
     * @param int $id
     * @param int $userid
     * @param float $rotation Radians.
     * @return \stdClass|null The updated row (geometry decoded back to an
     *                        array), or null if it doesn't exist/isn't owned.
     */
    public static function update_rotation(int $id, int $userid, float $rotation): ?\stdClass {
        global $DB;

        $record = $DB->get_record('local_omeroembed_annotations', ['id' => $id, 'userid' => $userid]);
        if (!$record) {
            return null;
        }

        $geometry = json_decode($record->geometry, true);
        // A point or polygon has no rotation, and a non-finite one cannot be
        // encoded: either way the stored shape is left exactly as it was.
        if (!is_array($geometry) || !array_key_exists('rotation', $geometry) || !is_finite($rotation)) {
            return null;
        }
        $geometry['rotation'] = $rotation;
        $record->geometry = json_encode($geometry);
        $record->timemodified = time();
        $DB->update_record('local_omeroembed_annotations', $record);

        $record->geometry = $geometry;
        return $record;
    }

    /**
     * Deletes an annotation, but only if it actually belongs to $userid -
     * defense in depth beyond ajax.php's own capability check, so a bug
     * there (or a future code path that forgets it) still can't let one
     * student delete another's annotation.
     *
     * @param int $id
     * @param int $userid
     * @return bool True if a row was actually deleted.
     */
    public static function delete_owned(int $id, int $userid): bool {
        global $DB;

        $record = $DB->get_record('local_omeroembed_annotations', ['id' => $id, 'userid' => $userid]);
        if (!$record) {
            return false;
        }
        $DB->delete_records('local_omeroembed_annotations', ['id' => $id]);
        return true;
    }
}
