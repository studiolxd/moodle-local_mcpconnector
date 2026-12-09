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
use core_external\external_single_structure;
use core_external\external_value;
use local_mcpconnector\local\reject;

/**
 * Delete an enrolment method of a course, as its page's "Delete": the users
 * enrolled through it are unenrolled (their grades and activity data stay
 * in the course only as the site's grade recovery allows). With users it is
 * refused unless deleteenrolments says so.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class delete_enrol_instance extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'instanceid' => new external_value(PARAM_INT, 'Enrolment method id (get_enrol_instances)'),
            'deleteenrolments' => new external_value(
                PARAM_BOOL,
                'true = also unenrol the users enrolled through it (required when it has any)',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Delete the method.
     *
     * @param int $instanceid
     * @param bool $deleteenrolments
     * @return array
     */
    public static function execute(int $instanceid, bool $deleteenrolments = false): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'instanceid' => $instanceid,
            'deleteenrolments' => $deleteenrolments,
        ]);
        $instance = $DB->get_record('enrol', ['id' => $params['instanceid']]);
        if (!$instance) {
            reject::because('error_enrolinstance', $params['instanceid']);
        }
        $context = \context_course::instance($instance->courseid);
        self::validate_context($context);
        $plugin = enrol_get_plugin($instance->enrol);
        // As enrol/instances.php: the plugin decides (its config capability, at least).
        if (!$plugin || !$plugin->can_delete_instance($instance)) {
            reject::because('error_enrolcannotdelete', $instance->enrol);
        }
        $users = $DB->count_records('user_enrolments', ['enrolid' => $instance->id]);
        if ($users && !$params['deleteenrolments']) {
            reject::because('error_enrolhasusers', $users);
        }
        $plugin->delete_instance($instance);
        return ['success' => true, 'unenrolled' => $users];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the method was deleted'),
            'unenrolled' => new external_value(PARAM_INT, 'Users unenrolled with it'),
        ]);
    }
}
