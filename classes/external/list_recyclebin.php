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
use local_mcpconnector\local\recyclebin;

/**
 * List the recycle bin of a course (deleted activities) or of a category
 * (deleted courses), as its page.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class list_recyclebin extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'A course: its deleted activities', VALUE_DEFAULT, 0),
            'categoryid' => new external_value(PARAM_INT, 'Or a category: its deleted courses', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * List the bin.
     *
     * @param int $courseid
     * @param int $categoryid
     * @return array
     */
    public static function execute(int $courseid = 0, int $categoryid = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'categoryid' => $categoryid]);
        [$bin] = recyclebin::bin((int) $params['courseid'], (int) $params['categoryid']);
        $items = $bin->get_items();
        usort($items, fn($a, $b) => (int) $b->timecreated <=> (int) $a->timecreated ?: (int) $b->id <=> (int) $a->id);
        return ['items' => array_map(fn($item) => recyclebin::describe($item, $params['courseid'] > 0), $items)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'items' => new external_multiple_structure(recyclebin::item_structure(), 'Items, most recently deleted first'),
        ]);
    }
}
