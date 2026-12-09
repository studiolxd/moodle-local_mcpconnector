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
use local_mcpconnector\local\reset_form;

/**
 * Describe the reset options of a course, from its reset page's own form:
 * dates, what to delete, roles to unenrol and every activity type's options
 * (only types the course uses). Values are what the page starts with
 * (nothing selected) or, with defaults, Moodle's "Select default".
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_course_reset_form extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'defaults' => new external_value(
                PARAM_BOOL,
                'true = values as Moodle\'s "Select default" leaves them; false = as the page opens (nothing selected)',
                VALUE_DEFAULT,
                false
            ),
            'sections' => new external_multiple_structure(
                new external_value(PARAM_ALPHANUMEXT, 'Form section (header) name'),
                'Only the fields of these form sections. Empty = every field',
                VALUE_DEFAULT,
                []
            ),
            'fields' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Field name'),
                'Only these fields. Empty = every field',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Describe the form.
     *
     * @param int $courseid
     * @param bool $defaults
     * @param array $sections
     * @param array $fields
     * @return array
     */
    public static function execute(int $courseid, bool $defaults = false, array $sections = [], array $fields = []): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'defaults' => $defaults,
            'sections' => $sections,
            'fields' => $fields,
        ]);
        $form = new reset_form(self::course((int) $params['courseid']), (bool) $params['defaults']);
        return ['courseid' => (int) $params['courseid']] + $form->describe($params['sections'], $params['fields']);
    }

    /**
     * The course, after the reset page's checks (moodle/course:reset; never
     * the site).
     *
     * @param int $courseid
     * @return \stdClass
     */
    public static function course(int $courseid): \stdClass {
        if ($courseid === (int) SITEID) {
            throw new \moodle_exception('invalidcourseid');
        }
        $course = get_course($courseid);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        require_capability('moodle/course:reset', $context);
        return $course;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
        ] + get_module_form::form_returns());
    }
}
