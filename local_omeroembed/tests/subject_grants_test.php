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
 * Coverage for the course grants that let a connection be used in a course
 * its owner does not teach, and for the sealed backup tokens that are one
 * of the two ways a grant is made.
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
     * The starting point: usable where the owner teaches, nowhere else.
     */
    public function test_owner_role_is_still_the_baseline(): void {
        $this->assertSame($this->subjectid, subject_repository::resolve_for_course((string) $this->subjectid, $this->taught->id));
        $this->assertNull(subject_repository::resolve_for_course((string) $this->subjectid, $this->other->id));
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
     * No row is written where none is needed, or where it would be
     * meaningless.
     */
    public function test_no_grant_where_owner_teaches_or_for_site_course(): void {
        global $DB;

        $this->assertFalse(subject_repository::grant_for_course(
            $this->subjectid,
            $this->taught->id,
            subject_repository::ORIGIN_QUESTION,
            null,
            $this->owner->id
        ));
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
        $this->assertSame(0, $DB->count_records('local_omeroembed_subject_grants'));
    }

    /**
     * A token is issued only for a course the connection is already usable
     * in, and comes back as exactly that connection and course.
     */
    public function test_token_round_trip(): void {
        $this->assertNull(subject_repository::issue_token($this->subjectid, $this->other->id));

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
        $token = subject_repository::issue_token($this->subjectid, $this->taught->id);

        $this->assertNull(subject_repository::verify_token(null));
        $this->assertNull(subject_repository::verify_token(''));
        $this->assertNull(subject_repository::verify_token('not a token'));
        $this->assertNull(subject_repository::verify_token(strrev($token)));
        // Sealed correctly, but not a statement about a connection.
        $this->assertNull(subject_repository::verify_token(\core\encryption::encrypt('{"hello":"world"}')));
        // Sealed correctly, naming an owner who does not own that connection.
        $this->assertNull(subject_repository::verify_token(\core\encryption::encrypt(json_encode([
            's' => $this->subjectid, 'o' => $this->owner->id + 1, 'c' => $this->taught->id, 't' => time(),
        ]))));

        // The connection has been deleted since the backup was made.
        subject_repository::delete($this->subjectid, $this->owner->id);
        $this->assertNull(subject_repository::verify_token($token));
    }

    /**
     * What a backup of a course carries: connections of people who teach
     * it, and connections it already holds a grant for - not anyone else's.
     */
    public function test_usable_in_course(): void {
        $outsider = $this->getDataGenerator()->create_user();
        $outsidersubject = subject_repository::create($outsider->id, 'private', 'omerouser2', 'secret');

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
}
