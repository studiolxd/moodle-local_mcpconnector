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

use local_mcpconnector\external\update_assign;
use local_mcpconnector\external\update_grade_category;

/**
 * Grading settings: scales must belong to the course (or the site),
 * aggregation methods must be real ones, switching a completion rule OFF must
 * not force automatic tracking, and an assignment's multiple marking must
 * survive unrelated updates.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\external\update_assign
 * @covers     \local_mcpconnector\external\update_grade_category
 */
#[\PHPUnit\Framework\Attributes\CoversClass(update_assign::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(update_grade_category::class)]
final class grading_settings_test extends \advanced_testcase {
    public function test_assign_rejects_a_scale_from_another_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $other = $generator->create_course();
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $foreign = $generator->create_scale(['courseid' => $other->id, 'scale' => 'No,Sí']);

        try {
            update_assign::execute((int) $assign->cmid, scaleid: (int) $foreign->id);
            $this->fail('a scale of another course was accepted');
        } catch (\moodle_exception $e) {
            $this->assertMatchesRegularExpression('/cannot be used in course/', $e->getMessage());
        }
        $this->assertGreaterThan(0, (int) $DB->get_field('assign', 'grade', ['id' => $assign->id]));
    }

    public function test_assign_accepts_a_site_scale_and_a_course_scale(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $sitescale = $generator->create_scale(['courseid' => 0, 'scale' => 'Mal,Bien']);
        $coursescale = $generator->create_scale(['courseid' => $course->id, 'scale' => 'No apto,Apto']);

        update_assign::execute((int) $assign->cmid, scaleid: (int) $sitescale->id);
        $this->assertSame(-(int) $sitescale->id, (int) $DB->get_field('assign', 'grade', ['id' => $assign->id]));

        update_assign::execute((int) $assign->cmid, scaleid: (int) $coursescale->id);
        $this->assertSame(-(int) $coursescale->id, (int) $DB->get_field('assign', 'grade', ['id' => $assign->id]));
    }

    public function test_turning_completionsubmit_off_keeps_the_tracking_mode(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->libdir . '/completionlib.php');
        $CFG->enablecompletion = 1;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $assign = $generator->create_module(
            'assign',
            ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]
        );

        update_assign::execute((int) $assign->cmid, completionsubmit: 0);

        $this->assertSame(
            COMPLETION_TRACKING_MANUAL,
            (int) $DB->get_field('course_modules', 'completion', ['id' => $assign->cmid])
        );

        // Enabling the rule is what switches to automatic tracking.
        update_assign::execute((int) $assign->cmid, completionsubmit: 1);
        $this->assertSame(
            COMPLETION_TRACKING_AUTOMATIC,
            (int) $DB->get_field('course_modules', 'completion', ['id' => $assign->cmid])
        );
    }

    public function test_assign_updates_keep_multiple_marking(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        if (!$DB->get_manager()->field_exists('assign', 'markercount')) {
            $this->markTestSkipped('multiple marking exists from Moodle 5.2');
        }
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $DB->update_record('assign', (object) [
            'id' => $assign->id,
            'markercount' => 2,
            'multimarkmethod' => 'average',
        ]);

        update_assign::execute((int) $assign->cmid, duedate: time() + WEEKSECS);

        $record = $DB->get_record('assign', ['id' => $assign->id], '*', MUST_EXIST);
        $this->assertSame(2, (int) $record->markercount);
        $this->assertSame('average', $record->multimarkmethod);
    }

    public function test_grade_category_rejects_a_foreign_scale_and_an_unknown_aggregation(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->libdir . '/gradelib.php');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $other = $generator->create_course();
        $category = $generator->create_grade_category(['courseid' => $course->id, 'fullname' => 'Módulo 1']);
        $foreign = $generator->create_scale(['courseid' => $other->id, 'scale' => 'No,Sí']);

        try {
            update_grade_category::execute((int) $course->id, (int) $category->id, scaleid: (int) $foreign->id);
            $this->fail('a scale of another course was accepted');
        } catch (\moodle_exception $e) {
            $this->assertMatchesRegularExpression('/cannot be used in course/', $e->getMessage());
        }

        try {
            // 3 is not a GRADE_AGGREGATE_* value.
            update_grade_category::execute((int) $course->id, (int) $category->id, 'Renombrada', 3);
            $this->fail('an unknown aggregation was accepted');
        } catch (\moodle_exception $e) {
            $this->assertMatchesRegularExpression('/not a valid aggregation method/', $e->getMessage());
        }
        // Rejected before the first write: the rename did not happen either.
        $this->assertSame('Módulo 1', \grade_category::fetch(['id' => $category->id])->fullname);

        $result = update_grade_category::execute(
            (int) $course->id,
            (int) $category->id,
            aggregation: GRADE_AGGREGATE_SUM
        );
        $this->assertTrue($result['success']);
    }
}
