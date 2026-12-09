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
use local_mcpconnector\local\block_form;
use local_mcpconnector\local\reject;

/**
 * Describe a block's configuration form: the block's own fields and where it
 * appears, with their current values — or, for a block to be added, the
 * defaults. The same description as get_module_form.
 *
 * Reading the blocks of a course and the blocks that can be added stays with
 * core: core_block_get_course_blocks and core_block_fetch_addable_blocks.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_block_form extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'blockinstanceid' => new external_value(
                PARAM_INT,
                'A block of a course (instanceid in core_block_get_course_blocks). 0 = a block to be added: then '
                . 'pass courseid and blockname',
                VALUE_DEFAULT,
                0
            ),
            'courseid' => new external_value(PARAM_INT, 'New block only: the course', VALUE_DEFAULT, 0),
            'blockname' => new external_value(
                PARAM_PLUGIN,
                'New block only: its type, without block_ (html, rss_client…; core_block_fetch_addable_blocks)',
                VALUE_DEFAULT,
                ''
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
     * @param int $blockinstanceid
     * @param int $courseid
     * @param string $blockname
     * @param array $sections
     * @param array $fields
     * @return array
     */
    public static function execute(
        int $blockinstanceid = 0,
        int $courseid = 0,
        string $blockname = '',
        array $sections = [],
        array $fields = []
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'blockinstanceid' => $blockinstanceid,
            'courseid' => $courseid,
            'blockname' => $blockname,
            'sections' => $sections,
            'fields' => $fields,
        ]);
        $form = self::form((int) $params['blockinstanceid'], (int) $params['courseid'], (string) $params['blockname']);
        return [
            'blockinstanceid' => (int) ($form->block()->instance->id ?? 0),
            'courseid' => (int) $form->page()->course->id,
            'blockname' => $form->block()->name(),
            'formwhenadding' => $form->form_when_adding(),
        ] + $form->describe($params['sections'], $params['fields']);
    }

    /**
     * The form of an existing block or of a new one, after the checks of the
     * course page: configuring (the block's own edit capability, or managing
     * the page's blocks), adding (managing blocks and the block type's
     * addinstance, through the addable blocks).
     *
     * @param int $blockinstanceid
     * @param int $courseid
     * @param string $blockname
     * @param string $region
     * @return block_form
     */
    public static function form(int $blockinstanceid, int $courseid, string $blockname, string $region = ''): block_form {
        if ($blockinstanceid > 0) {
            $form = block_form::for_instance($blockinstanceid);
            self::validate_context($form->page()->context);
            if (!$form->block()->user_can_edit() && !$form->page()->user_can_edit_blocks()) {
                throw new \required_capability_exception($form->page()->context, 'moodle/site:manageblocks', 'nopermissions', '');
            }
            return $form;
        }
        if ($courseid <= 0 || $blockname === '') {
            reject::because('error_blocktarget');
        }
        $course = get_course($courseid);
        self::validate_context(\context_course::instance($course->id));
        require_capability('moodle/site:manageblocks', \context_course::instance($course->id));
        return block_form::for_new($course, $blockname, $region);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'blockinstanceid' => new external_value(PARAM_INT, 'Block instance id (0 for a new block)'),
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'blockname' => new external_value(PARAM_PLUGIN, 'Block type'),
            'formwhenadding' => new external_value(
                PARAM_BOOL,
                'The course page shows this form when the block is added (it needs a choice to work)'
            ),
        ] + get_module_form::form_returns());
    }
}
