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
use mod_quiz\quiz_settings;

/**
 * Editing a quiz's structure (slots, pages, sections) with mod_quiz's own
 * structure API, as the "Questions" page and its AJAX endpoint do: the same
 * checks (no attempts yet, mod/quiz:manage, the right to use each question),
 * then previews deleted and the total of marks recomputed.
 *
 * Marks, numbering and "requires previous" per slot are core's
 * mod_quiz_update_slots; random questions are add_random_questions.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz_edit {
    /**
     * The quiz of a course module, after the access checks (the caller has
     * validated the context). With $edit, also that it can still be edited.
     *
     * @param int $cmid
     * @param bool $edit
     * @return quiz_settings
     */
    public static function quiz(int $cmid, bool $edit = true): quiz_settings {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $quizobj = quiz_settings::create_for_cmid($cmid);
        require_capability('mod/quiz:manage', $quizobj->get_context());
        if ($edit && !$quizobj->get_structure()->can_be_edited()) {
            reject::because('error_quizhasattempts');
        }
        return $quizobj;
    }

    /**
     * After a change: previews deleted, sum of marks recomputed, and the
     * structure as it is now.
     *
     * @param quiz_settings $quizobj
     * @return array describe()
     */
    public static function finish(quiz_settings $quizobj): array {
        $quizobj = quiz_settings::create($quizobj->get_quizid());
        quiz_delete_previews($quizobj->get_quiz());
        $quizobj->get_grade_calculator()->recompute_quiz_sumgrades();
        return self::describe(quiz_settings::create($quizobj->get_quizid()));
    }

    /**
     * The quiz's structure, readable.
     *
     * @param quiz_settings $quizobj
     * @return array
     */
    public static function describe(quiz_settings $quizobj): array {
        $structure = $quizobj->get_structure();
        $quiz = $quizobj->get_quiz();
        $slots = [];
        foreach ($structure->get_slots() as $slot) {
            $random = !empty($slot->random) || $slot->qtype === 'random';
            $slots[] = [
                'id' => (int) $slot->id,
                'slot' => (int) $slot->slot,
                'page' => (int) $slot->page,
                'questionid' => $random ? 0 : (int) $slot->questionid,
                'name' => (string) ($slot->name ?? ''),
                'qtype' => $random ? 'random' : (string) $slot->qtype,
                'maxmark' => (float) $slot->maxmark,
                'requireprevious' => !empty($slot->requireprevious),
                'displaynumber' => (string) ($slot->displaynumber ?? ''),
            ];
        }
        $sections = [];
        foreach ($structure->get_sections() as $section) {
            $sections[] = [
                'id' => (int) $section->id,
                'firstslot' => (int) $section->firstslot,
                'heading' => (string) $section->heading,
                'shufflequestions' => !empty($section->shufflequestions),
            ];
        }
        return [
            'quizid' => (int) $quiz->id,
            'cmid' => (int) $quizobj->get_cmid(),
            'canbeedited' => $structure->can_be_edited(),
            'sumgrades' => (float) $quiz->sumgrades,
            'grade' => (float) $quiz->grade,
            'questionsperpage' => (int) $quiz->questionsperpage,
            'sections' => $sections,
            'slots' => $slots,
        ];
    }

    /**
     * The structure of describe().
     *
     * @return external_single_structure
     */
    public static function returns(): external_single_structure {
        return new external_single_structure([
            'quizid' => new external_value(PARAM_INT, 'Quiz id (mod_quiz_update_slots takes it)'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'canbeedited' => new external_value(PARAM_BOOL, 'false once the quiz has attempts: the structure is then locked'),
            'sumgrades' => new external_value(PARAM_FLOAT, 'Total of the slot marks'),
            'grade' => new external_value(PARAM_FLOAT, 'Maximum grade of the quiz'),
            'questionsperpage' => new external_value(PARAM_INT, 'New page every N questions (0 = never), for new questions'),
            'sections' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Section id'),
                'firstslot' => new external_value(PARAM_INT, 'Number of its first slot'),
                'heading' => new external_value(PARAM_TEXT, 'Heading (may be empty)'),
                'shufflequestions' => new external_value(PARAM_BOOL, 'Questions of the section shuffled'),
            ])),
            'slots' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Slot id'),
                'slot' => new external_value(PARAM_INT, 'Slot number (order)'),
                'page' => new external_value(PARAM_INT, 'Page'),
                'questionid' => new external_value(PARAM_INT, 'Question id; 0 for a random question'),
                'name' => new external_value(PARAM_TEXT, 'Question name'),
                'qtype' => new external_value(PARAM_ALPHANUMEXT, 'Question type, or random'),
                'maxmark' => new external_value(PARAM_FLOAT, 'Mark'),
                'requireprevious' => new external_value(PARAM_BOOL, 'Needs the previous question to be finished'),
                'displaynumber' => new external_value(PARAM_TEXT, 'Custom number, if any'),
            ])),
        ]);
    }

    /**
     * A slot of the quiz by id.
     *
     * @param quiz_settings $quizobj
     * @param int $slotid
     * @return \stdClass quiz_slots record
     */
    public static function slot(quiz_settings $quizobj, int $slotid): \stdClass {
        global $DB;
        $slot = $DB->get_record('quiz_slots', ['id' => $slotid, 'quizid' => $quizobj->get_quizid()]);
        if (!$slot) {
            reject::because('error_quizslotunknown', $slotid);
        }
        return $slot;
    }
}
