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
 * Put the chapters of a Book in a new order: every chapter id once, in the
 * order wanted (a subchapter moves on its own, as with the book's arrows).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reorder_book_chapters extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the book'),
            'chapterids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Chapter id'),
                'Every chapter of the book, in the new order'
            ),
        ]);
    }

    /**
     * Reorder the chapters.
     *
     * @param int $cmid
     * @param array $chapterids
     * @return array
     */
    public static function execute(int $cmid, array $chapterids): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'chapterids' => $chapterids]);
        [$context, $book] = add_book_chapters::book((int) $params['cmid']);
        $chapters = $DB->get_records('book_chapters', ['bookid' => $book->id], 'pagenum');
        $order = array_map('intval', $params['chapterids']);
        $current = array_map('intval', array_keys($chapters));
        $sorted = $order;
        sort($sorted);
        sort($current);
        if ($sorted !== $current) {
            reject::because('error_bookorder');
        }
        if (!empty($chapters[$order[0]]->subchapter)) {
            reject::because('error_bookfirstsubchapter');
        }

        $transaction = $DB->start_delegated_transaction();
        foreach ($order as $i => $id) {
            if ((int) $chapters[$id]->pagenum !== $i + 1) {
                $chapters[$id]->pagenum = $i + 1;
                $DB->set_field('book_chapters', 'pagenum', $i + 1, ['id' => $id]);
                \mod_book\event\chapter_updated::create_from_chapter($book, $context, $chapters[$id])->trigger();
            }
        }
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
