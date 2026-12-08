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
use local_mcpconnector\local\lesson_pages;

/**
 * Add pages to a Lesson: content pages with their buttons, question pages
 * (multichoice, truefalse, shortanswer, numerical, essay, matching) with
 * their answers, feedback and jumps, and the structure pages (end of
 * branch, cluster, end of cluster). Jumps may name pages added in the same
 * call. All or nothing.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class add_lesson_pages extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the lesson'),
            'pages' => new external_multiple_structure(lesson_pages::page_structure(), 'Pages, in order'),
            'afterpageid' => new external_value(
                PARAM_INT,
                'Page to add them after (mod_lesson_get_pages lists them); 0 = at the start; -1 (default) = at the end',
                VALUE_DEFAULT,
                -1
            ),
        ]);
    }

    /**
     * Add the pages.
     *
     * @param int $cmid
     * @param array $pages
     * @param int $afterpageid
     * @return array
     */
    public static function execute(int $cmid, array $pages, int $afterpageid = -1): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'pages' => $pages,
            'afterpageid' => $afterpageid,
        ]);
        [$cm, $lesson] = self::lesson((int) $params['cmid']);

        $transaction = $DB->start_delegated_transaction();
        $added = (new lesson_pages($cm, $lesson))->add($params['pages'], (int) $params['afterpageid']);
        $transaction->allow_commit();
        return ['pages' => $added];
    }

    /**
     * The lesson, after the checks shared by the lesson page functions
     * (mod/lesson:edit, as the lesson's Edit page).
     *
     * @param int $cmid
     * @return array{0: \cm_info, 1: \lesson}
     */
    public static function lesson(int $cmid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lesson/locallib.php');
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'lesson');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/lesson:edit', $context);
        return [$cm, new \lesson($DB->get_record('lesson', ['id' => $cm->instance], '*', MUST_EXIST), $cm)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'pages' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Page id'),
                'title' => new external_value(PARAM_TEXT, 'Title'),
                'type' => new external_value(PARAM_ALPHA, 'Type'),
            ])),
        ]);
    }
}
