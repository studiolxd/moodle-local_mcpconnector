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
use local_mcpconnector\local\reject;

/**
 * Add chapters to an existing Book, at the end or at a position, as its
 * "Add new chapter" page (events, revision, structure fixed afterwards by
 * book_preload_chapters). All or nothing.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class add_book_chapters extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the book'),
            'chapters' => new external_multiple_structure(new external_single_structure([
                'title' => new external_value(PARAM_TEXT, 'Chapter title'),
                'content' => new external_value(PARAM_RAW, 'Chapter content (HTML)'),
                'subchapter' => new external_value(PARAM_INT, '1 = subchapter of the chapter before it', VALUE_DEFAULT, 0),
                'hidden' => new external_value(PARAM_INT, '1 = hidden from students', VALUE_DEFAULT, 0),
            ]), 'Chapters, in order'),
            'position' => new external_value(
                PARAM_INT,
                'Insert them before the chapter now at this position (1 = first); 0 (default) = at the end',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Add the chapters.
     *
     * @param int $cmid
     * @param array $chapters
     * @param int $position
     * @return array
     */
    public static function execute(int $cmid, array $chapters, int $position = 0): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'chapters' => $chapters,
            'position' => $position,
        ]);
        [$context, $book] = self::book((int) $params['cmid']);
        $count = $DB->count_records('book_chapters', ['bookid' => $book->id]);
        if ($params['position'] < 0 || $params['position'] > $count + 1) {
            reject::because('error_bookposition', $count + 1);
        }
        if (!$params['chapters']) {
            reject::because('error_booknochapters');
        }
        $pagenum = $params['position'] ?: $count + 1;
        if ($pagenum === 1 && !empty($params['chapters'][0]['subchapter'])) {
            reject::because('error_bookfirstsubchapter');
        }

        $transaction = $DB->start_delegated_transaction();
        $DB->execute(
            'UPDATE {book_chapters} SET pagenum = pagenum + ? WHERE bookid = ? AND pagenum >= ?',
            [count($params['chapters']), $book->id, $pagenum]
        );
        $ids = [];
        foreach ($params['chapters'] as $i => $chapter) {
            if (trim($chapter['title']) === '') {
                reject::because('error_bookchaptertitle', $i + 1);
            }
            $now = time();
            $id = (int) $DB->insert_record('book_chapters', (object) [
                'bookid' => $book->id,
                'pagenum' => $pagenum + $i,
                'subchapter' => (int) !empty($chapter['subchapter']),
                'title' => $chapter['title'],
                'content' => $chapter['content'],
                'contentformat' => FORMAT_HTML,
                'hidden' => (int) !empty($chapter['hidden']),
                'timecreated' => $now,
                'timemodified' => $now,
                'importsrc' => '',
            ]);
            $ids[] = $id;
            $record = $DB->get_record('book_chapters', ['id' => $id]);
            \mod_book\event\chapter_created::create_from_chapter($book, $context, $record)->trigger();
        }
        self::finish($book);
        $transaction->allow_commit();
        return ['chapterids' => $ids, 'chapters' => self::chapters($book)];
    }

    /**
     * The book, after the checks shared by the chapter functions
     * (mod/book:edit, as its editing pages).
     *
     * @param int $cmid
     * @return array{0: \context_module, 1: \stdClass}
     */
    public static function book(int $cmid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/book/locallib.php');
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'book');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/book:edit', $context);
        return [$context, $DB->get_record('book', ['id' => $cm->instance], '*', MUST_EXIST)];
    }

    /**
     * After a change, as the book's pages: a new revision and the structure
     * fixed (a first subchapter becomes a chapter; subchapters of a hidden
     * chapter are hidden).
     *
     * @param \stdClass $book
     */
    public static function finish(\stdClass $book): void {
        global $DB;
        $DB->set_field('book', 'revision', $book->revision + 1, ['id' => $book->id]);
        book_preload_chapters($book);
    }

    /**
     * The chapters in order.
     *
     * @param \stdClass $book
     * @return array
     */
    public static function chapters(\stdClass $book): array {
        global $DB;
        $chapters = [];
        $records = $DB->get_records('book_chapters', ['bookid' => $book->id], 'pagenum', 'id, pagenum, title, subchapter, hidden');
        foreach ($records as $c) {
            $chapters[] = [
                'id' => (int) $c->id,
                'position' => (int) $c->pagenum,
                'title' => (string) $c->title,
                'subchapter' => (bool) $c->subchapter,
                'hidden' => (bool) $c->hidden,
            ];
        }
        return $chapters;
    }

    /**
     * The structure of chapters().
     *
     * @return external_multiple_structure
     */
    public static function chapters_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Chapter id'),
            'position' => new external_value(PARAM_INT, 'Position (1 = first)'),
            'title' => new external_value(PARAM_TEXT, 'Title'),
            'subchapter' => new external_value(PARAM_BOOL, 'Subchapter'),
            'hidden' => new external_value(PARAM_BOOL, 'Hidden'),
        ]), 'The book\'s chapters now, in order');
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'chapterids' => new external_multiple_structure(new external_value(PARAM_INT, 'Chapter id'), 'The new chapters'),
            'chapters' => self::chapters_returns(),
        ]);
    }
}
