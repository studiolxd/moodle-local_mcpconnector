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
use local_mcpconnector\local\reject;

/**
 * Enrol users in a course through an enrolment method that allows it
 * (manual), with role, dates and a choice about the welcome message.
 *
 * welcome: by default the method's own setting ("Send course welcome
 * message") decides; false sends none, by passing enrol_user() a copy of the
 * method with that setting off — the course's configuration is not touched.
 * The welcome message of enrol_user() exists from Moodle 4.4 (the
 * after_user_enrolled hook); in 4.2 and 4.3 enrolling this way never sends
 * one, so welcome changes nothing there. Notifications of other plugins
 * that listen to the enrolment event are not a welcome message and still go.
 *
 * All users are checked before anyone is enrolled; all or nothing.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class enrol_users extends external_api {
    /** The field of each plugin's instance that switches its welcome message. */
    private const WELCOME_FIELD = ['manual' => 'customint1', 'self' => 'customint4'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'users' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'User id'),
                'roleid' => new external_value(PARAM_INT, 'Role; 0 = the method\'s default role', VALUE_DEFAULT, 0),
                'timestart' => new external_value(PARAM_INT, 'Enrolment starts (0 = now, as the page)', VALUE_DEFAULT, 0),
                'timeend' => new external_value(PARAM_INT, 'Enrolment ends (0 = never)', VALUE_DEFAULT, 0),
                'suspend' => new external_value(PARAM_BOOL, 'true = enrolled but suspended', VALUE_DEFAULT, false),
            ]), 'Users to enrol (already enrolled: dates and status updated, the role added)'),
            'instanceid' => new external_value(
                PARAM_INT,
                'Enrolment method (get_enrol_instances, canenrol); 0 = the course\'s manual enrolments',
                VALUE_DEFAULT,
                0
            ),
            'welcome' => new external_value(
                PARAM_BOOL,
                'Course welcome message: omit = as the method is set up; false = none (Moodle 4.4+; earlier '
                . 'versions send none this way)',
                VALUE_DEFAULT,
                null
            ),
        ]);
    }

    /**
     * Enrol the users.
     *
     * @param int $courseid
     * @param array $users
     * @param int $instanceid
     * @param bool|null $welcome
     * @return array
     */
    public static function execute(int $courseid, array $users, int $instanceid = 0, ?bool $welcome = null): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'users' => $users,
            'instanceid' => $instanceid,
            'welcome' => $welcome,
        ]);
        $course = get_course($params['courseid']);
        $context = \context_course::instance($course->id);
        self::validate_context($context);

        $instance = $params['instanceid']
            ? $DB->get_record('enrol', ['id' => $params['instanceid'], 'courseid' => $course->id])
            : $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
        if (!$instance) {
            reject::because('error_enrolinstance', $params['instanceid'] ?: 'manual');
        }
        $plugin = enrol_get_plugin($instance->enrol);
        // As enrol_manual_enrol_users: the method allows enrolling and the user may.
        if (!$plugin || !enrol_is_enabled($instance->enrol) || !$plugin->allow_enrol($instance)) {
            reject::because('error_enrolnotallowed', $instance->enrol);
        }
        require_capability('enrol/' . $instance->enrol . ':enrol', $context);
        $assignable = get_assignable_roles($context);

        // Every user and role checked first.
        $planned = [];
        foreach ($params['users'] as $i => $user) {
            $record = $DB->get_record('user', ['id' => $user['userid'], 'deleted' => 0]);
            if (!$record || isguestuser($record)) {
                reject::because('error_enroluser', (object) ['index' => $i + 1, 'reason' => 'no such user']);
            }
            $roleid = $user['roleid'] ?: (int) $instance->roleid;
            if ($roleid && !isset($assignable[$roleid])) {
                reject::because('error_enroluser', (object) [
                    'index' => $i + 1,
                    'reason' => 'you cannot assign role ' . $roleid . ' in this course',
                ]);
            }
            if ($user['timeend'] && $user['timeend'] <= $user['timestart']) {
                reject::because('error_enroluser', (object) ['index' => $i + 1, 'reason' => 'timeend must be after timestart']);
            }
            $planned[] = [$record, $roleid, $user];
        }

        $welcomefield = self::WELCOME_FIELD[$instance->enrol] ?? null;
        $hook = class_exists(\core_enrol\hook\after_user_enrolled::class);
        $used = $instance;
        if ($params['welcome'] === false && $hook && $welcomefield) {
            $used = clone $instance;
            $used->$welcomefield = 0;
        }
        $result = [];
        $transaction = $DB->start_delegated_transaction();
        foreach ($planned as [$record, $roleid, $user]) {
            $existing = $DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $record->id]);
            $plugin->enrol_user(
                $used,
                $record->id,
                $roleid ?: null,
                $user['timestart'],
                $user['timeend'],
                $user['suspend'] ? ENROL_USER_SUSPENDED : ENROL_USER_ACTIVE
            );
            $result[] = ['userid' => (int) $record->id, 'status' => $existing ? 'updated' : 'enrolled'];
        }
        $transaction->allow_commit();

        $methodsends = $welcomefield && !empty($instance->$welcomefield)
            && (int) $instance->$welcomefield !== ENROL_DO_NOT_SEND_EMAIL;
        if (!$hook || !$welcomefield) {
            $welcomestate = 'unsupported';
        } else if (!$methodsends) {
            $welcomestate = 'off';
        } else {
            $welcomestate = $params['welcome'] === false ? 'suppressed' : 'method';
        }
        return ['instanceid' => (int) $instance->id, 'users' => $result, 'welcome' => $welcomestate];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'instanceid' => new external_value(PARAM_INT, 'The method used'),
            'users' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'User id'),
                'status' => new external_value(PARAM_ALPHA, 'enrolled (new), or updated (was already enrolled)'),
            ])),
            'welcome' => new external_value(
                PARAM_ALPHA,
                'method: the method\'s welcome message applied (sent to new enrolments when it has a sender, e.g. a '
                . 'course contact); off: the method sends none; suppressed: welcome = false, none sent; unsupported: '
                . 'enrolling this way sends none (Moodle before 4.4, or a method without a welcome message)'
            ),
        ]);
    }
}
