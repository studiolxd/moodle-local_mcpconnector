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
use local_mcpconnector\local\jobs;
use local_mcpconnector\local\recyclebin;

/**
 * Restore an item of a recycle bin, as its page's "Restore": an activity
 * back into its course and section, or a course back into its category.
 * The item leaves the bin. A course can take long: async queues it as a
 * job (get_job).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class restore_recyclebin_item extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course whose bin holds it', VALUE_DEFAULT, 0),
            'categoryid' => new external_value(PARAM_INT, 'Or the category whose bin holds it', VALUE_DEFAULT, 0),
            'itemid' => new external_value(PARAM_INT, 'Item id (list_recyclebin)'),
            'async' => new external_value(PARAM_BOOL, 'true = queue it and follow it with get_job', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Restore the item.
     *
     * @param int $courseid
     * @param int $categoryid
     * @param int $itemid
     * @param bool $async
     * @return array
     */
    public static function execute(int $courseid = 0, int $categoryid = 0, int $itemid = 0, bool $async = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'categoryid' => $categoryid,
            'itemid' => $itemid,
            'async' => $async,
        ]);
        [$courseid, $categoryid, $itemid] = [(int) $params['courseid'], (int) $params['categoryid'], (int) $params['itemid']];
        if ($params['async']) {
            [$bin, $context] = recyclebin::bin($courseid, $categoryid, 'restore');
            recyclebin::item($bin, $context, $itemid);
            $jobid = jobs::queue('recyclebinrestore', ['courseid' => $courseid, 'categoryid' => $categoryid, 'itemid' => $itemid]);
            return ['success' => true, 'courseid' => $courseid, 'cmid' => 0, 'name' => '', 'status' => 'queued', 'jobid' => $jobid];
        }
        $result = recyclebin::restore($courseid, $categoryid, $itemid);
        return [
            'success' => true,
            'courseid' => $result['courseid'],
            'cmid' => $result['cmid'],
            'name' => $result['name'],
            'status' => 'done',
            'jobid' => 0,
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether it was restored (async: queued)'),
            'courseid' => new external_value(PARAM_INT, 'The course of the activity, or the restored course (0 when async)'),
            'cmid' => new external_value(PARAM_INT, 'The restored activity (course bin; 0 when async)'),
            'name' => new external_value(PARAM_TEXT, 'Its name'),
            'status' => new external_value(PARAM_ALPHA, 'done, or queued when async'),
            'jobid' => new external_value(PARAM_INT, 'Job id for get_job when async; 0 otherwise'),
        ]);
    }
}
