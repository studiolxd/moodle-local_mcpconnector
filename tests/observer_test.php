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

/**
 * Tests for the event observers: they must stay cheap on the events that fire
 * in bulk, and only queue work when it can matter.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\observer
 */
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
final class observer_test extends \advanced_testcase {
    /**
     * Number of queued ad-hoc tasks of a class.
     *
     * @param string $classname
     * @return int
     */
    private function queued(string $classname): int {
        return count(\core\task\manager::get_adhoc_tasks($classname));
    }

    public function test_role_assignment_queues_nothing_without_auto_sync(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();

        $generator->enrol_user($user->id, $course->id, 'student');

        $this->assertSame(0, $this->queued(task\sync_user_adhoc::class));
    }

    public function test_relevant_role_assignment_queues_one_sync(): void {
        $this->resetAfterTest();
        set_config('auto_sync_student', 1, 'local_mcpconnector');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();

        $generator->enrol_user($user->id, $course->id, 'student');

        $this->assertSame(1, $this->queued(task\sync_user_adhoc::class));
    }

    public function test_irrelevant_role_assignment_queues_nothing(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('auto_sync_student', 1, 'local_mcpconnector');
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $roleid = $generator->create_role(['shortname' => 'reviewer']);

        role_assign($roleid, $user->id, \context_system::instance()->id);

        $this->assertSame(0, $this->queued(task\sync_user_adhoc::class));
        $this->assertTrue($DB->record_exists('role_assignments', ['userid' => $user->id, 'roleid' => $roleid]));
    }

    public function test_deleting_a_user_without_keys_queues_nothing(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        delete_user($user);

        $this->assertSame(0, $this->queued(task\delete_user_keys_adhoc::class));
    }

    public function test_deleting_a_user_with_a_live_key_queues_the_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_mcpconnector_keys', (object) [
            'userid' => $user->id,
            'panelkeyid' => 'live-key',
            'status' => 'active',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        delete_user($user);

        $this->assertSame(1, $this->queued(task\delete_user_keys_adhoc::class));
    }
}
