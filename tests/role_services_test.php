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

use local_mcpconnector\external\get_grade_categories;
use local_mcpconnector\local\services;

#[\PHPUnit\Framework\Attributes\CoversClass(services::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_grade_categories::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_local_mcpconnector_upgrade')]
/**
 * The functions of core and of other plugins that the 1.8.0 role services
 * gained (assignment overrides, mod_customcert, forum read state, grade
 * categories for the non-editing teacher), and how the 1.8.0 upgrade adds
 * them to existing services: only what each definition lists, only what this
 * Moodle knows, and without touching the administrator's own changes.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\services
 * @covers     \local_mcpconnector\external\get_grade_categories
 * @covers     \xmldb_local_mcpconnector_upgrade
 */
final class role_services_test extends \advanced_testcase {
    /** Function => the roles whose service lists it since 1.8.0. */
    private const ADDED = [
        'mod_assign_get_overrides' => ['admin', 'manager', 'editingteacher'],
        'mod_assign_save_overrides' => ['admin', 'manager', 'editingteacher'],
        'mod_assign_delete_overrides' => ['admin', 'manager', 'editingteacher'],
        'mod_customcert_list_issues' => ['admin', 'manager'],
        'mod_customcert_delete_issue' => ['admin', 'manager', 'editingteacher'],
        'mod_customcert_get_element_html' => ['admin', 'manager', 'editingteacher'],
        'mod_customcert_save_element' => ['admin', 'manager', 'editingteacher'],
        'mod_forum_mark_posts_read' => ['admin', 'manager', 'editingteacher', 'teacher', 'student', 'user'],
        'mod_forum_set_read_state' => ['admin', 'manager', 'editingteacher', 'teacher', 'student', 'user'],
        'local_mcpconnector_get_grade_categories' => ['admin', 'manager', 'editingteacher', 'teacher'],
    ];

    /** Every role service. */
    private const ROLES = ['admin', 'manager', 'editingteacher', 'teacher', 'student', 'user'];

    /**
     * The function list of a role's definition.
     *
     * @param string $role
     * @return string[]
     */
    private static function defined(string $role): array {
        foreach (services::definitions() as $definition) {
            if ($definition['shortname'] === services::for_role($role)) {
                return $definition['functions'];
            }
        }
        return [];
    }

    /**
     * The functions a role's service has.
     *
     * @param string $role
     * @return string[]
     */
    private static function assigned(string $role): array {
        global $DB;
        $serviceid = services::id(services::for_role($role));
        return $DB->get_fieldset_select('external_services_functions', 'functionname', 'externalserviceid = ?', [$serviceid]);
    }

    /**
     * Whether this Moodle knows a function.
     *
     * @param string $name
     * @return bool
     */
    private static function known(string $name): bool {
        global $DB;
        return $DB->record_exists('external_functions', ['name' => $name]);
    }

    public function test_definitions_list_the_functions_in_the_right_roles_only(): void {
        foreach (self::ADDED as $function => $roles) {
            foreach (self::ROLES as $role) {
                $this->assertSame(
                    in_array($role, $roles, true),
                    in_array($function, self::defined($role), true),
                    "{$function} in {$role}"
                );
            }
        }
    }

    public function test_upgrade_adds_them_to_existing_services_and_keeps_the_admin_changes(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/mcpconnector/db/upgrade.php');
        require_once($CFG->libdir . '/upgradelib.php');
        $this->resetAfterTest();
        services::ensure();
        services::sync_all_functions();

        // A service as 1.7 left it: none of the new functions.
        $added = array_keys(self::ADDED);
        [$insql, $params] = $DB->get_in_or_equal($added);
        $DB->delete_records_select('external_services_functions', "functionname {$insql}", $params);

        // The administrator removed a function of the baseline and added one it does not have.
        $teacherid = services::id(services::for_role('teacher'));
        $removed = 'mod_forum_get_forum_discussions';
        $this->assertContains($removed, self::assigned('teacher'));
        $DB->delete_records('external_services_functions', ['externalserviceid' => $teacherid, 'functionname' => $removed]);
        $extra = 'core_user_create_users';
        $this->assertNotContains($extra, self::defined('teacher'));
        $DB->insert_record('external_services_functions', (object) [
            'externalserviceid' => $teacherid,
            'functionname' => $extra,
        ]);

        // The step of the 1.8.0 upgrade, from the previous version.
        set_config('version', 2026120800, 'local_mcpconnector');
        xmldb_local_mcpconnector_upgrade(2026120800);

        foreach (self::ADDED as $function => $roles) {
            foreach (self::ROLES as $role) {
                // Only what this Moodle knows: the 5.x functions and
                // mod_customcert's are skipped where they do not exist.
                $this->assertSame(
                    in_array($role, $roles, true) && self::known($function),
                    in_array($function, self::assigned($role), true),
                    "{$function} in {$role}"
                );
            }
        }
        $this->assertNotContains($removed, self::assigned('teacher'));
        $this->assertContains($extra, self::assigned('teacher'));
        $this->assertSame(0, services::add_missing_functions($added));
    }

    public function test_functions_this_moodle_does_not_know_are_skipped(): void {
        global $DB;
        $this->resetAfterTest();
        services::ensure();
        services::sync_all_functions();

        // As on a Moodle without mod_customcert, or older than 5.3.
        $DB->delete_records('external_functions', ['name' => 'mod_assign_get_overrides']);
        $DB->delete_records('external_services_functions', ['functionname' => 'mod_assign_get_overrides']);
        $this->assertSame(0, services::add_missing_functions(['mod_assign_get_overrides', 'local_mcpconnector_no_such']));

        services::restore_baseline(services::for_role('admin'));
        $this->assertNotContains('mod_assign_get_overrides', self::assigned('admin'));
    }

    public function test_only_the_functions_asked_for_are_added(): void {
        global $DB;
        $this->resetAfterTest();
        services::ensure();
        services::sync_all_functions();
        $managerid = services::id(services::for_role('manager'));
        $DB->delete_records('external_services_functions', ['externalserviceid' => $managerid]);

        // A function every supported Moodle version has (mod_forum_mark_posts_read only exists from 5.0).
        $count = services::add_missing_functions(['mod_forum_get_forum_discussions']);

        $this->assertSame(['mod_forum_get_forum_discussions'], self::assigned('manager'));
        // One per role service.
        $this->assertSame(1, $count);
    }

    public function test_a_non_editing_teacher_reads_the_grade_categories(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_grade_category(['courseid' => $course->id, 'fullname' => 'Exams']);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($teacher);
        $result = get_grade_categories::clean_returnvalue(
            get_grade_categories::execute_returns(),
            get_grade_categories::execute((int) $course->id)
        );
        $this->assertContains('Exams', array_column($result['categories'], 'name'));

        // Students do not have moodle/grade:viewall.
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        get_grade_categories::execute((int) $course->id);
    }
}
