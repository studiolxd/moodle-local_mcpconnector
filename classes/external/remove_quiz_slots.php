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
use local_mcpconnector\local\quiz_edit;
use local_mcpconnector\local\reject;

/**
 * Remove slots (questions, random or not) from a quiz, as the "Delete"
 * action of the Questions page. The questions stay in the bank. All or
 * nothing; returns the new structure.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class remove_quiz_slots extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'slotids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Slot id'),
                'Slots to remove (ids from get_quiz_structure)'
            ),
        ]);
    }

    /**
     * Remove the slots.
     *
     * @param int $cmid
     * @param array $slotids
     * @return array
     */
    public static function execute(int $cmid, array $slotids): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'slotids' => $slotids]);
        self::validate_context(\context_module::instance($params['cmid']));
        $quizobj = quiz_edit::quiz((int) $params['cmid']);

        $transaction = $DB->start_delegated_transaction();
        foreach (array_unique($params['slotids']) as $slotid) {
            $slot = quiz_edit::slot($quizobj, (int) $slotid);
            $structure = \mod_quiz\quiz_settings::create($quizobj->get_quizid())->get_structure();
            if (!$structure->has_use_capability((int) $slot->slot)) {
                $detail = $structure->get_slot_by_id($slot->id);
                throw new \required_capability_exception(
                    \context::instance_by_id($detail->contextid),
                    'moodle/question:useall',
                    'nopermissions',
                    ''
                );
            }
            if ($structure->is_only_slot_in_section((int) $slot->slot) && $structure->get_section_count() > 1) {
                reject::because('error_quizlastinsection', $slot->slot);
            }
            $structure->remove_slot((int) $slot->slot);
        }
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
