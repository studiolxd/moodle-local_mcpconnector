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
use local_mcpconnector\local\reject;

/**
 * Delete items of a recycle bin for good, or empty it, as its page's
 * "Delete" and "Delete all". There is no way back.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class delete_recyclebin_items extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course whose bin holds them', VALUE_DEFAULT, 0),
            'categoryid' => new external_value(PARAM_INT, 'Or the category whose bin holds them', VALUE_DEFAULT, 0),
            'itemids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Item id (list_recyclebin)'),
                'Items to delete for good',
                VALUE_DEFAULT,
                []
            ),
            'all' => new external_value(PARAM_BOOL, 'true = empty the whole bin (then give no itemids)', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Delete the items.
     *
     * @param int $courseid
     * @param int $categoryid
     * @param array $itemids
     * @param bool $all
     * @return array
     */
    public static function execute(int $courseid = 0, int $categoryid = 0, array $itemids = [], bool $all = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'categoryid' => $categoryid,
            'itemids' => $itemids,
            'all' => $all,
        ]);
        if (!$params['itemids'] === !$params['all']) {
            reject::because('error_recyclebindelete');
        }
        [$bin, $context] = recyclebin::bin((int) $params['courseid'], (int) $params['categoryid'], 'delete');
        // Every id checked before anything is deleted.
        $items = $params['all'] ? array_values($bin->get_items()) : array_map(
            fn($id) => recyclebin::item($bin, $context, (int) $id),
            array_values(array_unique($params['itemids']))
        );
        foreach ($items as $item) {
            $bin->delete_item($item);
        }
        return ['deleted' => count($items)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'deleted' => new external_value(PARAM_INT, 'Items deleted for good'),
        ]);
    }
}
