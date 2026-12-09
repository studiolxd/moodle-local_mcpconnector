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

use local_mcpconnector\external\create_badge;
use local_mcpconnector\external\create_grade_item;
use local_mcpconnector\external\delete_badge_criteria;
use local_mcpconnector\external\delete_grade_item;
use local_mcpconnector\external\edit_grade_item;
use local_mcpconnector\external\get_badge_criteria;
use local_mcpconnector\external\get_badge_criteria_form;
use local_mcpconnector\external\get_badge_form;
use local_mcpconnector\external\get_grade_item_form;
use local_mcpconnector\external\get_site_config;
use local_mcpconnector\external\set_badge_criteria;
use local_mcpconnector\external\set_site_config;
use local_mcpconnector\external\update_badge;
use local_mcpconnector\local\badge_criteria_form;
use local_mcpconnector\local\badge_form;
use local_mcpconnector\local\grade_item_form;
use local_mcpconnector\local\service_definitions;
use local_mcpconnector\local\site_config;
use local_mcpconnector\local\url_file;

#[\PHPUnit\Framework\Attributes\CoversClass(badge_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(badge_criteria_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(grade_item_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(site_config::class)]
/**
 * Badges and their criteria through their own forms, grade items through
 * the gradebook's form, and site settings through the administration tree.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\badge_form
 * @covers     \local_mcpconnector\local\badge_criteria_form
 * @covers     \local_mcpconnector\local\grade_item_form
 * @covers     \local_mcpconnector\local\site_config
 */
final class badges_grades_config_test extends \advanced_testcase {
    protected function tearDown(): void {
        url_file::set_test_fetcher(null);
        parent::tearDown();
    }

    /**
     * Serves a 1x1 PNG for any URL.
     */
    private static function serve_png(): void {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        url_file::set_test_fetcher(fn(string $url): string => $png);
    }

    public function test_a_course_badge_is_created_changed_and_given_criteria(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/badgeslib.php');
        // Checks what a rollback undoes: on PostgreSQL the test itself runs in a transaction that would hide it.
        $this->preventResetByRollback();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablebadges', 1);
        set_config('badges_allowcoursebadges', 1);
        self::serve_png();
        $course = $this->getDataGenerator()->create_course();

        $form = get_badge_form::execute(0, (int) $course->id);
        $this->assertContains('image', array_column($form['fields'], 'name'));

        // The image is required, as in the form.
        try {
            create_badge::execute((int) $course->id, json_encode(['name' => 'No image', 'description' => 'D']));
            $this->fail('A badge without image should be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingsinvalid', $e->errorcode);
        }

        $result = create_badge::execute((int) $course->id, json_encode([
            'name' => 'Explorer',
            'description' => 'Explored the course',
            'image' => 'https://images.example.com/badge.png',
            'issuername' => 'Studio',
        ]));
        $badge = $DB->get_record('badge', ['id' => $result['badgeid']], '*', MUST_EXIST);
        $this->assertSame('Explorer', $badge->name);
        $this->assertEquals(BADGE_TYPE_COURSE, $badge->type);
        $this->assertEquals($course->id, $badge->courseid);
        $this->assertEquals(BADGE_STATUS_INACTIVE, $badge->status);
        $context = \context_course::instance($course->id);
        $this->assertNotEmpty(get_file_storage()->get_area_files($context->id, 'badges', 'badgeimage', $badge->id, 'id', false));

        $result = update_badge::execute((int) $badge->id, json_encode(['description' => 'Explored it all']));
        $this->assertSame(['description'], array_column($result['changes'], 'name'));
        $this->assertSame('Explored it all', $DB->get_field('badge', 'description', ['id' => $badge->id]));

        // Criteria: a manual award by editing teachers, through the criteria form.
        $editingteacher = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $form = get_badge_criteria_form::execute((int) $badge->id, 'manual');
        $this->assertContains('role_' . $editingteacher, array_column($form['fields'], 'name'));
        $result = set_badge_criteria::execute((int) $badge->id, 'manual', json_encode(['role_' . $editingteacher => 1]), 'any');
        $this->assertNotEmpty($result['criteriaid']);
        $this->assertContains('aggregation', array_column($result['changes'], 'name'));

        $read = get_badge_criteria::execute((int) $badge->id);
        $read = \core_external\external_api::clean_returnvalue(get_badge_criteria::execute_returns(), $read);
        $this->assertSame('any', $read['aggregation']);
        $this->assertSame('manual', $read['criteria'][0]['type']);
        $this->assertContains(['name' => 'role', 'value' => (string) $editingteacher], $read['criteria'][0]['params']);
        $this->assertContains('manual', $read['types']);
        $this->assertTrue($read['canedit']);

        // The form validates: no role chosen saves nothing.
        try {
            set_badge_criteria::execute((int) $badge->id, 'manual', json_encode(['role_' . $editingteacher => 0]));
            $this->fail('A manual criterion without roles should be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingsinvalid', $e->errorcode);
        }

        // Deleting the only criterion removes the overall one too.
        delete_badge_criteria::execute((int) $badge->id, 'manual');
        $this->assertSame(0, $DB->count_records('badge_criteria', ['badgeid' => $badge->id]));
    }

    public function test_a_site_badge_and_the_checks_around_badges(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/badgeslib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablebadges', 1);
        self::serve_png();

        $result = create_badge::execute(0, json_encode([
            'name' => 'Site star',
            'description' => 'For everyone',
            'image' => 'https://images.example.com/star.png',
        ]));
        $badge = $DB->get_record('badge', ['id' => $result['badgeid']], '*', MUST_EXIST);
        $this->assertEquals(BADGE_TYPE_SITE, $badge->type);
        $this->assertNull($badge->courseid);

        // A criterion type the badge does not take.
        try {
            set_badge_criteria::execute((int) $badge->id, 'activity', '{}');
            $this->fail('Site badges take no activity criteria');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_badgecriteriatype', $e->errorcode);
        }

        // Enabled badges are frozen.
        $DB->set_field('badge', 'status', BADGE_STATUS_ACTIVE, ['id' => $badge->id]);
        try {
            update_badge::execute((int) $badge->id, json_encode(['name' => 'Changed']));
            $this->fail('An active badge should not change');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_badgeactive', $e->errorcode);
        }

        // Badges disabled on the site.
        set_config('enablebadges', 0);
        $this->expectExceptionMessage(get_string('error_badgesdisabled', 'local_mcpconnector'));
        get_badge_form::execute(0, 0);
    }

    public function test_creating_badges_needs_the_capability(): void {
        $this->resetAfterTest();
        set_config('enablebadges', 1);
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        create_badge::execute((int) $course->id, '{}');
    }

    public function test_grade_items_are_created_changed_and_deleted_through_the_gradebook_form(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $form = get_grade_item_form::execute(0, (int) $course->id);
        $this->assertContains('grademax', array_column($form['fields'], 'name'));

        $result = create_grade_item::execute((int) $course->id, json_encode([
            'itemname' => 'Participation',
            'idnumber' => 'part',
            'grademax' => 20,
            'gradepass' => 10,
        ]));
        $item = $DB->get_record('grade_items', ['id' => $result['itemid']], '*', MUST_EXIST);
        $this->assertSame('manual', $item->itemtype);
        $this->assertSame('Participation', $item->itemname);
        $this->assertEquals(20, $item->grademax);
        $this->assertEquals(10, $item->gradepass);

        $result = edit_grade_item::execute((int) $item->id, json_encode(['grademax' => 10, 'gradepass' => 5, 'hidden' => 1]));
        $this->assertEqualsCanonicalizing(['grademax', 'gradepass', 'hidden'], array_column($result['changes'], 'name'));
        $item = $DB->get_record('grade_items', ['id' => $item->id]);
        $this->assertEquals(10, $item->grademax);
        $this->assertEquals(1, $item->hidden);

        // The form validates: a maximum below the minimum saves nothing.
        try {
            edit_grade_item::execute((int) $item->id, json_encode(['grademin' => 50]));
            $this->fail('grademin over grademax should be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingsinvalid', $e->errorcode);
        }
        $this->assertEquals(0, $DB->get_field('grade_items', 'grademin', ['id' => $item->id]));

        // Grades given: deleting needs to say so.
        \grade_item::fetch(['id' => $item->id])->update_final_grade($student->id, 7, 'test');
        try {
            delete_grade_item::execute((int) $item->id);
            $this->fail('Deleting with grades should need deletegrades');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_gradeitemhasgrades', $e->errorcode);
        }
        $result = delete_grade_item::execute((int) $item->id, true);
        $this->assertSame(1, $result['deletedgrades']);
        $this->assertFalse($DB->record_exists('grade_items', ['id' => $item->id]));

        // The course total has its own form; activity items go with their activity.
        $total = \grade_item::fetch_course_item($course->id);
        try {
            get_grade_item_form::execute((int) $total->id);
            $this->fail('The course total should be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_gradeitemcategory', $e->errorcode);
        }
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $assignitem = \grade_item::fetch(['iteminstance' => $assign->id, 'itemmodule' => 'assign', 'courseid' => $course->id]);
        $result = edit_grade_item::execute((int) $assignitem->id, json_encode(['gradepass' => 40]));
        $this->assertEquals(40, $DB->get_field('grade_items', 'gradepass', ['id' => $assignitem->id]));
        $this->expectExceptionMessage(get_string('error_gradeitemnotmanual', 'local_mcpconnector', $assignitem->id));
        delete_grade_item::execute((int) $assignitem->id);
    }

    public function test_grade_items_need_the_manage_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->setUser($teacher);
        $this->expectException(\required_capability_exception::class);
        create_grade_item::execute((int) $course->id, json_encode(['itemname' => 'X']));
    }

    public function test_site_settings_are_read_and_written_through_the_admin_tree(): void {
        global $CFG, $DB;
        // Checks what a rollback undoes: on PostgreSQL the test itself runs in a transaction that would hide it.
        $this->preventResetByRollback();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablebadges', 1);
        set_config('smtppass', 'hunter2');

        $read = get_site_config::execute(['enablebadges', 'smtppass', 'sessiontimeout']);
        $read = \core_external\external_api::clean_returnvalue(get_site_config::execute_returns(), $read);
        $byname = array_column($read['settings'], null, 'name');
        $this->assertSame('"1"', $byname['enablebadges']['value']);
        $this->assertSame('configcheckbox', $byname['enablebadges']['type']);
        $this->assertSame('"********"', $byname['smtppass']['value']);
        $this->assertTrue($byname['smtppass']['password']);
        $this->assertSame('optionalsubsystems', $byname['enablebadges']['section']);

        $found = get_site_config::execute([], '', 'badges', 3);
        $this->assertCount(3, $found['settings']);
        $this->assertTrue($found['truncated']);

        // With validate_only nothing changes, not even the log.
        $logs = $DB->count_records('config_log');
        $result = set_site_config::execute(json_encode(['enablebadges' => false, 'sessiontimeout' => 3600]), true);
        $this->assertCount(2, $result['changes']);
        $this->assertSame('1', get_config('core', 'enablebadges'));
        $this->assertEquals(1, $CFG->enablebadges);
        $this->assertSame($logs, $DB->count_records('config_log'));

        $result = set_site_config::execute(json_encode(['enablebadges' => false, 'sessiontimeout' => 3600]));
        $this->assertSame('0', get_config('core', 'enablebadges'));
        $this->assertEquals(3600, get_config('core', 'sessiontimeout'));
        $this->assertSame('3600', $result['changes'][1]['after']);
        $this->assertGreaterThan($logs, $DB->count_records('config_log'));
        $this->assertTrue($DB->record_exists_select(
            'config_log',
            'name = ? AND ' . $DB->sql_compare_text('value') . ' = ?',
            ['enablebadges', '0']
        ));

        // A plugin setting.
        set_site_config::execute(json_encode(['enrol_manual/expirynotifyhour' => '8']));
        $this->assertEquals(8, get_config('enrol_manual', 'expirynotifyhour'));
    }

    public function test_site_settings_refuse_anything_outside_the_tree_and_save_all_or_nothing(): void {
        global $CFG;
        // Checks what a rollback undoes: on PostgreSQL the test itself runs in a transaction that would hide it.
        $this->preventResetByRollback();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablebadges', 1);
        $refused = function (array $settings, string $code): void {
            try {
                set_site_config::execute(json_encode($settings));
                $this->fail('Expected ' . $code);
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode);
            }
        };

        $refused(['wwwroot' => 'https://elsewhere.example.com'], 'error_configunknown');
        $refused(['local_mcpconnector/nothing' => 1], 'error_configunknown');
        $refused(['enablebadges' => 0, 'defaulthomepage' => '77'], 'error_configvalue');
        $refused(['enablebadges' => 0, 'minpasswordlength' => 'many'], 'error_configinvalid');
        $refused(['smtppass' => '********'], 'error_configmask');
        $this->assertSame('1', get_config('core', 'enablebadges'));

        $CFG->config_php_settings['sessiontimeout'] = 7200;
        $refused(['sessiontimeout' => 3600], 'error_configforced');
    }

    public function test_site_settings_are_for_site_administrators_and_only_in_the_admin_service(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id);

        foreach (service_definitions::get() as $service) {
            $has = in_array('local_mcpconnector_set_site_config', $service['functions'], true);
            $this->assertSame($service['shortname'] === 'mcpconnector_admin', $has, $service['shortname']);
            $this->assertSame($has, in_array('local_mcpconnector_get_site_config', $service['functions'], true));
        }

        $this->setUser($manager);
        try {
            get_site_config::execute(['enablebadges']);
            $this->fail('Managers are not site administrators');
        } catch (\required_capability_exception $e) {
            $this->assertStringContainsString(get_capability_string('moodle/site:config'), $e->getMessage());
        }
        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        set_site_config::execute(json_encode(['enablebadges' => 0]));
    }
}
