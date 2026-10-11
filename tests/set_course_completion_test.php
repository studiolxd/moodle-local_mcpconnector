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

use local_mcpconnector\external\set_course_completion;

#[\PHPUnit\Framework\Attributes\CoversClass(set_course_completion::class)]
/**
 * set_course_completion: like course/completion.php, criteria are locked once
 * learners have course-completion data — replacing them (which wipes that
 * data) needs an explicit unlock.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\external\set_course_completion
 */
final class set_course_completion_test extends \advanced_testcase {
    /**
     * A completion-enabled course with one manually-completed forum, its
     * criteria set, and a student who already has completion data for it.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass} Course, forum, student.
     */
    private function locked_course(): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        $CFG->enablecompletion = 1;

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $forum = $this->getDataGenerator()->create_module(
            'forum',
            ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]
        );
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        set_course_completion::execute((int) $course->id, [(int) $forum->cmid]);

        // What the completion cron writes once a learner meets a criterion —
        // the data that locks the criteria (completion_info::is_course_locked).
        $criterion = $DB->get_record(
            'course_completion_criteria',
            ['course' => $course->id, 'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY],
            '*',
            MUST_EXIST
        );
        $DB->insert_record('course_completion_crit_compl', (object) [
            'userid' => $student->id,
            'course' => $course->id,
            'criteriaid' => $criterion->id,
            'timecompleted' => time(),
        ]);

        return [$course, $forum, $student];
    }

    public function test_locked_criteria_are_not_replaced_without_unlock(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $forum] = $this->locked_course();

        try {
            set_course_completion::execute((int) $course->id, [(int) $forum->cmid], 5.0);
            $this->fail('locked criteria were replaced without unlock');
        } catch (\moodle_exception $e) {
            $this->assertMatchesRegularExpression('/locked/', $e->getMessage());
        }

        // Nothing changed: the learner's progress and the criteria survive.
        $this->assertSame(1, $DB->count_records('course_completion_crit_compl', ['course' => $course->id]));
        $this->assertFalse($DB->record_exists(
            'course_completion_criteria',
            ['course' => $course->id, 'criteriatype' => COMPLETION_CRITERIA_TYPE_GRADE]
        ));
    }

    public function test_unlock_deletes_the_completion_data_and_replaces_the_criteria(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $forum] = $this->locked_course();

        $result = set_course_completion::execute(
            (int) $course->id,
            [(int) $forum->cmid],
            5.0,
            'all',
            'all',
            true
        );
        $result = set_course_completion::clean_returnvalue(set_course_completion::execute_returns(), $result);

        $this->assertSame(1, $result['activities']);
        $this->assertTrue($result['gradecriterion']);
        $this->assertSame(0, $DB->count_records('course_completion_crit_compl', ['course' => $course->id]));
        $this->assertTrue($DB->record_exists(
            'course_completion_criteria',
            ['course' => $course->id, 'criteriatype' => COMPLETION_CRITERIA_TYPE_GRADE]
        ));
    }

    public function test_unlocked_course_needs_no_unlock(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->libdir . '/completionlib.php');
        $CFG->enablecompletion = 1;
        // Tracking must be on while the forum is created (add_moduleinfo
        // drops its completion setting otherwise), then off at course level.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $forum = $this->getDataGenerator()->create_module(
            'forum',
            ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]
        );
        $DB->set_field('course', 'enablecompletion', 0, ['id' => $course->id]);

        $result = set_course_completion::execute((int) $course->id, [(int) $forum->cmid]);

        $this->assertSame(1, $result['activities']);
        // Course completion tracking is switched on along the way.
        $this->assertSame(1, (int) $DB->get_field('course', 'enablecompletion', ['id' => $course->id]));
    }
}
