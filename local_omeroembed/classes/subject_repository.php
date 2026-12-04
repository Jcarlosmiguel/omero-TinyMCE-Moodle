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
 * $DB wrapper for local_omeroembed_subjects - teacher-owned OMERO
 * service-account connections, replacing the old site-wide settings.php
 * 'subjects' admin textarea (see db/install.xml's own comment on this
 * table for the full reasoning).
 *
 * Every method that reads/edits/deletes a *specific* row takes the
 * requesting $userid and checks it against the row's own owner - a
 * mismatch behaves exactly like "no such row" (mysubjects.php's 404),
 * never "forbidden", so guessing another teacher's id doesn't even
 * confirm it exists. get_credentials_by_id() is deliberately not
 * scoped to the *requesting* user - proxy.php serving a student's request
 * legitimately authenticates as a teacher's entry the student doesn't own.
 * But it is no longer unscoped altogether: proxy.php (and the heatmap
 * capture task) resolve the {subject} path segment through
 * resolve_for_course() first, which ties the entry to the course being
 * requested via its owner's own role there - see that method's docblock
 * for the real, confirmed gap that closes (the old "same trust model the
 * old global list already had" reasoning stopped holding the moment
 * entries became per-teacher: "only you can see or use them" was the
 * promise, and any logged-in user could use any of them by id).
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class subject_repository {
    /**
     * @var string What an entry's owner must hold in a course for that
     * entry to be usable from it at all - see resolve_for_course(). The
     * same capability author.php itself requires before it will build an
     * embed (or render the subject dropdown an entry is picked from) in a
     * course, so "the owner could have legitimately authored an embed
     * here" is exactly the condition being checked, nothing broader.
     */
    const OWNER_CAPABILITY = 'moodle/course:manageactivities';

    /**
     * This teacher's own entries (id + name only) - for author.php's
     * dropdown and mysubjects.php's listing.
     *
     * @param int $userid
     * @return \stdClass[] Rows with ->id, ->name, ->omerousername (never the password), ordered by name.
     */
    public static function get_for_user(int $userid): array {
        global $DB;

        return array_values($DB->get_records(
            'local_omeroembed_subjects',
            ['userid' => $userid],
            'name ASC',
            'id, name, omerousername'
        ));
    }

    /**
     * Ownership-checked single lookup, for mysubjects.php's edit form -
     * never includes the password (see get_credentials_by_id() for that).
     *
     * @param int $id
     * @param int $userid
     * @return \stdClass|null Row with ->id, ->name, ->omerousername, or null if not found/not owned by $userid.
     */
    public static function get_by_id_for_user(int $id, int $userid): ?object {
        global $DB;

        $record = $DB->get_record('local_omeroembed_subjects', ['id' => $id, 'userid' => $userid], 'id, name, omerousername');
        return $record ?: null;
    }

    /**
     * Creates a new OMERO subject connection for a teacher.
     *
     * @param int $userid
     * @param string $name
     * @param string $omerousername
     * @param string $omeropassword Plain text - encrypted before storage.
     * @return int The new row's id.
     * @throws \dml_exception If $userid already has an entry named $name (the userid-name unique index).
     */
    public static function create(int $userid, string $name, string $omerousername, string $omeropassword): int {
        global $DB;

        $now = time();
        return $DB->insert_record('local_omeroembed_subjects', (object) [
            'userid' => $userid,
            'name' => $name,
            'omerousername' => $omerousername,
            'omeropassword' => \core\encryption::encrypt($omeropassword),
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Updates an existing OMERO subject connection.
     *
     * @param int $id
     * @param int $userid
     * @param string $name
     * @param string $omerousername
     * @param string|null $omeropassword Plain text, or null/'' to keep the
     *        existing password unchanged - mysubjects.php's edit form
     *        never re-displays a stored secret, so a blank submission
     *        means "nothing typed", not "clear the password".
     * @return void
     */
    public static function update(int $id, int $userid, string $name, string $omerousername, ?string $omeropassword): void {
        global $DB;

        $existing = $DB->get_record('local_omeroembed_subjects', ['id' => $id, 'userid' => $userid], '*', MUST_EXIST);

        $existing->name = $name;
        $existing->omerousername = $omerousername;
        if ($omeropassword !== null && $omeropassword !== '') {
            $existing->omeropassword = \core\encryption::encrypt($omeropassword);
        }
        $existing->timemodified = time();

        $DB->update_record('local_omeroembed_subjects', $existing);
    }

    /**
     * Deletes an OMERO subject connection.
     *
     * @param int $id
     * @param int $userid
     * @return void
     */
    public static function delete(int $id, int $userid): void {
        global $DB;

        if (!$DB->record_exists('local_omeroembed_subjects', ['id' => $id, 'userid' => $userid])) {
            return;
        }
        $DB->delete_records('local_omeroembed_subject_grants', ['subjectid' => $id]);
        $DB->delete_records('local_omeroembed_subjects', ['id' => $id, 'userid' => $userid]);
    }

    /**
     * Removes every connection these users own, and the grants that hang
     * off them - the privacy provider's erasure path.
     *
     * @param int[] $userids
     * @return void
     */
    public static function delete_all_for_users(array $userids): void {
        global $DB;

        if (!$userids) {
            return;
        }
        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->delete_records_select(
            'local_omeroembed_subject_grants',
            "subjectid IN (SELECT id FROM {local_omeroembed_subjects} WHERE userid $usersql)",
            $userparams
        );
        $DB->delete_records_select('local_omeroembed_subjects', "userid $usersql", $userparams);
    }

    /** @var string Marks a sealed payload as a backup authorisation - see verify_token(). */
    const TOKEN_KIND = 'subjectauth';

    /** @var string Grant created from a token carried in a course backup. */
    const ORIGIN_RESTORE = 'restore';

    /** @var string Grant created because a hotspot question with an owner-set subject is used in the course. */
    const ORIGIN_QUESTION = 'question';

    /** @var string The owner picked the entry in the authoring tool, or saved a question with it, in the course. */
    const ORIGIN_AUTHOR = 'author';

    /** @var string Found in existing course content when the "in use" rule was introduced - see existing_use_scanner. */
    const ORIGIN_UPGRADE = 'upgrade';

    /**
     * Records that an entry's own owner is using it in a course - the
     * ordinary way a connection becomes usable there. Only ever called
     * from a deliberate, sesskey-protected authoring action (author.php's
     * "Load slide", saving a hotspot question), never from a plain GET: a
     * recorded use is what lets students of that course view slides
     * through the connection, so it must not be something a crafted link
     * can make an owner do.
     *
     * Also undoes the owner's own earlier "Remove" for that course - using
     * the entry there again is as explicit as "Allow again".
     *
     * @param int $subjectid
     * @param int $userid Must be the entry's owner, and able to author in the course.
     * @param int $courseid
     * @return bool True if the entry is now recorded as in use there.
     */
    public static function record_owner_use(int $subjectid, int $userid, int $courseid): bool {
        global $DB;

        if ($courseid <= 0 || $courseid == SITEID || !$DB->record_exists('course', ['id' => $courseid])) {
            return false;
        }
        if (!$DB->record_exists('local_omeroembed_subjects', ['id' => $subjectid, 'userid' => $userid])) {
            return false;
        }
        if (!has_capability(self::OWNER_CAPABILITY, \context_course::instance($courseid), $userid)) {
            return false;
        }

        $existing = $DB->get_record('local_omeroembed_subject_grants', ['subjectid' => $subjectid, 'courseid' => $courseid]);
        if ($existing) {
            if ($existing->revoked) {
                $DB->set_field('local_omeroembed_subject_grants', 'revoked', 0, ['id' => $existing->id]);
            }
            return true;
        }
        try {
            $DB->insert_record('local_omeroembed_subject_grants', (object) [
                'subjectid' => $subjectid,
                'courseid' => $courseid,
                'origin' => self::ORIGIN_AUTHOR,
                'sourcecourseid' => null,
                'grantedby' => $userid,
                'revoked' => 0,
                'timecreated' => time(),
            ]);
        } catch (\dml_exception $e) {
            // Raced on the unique (subjectid, courseid) index - already recorded.
            return true;
        }
        return true;
    }

    /**
     * Whether $subjectid may be used in $courseid through a grant rather
     * than through its owner's own role there - see resolve_for_course().
     *
     * @param int $subjectid
     * @param int $courseid
     * @return bool
     */
    private static function has_active_grant(int $subjectid, int $courseid): bool {
        global $DB;

        return $DB->record_exists(
            'local_omeroembed_subject_grants',
            ['subjectid' => $subjectid, 'courseid' => $courseid, 'revoked' => 0]
        );
    }

    /**
     * Authorises a subject for a course its owner does not teach.
     *
     * Callers must only reach this with evidence a user cannot forge - a
     * token verify_token() accepted, or a question options row flagged
     * subjectverified. It does nothing when a row already exists for this
     * pair, revoked or not: an owner's "Remove"
     * on mysubjects.php has to stick, and a question-origin grant would
     * otherwise be recreated the next time the question is displayed.
     *
     * @param int $subjectid
     * @param int $courseid
     * @param string $origin One of the ORIGIN_* constants.
     * @param int|null $sourcecourseid The course the backup came from, if known.
     * @param int $grantedby
     * @return bool True if a new grant was created.
     */
    public static function grant_for_course(
        int $subjectid,
        int $courseid,
        string $origin,
        ?int $sourcecourseid,
        int $grantedby
    ): bool {
        global $DB;

        if ($courseid <= 0 || $courseid == SITEID) {
            return false;
        }
        $subject = $DB->get_record('local_omeroembed_subjects', ['id' => $subjectid], 'id, userid, name');
        if (!$subject || !$DB->record_exists('course', ['id' => $courseid])) {
            return false;
        }
        if ($DB->record_exists('local_omeroembed_subject_grants', ['subjectid' => $subjectid, 'courseid' => $courseid])) {
            return false;
        }

        try {
            $DB->insert_record('local_omeroembed_subject_grants', (object) [
                'subjectid' => $subjectid,
                'courseid' => $courseid,
                'origin' => $origin,
                'sourcecourseid' => $sourcecourseid,
                'grantedby' => $grantedby,
                'revoked' => 0,
                'timecreated' => time(),
            ]);
        } catch (\dml_exception $e) {
            // Two requests for the same question page raced on the
            // unique (subjectid, courseid) index - the other one won.
            return false;
        }

        // Worth telling the owner about only when it is not their own
        // course - there, this is just their own content being used.
        if (!has_capability(self::OWNER_CAPABILITY, \context_course::instance($courseid), (int) $subject->userid)) {
            self::notify_owner($subject, $courseid, $origin, $sourcecourseid, $grantedby);
        }
        return true;
    }

    /**
     * Tells a subject's owner that it has just been authorised for a course
     * they do not teach, so that is never silent. A failure to send must
     * not undo the grant or break the restore/page that triggered it.
     *
     * @param \stdClass $subject Row with ->id, ->userid, ->name.
     * @param int $courseid
     * @param string $origin
     * @param int|null $sourcecourseid
     * @param int $grantedby
     * @return void
     */
    private static function notify_owner(
        \stdClass $subject,
        int $courseid,
        string $origin,
        ?int $sourcecourseid,
        int $grantedby
    ): void {
        try {
            $owner = \core_user::get_user($subject->userid);
            if (!$owner || $owner->deleted) {
                return;
            }
            $course = get_course($courseid);
            $by = \core_user::get_user($grantedby);
            $details = (object) [
                'subject' => format_string($subject->name),
                'course' => format_string($course->fullname, true, ['context' => \context_course::instance($courseid)]),
                'by' => $by ? fullname($by) : '',
                'url' => self::mysubjects_url_for((int) $subject->userid, $sourcecourseid),
            ];

            $message = new \core\message\message();
            $message->component = 'local_omeroembed';
            $message->name = 'subjectgranted';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $owner;
            $message->subject = get_string('subjectgranted_subject', 'local_omeroembed', $details);
            $message->fullmessage = get_string('subjectgranted_' . $origin, 'local_omeroembed', $details);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = $message->subject;
            $message->notification = 1;
            $message->contexturl = $details->url;
            $message->contexturlname = get_string('mysubjectstitle', 'local_omeroembed');
            message_send($message);
        } catch (\Throwable $e) {
            debugging('local_omeroembed: could not notify subject owner: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * A mysubjects.php link the owner can actually open. That page is
     * reached through a course the viewer teaches, and by definition the
     * owner does not teach the course just authorised - so this uses the
     * course the backup came from when they teach that, or otherwise any
     * course they do teach.
     *
     * @param int $ownerid
     * @param int|null $sourcecourseid
     * @return string
     */
    private static function mysubjects_url_for(int $ownerid, ?int $sourcecourseid): string {
        global $DB;

        $viacourse = 0;
        if (
            $sourcecourseid && $DB->record_exists('course', ['id' => $sourcecourseid]) &&
            has_capability(self::OWNER_CAPABILITY, \context_course::instance($sourcecourseid), $ownerid)
        ) {
            $viacourse = $sourcecourseid;
        } else {
            $courses = get_user_capability_course(self::OWNER_CAPABILITY, $ownerid, true, '', '', 1);
            if ($courses) {
                $viacourse = (int) reset($courses)->id;
            }
        }
        if (!$viacourse) {
            return (new \moodle_url('/my/'))->out(false);
        }
        return (new \moodle_url('/local/omeroembed/mysubjects.php', ['courseid' => $viacourse]))->out(false);
    }

    /**
     * Every course one of this teacher's own subjects is authorised in
     * through a grant, for mysubjects.php - revoked ones included, so the
     * owner can allow a course again.
     *
     * @param int $userid The owner.
     * @return \stdClass[] Grant rows plus ->subjectname and ->coursefullname, newest first.
     */
    public static function get_grants_for_user(int $userid): array {
        global $DB;

        return array_values($DB->get_records_sql(
            "SELECT g.*, s.name AS subjectname, c.fullname AS coursefullname
               FROM {local_omeroembed_subject_grants} g
               JOIN {local_omeroembed_subjects} s ON s.id = g.subjectid
               JOIN {course} c ON c.id = g.courseid
              WHERE s.userid = :userid
           ORDER BY g.timecreated DESC, g.id DESC",
            ['userid' => $userid]
        ));
    }

    /**
     * Revokes or re-allows one grant - only for the subject's own owner,
     * and a mismatch behaves like "no such row", as everywhere else here.
     *
     * @param int $grantid
     * @param int $userid The owner.
     * @param bool $revoked
     * @return void
     */
    public static function set_grant_revoked(int $grantid, int $userid, bool $revoked): void {
        global $DB;

        $owned = $DB->record_exists_sql(
            "SELECT 1
               FROM {local_omeroembed_subject_grants} g
               JOIN {local_omeroembed_subjects} s ON s.id = g.subjectid
              WHERE g.id = :grantid AND s.userid = :userid",
            ['grantid' => $grantid, 'userid' => $userid]
        );
        if ($owned) {
            $DB->set_field('local_omeroembed_subject_grants', 'revoked', $revoked ? 1 : 0, ['id' => $grantid]);
        }
    }

    /**
     * The entries a backup of $courseid may carry authorisation for:
     * exactly the ones in use there.
     *
     * @param int $courseid
     * @return int[] local_omeroembed_subjects.id values.
     */
    public static function get_usable_in_course(int $courseid): array {
        global $DB;

        $ids = $DB->get_fieldset_select(
            'local_omeroembed_subject_grants',
            'subjectid',
            'courseid = :courseid AND revoked = 0',
            ['courseid' => $courseid],
        );
        sort($ids);
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * A sealed statement that $subjectid was validly usable in $courseid
     * when a backup of that course was made - what lets the authorisation
     * travel inside the backup file. Sealed with this site's own
     * core\encryption key (the one that already protects stored OMERO
     * passwords), so only this site can produce or read one: a
     * hand-edited backup cannot mint a token, and a backup taken to a
     * different site carries tokens that site cannot open - which is
     * right, since its subject ids mean something else there.
     *
     * @param int $subjectid
     * @param int $courseid The course being backed up.
     * @return string|null Null when the subject is not usable in that course.
     */
    public static function issue_token(int $subjectid, int $courseid): ?string {
        global $DB;

        if (self::resolve_for_course((string) $subjectid, $courseid) !== $subjectid) {
            return null;
        }
        $ownerid = $DB->get_field('local_omeroembed_subjects', 'userid', ['id' => $subjectid]);
        return \core\encryption::encrypt(json_encode([
            'k' => self::TOKEN_KIND,
            's' => $subjectid,
            'o' => (int) $ownerid,
            'c' => $courseid,
            't' => time(),
        ]));
    }

    /**
     * Checks a token issue_token() produced. Accepted only if it opens with
     * this site's key, is a token and nothing else, the subject still exists
     * with the same owner, and the connection is still in use in the course
     * the backup was made from (if that course still exists).
     *
     * @param string|null $token
     * @return array{subjectid: int, sourcecourseid: int}|null
     */
    public static function verify_token(?string $token): ?array {
        global $DB;

        if ($token === null || $token === '') {
            return null;
        }
        try {
            $payload = json_decode(\core\encryption::decrypt($token), true);
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($payload) || !isset($payload['s'], $payload['o'], $payload['c'])) {
            return null;
        }
        // The same site key seals stored OMERO passwords, so a token has to
        // say what it is: nothing else this site has ever sealed can be
        // passed off as one.
        if (($payload['k'] ?? null) !== self::TOKEN_KIND) {
            return null;
        }
        // SECURITY: a token is only as good as the permission it was issued
        // from. While the course it came from still exists, the connection
        // must still be in use there. Otherwise one backup, kept by anyone
        // who could back that course up, went on authorising the connection
        // in new courses after its owner had removed it from that one, or
        // after that person had left it. (When the source course has been
        // deleted there is nothing left to check or to remove, and the
        // backup of it is honoured: restoring a deleted course is the
        // ordinary reason to keep a backup.) Found by the December 2026
        // audit.
        $sourcecourseid = (int) $payload['c'];
        if (
            $DB->record_exists('course', ['id' => $sourcecourseid])
                && !$DB->record_exists('local_omeroembed_subject_grants', [
                    'subjectid' => (int) $payload['s'],
                    'courseid' => $sourcecourseid,
                    'revoked' => 0,
                ])
        ) {
            return null;
        }
        if (!$DB->record_exists('local_omeroembed_subjects', ['id' => (int) $payload['s'], 'userid' => (int) $payload['o']])) {
            return null;
        }
        return ['subjectid' => (int) $payload['s'], 'sourcecourseid' => (int) $payload['c']];
    }

    /**
     * Resolves a {subject} path segment (proxy.php's own URL, or a
     * tracking row's stored sourceurl) to the one row id that should
     * actually be authenticated as for a request scoped to $courseid - or
     * null if there's no such row, OR there is one but its owner holds no
     * OWNER_CAPABILITY in $courseid. Callers treat null exactly like
     * "no such subject" (unknownsubject), never "forbidden" - same
     * don't-confirm-it-exists convention as every other lookup here.
     *
     * SECURITY: confirmed real gap this closes - {subject} is a plain,
     * sequential local_omeroembed_subjects.id in every embed's own iframe
     * src (visible via view-source), and proxy.php used to hand it straight
     * to omero_session::get_session() with no check beyond require_login()
     * on the *declared* courseid. Any user enrolled in any course could
     * swap in another id and browse, through /api/ and /webgateway/,
     * whatever that teacher's OMERO account can see - from their own
     * course's proxy.php path, against another teacher's credentials.
     *
     * Why "owner has a teaching role in this course" and not something
     * per-embed: nothing in this plugin's data model records which subject
     * a given embed uses - embedid is optional (embeds from before the
     * annotation feature have none), the qtype modes never have one, and
     * the only table that does store a subject (embed_tracking.sourceurl)
     * only exists for embeds a teacher has opened heatmap.php for. An
     * entry's owner (userid, already on every row) is the one binding
     * every legitimate mode shares: author.php only ever offers the
     * current teacher's own entries, in a course they already hold
     * OWNER_CAPABILITY in, and the qtype edit forms do the same. Known,
     * accepted consequence: an embed stops working in a course once its
     * entry's owner no longer holds OWNER_CAPABILITY there (e.g. they left
     * the course) - another teacher re-picks one of their own entries.
     *
     * The one other way in is a course grant (has_active_grant()): content
     * that legitimately arrives in a course its entry's owner does not
     * teach - a restored or imported course, a hotspot question reused
     * from a shared question bank - carries its authorisation with it.
     * See grant_for_course() for the only two things that create one.
     * has_capability() rather than is_enrolled() so category-level
     * managers and site admins (the owner of every entry migrated from the
     * old site-wide list - see db/upgrade.php's 2026080100 step) still
     * count, and so a deleted owner fails closed (has_capability() returns
     * false for a deleted user).
     *
     * Legacy plain-name segments (see omero_session::
     * get_credentials_for_subject()) are resolved here too, not just
     * numeric ids - otherwise a name would be a second, unchecked way to
     * reach exactly the same rows, since get_credentials_by_legacy_name()
     * matches any owner, including a teacher's own new-style entry that
     * happens to share an old name. Every matching row is considered,
     * oldest first (the migrated admin-owned original always predates any
     * teacher's later same-named entry), and the first one whose owner is
     * actually authorised wins - deterministic, unlike the bare
     * IGNORE_MULTIPLE pick get_credentials_by_legacy_name() itself makes.
     * Returning the resolved *id* (not a yes/no) is deliberate: callers
     * then authenticate as exactly the row that was checked, rather than
     * re-resolving the name a second time and possibly landing on a
     * different one.
     *
     * SUPERSEDED IN 1.9.0 - the binding above ("its owner teaches this
     * course") turned out to be too wide: it made every entry a teacher
     * owns reachable from every course they teach, used there or not.
     * Confirmed live: a student of one course changed the id in an embed's
     * URL to the same teacher's other entry, used only in a different
     * course, and was accepted. An entry is now usable in a course only
     * where it is recorded as in use there (local_omeroembed_subject_grants
     * - see record_owner_use() and grant_for_course() for everything that
     * writes a row), and it stays usable there after its owner leaves the
     * course, which the old rule also got wrong for archived courses.
     * Existing content was recorded by existing_use_scanner at upgrade.
     *
     * @param string $subject Raw {subject} path segment.
     * @param int $courseid The course the request is scoped to.
     * @param int $requesterid The user making the request, when there is one: lets an owner reach their own entry
     *        from a course they can author in before it is recorded as in use there. 0 (the default) for anything
     *        acting for other people - the heatmap capture task, issuing a backup token.
     * @return int|null The local_omeroembed_subjects.id to authenticate as, or null.
     */
    public static function resolve_for_course(string $subject, int $courseid, int $requesterid = 0): ?int {
        global $DB;

        if ($subject === '') {
            return null;
        }
        $conditions = ctype_digit($subject) ? ['id' => (int) $subject] : ['name' => $subject];
        $candidates = $DB->get_records('local_omeroembed_subjects', $conditions, 'id ASC', 'id, userid');

        // An entry in use in this course wins over one that merely could be.
        foreach ($candidates as $candidate) {
            if (self::has_active_grant((int) $candidate->id, $courseid)) {
                return (int) $candidate->id;
            }
        }
        // Not in use here yet: only its own owner may reach it, and only
        // from a course they can author in - what lets the authoring tool
        // and a question's edit form preview a slide before anything has
        // been recorded. Read-only for everyone else's purposes: this
        // records nothing, so tricking an owner into requesting such a URL
        // gives nobody else anything.
        if ($requesterid > 0) {
            $context = \context_course::instance($courseid);
            foreach ($candidates as $candidate) {
                if (
                    (int) $candidate->userid === $requesterid &&
                    has_capability(self::OWNER_CAPABILITY, $context, $requesterid)
                ) {
                    return (int) $candidate->id;
                }
            }
        }
        return null;
    }

    /**
     * The lookup omero_session.php itself needs to actually authenticate
     * as this subject - deliberately not checked against the *requesting*
     * user, see this class's own docblock for why. Callers serving a
     * course-scoped request must resolve the id via resolve_for_course()
     * first, not pass a raw request value straight through to here.
     *
     * @param int $id
     * @return array{username: string, password: string}|null
     */
    public static function get_credentials_by_id(int $id): ?array {
        global $DB;

        $record = $DB->get_record('local_omeroembed_subjects', ['id' => $id]);
        if (!$record) {
            return null;
        }
        return [
            'username' => $record->omerousername,
            'password' => \core\encryption::decrypt($record->omeropassword),
        ];
    }

    /**
     * Permanent backward-compat path for embeds pasted into course content
     * before this table existed, which only ever knew a plain string name
     * (the old site-wide list's own key) - never a row id. Matches
     * *any* owner, since the old list had no concept of ownership; the
     * migration in db/upgrade.php assigns these rows to the site admin,
     * but that's an implementation detail this lookup doesn't depend on.
     *
     * @param string $name
     * @return array{username: string, password: string}|null
     */
    public static function get_credentials_by_legacy_name(string $name): ?array {
        global $DB;

        $record = $DB->get_record('local_omeroembed_subjects', ['name' => $name], '*', IGNORE_MULTIPLE);
        if (!$record) {
            return null;
        }
        return [
            'username' => $record->omerousername,
            'password' => \core\encryption::decrypt($record->omeropassword),
        ];
    }
}
