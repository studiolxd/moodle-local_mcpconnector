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
use local_mcpconnector\local\badge_criteria_form;

/**
 * Describe the form of one criterion of a badge (its current one of that
 * type, or a new one), the same description as get_module_form: one checkbox
 * per item that can be required (activity, role, course, badge, profile
 * field, cohort…) with its optional minimum grade or date, how they combine
 * (agg), and the description.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_badge_criteria_form extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'badgeid' => new external_value(PARAM_INT, 'Badge id'),
            'type' => new external_value(PARAM_ALPHA, 'Criterion type (get_badge_criteria lists the ones the badge accepts)'),
            'addcourse' => new external_value(
                PARAM_BOOL,
                'courseset only: the course selector, to add courses to the set (always for a new set)',
                VALUE_DEFAULT,
                false
            ),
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
     * @param string $type
     * @param bool $addcourse
     * @param array $fields
     * @return array
     */
    public static function execute(int $badgeid, string $type, bool $addcourse = false, array $fields = []): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'badgeid' => $badgeid,
            'type' => $type,
            'addcourse' => $addcourse,
            'fields' => $fields,
        ]);
        $badge = get_badge_criteria::badge($params['badgeid']);
        $form = badge_criteria_form::for_type($badge, $params['type'], $params['addcourse']);
        return ['badgeid' => (int) $badge->id] + $form->describe([], $params['fields']);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'badgeid' => new external_value(PARAM_INT, 'Badge id'),
        ] + get_module_form::form_returns());
    }
}
