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
use local_mcpconnector\local\site_config;

/**
 * Change site settings as Site administration's settings pages do: only
 * settings of the administration tree, each validated and written by the
 * setting itself (with its update callbacks and the config changes log),
 * never one forced in config.php; all of them or none. Site administrators
 * only.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class set_site_config extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'settings' => new external_value(
                PARAM_RAW,
                'Settings to change, as a JSON object in a string: {"name": value, "plugin/name": value}. Names, '
                . 'types and choices from local_mcpconnector_get_site_config. Values: checkboxes true/false; '
                . 'durations in seconds; times "HH:MM"; multiple choices a list of values; the rest as text.'
            ),
            'validate_only' => module_form::validate_only_parameter('the settings\' own validation in Site administration'),
        ]);
    }

    /**
     * Change the settings.
     *
     * @param string $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(string $settings, bool $validateonly = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'settings' => $settings,
            'validate_only' => $validateonly,
        ]);
        self::validate_context(\context_system::instance());
        site_config::require_access();
        return site_config::apply(module_form::decode_settings($params['settings']), (bool) $params['validate_only']);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(module_form::result_returns());
    }
}
