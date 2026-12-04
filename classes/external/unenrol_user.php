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
use core_external\external_warnings;
use local_mcpconnector\local\reject;

/**
 * Unenrol a user from a course, whatever the enrolment method. Fills a real
 * core gap: enrol_manual_unenrol_users only touches the manual instance, and
 * core_enrol_unenrol_user_enrolment needs a user enrolment id (ueid) that no
 * core webservice returns — so an enrolment made by payment (enrol_fee), self
 * enrolment or any other method could not be removed through the API.
 *
 * Each enrolment goes through the same rule as that core function
 * (course_enrolment_manager::unenrol_user): the method must allow it
 * (allow_unenrol_user) and the caller must hold enrol/<method>:unenrol in the
 * course; then the plugin's own unenrol_user() does the work, so events, role
 * cleanup and grade handling are core's.
 *
 * Outcome: nothing is removed unless at least one matching enrolment can be.
 * When none can, the call fails with the reason (a missing capability throws
 * the standard required_capability_exception). When some can and others
 * cannot, the removable ones are removed and the rest come back as warnings.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class unenrol_user extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User to unenrol', VALUE_REQUIRED),
            'courseid' => new external_value(PARAM_INT, 'Course to unenrol the user from', VALUE_REQUIRED),
            'enrol' => new external_value(
                PARAM_PLUGIN,
                'Only enrolments of this method (e.g. fee, manual, self); empty for every method',
                VALUE_DEFAULT,
                ''
            ),
            'instanceid' => new external_value(
                PARAM_INT,
                'Only enrolments of this enrolment instance (enrol table id); 0 for every instance',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Unenrol the user.
     *
     * @param int $userid
     * @param int $courseid
     * @param string $enrol
     * @param int $instanceid
     * @return array
     */
    public static function execute(int $userid, int $courseid, string $enrol = '', int $instanceid = 0): array {
        global $DB;

        [
            'userid' => $userid,
            'courseid' => $courseid,
            'enrol' => $enrol,
            'instanceid' => $instanceid,
        ] = self::validate_parameters(self::execute_parameters(), [
            'userid' => $userid,
            'courseid' => $courseid,
            'enrol' => $enrol,
            'instanceid' => $instanceid,
        ]);

        $context = \context_course::instance($courseid);
        self::validate_context($context);

        $where = 'ue.userid = :userid AND e.courseid = :courseid';
        $params = ['userid' => $userid, 'courseid' => $courseid];
        if ($enrol !== '') {
            $where .= ' AND e.enrol = :enrol';
            $params['enrol'] = $enrol;
        }
        if ($instanceid > 0) {
            $where .= ' AND e.id = :instanceid';
            $params['instanceid'] = $instanceid;
        }
        $userenrolments = $DB->get_records_sql(
            "SELECT ue.*
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE {$where}
           ORDER BY ue.id",
            $params
        );
        if (!$userenrolments) {
            reject::because('error_nouserenrolment', (object) [
                'userid' => $userid,
                'courseid' => $courseid,
                'enrol' => $enrol === '' ? '*' : $enrol,
                'instanceid' => $instanceid > 0 ? $instanceid : '*',
            ]);
        }

        // Check every enrolment before removing any, so a call that cannot
        // remove anything fails without side effects.
        $instances = enrol_get_instances($courseid, false);
        $removable = [];
        $warnings = [];
        $firstfailure = null;
        foreach ($userenrolments as $ue) {
            $instance = $instances[$ue->enrolid];
            $a = (object) [
                'ueid' => (int) $ue->id,
                'instanceid' => (int) $instance->id,
                'enrol' => $instance->enrol,
                'courseid' => $courseid,
            ];
            $plugin = enrol_get_plugin($instance->enrol);
            if (!$plugin) {
                $failure = ['enrolpluginmissing', 'error_enrolpluginmissing', $instance->enrol];
            } else if (!$plugin->allow_unenrol_user($instance, $ue)) {
                $failure = ['unenrolnotallowed', 'error_unenrolnotallowed', $a];
            } else if (!has_capability("enrol/{$instance->enrol}:unenrol", $context)) {
                $failure = ['nopermission', 'error_unenrolnocapability', $a];
            } else {
                $removable[] = [$ue, $instance, $plugin];
                continue;
            }
            $firstfailure = $firstfailure ?? [$failure, $instance];
            $warnings[] = [
                'item' => 'user_enrolment',
                'itemid' => (int) $ue->id,
                'warningcode' => $failure[0],
                'message' => get_string($failure[1], 'local_mcpconnector', $failure[2]),
            ];
        }

        if (!$removable) {
            [[$code, $identifier, $a], $instance] = $firstfailure;
            if ($code === 'nopermission') {
                // The standard exception, as core's capability checks throw.
                require_capability("enrol/{$instance->enrol}:unenrol", $context);
            }
            reject::because($identifier, $a);
        }

        $unenrolled = [];
        foreach ($removable as [$ue, $instance, $plugin]) {
            $plugin->unenrol_user($instance, $userid);
            $unenrolled[] = [
                'ueid' => (int) $ue->id,
                'instanceid' => (int) $instance->id,
                'enrol' => $instance->enrol,
            ];
        }

        return [
            'userid' => $userid,
            'courseid' => $courseid,
            'unenrolled' => $unenrolled,
            'warnings' => $warnings,
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'userid' => new external_value(PARAM_INT, 'User id'),
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'unenrolled' => new external_multiple_structure(
                new external_single_structure([
                    'ueid' => new external_value(PARAM_INT, 'Removed user enrolment id (user_enrolments table)'),
                    'instanceid' => new external_value(PARAM_INT, 'Enrolment instance id (enrol table)'),
                    'enrol' => new external_value(PARAM_PLUGIN, 'Enrolment method, e.g. fee, manual, self'),
                ]),
                'Enrolments removed'
            ),
            'warnings' => new external_warnings(
                'Always user_enrolment',
                'The user enrolment id that was not removed',
                'nopermission | unenrolnotallowed | enrolpluginmissing'
            ),
        ]);
    }
}
