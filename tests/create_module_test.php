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

use local_mcpconnector\external\create_module;

/**
 * create_module (and every creator built on create_module::add): the same
 * pre-add checks as core's "add an activity" form — mod/X:addinstance, the
 * module being enabled — and a bound on the section number.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\external\create_module
 */
#[\PHPUnit\Framework\Attributes\CoversClass(create_module::class)]
final class create_module_test extends \advanced_testcase {
    public function test_an_editing_teacher_creates_a_forum(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $result = create_module::execute((int) $course->id, 'forum', 1, 'Dudas');
        $result = create_module::clean_returnvalue(create_module::execute_returns(), $result);

        $this->assertSame('Dudas', $DB->get_field('forum', 'name', ['id' => $result['instanceid']]));
    }

    public function test_requires_the_module_addinstance_capability(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        // The teacher keeps manageactivities but may not add forums here.
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability(
            'mod/forum:addinstance',
            CAP_PROHIBIT,
            $roleid,
            \context_course::instance($course->id)->id,
            true
        );
        $this->setUser($teacher);

        $this->expectException(\required_capability_exception::class);
        create_module::execute((int) $course->id, 'forum', 0, 'No');
    }

    public function test_rejects_a_disabled_module(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        \core\plugininfo\mod::enable_plugin('forum', 0);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/disabled on this site/');
        create_module::execute((int) $course->id, 'forum', 0, 'No');
    }

    public function test_rejects_a_section_beyond_the_site_maximum_without_creating_sections(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('maxsections', 10, 'moodlecourse');
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $before = $DB->count_records('course_sections', ['course' => $course->id]);

        try {
            create_module::execute((int) $course->id, 'forum', 1000000, 'Lejos');
            $this->fail('a section far beyond maxsections was accepted');
        } catch (\moodle_exception $e) {
            $this->assertMatchesRegularExpression('/out of range/', $e->getMessage());
        }
        $this->assertSame($before, $DB->count_records('course_sections', ['course' => $course->id]));

        // Up to the maximum, missing sections are still created on demand.
        $result = create_module::execute((int) $course->id, 'forum', 10, 'Al límite');
        $this->assertNotEmpty($result['cmid']);
        $this->assertTrue($DB->record_exists('course_sections', ['course' => $course->id, 'section' => 10]));
    }
}
