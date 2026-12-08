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
use local_mcpconnector\local\reject;

/**
 * List the certificate templates (tool_certificate) a course certificate can use in a course.
 *
 * The same list the course certificate settings form offers: templates of
 * the categories the user can see plus shared templates of parent
 * contexts, and only when the user can issue certificates there.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class list_certificate_templates extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course where the certificate activity is (or will be)', VALUE_REQUIRED),
        ]);
    }

    /**
     * List the templates.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid): array {
        global $DB;

        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        require_capability('moodle/course:manageactivities', $context);
        if (!class_exists('\tool_certificate\permission')) {
            reject::because('error_certificatetoolmissing');
        }

        $templates = [];
        foreach (\tool_certificate\permission::get_visible_templates($context) as $record) {
            $templatecontext = \context::instance_by_id($record->contextid, IGNORE_MISSING);
            $templates[] = [
                'id' => (int) $record->id,
                'name' => format_string($record->name, true, ['context' => $templatecontext ?: $context]),
                'context' => $templatecontext ? $templatecontext->get_context_name(false) : '',
                'shared' => !empty($record->shared),
            ];
        }
        usort($templates, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return ['templates' => $templates];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'templates' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Template id (the template parameter of create/update_coursecertificate)'),
                'name' => new external_value(PARAM_TEXT, 'Template name'),
                'context' => new external_value(PARAM_TEXT, 'Where the template lives (system or a course category)'),
                'shared' => new external_value(PARAM_BOOL, 'Shared with the categories below its own'),
            ]), 'Templates usable in this course; empty if the user cannot issue certificates here'),
        ]);
    }
}
