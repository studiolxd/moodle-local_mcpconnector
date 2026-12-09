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

use local_mcpconnector\external\add_enrol_instance;
use local_mcpconnector\external\delete_enrol_instance;
use local_mcpconnector\external\enrol_users;
use local_mcpconnector\external\get_enrol_instance_form;
use local_mcpconnector\external\get_enrol_instances;
use local_mcpconnector\external\get_role_permissions;
use local_mcpconnector\external\set_role_permission;
use local_mcpconnector\external\update_enrol_instance;
use local_mcpconnector\local\enrol_form;
use local_mcpconnector\local\permissions;

#[\PHPUnit\Framework\Attributes\CoversClass(enrol_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(permissions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(enrol_users::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_enrol_instances::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(delete_enrol_instance::class)]
/**
 * Enrolment methods through their own forms, enrolling users with the
 * welcome message under control, and role permission overrides.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\enrol_form
 * @covers     \local_mcpconnector\local\permissions
 * @covers     \local_mcpconnector\external\enrol_users
 * @covers     \local_mcpconnector\external\get_enrol_instances
 * @covers     \local_mcpconnector\external\delete_enrol_instance
 */
final class enrolment_permissions_test extends \advanced_testcase {
    /**
     * The methods of a course, by plugin.
     *
     * @param int $courseid
     * @return array<string,array>
     */
    private static function methods(int $courseid): array {
        $result = get_enrol_instances::execute($courseid);
        $result = \core_external\external_api::clean_returnvalue(get_enrol_instances::execute_returns(), $result);
        $methods = [];
        foreach ($result['instances'] as $instance) {
            $methods[$instance['enrol']][] = $instance;
        }
        return $methods;
    }

    public function test_methods_are_listed_added_changed_and_deleted_through_their_form(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $DB->delete_records('enrol', ['courseid' => $course->id, 'enrol' => 'self']);

        $methods = self::methods((int) $course->id);
        $this->assertTrue($methods['manual'][0]['canenrol']);
        $this->assertFalse($methods['guest'][0]['canenrol']);

        $form = get_enrol_instance_form::execute(0, (int) $course->id, 'self');
        $names = array_column($form['fields'], 'name');
        $this->assertContains('password', $names);
        $this->assertContains('enrolperiod', $names);

        $result = add_enrol_instance::execute((int) $course->id, 'self', json_encode([
            'name' => 'Self MCP',
            'password' => 'secret-123',
            'enrolperiod' => 604800,
        ]));
        $instance = $DB->get_record('enrol', ['id' => $result['instanceid']], '*', MUST_EXIST);
        $this->assertSame('Self MCP', $instance->name);
        $this->assertSame('secret-123', $instance->password);
        $this->assertEquals(604800, $instance->enrolperiod);
        $this->assertEquals(ENROL_INSTANCE_ENABLED, $instance->status);

        // The plugin validates: dates the wrong way round save nothing.
        try {
            update_enrol_instance::execute((int) $instance->id, json_encode([
                'enrolstartdate' => 1900000000,
                'enrolenddate' => 1800000000,
            ]));
            $this->fail('The plugin should have rejected the dates');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('enrolenddate', $e->getMessage());
        }
        $this->assertEquals(0, $DB->get_field('enrol', 'enrolenddate', ['id' => $instance->id]));

        $result = update_enrol_instance::execute((int) $instance->id, json_encode(['status' => ENROL_INSTANCE_DISABLED]));
        $this->assertSame('status', $result['changes'][0]['name']);
        $this->assertEquals(ENROL_INSTANCE_DISABLED, $DB->get_field('enrol', 'status', ['id' => $instance->id]));

        // Guest access: only one per course.
        try {
            add_enrol_instance::execute((int) $course->id, 'guest');
            $this->fail('A second guest access should be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_enrolcannotadd', $e->errorcode);
        }

        // Users enrolled: deleting needs to say so.
        $user = $this->getDataGenerator()->create_user();
        enrol_get_plugin('self')->enrol_user($instance, $user->id, 5);
        try {
            delete_enrol_instance::execute((int) $instance->id);
            $this->fail('Deleting with users should need deleteenrolments');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_enrolhasusers', $e->errorcode);
        }
        $this->assertTrue($DB->record_exists('enrol', ['id' => $instance->id]));
        $result = delete_enrol_instance::execute((int) $instance->id, true);
        $this->assertSame(1, $result['unenrolled']);
        $this->assertFalse($DB->record_exists('enrol', ['id' => $instance->id]));
        $this->assertFalse(is_enrolled(\context_course::instance($course->id), $user));
    }

    public function test_methods_need_the_plugin_config_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->setUser($teacher);
        $this->expectException(\required_capability_exception::class);
        add_enrol_instance::execute((int) $course->id, 'self');
    }

    public function test_users_are_enrolled_with_role_dates_and_the_welcome_message_under_control(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        // The welcome message comes from the course contact (a teacher).
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $manual = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $DB->set_field('enrol', 'customint1', ENROL_SEND_EMAIL_FROM_COURSE_CONTACT, ['id' => $manual->id]);
        $one = $this->getDataGenerator()->create_user();
        $two = $this->getDataGenerator()->create_user();
        $teacherrole = (int) $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        $hook = class_exists(\core_enrol\hook\after_user_enrolled::class);
        $welcomes = fn(array $messages): int => count(array_filter(
            $messages,
            fn($m) => $m->component === 'moodle' && $m->eventtype === 'enrolcoursewelcomemessage'
        ));

        $sink = $this->redirectMessages();
        $result = enrol_users::execute((int) $course->id, [['userid' => $one->id]]);
        $this->assertSame($hook ? 'method' : 'unsupported', $result['welcome']);
        $this->assertSame([['userid' => (int) $one->id, 'status' => 'enrolled']], $result['users']);
        $this->assertSame($hook ? 1 : 0, $welcomes($sink->get_messages()));
        $sink->clear();

        $end = time() + WEEKSECS;
        $result = enrol_users::execute((int) $course->id, [[
            'userid' => $two->id,
            'roleid' => $teacherrole,
            'timeend' => $end,
            'suspend' => true,
        ]], 0, false);
        $this->assertSame($hook ? 'suppressed' : 'unsupported', $result['welcome']);
        $this->assertSame(0, $welcomes($sink->get_messages()));
        $sink->close();
        // The course's own setting is untouched.
        $this->assertEquals(ENROL_SEND_EMAIL_FROM_COURSE_CONTACT, $DB->get_field('enrol', 'customint1', ['id' => $manual->id]));

        $context = \context_course::instance($course->id);
        $this->assertTrue(user_has_role_assignment($two->id, $teacherrole, $context->id));
        $ue = $DB->get_record('user_enrolments', ['enrolid' => $manual->id, 'userid' => $two->id], '*', MUST_EXIST);
        $this->assertEquals($end, $ue->timeend);
        $this->assertEquals(ENROL_USER_SUSPENDED, $ue->status);

        // All or nothing: a bad user leaves the good one out too.
        $three = $this->getDataGenerator()->create_user();
        try {
            enrol_users::execute((int) $course->id, [['userid' => $three->id], ['userid' => 999999]]);
            $this->fail('An unknown user should be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_enroluser', $e->errorcode);
        }
        $this->assertFalse(is_enrolled($context, $three));

        // Only methods that allow it.
        $self = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'self'], '*', MUST_EXIST);
        $this->expectExceptionMessage(get_string('error_enrolnotallowed', 'local_mcpconnector', 'self'));
        enrol_users::execute((int) $course->id, [['userid' => $three->id]], (int) $self->id);
    }

    public function test_enrolling_needs_a_role_the_user_can_assign(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($teacher);
        $manager = (int) $DB->get_field('role', 'id', ['shortname' => 'manager']);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('you cannot assign role ' . $manager);
        enrol_users::execute((int) $course->id, [['userid' => $user->id, 'roleid' => $manager]]);
    }

    public function test_permissions_are_overridden_read_and_removed(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);
        $student = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        $capability = 'mod/forum:startdiscussion';

        $result = set_role_permission::execute(0, 'module', (int) $forum->cmid, $student, $capability, 'prevent');
        $this->assertSame(['inherit', 'prevent', 'prevent'], [$result['before'], $result['here'], $result['effective']]);

        $read = get_role_permissions::execute(0, 'module', (int) $forum->cmid, $student, [$capability, 'moodle/site:config']);
        $read = \core_external\external_api::clean_returnvalue(get_role_permissions::execute_returns(), $read);
        $this->assertSame([['roleid' => $student, 'capability' => $capability, 'permission' => 'prevent']], $read['overrides']);
        $this->assertTrue($read['capabilities'][0]['applies']);
        $this->assertSame('prevent', $read['capabilities'][0]['roles'][0]['effective']);
        $this->assertFalse($read['capabilities'][1]['applies']);

        // A prohibit in the course locks it for the forum.
        $coursecontext = \context_course::instance($course->id);
        set_role_permission::execute((int) $coursecontext->id, '', 0, $student, $capability, 'prohibit');
        try {
            set_role_permission::execute(0, 'module', (int) $forum->cmid, $student, $capability, 'allow');
            $this->fail('A prohibit above should lock it');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_permlocked', $e->errorcode);
        }
        // A prohibit is lifted by setting something else, as the page's "unprohibit".
        $result = set_role_permission::execute((int) $coursecontext->id, '', 0, $student, $capability, 'allow');
        $this->assertSame('prohibit', $result['before']);
        $this->assertSame('allow', $result['effective']);
        // Allow where the role definition already allows: no override needed.
        $this->assertSame('inherit', $result['here']);

        $result = set_role_permission::execute(0, 'module', (int) $forum->cmid, $student, $capability, 'inherit');
        $this->assertSame('inherit', $result['here']);
        $this->assertFalse($DB->record_exists('role_capabilities', [
            'contextid' => \context_module::instance($forum->cmid)->id,
            'capability' => $capability,
        ]));
    }

    public function test_permissions_refuse_the_system_context_and_unknown_capabilities(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        try {
            set_role_permission::execute(SYSCONTEXTID, '', 0, $student, 'mod/forum:startdiscussion', 'allow');
            $this->fail('The system context should be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_permsystem', $e->errorcode);
        }
        $this->expectExceptionMessage(get_string('error_permcapability', 'local_mcpconnector', 'moodle/site:config'));
        set_role_permission::execute(0, 'course', (int) $course->id, $student, 'moodle/site:config', 'allow');
    }

    public function test_safe_overrides_only_reach_capabilities_without_risks(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        $context = \context_course::instance($course->id);
        $editingteacher = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        // Editing teachers have safeoverride, not override.
        assign_capability('moodle/role:override', CAP_PROHIBIT, $editingteacher, $context->id, true);
        $this->setUser($teacher);

        $result = set_role_permission::execute(0, 'course', (int) $course->id, $student, 'mod/forum:startdiscussion', 'prevent');
        $this->assertSame('prevent', $result['here']);
        $this->expectExceptionMessage(get_string('error_permunsafe', 'local_mcpconnector', 'moodle/course:managefiles'));
        set_role_permission::execute(0, 'course', (int) $course->id, $student, 'moodle/course:managefiles', 'allow');
    }
}
