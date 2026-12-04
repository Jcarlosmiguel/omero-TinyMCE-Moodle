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
 * The two ways of clearing a heatmap's gathered data must keep behaving
 * differently: "Delete gathered data" finishes with an embed and leaves
 * tracking off, "Clear data and restart" keeps it recording.
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_omeroembed\tracking_repository::clear_and_restart
 * @covers     \local_omeroembed\tracking_repository::delete_samples
 */
final class tracking_restart_test extends \advanced_testcase {
    /** @var string */
    private $embedid;

    /** @var int */
    private $courseid;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->embedid = \core\uuid::generate();
        $this->courseid = (int) $this->getDataGenerator()->create_course()->id;
        tracking_repository::set_settings($this->courseid, $this->embedid, true, 45, '/local/omeroembed/proxy.php/1/1');
        foreach ([10, 20, 30] as $x) {
            $this->assertTrue(tracking_repository::record_sample($this->courseid, $this->embedid, 2, $x, $x, 50));
        }
    }

    /**
     * Clearing and restarting empties the data, keeps tracking active for
     * the same length of window, and goes on recording.
     */
    public function test_clear_and_restart_keeps_recording(): void {
        $result = tracking_repository::clear_and_restart($this->courseid, $this->embedid);

        $this->assertSame(['deleted' => 3, 'gatherminutes' => 45], $result);
        $this->assertSame(0, tracking_repository::count_samples($this->embedid));
        $this->assertTrue(tracking_repository::is_active($this->embedid));
        $settings = tracking_repository::get_settings($this->embedid);
        $this->assertEqualsWithDelta(time() + 45 * MINSECS, $settings['trackinguntil'], 5);
        $this->assertSame('/local/omeroembed/proxy.php/1/1', $settings['sourceurl']);
        $this->assertTrue(tracking_repository::record_sample($this->courseid, $this->embedid, 2, 5, 5, 50));
    }

    /**
     * Deleting still switches tracking off, so nothing more is recorded
     * until a teacher deliberately starts it again.
     */
    public function test_delete_still_turns_tracking_off(): void {
        $this->assertSame(3, tracking_repository::delete_samples($this->embedid));

        $this->assertFalse(tracking_repository::is_active($this->embedid));
        $this->assertFalse(tracking_repository::record_sample($this->courseid, $this->embedid, 2, 5, 5, 50));
        $this->assertSame(0, tracking_repository::count_samples($this->embedid));
    }
}
