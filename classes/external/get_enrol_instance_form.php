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
use local_mcpconnector\local\enrol_form;
use local_mcpconnector\local\reject;

/**
 * Describe the settings form of an enrolment method — an existing one, or a
 * new one of a plugin with its defaults —, the same description as
 * get_module_form.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_enrol_instance_form extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'instanceid' => new external_value(
                PARAM_INT,
                'An enrolment method (get_enrol_instances). 0 = a new one: then pass courseid and enrol',
                VALUE_DEFAULT,
                0
            ),
            'courseid' => new external_value(PARAM_INT, 'New method only: the course', VALUE_DEFAULT, 0),
            'enrol' => new external_value(PARAM_PLUGIN, 'New method only: the plugin (self, guest, cohort…)', VALUE_DEFAULT, ''),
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
     * @param int $instanceid
     * @param int $courseid
     * @param string $enrol
     * @param array $fields
     * @return array
     */
    public static function execute(int $instanceid = 0, int $courseid = 0, string $enrol = '', array $fields = []): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'instanceid' => $instanceid,
            'courseid' => $courseid,
            'enrol' => $enrol,
            'fields' => $fields,
        ]);
        $form = self::form((int) $params['instanceid'], (int) $params['courseid'], (string) $params['enrol']);
        return [
            'instanceid' => (int) $form->instance()->id,
            'courseid' => (int) $form->instance()->courseid,
            'enrol' => (string) $form->instance()->enrol,
        ] + $form->describe([], $params['fields']);
    }

    /**
     * The form of an existing or a new method, after the checks of
     * enrol/editinstance.php: the plugin's config capability, and
     * moodle/course:enrolconfig to add one.
     *
     * @param int $instanceid
     * @param int $courseid
     * @param string $enrol
     * @return enrol_form
     */
    public static function form(int $instanceid, int $courseid, string $enrol): enrol_form {
        if ($instanceid > 0) {
            $form = enrol_form::for_instance($instanceid);
            $context = \context_course::instance($form->instance()->courseid);
            self::validate_context($context);
            require_capability('enrol/' . $form->instance()->enrol . ':config', $context);
            return $form;
        }
        if ($courseid <= 0 || $enrol === '') {
            reject::because('error_enroltarget');
        }
        $course = get_course($courseid);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        require_capability('moodle/course:enrolconfig', $context);
        require_capability('enrol/' . $enrol . ':config', $context);
        return enrol_form::for_new($course, $enrol);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'instanceid' => new external_value(PARAM_INT, 'Instance id (0 for a new method)'),
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'enrol' => new external_value(PARAM_PLUGIN, 'Plugin'),
        ] + get_module_form::form_returns());
    }
}
