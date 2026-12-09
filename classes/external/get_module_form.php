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
use local_mcpconnector\local\reject;

/**
 * Describe the settings form of an activity: every field it can take.
 *
 * Core has no webservice that tells which settings an activity has or what
 * they accept. This reads the activity's own settings form (mod_form.php,
 * the page behind "Settings") and returns each field normalised for a
 * language model: name, label and help from the form's strings, type, valid
 * options, current value (or default, for a new activity), whether it is
 * required, which other field it depends on and the form section it sits in.
 * The names and value formats are the ones the settings parameter of
 * create_module / update_module (and the shortcuts built on them) accepts.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_module_form extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(
                PARAM_INT,
                'Course module id of an existing activity (current values). 0 = describe the form for a NEW '
                . 'activity: then pass courseid and modname (default values)',
                VALUE_DEFAULT,
                0
            ),
            'courseid' => new external_value(PARAM_INT, 'New activity only: course id', VALUE_DEFAULT, 0),
            'modname' => new external_value(
                PARAM_PLUGIN,
                "New activity only: module type ('quiz', 'forum', 'feedback'...)",
                VALUE_DEFAULT,
                ''
            ),
            'sectionnum' => new external_value(
                PARAM_INT,
                'New activity only: section NUMBER it would go in (some defaults depend on it)',
                VALUE_DEFAULT,
                0
            ),
            'sections' => new external_multiple_structure(
                new external_value(PARAM_ALPHANUMEXT, 'Form section (header) name, e.g. timing or reviewoptionshdr'),
                'Only return the fields of these form sections (sections[] always lists them all with their field '
                . 'count). Empty = every field; large forms (quiz) are better read by section',
                VALUE_DEFAULT,
                []
            ),
            'fields' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Field name'),
                'Only return these fields. Empty = every field (of the sections asked for)',
                VALUE_DEFAULT,
                []
            ),
            'includehelp' => new external_value(
                PARAM_BOOL,
                'Include each field\'s help text (long); false returns empty help',
                VALUE_DEFAULT,
                true
            ),
            'typeid' => new external_value(
                PARAM_INT,
                'New External tool (lti) only: the preconfigured tool, from local_mcpconnector_list_lti_tools '
                . '(Moodle builds the form for that tool)',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Describe the form.
     *
     * @param int $cmid
     * @param int $courseid
     * @param string $modname
     * @param int $sectionnum
     * @param array $sections
     * @param array $fields
     * @param bool $includehelp
     * @param int $typeid
     * @return array
     */
    public static function execute(
        int $cmid = 0,
        int $courseid = 0,
        string $modname = '',
        int $sectionnum = 0,
        array $sections = [],
        array $fields = [],
        bool $includehelp = true,
        int $typeid = 0
    ): array {
        global $DB;

        [
            'cmid' => $cmid,
            'courseid' => $courseid,
            'modname' => $modname,
            'sectionnum' => $sectionnum,
            'sections' => $sections,
            'fields' => $fields,
            'includehelp' => $includehelp,
            'typeid' => $typeid,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'courseid' => $courseid,
            'modname' => $modname,
            'sectionnum' => $sectionnum,
            'sections' => $sections,
            'fields' => $fields,
            'includehelp' => $includehelp,
            'typeid' => $typeid,
        ]);

        if ($cmid > 0) {
            $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
            $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
            $context = \context_module::instance($cm->id);
            self::validate_context($context);
            // Whoever can open the activity's settings page.
            require_capability('moodle/course:manageactivities', $context);
            $form = module_form::for_cm($cm, $course);
            $sectionnum = (int) $DB->get_field('course_sections', 'section', ['id' => $cm->section]);
        } else {
            if ($courseid <= 0 || $modname === '') {
                reject::because('error_moduleformtarget');
            }
            $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
            self::validate_context(\context_course::instance($course->id));
            create_module::require_can_add($course, $modname, $sectionnum);
            $form = module_form::for_new($course, $modname, $sectionnum);
            if ($typeid) {
                $form->take_page_params(['typeid' => $typeid]);
            }
            $cm = null;
        }

        $described = $form->describe($sections, $fields);
        if (!$includehelp) {
            foreach ($described['fields'] as &$field) {
                $field['help'] = '';
            }
            unset($field);
        }

        return [
            'cmid' => $cm ? (int) $cm->id : 0,
            'courseid' => (int) $course->id,
            'modname' => $form->modname(),
            'sectionnum' => $sectionnum,
        ] + $described;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'Course module id (0 for a new activity)'),
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'modname' => new external_value(PARAM_PLUGIN, 'Module type'),
            'sectionnum' => new external_value(PARAM_INT, 'Section number'),
        ] + self::form_returns());
    }

    /**
     * The description of a form's fields, shared with the other form readers
     * (get_block_form, get_course_reset_form).
     *
     * @return array<string,external_multiple_structure>
     */
    public static function form_returns(): array {
        return [
            'sections' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Section (header) name, for the sections filter'),
                'label' => new external_value(PARAM_TEXT, 'Section title as the form shows it'),
                'fieldcount' => new external_value(PARAM_INT, 'Number of fields in it'),
            ]), 'Every section of the form, in order'),
            'fields' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Field name: the key to use in settings'),
                'label' => new external_value(PARAM_TEXT, 'Label, as the form shows it (site language)'),
                'help' => new external_value(PARAM_TEXT, 'Help text of the field, from the form'),
                'type' => new external_value(
                    PARAM_ALPHA,
                    'Normalised type: text, textarea, html, int, float, boolean, select, multiselect, tags, date, '
                    . 'datetime, duration, grade, file, files'
                ),
                'format' => new external_value(PARAM_TEXT, 'How to write a value for this field'),
                'value' => new external_value(
                    PARAM_RAW,
                    'Current value (default, for a new activity), as JSON in the same format settings takes; '
                    . 'files: the current file names'
                ),
                'required' => new external_value(PARAM_BOOL, 'The form requires a value'),
                'advanced' => new external_value(PARAM_BOOL, 'Shown under "Show more" in the form'),
                'locked' => new external_value(
                    PARAM_BOOL,
                    'Locked by the form right now (an administrator lock, existing data...): cannot be changed. '
                    . 'Completion settings locked because learners have completion data are unlocked automatically '
                    . 'when changed'
                ),
                'section' => new external_value(PARAM_RAW, 'Form section (header) name'),
                'options' => new external_multiple_structure(new external_single_structure([
                    'value' => new external_value(PARAM_RAW, 'Value to pass'),
                    'label' => new external_value(PARAM_TEXT, 'What it means, as the form shows it'),
                ]), 'Valid options (select, multiselect; for grade: the scales, as negative ids)'),
                'optionstruncated' => new external_value(PARAM_BOOL, 'Only the first 200 options are listed'),
                'dependencies' => new external_multiple_structure(new external_single_structure([
                    'effect' => new external_value(PARAM_ALPHA, 'disabled or hidden'),
                    'field' => new external_value(PARAM_RAW, 'Field this one depends on'),
                    'input' => new external_value(PARAM_RAW, 'Exact input checked (a part of that field, at times)'),
                    'condition' => new external_value(PARAM_ALPHA, 'Moodle condition: checked, notchecked, eq, neq, in...'),
                    'value' => new external_value(PARAM_RAW, 'Value of the condition'),
                    'onlyif' => new external_value(PARAM_TEXT, 'Plain sentence: when this field counts'),
                ]), 'When the field is disabled or hidden: then it has no effect and is not saved'),
            ]), 'Fields of the form (the sections and fields asked for)'),
            'unsupported' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Element name'),
                'type' => new external_value(PARAM_RAW, 'Form element type'),
            ]), 'Form elements that cannot be read or written through settings'),
        ];
    }
}
