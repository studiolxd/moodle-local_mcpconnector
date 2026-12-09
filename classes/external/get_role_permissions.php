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
use local_mcpconnector\local\permissions;

/**
 * Role permissions in a context (a course, activity, category, block or
 * user), as its "Permissions" page: the overrides set there, and for the
 * capabilities asked, each role's permission set there and the result
 * there.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_role_permissions extends external_api {
    /**
     * The context parameters, shared with set_role_permission.
     *
     * @return array
     */
    public static function context_parameters(): array {
        return [
            'contextid' => new external_value(PARAM_INT, 'Context id; or 0 and contextlevel + instanceid', VALUE_DEFAULT, 0),
            'contextlevel' => new external_value(
                PARAM_ALPHA,
                'coursecat, course, module (instanceid = cmid), block or user',
                VALUE_DEFAULT,
                ''
            ),
            'instanceid' => new external_value(PARAM_INT, 'Id of the category, course, cm, block or user', VALUE_DEFAULT, 0),
        ];
    }

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::context_parameters() + [
            'roleid' => new external_value(
                PARAM_INT,
                'Only this role (0 = every role that can be overridden there)',
                VALUE_DEFAULT,
                0
            ),
            'capabilities' => new external_multiple_structure(
                new external_value(PARAM_CAPABILITY, 'Capability, e.g. mod/forum:replypost'),
                'Capabilities to report for each role. Empty = only the overrides set in this context',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Read the permissions.
     *
     * @param int $contextid
     * @param string $contextlevel
     * @param int $instanceid
     * @param int $roleid
     * @param array $capabilities
     * @return array
     */
    public static function execute(
        int $contextid = 0,
        string $contextlevel = '',
        int $instanceid = 0,
        int $roleid = 0,
        array $capabilities = []
    ): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'contextlevel' => $contextlevel,
            'instanceid' => $instanceid,
            'roleid' => $roleid,
            'capabilities' => $capabilities,
        ]);
        $context = permissions::context($params['contextid'], $params['contextlevel'], $params['instanceid']);
        self::validate_context($context);
        require_capability('moodle/role:review', $context);

        $roles = permissions::roles($context);
        if ($params['roleid']) {
            $roles = array_intersect_key($roles, [$params['roleid'] => true]);
        }
        $known = permissions::capabilities($context);
        $canoverride = has_capability('moodle/role:override', $context);
        $cansafe = $canoverride || has_capability('moodle/role:safeoverride', $context);

        $overrides = [];
        $rows = $DB->get_records('role_capabilities', ['contextid' => $context->id], 'roleid, capability');
        foreach ($rows as $row) {
            if (!$params['roleid'] || (int) $row->roleid === $params['roleid']) {
                $overrides[] = [
                    'roleid' => (int) $row->roleid,
                    'capability' => $row->capability,
                    'permission' => permissions::name((int) $row->permission),
                ];
            }
        }
        $result = [];
        foreach (array_unique($params['capabilities']) as $capability) {
            $applies = isset($known[$capability]);
            $states = [];
            foreach ($roles as $id => $name) {
                $states[] = ['roleid' => (int) $id, 'rolename' => strip_tags($name)]
                    + permissions::state((int) $id, $context, $capability);
            }
            $result[] = [
                'capability' => $capability,
                'applies' => $applies,
                'canchange' => $applies && ($canoverride || ($cansafe && is_safe_capability($known[$capability]))),
                'roles' => $applies ? $states : [],
            ];
        }
        $rolelist = [];
        foreach ($roles as $id => $name) {
            $rolelist[] = ['id' => (int) $id, 'name' => strip_tags($name)];
        }
        return [
            'contextid' => (int) $context->id,
            'contextname' => $context->get_context_name(),
            'roles' => $rolelist,
            'overrides' => $overrides,
            'capabilities' => $result,
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'contextid' => new external_value(PARAM_INT, 'Context id'),
            'contextname' => new external_value(PARAM_TEXT, 'Context name'),
            'roles' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Role id'),
                'name' => new external_value(PARAM_TEXT, 'Role name'),
            ]), 'Roles that you can override here'),
            'overrides' => new external_multiple_structure(new external_single_structure([
                'roleid' => new external_value(PARAM_INT, 'Role id'),
                'capability' => new external_value(PARAM_CAPABILITY, 'Capability'),
                'permission' => new external_value(PARAM_ALPHA, 'allow, prevent or prohibit'),
            ]), 'Overrides set in this context'),
            'capabilities' => new external_multiple_structure(new external_single_structure([
                'capability' => new external_value(PARAM_RAW, 'Capability asked'),
                'applies' => new external_value(PARAM_BOOL, 'It applies in this context (else it cannot be overridden here)'),
                'canchange' => new external_value(PARAM_BOOL, 'You can override it here (set_role_permission)'),
                'roles' => new external_multiple_structure(new external_single_structure([
                    'roleid' => new external_value(PARAM_INT, 'Role id'),
                    'rolename' => new external_value(PARAM_TEXT, 'Role name'),
                    'here' => new external_value(PARAM_ALPHA, 'Set in this context: inherit (nothing), allow, prevent or prohibit'),
                    'effective' => new external_value(
                        PARAM_ALPHA,
                        'Result here for the role, with its definition and parent contexts: allow, prevent, prohibit or '
                        . 'inherit (not set anywhere: not allowed)'
                    ),
                    'lockedby' => new external_value(
                        PARAM_INT,
                        'Parent context that prohibits it (cannot be changed here); 0 = none'
                    ),
                ])),
            ])),
        ]);
    }
}
