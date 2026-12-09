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
use local_mcpconnector\local\permissions;

/**
 * Override a role's permission for a capability in a context (a course,
 * activity, category, block or user), as its "Permissions" page.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class set_role_permission extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(get_role_permissions::context_parameters() + [
            'roleid' => new external_value(PARAM_INT, 'Role (get_role_permissions lists the ones you can override there)'),
            'capability' => new external_value(PARAM_CAPABILITY, 'Capability, e.g. mod/forum:replypost'),
            'permission' => new external_value(
                PARAM_ALPHA,
                'inherit (remove the override), allow, prevent or prohibit (cannot be overridden further down)'
            ),
        ]);
    }

    /**
     * Set the permission.
     *
     * @param int $contextid
     * @param string $contextlevel
     * @param int $instanceid
     * @param int $roleid
     * @param string $capability
     * @param string $permission
     * @return array
     */
    public static function execute(
        int $contextid,
        string $contextlevel,
        int $instanceid,
        int $roleid,
        string $capability,
        string $permission
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'contextlevel' => $contextlevel,
            'instanceid' => $instanceid,
            'roleid' => $roleid,
            'capability' => $capability,
            'permission' => $permission,
        ]);
        $context = permissions::context($params['contextid'], $params['contextlevel'], $params['instanceid']);
        self::validate_context($context);
        $result = permissions::set($context, $params['roleid'], $params['capability'], $params['permission']);
        return [
            'contextid' => (int) $context->id,
            'before' => $result['before']['here'],
            'here' => $result['after']['here'],
            'effective' => $result['after']['effective'],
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
            'before' => new external_value(PARAM_ALPHA, 'Set here before'),
            'here' => new external_value(
                PARAM_ALPHA,
                'Set here now (inherit when the parents already give the same result: no override needed, as the page)'
            ),
            'effective' => new external_value(PARAM_ALPHA, 'Result here for the role now'),
        ]);
    }
}
