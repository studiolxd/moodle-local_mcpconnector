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
use local_mcpconnector\local\badge_criteria_form;
use local_mcpconnector\local\reject;

/**
 * Delete a criterion of a badge, as the criteria page's delete: deleting the
 * last one also deletes how the criteria combine. Only for badges not
 * enabled and not issued yet.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class delete_badge_criteria extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'badgeid' => new external_value(PARAM_INT, 'Badge id'),
            'type' => new external_value(PARAM_ALPHA, 'Criterion type (get_badge_criteria)'),
        ]);
    }

    /**
     * Delete the criterion.
     *
     * @param int $badgeid
     * @param string $type
     * @return array
     */
    public static function execute(int $badgeid, string $type): array {
        $params = self::validate_parameters(self::execute_parameters(), ['badgeid' => $badgeid, 'type' => $type]);
        $badge = get_badge_criteria::badge($params['badgeid']);
        badge_criteria_form::require_editable($badge);
        $typeid = badge_criteria_form::type($badge, $params['type']);
        if (!isset($badge->criteria[$typeid])) {
            reject::because('error_badgecriterionmissing', $params['type']);
        }
        // As badges/criteria_action.php.
        $badge->criteria[$typeid]->delete();
        if (count($badge->criteria) == 2) {
            $badge->criteria[BADGE_CRITERIA_TYPE_OVERALL]->delete();
        }
        return ['success' => true];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether it was deleted'),
        ]);
    }
}
