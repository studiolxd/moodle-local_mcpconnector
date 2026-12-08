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
use local_mcpconnector\local\quiz_edit;
use local_mcpconnector\local\reject;

/**
 * Move a slot of a quiz after another one (or to the start), as dragging it
 * on the Questions page. Returns the new structure.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class move_quiz_slot extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'slotid' => new external_value(PARAM_INT, 'Slot to move'),
            'afterslotid' => new external_value(PARAM_INT, 'Slot to put it after; 0 = at the start'),
            'page' => new external_value(
                PARAM_INT,
                'Page it lands on; 0 (default) = the page of afterslotid (page 1 at the start)',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Move the slot.
     *
     * @param int $cmid
     * @param int $slotid
     * @param int $afterslotid
     * @param int $page
     * @return array
     */
    public static function execute(int $cmid, int $slotid, int $afterslotid, int $page = 0): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'slotid' => $slotid,
            'afterslotid' => $afterslotid,
            'page' => $page,
        ]);
        self::validate_context(\context_module::instance($params['cmid']));
        $quizobj = quiz_edit::quiz((int) $params['cmid']);
        $slot = quiz_edit::slot($quizobj, (int) $params['slotid']);
        $after = $params['afterslotid'] ? quiz_edit::slot($quizobj, (int) $params['afterslotid']) : null;
        if ($after && (int) $after->id === (int) $slot->id) {
            reject::because('error_quizmoveself');
        }
        $page = $params['page'] ?: ($after ? (int) $after->page : 1);
        $pages = (int) $DB->get_field_sql('SELECT MAX(page) FROM {quiz_slots} WHERE quizid = ?', [$quizobj->get_quizid()]);
        if ($page < 1 || $page > $pages + 1) {
            reject::because('error_quizpage', (object) ['page' => $page, 'max' => $pages + 1]);
        }

        $transaction = $DB->start_delegated_transaction();
        $quizobj->get_structure()->move_slot((int) $slot->id, $after ? (int) $after->id : 0, $page);
        $result = quiz_edit::finish($quizobj);
        $transaction->allow_commit();
        return $result;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return quiz_edit::returns();
    }
}
