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
use local_mcpconnector\local\feedback_items;

/**
 * Add questions (items) to a Feedback activity: readable definitions, each
 * saved through its type's own editing form (see local\feedback_items).
 * All or nothing.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class add_feedback_items extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the feedback'),
            'items' => new external_multiple_structure(feedback_items::item_structure(), 'Items to add, in order'),
        ]);
    }

    /**
     * Add the items.
     *
     * @param int $cmid
     * @param array $items
     * @return array
     */
    public static function execute(int $cmid, array $items): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'items' => $items]);
        [$cm, $feedback] = self::feedback((int) $params['cmid']);

        $transaction = $DB->start_delegated_transaction();
        $added = feedback_items::add($cm, $feedback, $params['items']);
        $transaction->allow_commit();
        return ['items' => $added];
    }

    /**
     * The activity, after the access checks shared by the feedback item
     * functions (edit the questions, as the "Edit questions" page).
     *
     * @param int $cmid
     * @return array{0: \cm_info, 1: \stdClass}
     */
    public static function feedback(int $cmid): array {
        global $DB;
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'feedback');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/feedback:edititems', $context);
        return [$cm, $DB->get_record('feedback', ['id' => $cm->instance], '*', MUST_EXIST)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'items' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Item id'),
                'type' => new external_value(PARAM_ALPHA, 'Item type'),
                'position' => new external_value(PARAM_INT, 'Position after the call'),
            ])),
        ]);
    }
}
