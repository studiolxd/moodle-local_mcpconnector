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

namespace local_mcpconnector\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Every enrolment method of a course, in any state and of any plugin, as
 * its "Enrolment methods" page (core_enrol_get_course_enrolment_methods only
 * returns the enabled self and guest ones).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_enrol_instances extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
        ]);
    }

    /**
     * List the methods.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid): array {
        global $DB;
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $course = get_course($courseid);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        // As enrol/instances.php.
        require_capability('moodle/course:enrolreview', $context);

        $roles = role_get_names($context, ROLENAME_ALIAS, true);
        $counts = $DB->get_records_sql_menu(
            'SELECT e.id, COUNT(ue.id) FROM {enrol} e LEFT JOIN {user_enrolments} ue ON ue.enrolid = e.id
              WHERE e.courseid = ? GROUP BY e.id',
            [$course->id]
        );
        $instances = [];
        foreach (enrol_get_instances($course->id, false) as $instance) {
            $plugin = enrol_get_plugin($instance->enrol);
            $enabled = $plugin && enrol_is_enabled($instance->enrol);
            $instances[] = [
                'id' => (int) $instance->id,
                'enrol' => (string) $instance->enrol,
                'name' => $plugin ? trim(html_to_text($plugin->get_instance_name($instance), 0, false)) : $instance->enrol,
                'status' => (int) $instance->status === ENROL_INSTANCE_ENABLED ? 'enabled' : 'disabled',
                'pluginenabled' => $enabled,
                'roleid' => (int) $instance->roleid,
                'rolename' => (string) ($roles[$instance->roleid] ?? ''),
                'enrolstartdate' => (int) $instance->enrolstartdate,
                'enrolenddate' => (int) $instance->enrolenddate,
                'enrolperiod' => (int) $instance->enrolperiod,
                'sortorder' => (int) $instance->sortorder,
                'users' => (int) ($counts[$instance->id] ?? 0),
                'canedit' => $enabled && $plugin->use_standard_editing_ui() && $plugin->can_edit_instance($instance),
                'candelete' => $enabled && $plugin->can_delete_instance($instance),
                'canenrol' => $enabled && $plugin->allow_enrol($instance)
                    && has_capability('enrol/' . $instance->enrol . ':enrol', $context),
            ];
        }
        return ['instances' => $instances];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $value = fn($type, $desc) => new external_value($type, $desc);
        return new external_single_structure([
            'instances' => new external_multiple_structure(new external_single_structure([
                'id' => $value(PARAM_INT, 'Instance id'),
                'enrol' => $value(PARAM_PLUGIN, 'Plugin (manual, self, guest, cohort, meta…)'),
                'name' => $value(PARAM_TEXT, 'Name as the course shows it'),
                'status' => $value(PARAM_ALPHA, 'enabled or disabled'),
                'pluginenabled' => $value(PARAM_BOOL, 'The plugin is enabled on the site (if not, the method does nothing)'),
                'roleid' => $value(PARAM_INT, 'Default role'),
                'rolename' => $value(PARAM_TEXT, 'Its name in the course'),
                'enrolstartdate' => $value(PARAM_INT, 'Enrolments allowed from (0 = no limit)'),
                'enrolenddate' => $value(PARAM_INT, 'Enrolments allowed until (0 = no limit)'),
                'enrolperiod' => $value(PARAM_INT, 'Enrolment duration in seconds (0 = unlimited)'),
                'sortorder' => $value(PARAM_INT, 'Order on the page'),
                'users' => $value(PARAM_INT, 'Users enrolled through it'),
                'canedit' => $value(PARAM_BOOL, 'Its settings can be changed (update_enrol_instance)'),
                'candelete' => $value(PARAM_BOOL, 'It can be deleted (delete_enrol_instance)'),
                'canenrol' => $value(PARAM_BOOL, 'Users can be enrolled through it (enrol_users)'),
            ])),
        ]);
    }
}
