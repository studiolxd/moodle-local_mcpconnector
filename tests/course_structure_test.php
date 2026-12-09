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

use local_mcpconnector\external\add_block;
use local_mcpconnector\external\configure_block;
use local_mcpconnector\external\delete_recyclebin_items;
use local_mcpconnector\external\get_block_form;
use local_mcpconnector\external\get_course_reset_form;
use local_mcpconnector\external\get_job;
use local_mcpconnector\external\list_recyclebin;
use local_mcpconnector\external\remove_block;
use local_mcpconnector\external\reset_course;
use local_mcpconnector\external\restore_recyclebin_item;
use local_mcpconnector\external\set_course_image;
use local_mcpconnector\local\block_form;
use local_mcpconnector\local\recyclebin;
use local_mcpconnector\local\reset_form;
use local_mcpconnector\local\settings_form;
use local_mcpconnector\local\url_file;

#[\PHPUnit\Framework\Attributes\CoversClass(recyclebin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(block_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reset_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(settings_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(set_course_image::class)]
/**
 * Course and structure: recycle bins, blocks through their configuration
 * form, the course image and the course reset through its form.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\recyclebin
 * @covers     \local_mcpconnector\local\block_form
 * @covers     \local_mcpconnector\local\reset_form
 * @covers     \local_mcpconnector\local\settings_form
 * @covers     \local_mcpconnector\external\set_course_image
 */
final class course_structure_test extends \advanced_testcase {
    protected function tearDown(): void {
        url_file::set_test_fetcher(null);
        parent::tearDown();
    }

    public function test_the_course_bin_lists_restores_and_deletes(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('coursebinenable', 1, 'tool_recyclebin');
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $other = $this->getDataGenerator()->create_course();
        $pages = [];
        foreach (['One', 'Two', 'Three'] as $name) {
            $pages[$name] = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => $name,
                'section' => 2]);
            if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
                \core_courseformat\formatactions::cm($course->id)->delete((int) $pages[$name]->cmid);
            } else {
                course_delete_module($pages[$name]->cmid);
            }
        }

        $items = list_recyclebin::execute((int) $course->id)['items'];
        $this->assertEqualsCanonicalizing(['One', 'Two', 'Three'], array_column($items, 'name'));
        $this->assertSame(['page'], array_unique(array_column($items, 'modname')));
        $this->assertSame([2], array_unique(array_column($items, 'sectionnum')));
        $byname = array_column($items, 'id', 'name');

        $restored = restore_recyclebin_item::execute((int) $course->id, 0, $byname['One']);
        $cm = get_fast_modinfo($course->id)->get_cm($restored['cmid']);
        $this->assertSame(['One', 2], [$cm->name, (int) $cm->sectionnum]);

        // Another course's bin does not reach these items.
        try {
            delete_recyclebin_items::execute((int) $other->id, 0, [$byname['Two']]);
            $this->fail('Item of another bin');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_recyclebinitem', $e->errorcode);
        }
        $this->assertSame(1, delete_recyclebin_items::execute((int) $course->id, 0, [$byname['Two']])['deleted']);
        $this->assertSame(['Three'], array_column(list_recyclebin::execute((int) $course->id)['items'], 'name'));
        $this->assertSame(1, delete_recyclebin_items::execute((int) $course->id, 0, [], true)['deleted']);
        $this->assertSame([], list_recyclebin::execute((int) $course->id)['items']);

        set_config('coursebinenable', 0, 'tool_recyclebin');
        $this->expectExceptionMessage(get_string('error_recyclebindisabled', 'local_mcpconnector', 'coursebinenable'));
        list_recyclebin::execute((int) $course->id);
    }

    public function test_the_category_bin_restores_a_course_as_a_job(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('categorybinenable', 1, 'tool_recyclebin');
        $category = $this->getDataGenerator()->create_category();
        $course = $this->getDataGenerator()->create_course(['category' => $category->id, 'fullname' => 'Lost',
            'shortname' => 'LOST']);
        delete_course($course, false);

        $items = list_recyclebin::execute(0, (int) $category->id)['items'];
        $this->assertSame([['course', 'Lost', 'LOST']], array_map(fn($i) => [$i['type'], $i['name'], $i['shortname']], $items));

        $queued = restore_recyclebin_item::execute(0, (int) $category->id, $items[0]['id'], true);
        $this->assertSame('queued', $queued['status']);
        $this->runAdhocTasks(task\course_transfer::class);
        $this->expectOutputRegex('/recyclebinrestore\) done/');
        $job = get_job::execute($queued['jobid']);
        $this->assertSame('done', $job['status']);
        $this->assertSame('LOST', get_course($job['courseid'])->shortname);
        $this->assertSame([], list_recyclebin::execute(0, (int) $category->id)['items']);
    }

    public function test_the_bin_needs_its_capabilities(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->expectException(\required_capability_exception::class);
        list_recyclebin::execute((int) $course->id);
    }

    public function test_a_block_is_added_configured_and_removed_through_its_form(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        $form = get_block_form::execute(0, (int) $course->id, 'html');
        $this->assertSame(['config_title', 'config_text'], array_column($form['fields'], 'name'));
        $this->assertTrue($form['formwhenadding']);

        $added = add_block::execute((int) $course->id, 'html', '', json_encode(['title' => 'News', 'text' => '<p>Hi</p>']));
        $id = $added['blockinstanceid'];
        $config = unserialize_object(base64_decode($DB->get_field('block_instances', 'configdata', ['id' => $id])));
        $this->assertSame(['News', '<p>Hi</p>'], [$config->title, $config->text]);
        $this->assertSame('course-view-*', $DB->get_field('block_instances', 'pagetypepattern', ['id' => $id]));

        $result = configure_block::execute($id, json_encode(['config_title' => 'Notices', 'bui_visible' => 0]));
        $this->assertSame(['config_title', 'bui_visible'], array_column($result['changes'], 'name'));
        $this->assertSame('0', (string) $DB->get_field('block_positions', 'visible', ['blockinstanceid' => $id]));

        // The block's own validation; nothing saved.
        try {
            configure_block::execute($id, json_encode(['text' => '']));
            $this->fail('An HTML block needs content');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingsinvalid', $e->errorcode);
        }
        try {
            add_block::execute((int) $course->id, 'html', '', json_encode(['title' => 'Empty']));
            $this->fail('Refused before adding');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingsinvalid', $e->errorcode);
        }
        $this->assertSame(1, $DB->count_records('block_instances', ['blockname' => 'html']));

        // A block without a form when added: as "Add a block".
        $calendar = add_block::execute((int) $course->id, 'calendar_month')['blockinstanceid'];
        $this->assertTrue($DB->record_exists('block_instances', ['id' => $calendar, 'blockname' => 'calendar_month']));

        $this->assertTrue(remove_block::execute($id)['success']);
        $this->assertFalse($DB->record_exists('block_instances', ['id' => $id]));
    }

    public function test_blocks_need_the_course_page_rights(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->expectException(\required_capability_exception::class);
        add_block::execute((int) $course->id, 'calendar_month');
    }

    public function test_the_course_image_is_set_and_removed(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        // A 1x1 PNG.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        url_file::set_test_fetcher(fn(string $url): string => str_ends_with($url, '.png') ? $png : 'not an image');
        $context = \context_course::instance($course->id);
        $area = fn() => array_map(
            fn($f) => $f->get_filename(),
            array_values(get_file_storage()->get_area_files($context->id, 'course', 'overviewfiles', 0, 'id', false))
        );

        $result = set_course_image::execute((int) $course->id, 'https://images.example.com/cover.png');
        $this->assertSame(['cover.png', 0], [$result['filename'], $result['replaced']]);
        $result = set_course_image::execute((int) $course->id, 'https://images.example.com/new.png', 'banner.png');
        $this->assertSame(1, $result['replaced']);
        $this->assertSame(['banner.png'], $area());

        try {
            set_course_image::execute((int) $course->id, 'https://images.example.com/fake', 'fake.jpg');
            $this->fail('Not an image');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_courseimagenotimage', $e->errorcode);
        }
        $this->assertSame(['banner.png'], $area());

        set_course_image::execute((int) $course->id);
        $this->assertSame([], $area());
    }

    public function test_a_reset_does_only_what_is_named(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['startdate' => mktime(0, 0, 0, 9, 1, 2026)]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_event(['courseid' => $course->id, 'eventtype' => 'course']);

        $names = array_column(get_course_reset_form::execute((int) $course->id)['fields'], 'value', 'name');
        $this->assertSame('0', $names['reset_events']);
        $this->assertSame('1', array_column(
            get_course_reset_form::execute((int) $course->id, true)['fields'],
            'value',
            'name'
        )['reset_events']);

        try {
            reset_course::execute((int) $course->id);
            $this->fail('A reset must name what it does');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_resetnothing', $e->errorcode);
        }

        $check = reset_course::execute((int) $course->id, json_encode(['reset_events' => 1]), false, true);
        $this->assertSame(['reset_events'], array_column($check['actions'], 'name'));
        $this->assertSame([], $check['status']);
        $this->assertSame(1, $DB->count_records('event', ['courseid' => $course->id, 'eventtype' => 'course']));

        $start = mktime(0, 0, 0, 1, 11, 2027);
        $done = reset_course::execute((int) $course->id, json_encode(['reset_events' => 1, 'reset_start_date' => $start]));
        $this->assertNotEmpty($done['status']);
        $this->assertSame([''], array_unique(array_column($done['status'], 'error')));
        $this->assertSame(0, $DB->count_records('event', ['courseid' => $course->id, 'eventtype' => 'course']));
        $this->assertSame($start, (int) $DB->get_field('course', 'startdate', ['id' => $course->id]));
        // Not named: still there.
        $this->assertTrue($DB->record_exists('groups', ['id' => $group->id]));
        $this->assertTrue(is_enrolled(\context_course::instance($course->id), $student));

        // Unenrolling students, as a job.
        $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        $queued = reset_course::execute((int) $course->id, json_encode(['unenrol_users' => [$studentrole]]), false, false, true);
        $this->assertGreaterThan(0, $queued['jobid']);
        $this->runAdhocTasks(task\course_transfer::class);
        $this->expectOutputRegex('/\(reset\) done/');
        $this->assertSame('done', get_job::execute($queued['jobid'])['status']);
        $this->assertFalse(is_enrolled(\context_course::instance($course->id), $student));
    }

    public function test_a_reset_needs_the_reset_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->expectException(\required_capability_exception::class);
        reset_course::execute((int) $course->id, json_encode(['reset_events' => 1]));
    }
}
