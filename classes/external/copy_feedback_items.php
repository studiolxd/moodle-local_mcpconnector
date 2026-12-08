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
use local_mcpconnector\local\feedback_items;
use local_mcpconnector\local\reject;

/**
 * Copy every question of one Feedback activity into another (any course the
 * user can edit), appending them or replacing the target's questions.
 *
 * mod_feedback's XML export and import live inside their pages and lose the
 * images of label items; this copies the items as Moodle's templates do —
 * stored format, dependencies and label files included. "replace" refuses a
 * target that already has responses (Moodle would delete them).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class copy_feedback_items extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'fromcmid' => new external_value(PARAM_INT, 'Course module id of the feedback to copy from'),
            'tocmid' => new external_value(PARAM_INT, 'Course module id of the feedback to copy into'),
            'mode' => new external_value(
                PARAM_ALPHA,
                'append (default): after its questions; replace: instead of them (refused if it has responses)',
                VALUE_DEFAULT,
                'append'
            ),
        ]);
    }

    /**
     * Copy the items.
     *
     * @param int $fromcmid
     * @param int $tocmid
     * @param string $mode
     * @return array
     */
    public static function execute(int $fromcmid, int $tocmid, string $mode = 'append'): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'fromcmid' => $fromcmid,
            'tocmid' => $tocmid,
            'mode' => $mode,
        ]);
        if (!in_array($params['mode'], ['append', 'replace'], true)) {
            reject::because('error_feedbackmode');
        }
        if ($params['fromcmid'] === $params['tocmid']) {
            reject::because('error_feedbacksame');
        }
        [, $from] = add_feedback_items::feedback((int) $params['fromcmid']);
        [, $to] = add_feedback_items::feedback((int) $params['tocmid']);

        $transaction = $DB->start_delegated_transaction();
        $copied = feedback_items::copy($from, $to, $params['mode'] === 'replace');
        $transaction->allow_commit();
        return [
            'success' => true,
            'copied' => $copied,
            'itemcount' => $DB->count_records('feedback_item', ['feedback' => $to->id]),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the items were copied'),
            'copied' => new external_value(PARAM_INT, 'Items copied'),
            'itemcount' => new external_value(PARAM_INT, 'Items of the target after the copy'),
        ]);
    }
}
