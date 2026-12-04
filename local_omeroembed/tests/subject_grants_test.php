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
 * Coverage for the records that say which courses a connection may be used
 * in, for the sealed backup tokens that carry one to another course, and
 * for the scan that recorded existing use when the rule was introduced.
 *
 * The property these tests protect is the one the November security fix
 * introduced and this feature must not weaken: a connection is never usable
 * from a course just because someone names its id. A grant has to come from
 * a token only this site can seal, issued only for a course the connection
 * was already usable in.
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_omeroembed\subject_repository
 */
final class subject_grants_test extends \advanced_testcase {
    /** @var \stdClass The connection's owner. */
    private $owner;

    /** @var \stdClass A course the owner teaches. */
    private $taught;

    /** @var \stdClass A course the owner has no role in. */
    private $other;

    /** @var int The owner's connection. */
    private $subjectid;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $this->owner = $generator->create_user();
        $this->taught = $generator->create_course();
        $this->other = $generator->create_course();
        $generator->enrol_user($this->owner->id, $this->taught->id, 'editingteacher');
        $this->subjectid = subject_repository::create($this->owner->id, 'histology', 'omerouser', 'secret');
    }

    /**
     * The rule itself: owning a connection and teaching a course does not
     * make the connection usable there. Only its owner can reach it until
     * it is recorded as in use - the gap 1.9.0 closed was a student of one
     * course reaching a connection used only in another.
     */
    public function test_unused_connection_is_reachable_by_its_owner_only(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $this->taught->id, 'student');
        $subject = (string) $this->subjectid;

        $this->assertNull(subject_repository::resolve_for_course($subject, $this->taught->id));
        $this->assertNull(subject_repository::resolve_for_course($subject, $this->taught->id, $student->id));
        $this->assertSame($this->subjectid, subject_repository::resolve_for_course($subject, $this->taught->id, $this->owner->id));
        // Even its owner cannot reach it from a course they do not author in.
        $this->assertNull(subject_repository::resolve_for_course($subject, $this->other->id, $this->owner->id));
    }

    /**
     * The owner using a connection in their course is what makes it usable
     * there - for everyone, and for good: it survives the owner leaving.
     */
    public function test_owner_use_is_recorded_and_outlives_their_role(): void {
        global $DB;

        $colleague = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($colleague->id, $this->taught->id, 'editingteacher');
        $subject = (string) $this->subjectid;

        // Not by a colleague, and not in a course the owner does not teach.
        $this->assertFalse(subject_repository::record_owner_use($this->subjectid, $colleague->id, $this->taught->id));
        $this->assertFalse(subject_repository::record_owner_use($this->subjectid, $this->owner->id, $this->other->id));
        $this->assertFalse(subject_repository::record_owner_use($this->subjectid, $this->owner->id, SITEID));
        $this->assertSame(0, $DB->count_records('local_omeroembed_subject_grants'));

        $sink = $this->redirectMessages();
        $this->assertTrue(subject_repository::record_owner_use($this->subjectid, $this->owner->id, $this->taught->id));
        $this->assertTrue(subject_repository::record_owner_use($this->subjectid, $this->owner->id, $this->taught->id));
        $this->assertSame(1, $DB->count_records('local_omeroembed_subject_grants'));
        $this->assertCount(0, $sink->get_messages());
        $this->assertSame($this->subjectid, subject_repository::resolve_for_course($subject, $this->taught->id));

        // The owner's second connection, never used here, stays out of reach.
        $second = subject_repository::create($this->owner->id, 'exam slides', 'omerouser', 'secret');
        $this->assertNull(subject_repository::resolve_for_course((string) $second, $this->taught->id));

        $manual = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $this->taught->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $manual->unenrol_user($instance, $this->owner->id);
        $this->assertFalse(has_capability(
            subject_repository::OWNER_CAPABILITY,
            \context_course::instance($this->taught->id),
            $this->owner->id
        ));
        $this->assertSame($this->subjectid, subject_repository::resolve_for_course($subject, $this->taught->id));
    }

    /**
     * Using a connection again in a course undoes the owner's own earlier
     * removal of that course.
     */
    public function test_owner_use_undoes_their_own_removal(): void {
        global $DB;

        subject_repository::record_owner_use($this->subjectid, $this->owner->id, $this->taught->id);
        $grant = $DB->get_record('local_omeroembed_subject_grants', ['subjectid' => $this->subjectid]);
        subject_repository::set_grant_revoked($grant->id, $this->owner->id, true);
        $this->assertNull(subject_repository::resolve_for_course((string) $this->subjectid, $this->taught->id));

        subject_repository::record_owner_use($this->subjectid, $this->owner->id, $this->taught->id);
        $this->assertSame($this->subjectid, subject_repository::resolve_for_course((string) $this->subjectid, $this->taught->id));
    }

    /**
     * A grant makes the connection usable in a course the owner does not
     * teach, tells the owner, and can be removed and allowed again by them.
     */
    public function test_grant_revoke_and_allow_again(): void {
        global $DB;

        $sink = $this->redirectMessages();
        $granted = subject_repository::grant_for_course(
            $this->subjectid,
            $this->other->id,
            subject_repository::ORIGIN_RESTORE,
            $this->taught->id,
            get_admin()->id
        );
        $this->assertTrue($granted);
        $this->assertSame($this->subjectid, subject_repository::resolve_for_course((string) $this->subjectid, $this->other->id));

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($this->owner->id, $messages[0]->useridto);
        $this->assertStringContainsString('courseid=' . $this->taught->id, $messages[0]->fullmessage);

        $grant = $DB->get_record('local_omeroembed_subject_grants', ['subjectid' => $this->subjectid]);

        // Someone who is not the owner cannot remove it.
        subject_repository::set_grant_revoked($grant->id, get_admin()->id, true);
        $this->assertSame($this->subjectid, subject_repository::resolve_for_course((string) $this->subjectid, $this->other->id));

        subject_repository::set_grant_revoked($grant->id, $this->owner->id, true);
        $this->assertNull(subject_repository::resolve_for_course((string) $this->subjectid, $this->other->id));

        // A removed course is not quietly re-authorised by the next
        // restore or the next view of a shared question.
        $this->assertFalse(subject_repository::grant_for_course(
            $this->subjectid,
            $this->other->id,
            subject_repository::ORIGIN_QUESTION,
            null,
            get_admin()->id
        ));
        $this->assertNull(subject_repository::resolve_for_course((string) $this->subjectid, $this->other->id));

        subject_repository::set_grant_revoked($grant->id, $this->owner->id, false);
        $this->assertSame($this->subjectid, subject_repository::resolve_for_course((string) $this->subjectid, $this->other->id));
    }

    /**
     * A shared question shown in its owner's own course records the use
     * like anywhere else, but says nothing to the owner about it; nothing
     * is written for the site course or a connection that does not exist.
     */
    public function test_grant_in_own_course_is_silent_and_bad_targets_are_ignored(): void {
        global $DB;

        $sink = $this->redirectMessages();
        $this->assertTrue(subject_repository::grant_for_course(
            $this->subjectid,
            $this->taught->id,
            subject_repository::ORIGIN_QUESTION,
            null,
            $this->owner->id
        ));
        $this->assertCount(0, $sink->get_messages());
        $this->assertFalse(subject_repository::grant_for_course(
            $this->subjectid,
            SITEID,
            subject_repository::ORIGIN_QUESTION,
            null,
            $this->owner->id
        ));
        $this->assertFalse(subject_repository::grant_for_course(
            $this->subjectid + 1000,
            $this->other->id,
            subject_repository::ORIGIN_QUESTION,
            null,
            $this->owner->id
        ));
        $this->assertSame(1, $DB->count_records('local_omeroembed_subject_grants'));
    }

    /**
     * A token is issued only for a course the connection is already usable
     * in, and comes back as exactly that connection and course.
     */
    public function test_token_round_trip(): void {
        $this->assertNull(subject_repository::issue_token($this->subjectid, $this->other->id));
        // Not for a course its owner teaches but has not used it in, either.
        $this->assertNull(subject_repository::issue_token($this->subjectid, $this->taught->id));
        subject_repository::record_owner_use($this->subjectid, $this->owner->id, $this->taught->id);

        $token = subject_repository::issue_token($this->subjectid, $this->taught->id);
        $this->assertNotNull($token);
        $this->assertSame(
            ['subjectid' => $this->subjectid, 'sourcecourseid' => (int) $this->taught->id],
            subject_repository::verify_token($token)
        );
    }

    /**
     * Anything that is not a token this site sealed is rejected.
     */
    public function test_forged_or_stale_tokens_are_rejected(): void {
        subject_repository::record_owner_use($this->subjectid, $this->owner->id, $this->taught->id);
        $token = subject_repository::issue_token($this->subjectid, $this->taught->id);

        $this->assertNull(subject_repository::verify_token(null));
        $this->assertNull(subject_repository::verify_token(''));
        $this->assertNull(subject_repository::verify_token('not a token'));
        $this->assertNull(subject_repository::verify_token(strrev($token)));
        // Sealed correctly, but not a statement about a connection.
        $this->assertNull(subject_repository::verify_token(\core\encryption::encrypt('{"hello":"world"}')));
        // Sealed correctly, naming an owner who does not own that connection.
        $this->assertNull(subject_repository::verify_token(\core\encryption::encrypt(json_encode([
            'k' => subject_repository::TOKEN_KIND,
            's' => $this->subjectid, 'o' => $this->owner->id + 1, 'c' => $this->taught->id, 't' => time(),
        ]))));
        // Sealed correctly and true in every detail, but not marked as a
        // token - what anything else sealed with the site key would look like.
        $this->assertNull(subject_repository::verify_token(\core\encryption::encrypt(json_encode([
            's' => $this->subjectid, 'o' => (int) $this->owner->id, 'c' => (int) $this->taught->id, 't' => time(),
        ]))));

        // The connection has been deleted since the backup was made.
        subject_repository::delete($this->subjectid, $this->owner->id);
        $this->assertNull(subject_repository::verify_token($token));
    }

    /**
     * A token stops working when the connection is removed from the course
     * the backup was made from, works again if it is allowed again, and is
     * still honoured once that course has been deleted.
     */
    public function test_token_follows_the_source_course(): void {
        global $DB;

        subject_repository::record_owner_use($this->subjectid, $this->owner->id, $this->taught->id);
        $token = subject_repository::issue_token($this->subjectid, $this->taught->id);
        $grantid = (int) $DB->get_field('local_omeroembed_subject_grants', 'id', ['subjectid' => $this->subjectid]);

        subject_repository::set_grant_revoked($grantid, $this->owner->id, true);
        $this->assertNull(subject_repository::verify_token($token));
        subject_repository::set_grant_revoked($grantid, $this->owner->id, false);
        $this->assertNotNull(subject_repository::verify_token($token));

        // The plugin's own course-deleted observer reports what it removed.
        $this->expectOutputRegex('/purged/');
        delete_course($this->taught, false);
        $this->assertNotNull(subject_repository::verify_token($token));
    }

    /**
     * An embed address a student wrote is not a teacher's embed: the scan
     * of existing content must not record anything from it.
     */
    public function test_existing_use_scan_ignores_student_text(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $student = $generator->create_and_enrol($this->taught, 'student');
        $address = '/local/omeroembed/proxy.php/' . $this->taught->id . '/' . $this->subjectid . '?images=1';
        $forum = $generator->create_module('forum', ['course' => $this->taught->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $this->taught->id, 'forum' => $forum->id, 'userid' => $student->id, 'message' => $address,
        ]);
        $DB->set_field('user', 'description', $address, ['id' => $student->id]);

        $report = (new existing_use_scanner())->run();
        $this->assertSame(0, $report['recorded']);
        $this->assertSame(0, $DB->count_records('local_omeroembed_subject_grants'));

        // The same address posted by the course's teacher does count.
        $forumgenerator->create_post(['discussion' => $discussion->id, 'userid' => $this->owner->id, 'message' => $address]);
        $report = (new existing_use_scanner())->run();
        $this->assertSame(1, $report['recorded']);
    }

    /**
     * What a backup of a course carries: the connections in use in it -
     * not everything its teachers own, and not anyone else's.
     */
    public function test_usable_in_course(): void {
        $outsider = $this->getDataGenerator()->create_user();
        $outsidersubject = subject_repository::create($outsider->id, 'private', 'omerouser2', 'secret');

        $this->assertSame([], subject_repository::get_usable_in_course($this->taught->id));
        subject_repository::record_owner_use($this->subjectid, $this->owner->id, $this->taught->id);
        $this->assertSame([$this->subjectid], subject_repository::get_usable_in_course($this->taught->id));
        $this->assertSame([], subject_repository::get_usable_in_course($this->other->id));

        $this->redirectMessages();
        subject_repository::grant_for_course(
            $this->subjectid,
            $this->other->id,
            subject_repository::ORIGIN_RESTORE,
            $this->taught->id,
            get_admin()->id
        );
        $this->assertSame([$this->subjectid], subject_repository::get_usable_in_course($this->other->id));
        $this->assertNotContains($outsidersubject, subject_repository::get_usable_in_course($this->other->id));
    }

    /**
     * Deleting a connection, or erasing its owner's data, leaves no grant
     * behind.
     */
    public function test_grants_do_not_outlive_the_connection(): void {
        global $DB;

        $this->redirectMessages();
        subject_repository::grant_for_course(
            $this->subjectid,
            $this->other->id,
            subject_repository::ORIGIN_RESTORE,
            null,
            get_admin()->id
        );
        $this->assertSame(1, $DB->count_records('local_omeroembed_subject_grants'));

        // Not the owner: nothing happens, the grant included.
        subject_repository::delete($this->subjectid, get_admin()->id);
        $this->assertSame(1, $DB->count_records('local_omeroembed_subject_grants'));

        subject_repository::delete_all_for_users([$this->owner->id]);
        $this->assertSame(0, $DB->count_records('local_omeroembed_subject_grants'));
        $this->assertSame(0, $DB->count_records('local_omeroembed_subjects'));
    }

    /**
     * The upgrade scan records the use that already exists in content, and
     * only where the rule it replaces allowed it - it must never make a
     * connection usable somewhere it was not the day before.
     */
    public function test_existing_use_scan(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $embed = fn($courseid, $subject) => '<iframe src="/local/omeroembed/proxy.php/' . $courseid . '/' . $subject .
            '?images=1&amp;hidezoom=1"></iframe>';
        $second = subject_repository::create($this->owner->id, 'unused', 'omerouser', 'secret');

        // In use where the owner teaches; referenced from a course they do not teach; legacy plain-name segment.
        foreach ([$this->taught->id, $this->other->id] as $courseid) {
            $generator->create_module('page', ['course' => $courseid, 'content' => $embed($courseid, $this->subjectid)]);
        }
        $generator->create_module('label', [
            'course' => $this->taught->id,
            'intro' => $embed($this->taught->id, 'histology'),
        ]);

        $dry = (new existing_use_scanner())->run(true);
        $this->assertSame(0, $DB->count_records('local_omeroembed_subject_grants'));
        $this->assertSame(1, $dry['recorded']);

        $report = (new existing_use_scanner())->run();
        $this->assertSame(1, $report['recorded']);
        $this->assertSame(1, $report['already']);
        $this->assertCount(1, $report['skipped']);
        $this->assertSame($this->subjectid, subject_repository::resolve_for_course((string) $this->subjectid, $this->taught->id));
        $this->assertSame($this->subjectid, subject_repository::resolve_for_course('histology', $this->taught->id));
        $this->assertNull(subject_repository::resolve_for_course((string) $this->subjectid, $this->other->id));
        $this->assertNull(subject_repository::resolve_for_course((string) $second, $this->taught->id));
        $this->assertSame(
            subject_repository::ORIGIN_UPGRADE,
            $DB->get_field('local_omeroembed_subject_grants', 'origin', ['subjectid' => $this->subjectid])
        );

        // Running it again changes nothing.
        $again = (new existing_use_scanner())->run();
        $this->assertSame(0, $again['recorded']);
        $this->assertSame(1, $DB->count_records('local_omeroembed_subject_grants'));
    }
}
