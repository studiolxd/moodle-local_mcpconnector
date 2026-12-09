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
use local_mcpconnector\local\module_form;
use local_mcpconnector\local\quiz_settings;
use local_mcpconnector\local\reject;

/**
 * Change the settings of an existing quiz.
 *
 * The update counterpart of create_quiz: the same readable parameters
 * (dates, attempts, grading, review options per item and moment, overall
 * feedback bands) plus any field of the quiz settings form in settings,
 * saved through the quiz's own form and validation. Only what is given
 * changes. The maximum grade is changed the way the quiz's questions page
 * does it (grades and feedback bands are rescaled), in the same transaction.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_quiz extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz', VALUE_REQUIRED),
            'name' => new external_value(PARAM_TEXT, 'New name (omit to keep)', VALUE_DEFAULT, null),
            'intro' => new external_value(PARAM_RAW, 'New description, HTML (omit to keep)', VALUE_DEFAULT, null),
            'visible' => new external_value(PARAM_INT, 'Visibility: 1 visible, 0 hidden (omit to keep)', VALUE_DEFAULT, null),
        ] + quiz_settings::parameters() + [
            'settings' => module_form::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the quiz\'s own settings form'),
        ]);
    }

    /**
     * Update the quiz.
     *
     * @param int $cmid
     * @param string|null $name
     * @param string|null $intro
     * @param int|null $visible
     * @param int|null $timeopen
     * @param int|null $timeclose
     * @param int|null $timelimit
     * @param int|null $attempts
     * @param int|null $grademethod
     * @param float|null $grade
     * @param float|null $gradepass
     * @param string|null $preferredbehaviour
     * @param int|null $questionsperpage
     * @param int|null $shuffleanswers
     * @param string|null $navmethod
     * @param string|null $password
     * @param array $review
     * @param array $overallfeedback
     * @param string|null $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(
        int $cmid,
        ?string $name = null,
        ?string $intro = null,
        ?int $visible = null,
        ?int $timeopen = null,
        ?int $timeclose = null,
        ?int $timelimit = null,
        ?int $attempts = null,
        ?int $grademethod = null,
        ?float $grade = null,
        ?float $gradepass = null,
        ?string $preferredbehaviour = null,
        ?int $questionsperpage = null,
        ?int $shuffleanswers = null,
        ?string $navmethod = null,
        ?string $password = null,
        array $review = [],
        array $overallfeedback = [],
        ?string $settings = null,
        bool $validateonly = false
    ): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'name' => $name,
            'intro' => $intro,
            'visible' => $visible,
            'timeopen' => $timeopen,
            'timeclose' => $timeclose,
            'timelimit' => $timelimit,
            'attempts' => $attempts,
            'grademethod' => $grademethod,
            'grade' => $grade,
            'gradepass' => $gradepass,
            'preferredbehaviour' => $preferredbehaviour,
            'questionsperpage' => $questionsperpage,
            'shuffleanswers' => $shuffleanswers,
            'navmethod' => $navmethod,
            'password' => $password,
            'review' => $review,
            'settings' => $settings,
            'validate_only' => $validateonly,
            'overallfeedback' => $overallfeedback,
        ]);

        $cm = get_coursemodule_from_id('quiz', $params['cmid'], 0, false, IGNORE_MISSING);
        if (!$cm) {
            reject::because('error_notmodtype', (object) ['cmid' => $params['cmid'], 'modname' => 'quiz']);
        }
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('moodle/course:manageactivities', $context);

        $values = module_form::decode_settings($params['settings']);
        $named = array_filter([
            'name' => $params['name'],
            'intro' => $params['intro'],
            'visible' => $params['visible'],
        ], fn($value) => $value !== null);

        $oldgrade = (float) $DB->get_field('quiz', 'grade', ['id' => $cm->instance], MUST_EXIST);
        $newgrade = $params['grade'];
        if ($newgrade !== null && abs($newgrade - $oldgrade) < 0.000001) {
            $newgrade = null;
        }

        if ($params['validate_only'] || $newgrade === null) {
            $form = module_form::for_cm($cm, $course);
            $quiz = quiz_settings::translate($form, ['grade' => $newgrade] + $params);
            $result = $form->apply($values + $named + $quiz['settings'], $params['validate_only'], $quiz['inputs']);
        } else {
            // The maximum grade first, as the questions page does it: grades
            // and feedback bands are rescaled. Then the rest, against the new
            // grade. All or nothing.
            $transaction = $DB->start_delegated_transaction();
            try {
                quiz_settings::set_maximum_grade((int) $cm->instance, $newgrade);
                $form = module_form::for_cm($cm, $course);
                $quiz = quiz_settings::translate($form, ['grade' => null] + $params);
                $result = $form->apply($values + $named + $quiz['settings']);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
        }
        if ($newgrade !== null) {
            array_unshift($result['changes'], [
                'name' => 'grade',
                'label' => get_string('maximumgrade'),
                'before' => json_encode($oldgrade),
                'after' => json_encode($newgrade),
            ]);
        }

        return [
            'success' => true,
            'cmid' => (int) $cm->id,
            'changes' => $result['changes'],
            'warnings' => $result['warnings'],
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Saved (with validate_only: would be saved)'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ] + module_form::result_returns());
    }
}
