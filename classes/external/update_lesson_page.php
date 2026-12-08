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
use core_external\external_single_structure;
use core_external\external_value;
use local_mcpconnector\local\lesson_pages;

/**
 * Change a Lesson page — title, contents, answers and jumps; the parts not
 * given stay — and/or move it after another page.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_lesson_page extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the lesson'),
            'pageid' => new external_value(PARAM_INT, 'Page id'),
            'page' => lesson_pages::page_structure(true),
            'afterpageid' => new external_value(
                PARAM_INT,
                'Move it after this page (0 = to the start); -1 (default) = do not move',
                VALUE_DEFAULT,
                -1
            ),
        ]);
    }

    /**
     * Update the page.
     *
     * @param int $cmid
     * @param int $pageid
     * @param array $page
     * @param int $afterpageid
     * @return array
     */
    public static function execute(int $cmid, int $pageid, array $page, int $afterpageid = -1): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'pageid' => $pageid,
            'page' => $page,
            'afterpageid' => $afterpageid,
        ]);
        [$cm, $lesson] = add_lesson_pages::lesson((int) $params['cmid']);
        if (!$DB->record_exists('lesson_pages', ['id' => $params['pageid'], 'lessonid' => $lesson->id])) {
            \local_mcpconnector\local\reject::because('error_lessonpageunknown', $params['pageid']);
        }

        $transaction = $DB->start_delegated_transaction();
        $pages = new lesson_pages($cm, $lesson);
        $result = $pages->update((int) $params['pageid'], $params['page']);
        if ($params['afterpageid'] >= 0) {
            $pages->move((int) $params['pageid'], (int) $params['afterpageid']);
        }
        $transaction->allow_commit();
        return $result;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Page id'),
            'title' => new external_value(PARAM_TEXT, 'Title'),
            'type' => new external_value(PARAM_ALPHA, 'Type'),
        ]);
    }
}
