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

namespace local_mcpconnector;

use local_mcpconnector\external\issue_badge;

#[\PHPUnit\Framework\Attributes\CoversClass(issue_badge::class)]
/**
 * Tests for issue_badge — awarding must go through the core path (manual
 * award + criteria review, row in badge_issued), be idempotent, and enforce
 * the same rules as the manual-award form (badges/award.php).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\external\issue_badge
 */
final class external_issue_badge_test extends \advanced_testcase {
    /**
     * Creates an ACTIVE badge, by default awardable by hand by editing
     * teachers (overall criterion + "manual issue by role").
     *
     * @param int $courseid 0 for a site badge, else a course badge.
     * @param string|null $role Role shortname the manual criterion accepts;
     *     null creates the badge WITHOUT a manual criterion.
     * @return int Badge id.
     */
    private function make_active_badge(int $courseid = 0, ?string $role = 'editingteacher'): int {
        global $CFG, $DB, $USER;
        require_once($CFG->libdir . '/badgeslib.php');
        $CFG->enablebadges = 1;
        $CFG->badges_allowcoursebadges = 1;

        $now = time();
        $badgeid = $DB->insert_record('badge', (object) [
            'name' => 'Curso FPE superado',
            'description' => 'repro',
            'timecreated' => $now,
            'timemodified' => $now,
            'usercreated' => $USER->id,
            'usermodified' => $USER->id,
            'issuername' => 'Studio LXD',
            'issuerurl' => 'https://learn.example.test',
            'issuercontact' => 'hello@example.test',
            'expiredate' => null,
            'expireperiod' => null,
            'type' => $courseid ? BADGE_TYPE_COURSE : BADGE_TYPE_SITE,
            'courseid' => $courseid ?: null,
            'message' => 'You won!',
            'messagesubject' => 'Badge',
            'attachment' => 1,
            'notification' => 0,
            'status' => BADGE_STATUS_ACTIVE,
            'version' => '1',
            'language' => 'en',
            'imageauthorname' => '',
            'imageauthoremail' => '',
            'imageauthorurl' => '',
            'imagecaption' => '',
        ]);

        if ($role !== null) {
            // The same two criteria core's badge generator (create_criteria)
            // builds, through the API available since before 4.2.
            $roleid = (int) $DB->get_field('role', 'id', ['shortname' => $role], MUST_EXIST);
            \award_criteria::build([
                'badgeid' => $badgeid,
                'criteriatype' => BADGE_CRITERIA_TYPE_OVERALL,
            ])->save(['agg' => BADGE_CRITERIA_AGGREGATION_ALL]);
            \award_criteria::build([
                'badgeid' => $badgeid,
                'criteriatype' => BADGE_CRITERIA_TYPE_MANUAL,
            ])->save(['role_' . $roleid => $roleid]);
        }
        return (int) $badgeid;
    }

    public function test_awards_an_active_badge_and_is_idempotent(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $badgeid = $this->make_active_badge();
        $user = $this->getDataGenerator()->create_user();

        $result = issue_badge::execute($badgeid, (int) $user->id);
        // Moodle 4.2's badges_bake() reports 'Error baking badge image!' through
        // debugging() when it runs headless; 4.5 onwards no longer does. It comes
        // from core and says nothing about this plugin, so discard it.
        $this->resetDebugging();
        $result = issue_badge::clean_returnvalue(issue_badge::execute_returns(), $result);
        $this->assertTrue($result['success']);
        $this->assertFalse($result['alreadyissued']);
        $this->assertTrue($DB->record_exists('badge_issued', [
            'badgeid' => $badgeid,
            'userid' => $user->id,
        ]));

        // Second award: no duplicate row, flagged as already issued.
        $again = issue_badge::execute($badgeid, (int) $user->id);
        $this->resetDebugging();
        $again = issue_badge::clean_returnvalue(issue_badge::execute_returns(), $again);
        $this->assertTrue($again['success']);
        $this->assertTrue($again['alreadyissued']);
        $this->assertSame(1, $DB->count_records('badge_issued', [
            'badgeid' => $badgeid,
            'userid' => $user->id,
        ]));
    }

    public function test_rejects_an_inactive_badge(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $badgeid = $this->make_active_badge();
        $DB->set_field('badge', 'status', BADGE_STATUS_INACTIVE, ['id' => $badgeid]);
        $user = $this->getDataGenerator()->create_user();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/not active/');
        issue_badge::execute($badgeid, (int) $user->id);
    }

    public function test_rejects_unknown_user(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $badgeid = $this->make_active_badge();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/user .* not found/i');
        issue_badge::execute($badgeid, 999999);
    }

    public function test_requires_award_capability(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $badgeid = $this->make_active_badge();
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        issue_badge::execute($badgeid, (int) $student->id);
    }

    public function test_rejects_a_badge_without_manual_criterion(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $badgeid = $this->make_active_badge(0, null);
        $user = $this->getDataGenerator()->create_user();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/cannot be awarded manually/');
        issue_badge::execute($badgeid, (int) $user->id);
    }

    public function test_rejects_course_badges_when_they_are_disabled(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $badgeid = $this->make_active_badge((int) $course->id);
        $CFG->badges_allowcoursebadges = 0;

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/badges_allowcoursebadges/');
        issue_badge::execute($badgeid, (int) $student->id);
    }

    public function test_a_teacher_holding_the_accepted_role_awards_a_course_badge(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setAdminUser();
        $badgeid = $this->make_active_badge((int) $course->id, 'editingteacher');
        $this->setUser($teacher);

        $result = issue_badge::execute($badgeid, (int) $student->id);
        $this->resetDebugging();
        $result = issue_badge::clean_returnvalue(issue_badge::execute_returns(), $result);

        $this->assertTrue($result['success']);
        $this->assertFalse($result['alreadyissued']);
        // Recorded exactly like the form does it: as a manual award by the
        // teacher's role, which then satisfied the criteria.
        $editingteacher = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $this->assertTrue($DB->record_exists('badge_manual_award', [
            'badgeid' => $badgeid,
            'recipientid' => $student->id,
            'issuerid' => $teacher->id,
            'issuerrole' => $editingteacher,
        ]));
        $this->assertTrue($DB->record_exists('badge_issued', ['badgeid' => $badgeid, 'userid' => $student->id]));
    }

    public function test_rejects_an_issuer_without_an_accepted_role(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setAdminUser();
        // Only managers may award it; the teacher can award badges in
        // general (moodle/badges:awardbadge) but does not hold that role.
        $badgeid = $this->make_active_badge((int) $course->id, 'manager');
        $this->setUser($teacher);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/do not hold any of the roles/');
        issue_badge::execute($badgeid, (int) $student->id);
    }

    public function test_rejects_a_course_badge_for_a_user_not_enrolled(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $outsider = $this->getDataGenerator()->create_user();
        $badgeid = $this->make_active_badge((int) $course->id);

        try {
            issue_badge::execute($badgeid, (int) $outsider->id);
            $this->fail('a user outside the course received its badge');
        } catch (\moodle_exception $e) {
            $this->assertMatchesRegularExpression('/not enrolled in course/', $e->getMessage());
        }
        $this->assertFalse($DB->record_exists('badge_issued', ['badgeid' => $badgeid]));
        $this->assertFalse($DB->record_exists('badge_manual_award', ['badgeid' => $badgeid]));
    }
}
