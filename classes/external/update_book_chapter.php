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
use local_mcpconnector\local\reject;

/**
 * Edit a chapter of a Book: title, content, subchapter or hidden; what is
 * not given stays.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_book_chapter extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the book'),
            'chapterid' => new external_value(PARAM_INT, 'Chapter id'),
            'title' => new external_value(PARAM_TEXT, 'New title; empty = keep', VALUE_DEFAULT, ''),
            'content' => new external_value(PARAM_RAW, 'New content (HTML); empty = keep', VALUE_DEFAULT, ''),
            'subchapter' => new external_value(PARAM_INT, '1 subchapter, 0 chapter, -1 (default) keep', VALUE_DEFAULT, -1),
            'hidden' => new external_value(PARAM_INT, '1 hidden, 0 visible, -1 (default) keep', VALUE_DEFAULT, -1),
        ]);
    }

    /**
     * Update the chapter.
     *
     * @param int $cmid
     * @param int $chapterid
     * @param string $title
     * @param string $content
     * @param int $subchapter
     * @param int $hidden
     * @return array
     */
    public static function execute(
        int $cmid,
        int $chapterid,
        string $title = '',
        string $content = '',
        int $subchapter = -1,
        int $hidden = -1
    ): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'chapterid' => $chapterid,
            'title' => $title,
            'content' => $content,
            'subchapter' => $subchapter,
            'hidden' => $hidden,
        ]);
        [$context, $book] = add_book_chapters::book((int) $params['cmid']);
        $chapter = $DB->get_record('book_chapters', ['id' => $params['chapterid'], 'bookid' => $book->id]);
        if (!$chapter) {
            reject::because('error_bookchapterunknown', $params['chapterid']);
        }
        if (trim($params['title']) !== '') {
            $chapter->title = $params['title'];
        }
        if ($params['content'] !== '') {
            $chapter->content = $params['content'];
            $chapter->contentformat = FORMAT_HTML;
        }
        if ($params['subchapter'] >= 0) {
            if ($params['subchapter'] && (int) $chapter->pagenum === 1) {
                reject::because('error_bookfirstsubchapter');
            }
            $chapter->subchapter = (int) (bool) $params['subchapter'];
        }
        if ($params['hidden'] >= 0) {
            $chapter->hidden = (int) (bool) $params['hidden'];
        }
        $chapter->timemodified = time();

        $transaction = $DB->start_delegated_transaction();
        $DB->update_record('book_chapters', $chapter);
        \mod_book\event\chapter_updated::create_from_chapter($book, $context, $chapter)->trigger();
        add_book_chapters::finish($book);
        $transaction->allow_commit();
        return ['chapters' => add_book_chapters::chapters($book)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['chapters' => add_book_chapters::chapters_returns()]);
    }
}
