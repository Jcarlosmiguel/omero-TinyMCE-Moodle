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
 * The limits and checks added by the December 2026 security audit: who
 * counts as a member of a course, what a stored heatmap address may
 * contain, and what a viewport sample or an annotation may carry.
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_omeroembed\course_access
 * @covers     \local_omeroembed\tracking_repository
 * @covers     \local_omeroembed\annotations_repository
 * @covers     \local_omeroembed\heatmap_frame_repository
 * @covers     \local_omeroembed\hotspot_repository::record_attempt
 */
final class audit_hardening_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Enrolled users and managers are members; guests and signed-in
     * visitors are not, unless the administrator allows them.
     */
    public function test_course_membership(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \context_course::instance($course->id);
        $student = $generator->create_and_enrol($course, 'student');
        $suspended = $generator->create_user();
        $generator->enrol_user($suspended->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $visitor = $generator->create_user();

        $this->setUser($student);
        $this->assertTrue(course_access::is_member($context));
        $this->setAdminUser();
        $this->assertTrue(course_access::is_member($context));
        $this->setUser($suspended);
        $this->assertFalse(course_access::is_member($context));
        $this->setUser($visitor);
        $this->assertFalse(course_access::is_member($context));
        $this->setGuestUser();
        $this->assertFalse(course_access::is_member($context));
        $this->setUser(null);
        $this->assertFalse(course_access::is_member($context));

        $this->setGuestUser();
        try {
            course_access::require_member($context);
            $this->fail('A guest was let through.');
        } catch (\moodle_exception $e) {
            $this->assertSame('notcoursemember', $e->errorcode);
        }

        set_config('allowguests', 1, 'local_omeroembed');
        $this->assertTrue(course_access::is_member($context));
        $this->setUser($visitor);
        $this->assertTrue(course_access::is_member($context));
    }

    /**
     * A heatmap address is rebuilt from its own parts, for its own course,
     * and anything else is refused or dropped.
     */
    public function test_canonical_sourceurl(): void {
        global $CFG;
        $base = $CFG->wwwroot . '/local/omeroembed/proxy.php';

        $this->assertSame(
            "$base/5/oral_biology?images=12&dataset=3&browsable=1",
            tracking_repository::canonical_sourceurl("$base/5/oral_biology?images=12&dataset=3&browsable=1", 5)
        );
        // Extra parameters are dropped, including the ones proxy.php treats as modes.
        $this->assertSame(
            "$base/5/7?images=12%2C13",
            tracking_repository::canonical_sourceurl("$base/5/7?images=12,13&authoring=1&path=/api/v0/&x=<script>", 5)
        );
        // Another course, another site, another script, no slide at all.
        $this->assertNull(tracking_repository::canonical_sourceurl("$base/6/7?images=12", 5));
        $offsite = 'https://example.org/local/omeroembed/proxy.php/5/7?images=1';
        $this->assertNull(tracking_repository::canonical_sourceurl($offsite, 5));
        $this->assertNull(tracking_repository::canonical_sourceurl("{$base}x/5/7?images=12", 5));
        $this->assertNull(tracking_repository::canonical_sourceurl("$base/5/7/../../../admin?images=12", 5));
        $this->assertNull(tracking_repository::canonical_sourceurl("$base/5/7", 5));
        $this->assertNull(tracking_repository::canonical_sourceurl("$base/5/7?images=abc", 5));
        $this->assertNull(tracking_repository::canonical_sourceurl('javascript:alert(1)', 5));
    }

    /**
     * An address stored while the site had another address is rebuilt for
     * the present one, with the same checks as any other.
     */
    public function test_stored_sourceurl_follows_the_site_address(): void {
        global $CFG;
        $base = $CFG->wwwroot . '/local/omeroembed/proxy.php';

        $old = 'http://old.example.org/moodle/local/omeroembed/proxy.php';
        $this->assertSame("$base/5/7?images=12", tracking_repository::stored_sourceurl("$old/5/7?images=12&x=1", 5));
        $this->assertSame("$base/5/7?images=12", tracking_repository::stored_sourceurl("$base/5/7?images=12", 5));
        // Still for its own course only, and still a viewer address.
        $this->assertNull(tracking_repository::stored_sourceurl("$old/6/7?images=12", 5));
        $inquery = 'https://example.org/?u=/local/omeroembed/proxy.php/5/7?images=12';
        $this->assertNull(tracking_repository::stored_sourceurl($inquery, 5));
        $this->assertNull(tracking_repository::stored_sourceurl('https://example.org/elsewhere', 5));
        $this->assertNull(tracking_repository::stored_sourceurl('', 5));
    }

    /**
     * Samples must be finite, in range, for an embed set up in that
     * course, and not arrive faster than the tracker sends them.
     */
    public function test_sample_checks(): void {
        $this->assertTrue(tracking_repository::is_valid_sample(1200.5, -30, 40));
        $this->assertFalse(tracking_repository::is_valid_sample(INF, 1, 40));
        $this->assertFalse(tracking_repository::is_valid_sample(1, NAN, 40));
        $this->assertFalse(tracking_repository::is_valid_sample(tracking_repository::MAX_COORDINATE + 1, 1, 40));
        $this->assertFalse(tracking_repository::is_valid_sample(1, 1, 0));
        $this->assertFalse(tracking_repository::is_valid_sample(1, 1, INF));

        $courseid = (int) $this->getDataGenerator()->create_course()->id;
        $embedid = \core\uuid::generate();
        $this->assertFalse(tracking_repository::belongs_to_course($embedid, $courseid));
        tracking_repository::set_settings($courseid, $embedid, true, 45, '/local/omeroembed/proxy.php/1/1');
        $this->assertTrue(tracking_repository::belongs_to_course($embedid, $courseid));
        $this->assertFalse(tracking_repository::belongs_to_course($embedid, $courseid + 1));

        $this->assertFalse(tracking_repository::sampled_recently($embedid, 2));
        tracking_repository::record_sample($courseid, $embedid, 2, 1, 1, 50);
        $this->assertTrue(tracking_repository::sampled_recently($embedid, 2));
        $this->assertFalse(tracking_repository::sampled_recently($embedid, 3));
    }

    /**
     * Annotations have a size, a count, and only finite numbers; a bad
     * rotation leaves the stored shape untouched.
     */
    public function test_annotation_limits(): void {
        global $DB;
        $courseid = (int) $this->getDataGenerator()->create_course()->id;
        $embedid = \core\uuid::generate();

        $this->assertTrue(annotations_repository::is_coordinate('12.5'));
        $this->assertTrue(annotations_repository::is_coordinate(-3));
        $this->assertFalse(annotations_repository::is_coordinate('1e999'));
        $this->assertFalse(annotations_repository::is_coordinate('abc'));
        $this->assertFalse(annotations_repository::is_coordinate(null));
        $this->assertFalse(annotations_repository::is_coordinate([1]));

        $ellipse = ['x' => 1, 'y' => 1, 'rx' => 5, 'ry' => 5, 'rotation' => 0];
        $record = annotations_repository::create($courseid, 2, $embedid, 'ellipse', $ellipse, '#e6194B');
        $this->assertNull(annotations_repository::update_rotation($record->id, 2, INF));
        $this->assertNull(annotations_repository::update_rotation($record->id, 2, NAN));
        $stored = json_decode($DB->get_field('local_omeroembed_annotations', 'geometry', ['id' => $record->id]), true);
        $this->assertEquals($ellipse, $stored);
        $this->assertNotNull(annotations_repository::update_rotation($record->id, 2, 0.5));

        $point = annotations_repository::create($courseid, 2, $embedid, 'point', ['x' => 1, 'y' => 1], '#e6194B');
        $this->assertNull(annotations_repository::update_rotation($point->id, 2, 0.5));

        $toomany = array_fill(0, annotations_repository::MAX_POLYGON_POINTS + 1, [1.0, 2.0]);
        foreach (
            [
                ['polygon', ['points' => $toomany], ''],
                ['point', ['x' => INF, 'y' => 1], ''],
                ['point', ['x' => 1, 'y' => 1], str_repeat('a', annotations_repository::MAX_LABEL_LENGTH + 1)],
            ] as [$type, $geometry, $label]
        ) {
            try {
                annotations_repository::create($courseid, 2, $embedid, $type, $geometry, '#e6194B', $label);
                $this->fail('An oversized or non-finite annotation was stored.');
            } catch (\moodle_exception $e) {
                $this->assertSame('annotationtoolarge', $e->errorcode);
            }
        }

        $other = \core\uuid::generate();
        for ($i = 0; $i < annotations_repository::MAX_PER_USER_PER_EMBED; $i++) {
            annotations_repository::create($courseid, 2, $other, 'point', ['x' => $i, 'y' => 1], '#e6194B');
        }
        try {
            annotations_repository::create($courseid, 2, $other, 'point', ['x' => 1, 'y' => 1], '#e6194B');
            $this->fail('The per-user limit was not applied.');
        } catch (\moodle_exception $e) {
            $this->assertSame('annotationlimitreached', $e->errorcode);
        }
        // Another user is unaffected.
        annotations_repository::create($courseid, 3, $other, 'point', ['x' => 1, 'y' => 1], '#e6194B');
    }

    /**
     * Hotspot attempts stop being logged after the per-user limit.
     */
    public function test_attempt_log_is_capped(): void {
        global $DB;
        $courseid = (int) $this->getDataGenerator()->create_course()->id;
        $embedid = \core\uuid::generate();
        for ($i = 0; $i < hotspot_repository::MAX_ATTEMPTS_PER_USER + 5; $i++) {
            hotspot_repository::record_attempt($courseid, $embedid, 2, 1, 1, false);
        }
        $this->assertSame(
            hotspot_repository::MAX_ATTEMPTS_PER_USER,
            $DB->count_records('local_omeroembed_hotspot_attempts', ['embedid' => $embedid])
        );
    }

    /**
     * Heatmap data is read and deleted for its own course only, even when
     * the embed's tracking row no longer exists, and frames are capped.
     */
    public function test_heatmap_data_is_scoped_to_its_course(): void {
        global $DB;
        $courseid = (int) $this->getDataGenerator()->create_course()->id;
        $othercourseid = (int) $this->getDataGenerator()->create_course()->id;
        $embedid = \core\uuid::generate();
        tracking_repository::set_settings($courseid, $embedid, true, 45, '');
        tracking_repository::record_sample($courseid, $embedid, 2, 1, 1, 50);
        heatmap_frame_repository::store_frame($courseid, $embedid, 'GIF89a-frame');
        // What the nightly cleanup leaves behind for an embed no longer in any content.
        $DB->delete_records('local_omeroembed_embed_tracking', ['embedid' => $embedid]);

        $this->assertCount(1, tracking_repository::get_samples($embedid, $courseid));
        $this->assertCount(0, tracking_repository::get_samples($embedid, $othercourseid));
        $this->assertCount(0, tracking_repository::get_all_samples_for_export($embedid, $othercourseid));
        $this->assertSame(0, tracking_repository::count_samples($embedid, $othercourseid));
        $this->assertCount(0, heatmap_frame_repository::get_frames_for_embed($embedid, $othercourseid));
        $this->assertSame(0, heatmap_frame_repository::count_frames_for_embed($embedid, $othercourseid));
        $this->assertSame(0, tracking_repository::delete_samples($embedid, $othercourseid));
        $this->assertSame(1, tracking_repository::count_samples($embedid, $courseid));
        $this->assertSame(['GIF89a-frame'], heatmap_frame_repository::get_frames_for_embed($embedid, $courseid));

        // Something that is not a GIF is never handed to the video encoder.
        $DB->insert_record('local_omeroembed_heatmap_frames', (object) [
            'courseid' => $courseid, 'embedid' => $embedid, 'framedata' => base64_encode('not a gif'), 'timecreated' => time(),
        ]);
        $this->assertCount(1, heatmap_frame_repository::get_frames_for_embed($embedid, $courseid));

        $capped = \core\uuid::generate();
        for ($i = 0; $i < heatmap_frame_repository::MAX_FRAMES_PER_EMBED + 3; $i++) {
            heatmap_frame_repository::store_frame($courseid, $capped, 'GIF89a' . $i);
        }
        $this->assertSame(
            heatmap_frame_repository::MAX_FRAMES_PER_EMBED,
            heatmap_frame_repository::count_frames_for_embed($capped)
        );
    }

    /**
     * Shapes read from a backup file are held to the same rules as new ones.
     */
    public function test_annotation_geometry_from_a_backup(): void {
        $this->assertSame(['x' => 1.0, 'y' => 2.0], annotations_repository::clean_geometry('point', ['x' => 1, 'y' => '2']));
        $this->assertSame(
            ['x' => 1.0, 'y' => 2.0, 'rx' => 3.0, 'ry' => 4.0, 'rotation' => 0.0],
            annotations_repository::clean_geometry('ellipse', ['x' => 1, 'y' => 2, 'rx' => 3, 'ry' => 4])
        );
        $this->assertSame(
            ['points' => [[1.0, 1.0], [2.0, 2.0], [3.0, 1.0]]],
            annotations_repository::clean_geometry('polygon', ['points' => [[1, 1], [2, 2], [3, 1]]])
        );
        $this->assertNull(annotations_repository::clean_geometry('script', ['x' => 1, 'y' => 2]));
        $this->assertNull(annotations_repository::clean_geometry('point', ['x' => '1e999', 'y' => 2]));
        $this->assertNull(annotations_repository::clean_geometry('rectangle', ['x' => 1, 'y' => 2, 'rx' => 0, 'ry' => 4]));
        $this->assertNull(annotations_repository::clean_geometry('polygon', ['points' => [[1, 1], [2, 2]]]));
        $this->assertNull(annotations_repository::clean_geometry('polygon', ['points' => [[1, 1], [2, 2], 'x']]));
        $this->assertNull(annotations_repository::clean_geometry('point', null));
    }
}
