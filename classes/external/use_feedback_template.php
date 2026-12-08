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
 * Load a Feedback template into an activity, appending its questions or
 * replacing the current ones — the "Use a template" action, with Moodle's own
 * feedback_items_from_template(). "replace" refuses an activity with
 * responses (Moodle would delete them).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class use_feedback_template extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the feedback'),
            'templateid' => new external_value(PARAM_INT, 'Template id (list_feedback_templates)'),
            'mode' => new external_value(
                PARAM_ALPHA,
                'append (default): after its questions; replace: instead of them (refused if it has responses)',
                VALUE_DEFAULT,
                'append'
            ),
        ]);
    }

    /**
     * Use the template.
     *
     * @param int $cmid
     * @param int $templateid
     * @param string $mode
     * @return array
     */
    public static function execute(int $cmid, int $templateid, string $mode = 'append'): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/feedback/lib.php');
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'templateid' => $templateid,
            'mode' => $mode,
        ]);
        if (!in_array($params['mode'], ['append', 'replace'], true)) {
            reject::because('error_feedbackmode');
        }
        [$cm, $feedback] = add_feedback_items::feedback((int) $params['cmid']);
        $templates = feedback_get_template_list(get_course($cm->course)) ?: [];
        if (!isset($templates[$params['templateid']])) {
            reject::because('error_feedbacktemplate', $params['templateid']);
        }
        $count = $DB->count_records('feedback_item', ['template' => $params['templateid']]);
        if (!$count) {
            reject::because('error_feedbacknoitems');
        }

        $transaction = $DB->start_delegated_transaction();
        if ($params['mode'] === 'replace') {
            feedback_items::delete_all($feedback);
        }
        feedback_items_from_template($feedback, $params['templateid'], false);
        feedback_renumber_items($feedback->id);
        $transaction->allow_commit();
        return [
            'success' => true,
            'copied' => $count,
            'itemcount' => $DB->count_records('feedback_item', ['feedback' => $feedback->id]),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the template was used'),
            'copied' => new external_value(PARAM_INT, 'Items added from the template'),
            'itemcount' => new external_value(PARAM_INT, 'Items of the feedback after the call'),
        ]);
    }
}
