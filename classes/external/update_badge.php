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
use local_mcpconnector\local\module_form;

/**
 * Change the details of a badge through its own form, as its "Edit
 * details" page: only the fields given change. Badges that are enabled or
 * already issued cannot be changed (disable it first with
 * core_badges_disable_badges; an issued badge stays as issued).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_badge extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'badgeid' => new external_value(PARAM_INT, 'Badge id'),
            'settings' => create_badge::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the badge\'s own settings form'),
        ]);
    }

    /**
     * Update the badge.
     *
     * @param int $badgeid
     * @param string|null $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(int $badgeid, ?string $settings = null, bool $validateonly = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'badgeid' => $badgeid,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ]);
        $form = get_badge_form::form((int) $params['badgeid'], 0);
        return $form->apply(module_form::decode_settings($params['settings']), (bool) $params['validate_only']);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'badgeid' => new external_value(PARAM_INT, 'The badge'),
        ] + module_form::result_returns());
    }
}
