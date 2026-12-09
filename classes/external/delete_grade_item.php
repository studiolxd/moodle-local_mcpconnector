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
use local_mcpconnector\local\grade_item_form;
use local_mcpconnector\local\reject;

/**
 * Delete a manual grade item from a course's gradebook, as the gradebook
 * setup's "Delete", with its grades. Items of activities go away with their
 * activity (the gradebook would create them again).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class delete_grade_item extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'itemid' => new external_value(PARAM_INT, 'Grade item id (a manual item)'),
            'deletegrades' => new external_value(
                PARAM_BOOL,
                'true = also delete the grades given in it (required when it has any)',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Delete the item.
     *
     * @param int $itemid
     * @param bool $deletegrades
     * @return array
     */
    public static function execute(int $itemid, bool $deletegrades = false): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'itemid' => $itemid,
            'deletegrades' => $deletegrades,
        ]);
        $item = grade_item_form::item($params['itemid']);
        $context = \context_course::instance($item->courseid);
        self::validate_context($context);
        require_capability('moodle/grade:manage', $context);
        if ($item->itemtype !== 'manual' || !empty($item->outcomeid)) {
            reject::because('error_gradeitemnotmanual', $item->id);
        }
        $grades = $DB->count_records_select('grade_grades', 'itemid = ? AND finalgrade IS NOT NULL', [$item->id]);
        if ($grades && !$params['deletegrades']) {
            reject::because('error_gradeitemhasgrades', $grades);
        }
        $item->delete('grade/report/grader/category');
        return ['success' => true, 'deletedgrades' => $grades];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether it was deleted'),
            'deletedgrades' => new external_value(PARAM_INT, 'Grades deleted with it'),
        ]);
    }
}
