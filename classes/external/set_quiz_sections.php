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
use local_mcpconnector\local\quiz_edit;
use local_mcpconnector\local\reject;

/**
 * The sections of a quiz (headings and shuffling), given as the full list:
 * sections not listed are removed, listed ones are updated or added — what
 * the section headings of the Questions page do. A section starts at the
 * first slot of a page, as in Moodle. Returns the new structure.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class set_quiz_sections extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'sections' => new external_multiple_structure(new external_single_structure([
                'firstslot' => new external_value(PARAM_INT, 'Number of the slot it starts at (the first one: 1)'),
                'heading' => new external_value(PARAM_TEXT, 'Heading (may be empty)', VALUE_DEFAULT, ''),
                'shufflequestions' => new external_value(PARAM_INT, '1 = shuffle its questions', VALUE_DEFAULT, 0),
            ]), 'Every section of the quiz; the first starts at slot 1'),
        ]);
    }

    /**
     * Set the sections.
     *
     * @param int $cmid
     * @param array $sections
     * @return array
     */
    public static function execute(int $cmid, array $sections): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'sections' => $sections]);
        self::validate_context(\context_module::instance($params['cmid']));
        $quizobj = quiz_edit::quiz((int) $params['cmid']);
        $quizid = $quizobj->get_quizid();

        $wanted = [];
        foreach ($params['sections'] as $section) {
            $wanted[(int) $section['firstslot']] = $section;
        }
        ksort($wanted);
        if (count($wanted) !== count($params['sections']) || array_key_first($wanted) !== 1) {
            reject::because('error_quizsections');
        }
        $slots = $DB->get_records_menu('quiz_slots', ['quizid' => $quizid], 'slot', 'slot, page');
        foreach (array_keys($wanted) as $firstslot) {
            if (!isset($slots[$firstslot])) {
                reject::because('error_quizsectionslot', (object) ['slot' => $firstslot, 'max' => count($slots)]);
            }
            if ($firstslot > 1 && $slots[$firstslot] === $slots[$firstslot - 1]) {
                reject::because('error_quizsectionpage', $firstslot);
            }
        }

        $transaction = $DB->start_delegated_transaction();
        $structure = $quizobj->get_structure();
        $existing = [];
        foreach ($DB->get_records('quiz_sections', ['quizid' => $quizid]) as $section) {
            if (!isset($wanted[(int) $section->firstslot])) {
                $structure->remove_section_heading($section->id);
            } else {
                $existing[(int) $section->firstslot] = $section;
            }
        }
        foreach ($wanted as $firstslot => $section) {
            if (isset($existing[$firstslot])) {
                $id = (int) $existing[$firstslot]->id;
                if ($existing[$firstslot]->heading !== $section['heading']) {
                    $structure->set_section_heading($id, $section['heading']);
                }
            } else {
                $id = (int) $structure->add_section_heading((int) $slots[$firstslot], $section['heading']);
            }
            $shuffle = (int) !empty($section['shufflequestions']);
            if ((int) $DB->get_field('quiz_sections', 'shufflequestions', ['id' => $id]) !== $shuffle) {
                $structure->set_section_shuffle($id, $shuffle);
            }
        }
        $result = quiz_edit::finish($quizobj);
        $transaction->allow_commit();
        return $result;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return quiz_edit::returns();
    }
}
