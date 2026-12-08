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
use mod_quiz\repaginate;

/**
 * Pages of a quiz: repaginate it (N questions per page, as the "Repaginate"
 * button) and/or add or remove the page break after given slots (the
 * page-break icons). Returns the new structure.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class set_quiz_page_breaks extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'questionsperpage' => new external_value(
                PARAM_INT,
                'First repaginate with this many questions per page (0 = all on one page); -1 (default) = do not',
                VALUE_DEFAULT,
                -1
            ),
            'breaks' => new external_multiple_structure(new external_single_structure([
                'slotid' => new external_value(PARAM_INT, 'Slot id'),
                'pagebreak' => new external_value(PARAM_INT, '1 = new page after this slot, 0 = same page as the next one'),
            ]), 'Then these page breaks, in order', VALUE_DEFAULT, []),
        ]);
    }

    /**
     * Set the pages.
     *
     * @param int $cmid
     * @param int $questionsperpage
     * @param array $breaks
     * @return array
     */
    public static function execute(int $cmid, int $questionsperpage = -1, array $breaks = []): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'questionsperpage' => $questionsperpage,
            'breaks' => $breaks,
        ]);
        self::validate_context(\context_module::instance($params['cmid']));
        $quizobj = quiz_edit::quiz((int) $params['cmid']);
        if ($params['questionsperpage'] < -1) {
            reject::because('error_quizperpage');
        }

        $transaction = $DB->start_delegated_transaction();
        if ($params['questionsperpage'] >= 0) {
            quiz_repaginate_questions($quizobj->get_quizid(), $params['questionsperpage']);
        }
        $last = (int) $DB->get_field_sql('SELECT MAX(slot) FROM {quiz_slots} WHERE quizid = ?', [$quizobj->get_quizid()]);
        foreach ($params['breaks'] as $break) {
            $slot = quiz_edit::slot($quizobj, (int) $break['slotid']);
            if ((int) $slot->slot === $last) {
                reject::because('error_quizlastbreak');
            }
            $next = $DB->get_record('quiz_slots', ['quizid' => $quizobj->get_quizid(), 'slot' => $slot->slot + 1]);
            $has = (int) $next->page !== (int) $slot->page;
            if ($has !== (bool) $break['pagebreak']) {
                $structure = \mod_quiz\quiz_settings::create($quizobj->get_quizid())->get_structure();
                // Moodle's page-break icon names the slot after the break.
                $structure->update_page_break((int) $next->id, $break['pagebreak'] ? repaginate::UNLINK : repaginate::LINK);
            }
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
