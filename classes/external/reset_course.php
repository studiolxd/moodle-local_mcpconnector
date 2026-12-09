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
use local_mcpconnector\local\module_form;
use local_mcpconnector\local\reset_form;

/**
 * Reset a course as its "Reset" page does, with the options named
 * explicitly: nothing is deleted that the call does not name (or take from
 * Moodle's defaults with usedefaults). Validated by the page's own form;
 * validate_only lists what would be done without doing it. Deletes user
 * data for good: grades, attempts, submissions, enrolments, as chosen.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reset_course extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'options' => new external_value(
                PARAM_RAW,
                'Reset options as a JSON object in a string: {"reset_gradebook_grades": 1, "unenrol_users": [5], ...}. '
                . 'Names, labels and valid values from local_mcpconnector_get_course_reset_form; checkboxes 1/0, '
                . 'dates as unix timestamps (null = off), roles as role ids',
                VALUE_DEFAULT,
                null
            ),
            'usedefaults' => new external_value(
                PARAM_BOOL,
                'true = start from Moodle\'s "Select default" (delete events, local role assignments, notes and '
                . 'grades, unenrol students, each activity type\'s defaults); options then change that selection',
                VALUE_DEFAULT,
                false
            ),
            'validate_only' => module_form::validate_only_parameter('the course reset form'),
            'async' => new external_value(PARAM_BOOL, 'true = queue it and follow it with get_job', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Reset the course.
     *
     * @param int $courseid
     * @param string|null $options
     * @param bool $usedefaults
     * @param bool $validateonly
     * @param bool $async
     * @return array
     */
    public static function execute(
        int $courseid,
        ?string $options = null,
        bool $usedefaults = false,
        bool $validateonly = false,
        bool $async = false
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'options' => $options,
            'usedefaults' => $usedefaults,
            'validate_only' => $validateonly,
            'async' => $async,
        ]);
        $form = new reset_form(get_course_reset_form::course((int) $params['courseid']), (bool) $params['usedefaults']);
        $form->set_async((bool) $params['async']);
        $result = $form->apply(module_form::decode_settings($params['options']), (bool) $params['validate_only']);
        return [
            'courseid' => $result['courseid'],
            'actions' => $form->actions(),
            'status' => $form->status(),
            'jobid' => $form->jobid(),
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
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'actions' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Option'),
                'label' => new external_value(PARAM_TEXT, 'What it does, as the reset page says it'),
                'value' => new external_value(PARAM_RAW, 'Its value, as JSON'),
            ]), 'Every option selected: what was done (or, with validate_only, would be done)'),
            'status' => new external_multiple_structure(new external_single_structure([
                'component' => new external_value(PARAM_TEXT, 'Part of the course'),
                'item' => new external_value(PARAM_TEXT, 'What was done'),
                'error' => new external_value(PARAM_TEXT, 'Error, if it failed; empty when done'),
            ]), 'What the reset reported, as its page (empty with validate_only or async)'),
            'jobid' => new external_value(PARAM_INT, 'Job id for get_job when async; 0 otherwise'),
            'warnings' => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Warning'),
                'Options without effect with the others (e.g. removing group members when deleting the groups)'
            ),
        ]);
    }
}
