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
use local_mcpconnector\local\grade_item_form;
use local_mcpconnector\local\reject;

/**
 * Describe the gradebook's form of a grade item — an existing one (manual or
 * of an activity), or a new manual one —, the same description as
 * get_module_form.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_grade_item_form extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'itemid' => new external_value(PARAM_INT, 'A grade item; 0 = a new manual one (then courseid)', VALUE_DEFAULT, 0),
            'courseid' => new external_value(PARAM_INT, 'New item only: the course', VALUE_DEFAULT, 0),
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
     * @param int $itemid
     * @param int $courseid
     * @param array $fields
     * @return array
     */
    public static function execute(int $itemid = 0, int $courseid = 0, array $fields = []): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'itemid' => $itemid,
            'courseid' => $courseid,
            'fields' => $fields,
        ]);
        $form = self::form((int) $params['itemid'], (int) $params['courseid']);
        return ['itemid' => (int) $params['itemid']] + $form->describe([], $params['fields']);
    }

    /**
     * The form of an existing or a new item, after the check of
     * grade/edit/tree/item.php (moodle/grade:manage in the course).
     *
     * @param int $itemid
     * @param int $courseid
     * @return grade_item_form
     */
    public static function form(int $itemid, int $courseid): grade_item_form {
        if ($itemid > 0) {
            $item = grade_item_form::item($itemid);
            $context = \context_course::instance($item->courseid);
            self::validate_context($context);
            require_capability('moodle/grade:manage', $context);
            return grade_item_form::for_item($item);
        }
        if ($courseid <= 0) {
            reject::because('error_gradeitemtarget');
        }
        $course = get_course($courseid);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        require_capability('moodle/grade:manage', $context);
        return grade_item_form::for_new($course);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'itemid' => new external_value(PARAM_INT, 'Grade item id (0 for a new item)'),
        ] + get_module_form::form_returns());
    }
}
