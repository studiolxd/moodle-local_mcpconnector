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

use local_mcpconnector\external\unenrol_user;

#[\PHPUnit\Framework\Attributes\CoversClass(unenrol_user::class)]
/**
 * Tests for unenrol_user — removing enrolments of any method (the payment
 * one, enrol_fee, in particular), with core's rule: the method must allow it
 * and the caller needs enrol/<method>:unenrol.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\external\unenrol_user
 */
final class external_unenrol_user_test extends \advanced_testcase {
    /** @var \stdClass Course under test. */
    private \stdClass $course;

    /** @var int Student role id. */
    private int $studentroleid;

    /**
     * A course with the fee and self methods enabled site-wide.
     */
    protected function setUp(): void {
        global $CFG, $DB;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->enrol_plugins_enabled = 'manual,guest,self,cohort,fee';
        $this->course = $this->getDataGenerator()->create_course();
        $this->studentroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    }

    /**
     * Adds an enrolment instance of the given method to the course.
     *
     * @param string $enrol Method name (fee, self…).
     * @return \stdClass The instance record.
     */
    private function add_instance(string $enrol): \stdClass {
        global $DB;
        $fields = ['roleid' => $this->studentroleid, 'status' => ENROL_INSTANCE_ENABLED];
        if ($enrol === 'fee') {
            $fields += ['cost' => 25, 'currency' => 'EUR', 'customint1' => 0];
        }
        $id = enrol_get_plugin($enrol)->add_instance($this->course, $fields);
        return $DB->get_record('enrol', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * The course's manual instance (created with the course).
     *
     * @return \stdClass
     */
    private function manual_instance(): \stdClass {
        global $DB;
        return $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
    }

    /**
     * Enrols the user through the given instance, as its plugin would.
     *
     * @param \stdClass $instance
     * @param int $userid
     */
    private function enrol(\stdClass $instance, int $userid): void {
        enrol_get_plugin($instance->enrol)->enrol_user($instance, $userid, $this->studentroleid);
    }

    /**
     * Enrolment instance ids the user still has in the course.
     *
     * @param int $userid
     * @return int[]
     */
    private function remaining(int $userid): array {
        global $DB;
        $ids = $DB->get_fieldset_sql(
            'SELECT e.id FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
              WHERE ue.userid = ? AND e.courseid = ? ORDER BY e.id',
            [$userid, $this->course->id]
        );
        return array_map('intval', $ids);
    }

    /**
     * Runs the function and cleans its result as the webservice layer would.
     *
     * @param int $userid
     * @param string $enrol
     * @param int $instanceid
     * @return array
     */
    private function call(int $userid, string $enrol = '', int $instanceid = 0): array {
        $result = unenrol_user::execute($userid, (int) $this->course->id, $enrol, $instanceid);
        return unenrol_user::clean_returnvalue(unenrol_user::execute_returns(), $result);
    }

    public function test_removes_a_fee_enrolment(): void {
        $this->setAdminUser();
        $fee = $this->add_instance('fee');
        $user = $this->getDataGenerator()->create_user();
        $this->enrol($fee, (int) $user->id);
        $context = \context_course::instance($this->course->id);
        $this->assertTrue(is_enrolled($context, $user));

        $result = $this->call((int) $user->id);

        $this->assertCount(1, $result['unenrolled']);
        $this->assertSame('fee', $result['unenrolled'][0]['enrol']);
        $this->assertSame((int) $fee->id, $result['unenrolled'][0]['instanceid']);
        $this->assertSame([], $result['warnings']);
        $this->assertSame([], $this->remaining((int) $user->id));
        $this->assertFalse(is_enrolled($context, $user));
        // The plugin's own unenrol_user() ran: the student role went with it.
        $this->assertFalse(user_has_role_assignment($user->id, $this->studentroleid, $context->id));
    }

    public function test_enrol_filter_keeps_other_methods(): void {
        $this->setAdminUser();
        $fee = $this->add_instance('fee');
        $manual = $this->manual_instance();
        $user = $this->getDataGenerator()->create_user();
        $this->enrol($fee, (int) $user->id);
        $this->enrol($manual, (int) $user->id);

        $result = $this->call((int) $user->id, 'fee');

        $this->assertSame([(int) $fee->id], array_column($result['unenrolled'], 'instanceid'));
        $this->assertSame([(int) $manual->id], $this->remaining((int) $user->id));
    }

    public function test_several_instances_filtered_by_instance_or_all_at_once(): void {
        $this->setAdminUser();
        $self1 = $this->add_instance('self');
        $self2 = $this->add_instance('self');
        $manual = $this->manual_instance();
        $user = $this->getDataGenerator()->create_user();
        foreach ([$self1, $self2, $manual] as $instance) {
            $this->enrol($instance, (int) $user->id);
        }

        // One instance among several of the same method.
        $result = $this->call((int) $user->id, 'self', (int) $self2->id);
        $this->assertSame([(int) $self2->id], array_column($result['unenrolled'], 'instanceid'));
        $expected = [(int) $manual->id, (int) $self1->id];
        sort($expected);
        $this->assertSame($expected, $this->remaining((int) $user->id));

        // No filter: every remaining enrolment goes.
        $result = $this->call((int) $user->id);
        $removed = array_column($result['unenrolled'], 'instanceid');
        sort($removed);
        $this->assertSame($expected, $removed);
        $this->assertSame([], $this->remaining((int) $user->id));
    }

    public function test_user_without_matching_enrolment_is_an_error(): void {
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();

        try {
            $this->call((int) $user->id);
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_nouserenrolment', $e->errorcode);
        }

        // Enrolled, but not through the method asked for.
        $this->enrol($this->manual_instance(), (int) $user->id);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/no enrolment in course/');
        $this->call((int) $user->id, 'fee');
    }

    public function test_caller_without_the_capability_gets_an_exception(): void {
        $fee = $this->add_instance('fee');
        $user = $this->getDataGenerator()->create_user();
        $this->enrol($fee, (int) $user->id);

        // Editing teachers hold enrol/manual:unenrol but not enrol/fee:unenrol.
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);

        try {
            $this->call((int) $user->id);
            $this->fail('Expected a required_capability_exception');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
            $this->assertSame(get_capability_string('enrol/fee:unenrol'), $e->a);
        }
        $this->assertSame([(int) $fee->id], $this->remaining((int) $user->id));
    }

    public function test_partial_permission_removes_what_it_can_and_warns(): void {
        $fee = $this->add_instance('fee');
        $manual = $this->manual_instance();
        $user = $this->getDataGenerator()->create_user();
        $this->enrol($fee, (int) $user->id);
        $this->enrol($manual, (int) $user->id);

        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);

        $result = $this->call((int) $user->id);

        $this->assertSame([(int) $manual->id], array_column($result['unenrolled'], 'instanceid'));
        $this->assertCount(1, $result['warnings']);
        $this->assertSame('nopermission', $result['warnings'][0]['warningcode']);
        $this->assertSame([(int) $fee->id], $this->remaining((int) $user->id));
    }

    public function test_method_that_does_not_allow_unenrol_is_refused(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        require_once($CFG->dirroot . '/enrol/cohort/locallib.php');
        $this->setAdminUser();
        $cohort = $this->getDataGenerator()->create_cohort();
        $user = $this->getDataGenerator()->create_user();
        cohort_add_member($cohort->id, $user->id);
        enrol_get_plugin('cohort')->add_instance($this->course, [
            'customint1' => $cohort->id,
            'roleid' => $this->studentroleid,
        ]);
        enrol_cohort_sync(new \null_progress_trace(), (int) $this->course->id);
        $this->assertCount(1, $this->remaining((int) $user->id));

        try {
            $this->call((int) $user->id, 'cohort');
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_unenrolnotallowed', $e->errorcode);
        }
        $this->assertCount(1, $this->remaining((int) $user->id));
    }
}
