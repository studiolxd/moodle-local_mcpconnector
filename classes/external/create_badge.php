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
 * Create a badge of a course or of the site through its own form, as
 * "Add a new badge": name, description, image (required, by URL), issuer,
 * expiry… It is created disabled and without criteria: set them with
 * set_badge_criteria and enable it with core_badges_enable_badges.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class create_badge extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course of the badge; 0 = a site badge', VALUE_DEFAULT, 0),
            'settings' => self::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the badge\'s own settings form'),
        ]);
    }

    /**
     * The settings parameter of the badge functions.
     *
     * @return external_value
     */
    public static function settings_parameter(): external_value {
        return new external_value(
            PARAM_RAW,
            'Fields of the badge form, as a JSON object in a string: {"field": value, ...}. Names, types and '
            . 'current values from local_mcpconnector_get_badge_form (name, description, image as an HTTPS URL of a '
            . 'PNG or JPG, imagecaption, version, language, tags, issuername, issuercontact, expiry 0 never / 1 on '
            . 'expiredate / 2 expireperiod after issue…). Validated by the form; nothing is saved if a value is not valid.',
            VALUE_DEFAULT,
            null
        );
    }

    /**
     * Create the badge.
     *
     * @param int $courseid
     * @param string|null $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(int $courseid = 0, ?string $settings = null, bool $validateonly = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ]);
        $form = get_badge_form::form(0, (int) $params['courseid']);
        return $form->apply(module_form::decode_settings($params['settings']), (bool) $params['validate_only']);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'badgeid' => new external_value(PARAM_INT, 'The new badge (0 with validate_only)'),
        ] + module_form::result_returns());
    }
}
