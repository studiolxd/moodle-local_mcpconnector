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

namespace local_mcpconnector\local;

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Readable quiz settings for create_quiz / update_quiz, on top of the quiz's own form.
 *
 * The quiz settings form spreads its review options over 32 checkboxes
 * ({item}{moment}) and its overall feedback over repeated editor/boundary
 * pairs. This translates a readable shape into those form fields, applying
 * the rules the form and quiz_process_options() apply:
 *  - attempt.during is always on and overallfeedback.during always off;
 *  - "closed" only exists when the quiz has a close date;
 *  - marks needs maxmarks at the same moment;
 *  - after the attempt (immediately/open/closed) nothing shows without attempt.
 * A request that breaks one of them is rejected instead of being saved half.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz_settings {
    /** Review items, in the form's order. */
    public const REVIEW_ITEMS = [
        'attempt', 'correctness', 'maxmarks', 'marks',
        'specificfeedback', 'generalfeedback', 'rightanswer', 'overallfeedback',
    ];

    /** Review moments. */
    public const REVIEW_MOMENTS = ['during', 'immediately', 'open', 'closed'];

    /** Named parameter => form field, for the plain settings. */
    private const PLAIN = [
        'timeopen' => 'timeopen',
        'timeclose' => 'timeclose',
        'timelimit' => 'timelimit',
        'attempts' => 'attempts',
        'grademethod' => 'grademethod',
        'gradepass' => 'gradepass',
        'preferredbehaviour' => 'preferredbehaviour',
        'questionsperpage' => 'questionsperpage',
        'shuffleanswers' => 'shuffleanswers',
        'navmethod' => 'navmethod',
        'password' => 'quizpassword',
    ];

    /**
     * Quiz parameters shared by create_quiz and update_quiz.
     *
     * @return array<string,\core_external\external_description>
     */
    public static function parameters(): array {
        $moments = [];
        foreach (self::REVIEW_MOMENTS as $moment) {
            $moments[$moment] = new external_value(PARAM_BOOL, self::moment_help($moment), VALUE_OPTIONAL);
        }
        $items = [];
        foreach (self::REVIEW_ITEMS as $item) {
            $items[$item] = new external_single_structure($moments, self::item_help($item), VALUE_OPTIONAL);
        }

        return [
            'timeopen' => new external_value(PARAM_INT, 'Open date, unix timestamp (0 = always open)', VALUE_DEFAULT, null),
            'timeclose' => new external_value(
                PARAM_INT,
                'Close date, unix timestamp (0 = never closes; review "closed" only exists with a close date)',
                VALUE_DEFAULT,
                null
            ),
            'timelimit' => new external_value(PARAM_INT, 'Time limit in seconds (0 = none)', VALUE_DEFAULT, null),
            'attempts' => new external_value(PARAM_INT, 'Attempts allowed (0 = unlimited)', VALUE_DEFAULT, null),
            'grademethod' => new external_value(
                PARAM_INT,
                'Grading method with several attempts: 1 highest, 2 average, 3 first, 4 last attempt',
                VALUE_DEFAULT,
                null
            ),
            'grade' => new external_value(
                PARAM_FLOAT,
                'Maximum grade of the quiz (the grade in the gradebook; question marks are rescaled to it)',
                VALUE_DEFAULT,
                null
            ),
            'gradepass' => new external_value(PARAM_FLOAT, 'Grade to pass (0 = none)', VALUE_DEFAULT, null),
            'preferredbehaviour' => new external_value(
                PARAM_ALPHANUMEXT,
                'How questions behave: deferredfeedback, adaptive, adaptivenopenalty, interactive, '
                . 'immediatefeedback, deferredcbm, immediatecbm (only the behaviours the site enables)',
                VALUE_DEFAULT,
                null
            ),
            'questionsperpage' => new external_value(
                PARAM_INT,
                'New page every N questions (0 = all on one page)',
                VALUE_DEFAULT,
                null
            ),
            'shuffleanswers' => new external_value(
                PARAM_INT,
                'Shuffle the choices within questions: 1 yes, 0 no',
                VALUE_DEFAULT,
                null
            ),
            'navmethod' => new external_value(PARAM_ALPHA, "Navigation: 'free' or 'sequential'", VALUE_DEFAULT, null),
            'password' => new external_value(PARAM_RAW, 'Password to start an attempt (empty string = none)', VALUE_DEFAULT, null),
            'review' => new external_single_structure(
                $items,
                'What students see when reviewing, per item and moment: { "rightanswer": { "immediately": false, '
                . '"closed": true }, ... }. Only the items and moments given change. Moments: during the attempt, '
                . 'immediately after it (2 minutes), later while the quiz is open, after it closes. Rules: '
                . 'attempt.during is always on, overallfeedback.during always off, "closed" needs a close date, '
                . 'marks needs maxmarks at the same moment, and after the attempt nothing shows without attempt',
                VALUE_DEFAULT,
                []
            ),
            'overallfeedback' => new external_multiple_structure(
                new external_single_structure([
                    'text' => new external_value(PARAM_RAW, 'Feedback shown for this grade band (HTML)'),
                    'mingrade' => new external_value(
                        PARAM_FLOAT,
                        'Lowest grade of the band, as a PERCENTAGE of the maximum grade (0-100); the lowest band is 0',
                        VALUE_DEFAULT,
                        0
                    ),
                ]),
                'Overall feedback by grade band; when given, replaces all the bands. Each band runs from its '
                . 'mingrade up to the next band (the top one to 100%). One band with mingrade 0 = the same feedback '
                . 'for everyone; [{"text": ""}] removes the overall feedback. Omit (or []) to keep it',
                VALUE_DEFAULT,
                []
            ),
        ];
    }

    /**
     * Turn the readable parameters into settings for the quiz form.
     *
     * Call before the form is loaded: the overall feedback bands set how
     * many repeated fields the form builds.
     *
     * @param module_form $form The quiz's form (new or existing).
     * @param array $params Validated parameters (null = not given).
     * @return array{settings: array, inputs: array, grade: ?float}
     */
    public static function translate(module_form $form, array $params): array {
        $settings = [];
        foreach (self::PLAIN as $param => $field) {
            if (!isset($params[$param])) {
                continue;
            }
            $value = $params[$param];
            if (in_array($param, ['timeopen', 'timeclose', 'timelimit'], true) && (int) $value === 0) {
                $value = null;
            }
            $settings[$field] = $value;
        }

        $bands = ($params['overallfeedback'] ?? []) ?: null;
        if ($bands !== null) {
            $bands = self::check_bands($bands);
            $form->set_request_params(['boundary_repeats' => max(count($bands) - 1, 0)]);
        }

        $current = $form->values();
        $inputs = [];
        $grade = $params['grade'] ?? null;
        if ($grade !== null) {
            if ($grade <= 0) {
                self::rule('grade', 'must be more than 0');
            }
            // The maximum grade is a hidden field of the form (it is edited on
            // the quiz's questions page), read by its validation and by
            // quiz_add_instance().
            $inputs['grade'] = self::number($grade);
        }

        if ($bands !== null) {
            foreach (array_values($bands) as $i => $band) {
                $settings["feedbacktext[$i]"] = $band['text'];
                if ($i < count($bands) - 1) {
                    $settings["feedbackboundaries[$i]"] = self::number($band['mingrade']) . '%';
                }
            }
        }

        $review = $params['review'] ?? [];
        if ($review) {
            $closes = array_key_exists('timeclose', $settings)
                ? $settings['timeclose'] !== null
                : !empty($current['timeclose']);
            $settings += self::review_settings($review, $current, $closes);
        }

        return ['settings' => $settings, 'inputs' => $inputs, 'grade' => $grade];
    }

    /**
     * Sets the quiz maximum grade the way the questions page does (rescaling grades and feedback bands).
     *
     * @param int $quizid
     * @param float $grade
     */
    public static function set_maximum_grade(int $quizid, float $grade): void {
        if (!class_exists('\mod_quiz\quiz_settings')) {
            reject::because('error_quizgrademaxrequires42');
        }
        \mod_quiz\quiz_settings::create($quizid)->get_grade_calculator()->update_quiz_maximum_grade($grade);
    }

    /**
     * Review checkboxes from the readable review, checked against the quiz's rules.
     *
     * @param array $review item => moment => bool
     * @param array $current Current form values.
     * @param bool $closes The quiz has (or will have) a close date.
     * @return array
     */
    private static function review_settings(array $review, array $current, bool $closes): array {
        $settings = [];
        // The "max marks" review option exists from Moodle 4.3; before, "marks"
        // shows the mark and its maximum together.
        $hasmaxmarks = array_key_exists('maxmarksduring', $current);
        foreach ($review as $item => $moments) {
            if ($item === 'maxmarks' && !$hasmaxmarks) {
                self::rule('review.maxmarks', 'the "max marks" review option exists from Moodle 4.3 (before, marks shows both)');
            }
            foreach ((array) $moments as $moment => $on) {
                if ($on === null) {
                    continue;
                }
                $on = (bool) $on;
                if ($moment === 'during' && $item === 'attempt' && !$on) {
                    self::rule('review.attempt.during', 'the attempt is always shown during the attempt');
                }
                if ($moment === 'during' && $item === 'overallfeedback' && $on) {
                    self::rule('review.overallfeedback.during', 'overall feedback cannot be shown during the attempt');
                }
                if ($moment === 'closed' && $on && !$closes) {
                    self::rule("review.$item.closed", '"closed" only applies when the quiz has a close date (timeclose)');
                }
                if (in_array($item, ['attempt', 'overallfeedback'], true) && $moment === 'during') {
                    // Locked by the form; the request matches what is stored.
                    continue;
                }
                $settings[$item . $moment] = (int) $on;
            }
        }

        // The combined state, to check the rules that tie items together.
        $state = static function (string $item, string $moment) use ($settings, $current): bool {
            return !empty($settings[$item . $moment] ?? $current[$item . $moment] ?? 0);
        };
        foreach ($review as $item => $moments) {
            foreach ((array) $moments as $moment => $on) {
                if (!$on) {
                    continue;
                }
                if ($item === 'marks' && $hasmaxmarks && !$state('maxmarks', $moment)) {
                    self::rule("review.marks.$moment", "marks needs maxmarks.$moment on");
                }
                if ($moment !== 'during' && $item !== 'attempt' && !$state('attempt', $moment)) {
                    self::rule("review.$item.$moment", "after the attempt nothing shows without attempt.$moment on");
                }
            }
        }
        return $settings;
    }

    /**
     * Checks and orders the overall feedback bands (highest first).
     *
     * @param array $bands
     * @return array
     */
    private static function check_bands(array $bands): array {
        usort($bands, fn($a, $b) => $b['mingrade'] <=> $a['mingrade']);
        $seen = [];
        foreach ($bands as $i => $band) {
            $min = (float) $band['mingrade'];
            $last = $i === count($bands) - 1;
            if ($last && $min != 0) {
                self::rule('overallfeedback', 'the lowest band must start at mingrade 0');
            }
            if (!$last && ($min <= 0 || $min >= 100)) {
                self::rule('overallfeedback', 'mingrade must be between 0 and 100 (a percentage), only the lowest band is 0');
            }
            if (isset($seen[(string) $min])) {
                self::rule('overallfeedback', 'two bands start at the same mingrade');
            }
            $seen[(string) $min] = true;
        }
        return $bands;
    }

    /**
     * A number as the form's text fields take it (dot decimal, no trailing zeros).
     *
     * @param float $value
     * @return string
     */
    private static function number(float $value): string {
        return rtrim(rtrim(sprintf('%.5F', $value), '0'), '.');
    }

    /**
     * Rejects a value that breaks a quiz rule.
     *
     * @param string $name
     * @param string $reason
     * @return never
     */
    private static function rule(string $name, string $reason): void {
        reject::because('error_settingvalue', (object) ['name' => $name, 'reason' => $reason]);
    }

    /**
     * Help of a review moment.
     *
     * @param string $moment
     * @return string
     */
    private static function moment_help(string $moment): string {
        return [
            'during' => 'During the attempt',
            'immediately' => 'Immediately after the attempt (within 2 minutes)',
            'open' => 'Later, while the quiz is still open',
            'closed' => 'After the quiz is closed (needs a close date)',
        ][$moment];
    }

    /**
     * Help of a review item.
     *
     * @param string $item
     * @return string
     */
    private static function item_help(string $item): string {
        return [
            'attempt' => 'The attempt itself (the questions and the student\'s answers)',
            'correctness' => 'Whether each answer is correct',
            'maxmarks' => 'The maximum mark of each question (Moodle 4.3+; before, marks shows both)',
            'marks' => 'The marks obtained (needs maxmarks, from Moodle 4.3)',
            'specificfeedback' => 'Feedback for the answer given',
            'generalfeedback' => 'General feedback of each question',
            'rightanswer' => 'The right answer',
            'overallfeedback' => 'The overall feedback of the quiz (by grade band)',
        ][$item];
    }
}
