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

/**
 * List the external tools (mod_lti) that can be added to a course.
 *
 * Moodle no longer creates manually configured LTI activities: an External
 * tool activity is made from a preconfigured tool (a site tool or a course
 * tool), passing its id as typeid. Core's mod_lti_get_tool_types needs
 * moodle/site:config and lists every tool of the site, whether or not the
 * course may use it. This lists the ones the course offers — the same query
 * the activity chooser and the course's "LTI External tools" page use
 * (tool state, course visibility, category restrictions) — for anyone who
 * can add them there.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class list_lti_tools extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_REQUIRED),
        ]);
    }

    /**
     * List the tools.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid): array {
        global $CFG, $DB, $USER, $SITE;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');

        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        require_capability('moodle/course:manageactivities', $context);

        if (class_exists('\mod_lti\local\types_helper')) {
            // Moodle 4.3+: also applies the per-course visibility overrides
            // and the category restrictions.
            $types = \mod_lti\local\types_helper::get_lti_types_by_course((int) $course->id, (int) $USER->id);
        } else if (has_capability('mod/lti:addpreconfiguredinstance', $context)) {
            $types = lti_get_lti_types_by_course((int) $course->id);
        } else {
            $types = [];
        }

        $tools = [];
        foreach ($types as $type) {
            $coursevisible = (int) ($type->coursevisibleoverridden ?? $type->coursevisible);
            $tools[] = [
                'typeid' => (int) $type->id,
                'name' => format_string($type->name, true, ['context' => $context]),
                'description' => format_text((string) ($type->description ?? ''), FORMAT_PLAIN, ['context' => $context]),
                'toolurl' => (string) $type->baseurl,
                'sitetool' => (int) $type->course === (int) $SITE->id,
                'inactivitychooser' => $coursevisible === LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
                'ltiversion' => (string) ($type->ltiversion ?? ''),
            ];
        }
        usort($tools, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return ['tools' => $tools];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'tools' => new external_multiple_structure(new external_single_structure([
                'typeid' => new external_value(
                    PARAM_INT,
                    'Tool id: pass it as settings {"typeid": N} to create_module with modname lti '
                    . '(and to get_module_form as typeid)'
                ),
                'name' => new external_value(PARAM_TEXT, 'Tool name'),
                'description' => new external_value(PARAM_RAW, 'Tool description'),
                'toolurl' => new external_value(PARAM_RAW, 'Tool URL'),
                'sitetool' => new external_value(PARAM_BOOL, 'true = site tool, false = tool of this course'),
                'inactivitychooser' => new external_value(
                    PARAM_BOOL,
                    'Shown in the activity chooser (otherwise only as a preconfigured tool)'
                ),
                'ltiversion' => new external_value(PARAM_TEXT, 'LTI version (LTI-1p0, 1.3.0...)'),
            ]), 'Active tools this course can use; empty if the user cannot add preconfigured tools here'),
        ]);
    }
}
