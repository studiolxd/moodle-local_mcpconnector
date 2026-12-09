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
 * Add an enrolment method to a course through the plugin's own form, as the
 * "Add method" menu: the plugin's defaults, the settings given, the
 * plugin's validation (edit_instance_validation) and add_instance.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class add_enrol_instance extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'enrol' => new external_value(PARAM_PLUGIN, 'Plugin: self, guest, cohort, meta, manual, fee…'),
            'settings' => self::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the enrolment method\'s own settings form'),
        ]);
    }

    /**
     * The settings parameter of the enrolment method functions.
     *
     * @return external_value
     */
    public static function settings_parameter(): external_value {
        return new external_value(
            PARAM_RAW,
            'Fields of the method\'s settings form, as a JSON object in a string: {"field": value, ...}. Names, '
            . 'types, options and current values from local_mcpconnector_get_enrol_instance_form (status, name, '
            . 'roleid, enrolperiod, password, customint1…, depending on the plugin). Values as in get_module_form. '
            . 'Validated by the plugin; nothing is saved if a value is not valid.',
            VALUE_DEFAULT,
            null
        );
    }

    /**
     * Add the method.
     *
     * @param int $courseid
     * @param string $enrol
     * @param string|null $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(int $courseid, string $enrol, ?string $settings = null, bool $validateonly = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'enrol' => $enrol,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ]);
        $form = get_enrol_instance_form::form(0, (int) $params['courseid'], (string) $params['enrol']);
        return $form->apply(module_form::decode_settings($params['settings']), (bool) $params['validate_only']);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'instanceid' => new external_value(PARAM_INT, 'The new method (0 with validate_only)'),
        ] + module_form::result_returns());
    }
}
