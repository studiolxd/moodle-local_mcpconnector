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
 * Add specific questions from the question bank to a quiz, as "Add > from
 * question bank" does (the user must be allowed to use each question). All
 * or nothing; returns the new structure.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class add_quiz_questions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'questions' => new external_multiple_structure(new external_single_structure([
                'questionid' => new external_value(PARAM_INT, 'Question id (import_questions or list_questions give them)'),
                'page' => new external_value(
                    PARAM_INT,
                    'Page to add it to; 0 (default) = at the end, on a new page when questionsperpage says so',
                    VALUE_DEFAULT,
                    0
                ),
                'maxmark' => new external_value(PARAM_FLOAT, 'Mark; default the question\'s default mark', VALUE_OPTIONAL),
            ]), 'Questions to add, in order'),
        ]);
    }

    /**
     * Add the questions.
     *
     * @param int $cmid
     * @param array $questions
     * @return array
     */
    public static function execute(int $cmid, array $questions): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'questions' => $questions]);
        self::validate_context(\context_module::instance($params['cmid']));
        $quizobj = quiz_edit::quiz((int) $params['cmid']);

        $transaction = $DB->start_delegated_transaction();
        foreach ($params['questions'] as $i => $q) {
            $question = $DB->get_record('question', ['id' => $q['questionid']]);
            if (!$question || $question->parent) {
                reject::because('error_quizquestion', (object) ['index' => $i + 1, 'reason' => 'no question ' . $q['questionid']]);
            }
            question_require_capability_on($question, 'use');
            $pages = (int) $DB->get_field_sql('SELECT MAX(page) FROM {quiz_slots} WHERE quizid = ?', [$quizobj->get_quizid()]);
            if ($q['page'] < 0 || $q['page'] > $pages + 1) {
                reject::because('error_quizquestion', (object) [
                    'index' => $i + 1,
                    'reason' => 'page must be between 1 and ' . ($pages + 1) . ' (0 = at the end)',
                ]);
            }
            $quiz = \mod_quiz\quiz_settings::create($quizobj->get_quizid())->get_quiz();
            $maxmark = isset($q['maxmark']) ? (float) $q['maxmark'] : null;
            if (quiz_add_quiz_question($question->id, $quiz, (int) $q['page'], $maxmark) === false) {
                reject::because('error_quizquestion', (object) ['index' => $i + 1, 'reason' => 'it is already in the quiz']);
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
