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
use local_mcpconnector\local\badge_form;

/**
 * Describe the details form of a badge — an existing one, or a new one of a
 * course or of the site —, the same description as get_module_form.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_badge_form extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'badgeid' => new external_value(PARAM_INT, 'A badge; 0 = a new one (then courseid)', VALUE_DEFAULT, 0),
            'courseid' => new external_value(PARAM_INT, 'New badge only: its course; 0 = a site badge', VALUE_DEFAULT, 0),
            'fields' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Field name'),
                'Only these fields. Empty = every field',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Describe the form.
     *
     * @param int $badgeid
     * @param int $courseid
     * @param array $fields
     * @return array
     */
    public static function execute(int $badgeid = 0, int $courseid = 0, array $fields = []): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'badgeid' => $badgeid,
            'courseid' => $courseid,
            'fields' => $fields,
        ]);
        $form = self::form((int) $params['badgeid'], (int) $params['courseid']);
        return ['badgeid' => (int) $params['badgeid']] + $form->describe([], $params['fields']);
    }

    /**
     * The form of an existing or a new badge, after the checks of
     * badges/edit.php: moodle/badges:configuredetails to change one,
     * moodle/badges:createbadge to create one.
     *
     * @param int $badgeid
     * @param int $courseid
     * @return badge_form
     */
    public static function form(int $badgeid, int $courseid): badge_form {
        if ($badgeid > 0) {
            $badge = badge_form::badge($badgeid);
            $context = $badge->get_context();
            self::validate_context($context);
            require_capability('moodle/badges:configuredetails', $context);
            return badge_form::for_badge($badge);
        }
        badge_form::require_enabled($courseid);
        $context = badge_form::context_for($courseid);
        self::validate_context($context);
        require_capability('moodle/badges:createbadge', $context);
        return badge_form::for_new($courseid);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'badgeid' => new external_value(PARAM_INT, 'Badge id (0 for a new badge)'),
        ] + get_module_form::form_returns());
    }
}
