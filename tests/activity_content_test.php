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

namespace local_mcpconnector;

use local_mcpconnector\external\add_book_chapters;
use local_mcpconnector\external\add_data_fields;
use local_mcpconnector\external\add_lesson_pages;
use local_mcpconnector\external\add_quiz_questions;
use local_mcpconnector\external\delete_data_field;
use local_mcpconnector\external\delete_lesson_page;
use local_mcpconnector\external\get_quiz_structure;
use local_mcpconnector\external\import_data_preset;
use local_mcpconnector\external\list_data_presets;
use local_mcpconnector\external\list_questions;
use local_mcpconnector\external\move_quiz_slot;
use local_mcpconnector\external\remove_quiz_slots;
use local_mcpconnector\external\reorder_book_chapters;
use local_mcpconnector\external\set_quiz_page_breaks;
use local_mcpconnector\external\set_quiz_sections;
use local_mcpconnector\external\update_book_chapter;
use local_mcpconnector\external\update_folder_files;
use local_mcpconnector\external\update_lesson_page;
use local_mcpconnector\local\lesson_pages;
use local_mcpconnector\local\quiz_edit;
use local_mcpconnector\local\url_file;

/**
 * Editing the content of existing activities: quiz slots, pages and
 * sections; lesson pages and jumps; database fields and presets; folder
 * files; book chapters.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\quiz_edit
 * @covers     \local_mcpconnector\local\lesson_pages
 * @covers     \local_mcpconnector\external\add_quiz_questions
 * @covers     \local_mcpconnector\external\add_lesson_pages
 * @covers     \local_mcpconnector\external\add_data_fields
 * @covers     \local_mcpconnector\external\import_data_preset
 * @covers     \local_mcpconnector\external\update_folder_files
 * @covers     \local_mcpconnector\external\add_book_chapters
 */
#[\PHPUnit\Framework\Attributes\CoversClass(quiz_edit::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(lesson_pages::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(add_quiz_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(add_lesson_pages::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(add_data_fields::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(import_data_preset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(update_folder_files::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(add_book_chapters::class)]
final class activity_content_test extends \advanced_testcase {
    protected function tearDown(): void {
        url_file::set_test_fetcher(null);
        parent::tearDown();
    }

    public function test_quiz_slots_pages_and_sections(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'questionsperpage' => 0]);
        $qgen = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $qgen->create_question_category();
        $ids = [];
        foreach (['Q1', 'Q2', 'Q3'] as $name) {
            $ids[] = (int) $qgen->create_question('truefalse', null, ['category' => $category->id, 'name' => $name])->id;
        }
        $listed = list_questions::execute((int) $category->id)['questions'];
        $this->assertSame(['Q1', 'Q2', 'Q3'], array_column($listed, 'name'));

        $cmid = (int) $quiz->cmid;
        $quizdata = add_quiz_questions::execute($cmid, [
            ['questionid' => $ids[0]],
            ['questionid' => $ids[1], 'maxmark' => 2],
            ['questionid' => $ids[2]],
        ]);
        $this->assertSame(['Q1', 'Q2', 'Q3'], array_column($quizdata['slots'], 'name'));
        $this->assertEquals(4, $quizdata['sumgrades']);
        $slots = array_column($quizdata['slots'], 'id');

        $quizdata = move_quiz_slot::execute($cmid, $slots[2], 0);
        $this->assertSame(['Q3', 'Q1', 'Q2'], array_column($quizdata['slots'], 'name'));

        $quizdata = set_quiz_page_breaks::execute($cmid, 1);
        $this->assertSame([1, 2, 3], array_column($quizdata['slots'], 'page'));
        $quizdata = set_quiz_page_breaks::execute($cmid, -1, [['slotid' => $slots[2], 'pagebreak' => 0]]);
        $this->assertSame([1, 1, 2], array_column($quizdata['slots'], 'page'));

        $quizdata = set_quiz_sections::execute($cmid, [
            ['firstslot' => 1, 'heading' => 'Part A'],
            ['firstslot' => 3, 'heading' => 'Part B', 'shufflequestions' => 1],
        ]);
        $this->assertSame(['Part A', 'Part B'], array_column($quizdata['sections'], 'heading'));
        $this->assertSame([false, true], array_column($quizdata['sections'], 'shufflequestions'));
        try {
            set_quiz_sections::execute($cmid, [['firstslot' => 1, 'heading' => 'A'], ['firstslot' => 2, 'heading' => 'B']]);
            $this->fail('A section starts on a new page');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_quizsectionpage', $e->errorcode);
        }

        $quizdata = remove_quiz_slots::execute($cmid, [$slots[0]]);
        $this->assertSame(['Q3', 'Q2'], array_column($quizdata['slots'], 'name'));
        $this->assertEquals($quizdata, get_quiz_structure::execute($cmid));
    }

    public function test_lesson_pages_with_jumps_by_title(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $course->id]);
        $cmid = (int) $lesson->cmid;

        $pages = add_lesson_pages::execute($cmid, [
            ['type' => 'content', 'title' => 'Start', 'contents' => '<p>Go</p>',
                'answers' => [['text' => 'Quiz', 'jump' => 'Question'], ['text' => 'End', 'jump' => 'end']]],
            ['type' => 'shortanswer', 'title' => 'Question', 'contents' => '<p>Capital of France?</p>',
                'answers' => [['text' => 'Paris', 'response' => 'Yes', 'jump' => 'next']],
                'otheranswer' => 'No', 'otheranswerjump' => 'Start'],
        ])['pages'];
        $this->assertSame(['content', 'shortanswer'], array_column($pages, 'type'));
        [$start, $question] = array_column($pages, 'id');

        $jumps = $DB->get_records_menu('lesson_answers', ['pageid' => $start], 'id', 'answer, jumpto');
        $this->assertEquals(['Quiz' => $question, 'End' => lesson_pages::JUMPS['end']], $jumps);
        $other = $DB->get_records('lesson_answers', ['pageid' => $question], 'id');
        $this->assertSame(['Paris', '@#wronganswer#@'], array_values(array_column($other, 'answer')));
        $this->assertEquals($start, end($other)->jumpto);

        update_lesson_page::execute($cmid, $question, ['title' => 'Question 1']);
        $this->assertSame('Question 1', $DB->get_field('lesson_pages', 'title', ['id' => $question]));
        $this->assertCount(2, $DB->get_records('lesson_answers', ['pageid' => $question]));

        try {
            add_lesson_pages::execute($cmid, [['type' => 'multichoice', 'title' => 'Bad', 'contents' => 'x']]);
            $this->fail('A question needs answers');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_lessonpage', $e->errorcode);
        }

        delete_lesson_page::execute($cmid, $question);
        $this->assertFalse($DB->record_exists('lesson_pages', ['id' => $question]));
    }

    public function test_database_fields_and_presets(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $data = $this->getDataGenerator()->create_module('data', ['course' => $course->id]);
        $cmid = (int) $data->cmid;

        $fields = add_data_fields::execute($cmid, [
            ['type' => 'text', 'name' => 'Title', 'required' => 1],
            ['type' => 'menu', 'name' => 'Kind', 'options' => ['Book', 'Film']],
            ['type' => 'textarea', 'name' => 'Notes', 'height' => '10'],
        ])['fields'];
        $this->assertSame(['Title', 'Kind', 'Notes'], array_column($fields, 'name'));
        $stored = $DB->get_records('data_fields', ['dataid' => $data->id], 'id');
        $this->assertSame(["Book\nFilm", '60', '10'], [
            $stored[$fields[1]['id']]->param1,
            $stored[$fields[2]['id']]->param2,
            $stored[$fields[2]['id']]->param3,
        ]);

        foreach (
            [[['type' => 'text', 'name' => 'Title']], [['type' => 'number', 'name' => 'N', 'width' => '3']],
                [['type' => 'menu', 'name' => 'M']]] as $bad
        ) {
            try {
                add_data_fields::execute($cmid, $bad);
                $this->fail('Refused: ' . json_encode($bad));
            } catch (\moodle_exception $e) {
                $this->assertSame('error_datafield', $e->errorcode);
            }
        }

        delete_data_field::execute($cmid, $fields[2]['id']);
        $this->assertFalse($DB->record_exists('data_fields', ['id' => $fields[2]['id']]));

        $presets = array_column(list_data_presets::execute($cmid)['presets'], 'preset');
        $this->assertContains('0/imagegallery', $presets);

        // With an entry, a preset that would delete its fields is refused...
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_data');
        $generator->create_entry($data, [$fields[0]['id'] => 'One', $fields[1]['id'] => 'Book']);
        try {
            import_data_preset::execute($cmid, '0/imagegallery');
            $this->fail('The entry would lose its fields');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_datapresetremoves', $e->errorcode);
        }

        // ... and applies to an empty database.
        $empty = $this->getDataGenerator()->create_module('data', ['course' => $course->id]);
        $result = import_data_preset::execute((int) $empty->cmid, '0/imagegallery');
        $this->assertSame(['image', 'title', 'description'], $result['fields']);
    }

    public function test_folder_files_are_added_replaced_and_deleted(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $folder = $this->getDataGenerator()->create_module('folder', ['course' => $course->id]);
        $files = ['https://files.example.com/a.txt' => 'A', 'https://files.example.com/b.txt' => 'BB',
            'https://files.example.com/a2.txt' => 'A2!'];
        url_file::set_test_fetcher(function (string $url) use ($files): string {
            if (!isset($files[$url])) {
                throw new \moodle_exception('error_downloadfailed', 'local_mcpconnector', '', 'HTTP 404');
            }
            return $files[$url];
        });
        $cmid = (int) $folder->cmid;
        $revision = fn() => (int) $GLOBALS['DB']->get_field('folder', 'revision', ['id' => $folder->id]);
        $before = $revision();

        $result = update_folder_files::execute($cmid, [
            ['fileurl' => 'https://files.example.com/a.txt'],
            ['fileurl' => 'https://files.example.com/b.txt', 'filepath' => '/sub/'],
        ]);
        $this->assertSame(2, $result['added']);
        $this->assertSame(
            [['/', 'a.txt', 1], ['/sub/', 'b.txt', 2]],
            array_map(fn($f) => [$f['filepath'], $f['filename'], $f['size']], $result['files'])
        );
        $this->assertSame($before + 1, $revision());

        $result = update_folder_files::execute(
            $cmid,
            [['fileurl' => 'https://files.example.com/a2.txt', 'filename' => 'a.txt']],
            [['filepath' => '/sub/', 'filename' => 'b.txt']]
        );
        $this->assertSame([0, 1, 1], [$result['added'], $result['replaced'], $result['deleted']]);
        $this->assertSame([['/', 'a.txt', 3]], array_map(fn($f) => [$f['filepath'], $f['filename'], $f['size']], $result['files']));

        // A failed download changes nothing.
        try {
            update_folder_files::execute($cmid, [['fileurl' => 'https://files.example.com/none']], [['filename' => 'a.txt']]);
            $this->fail('Missing download');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_downloadfailed', $e->errorcode);
        }
        $context = \context_module::instance($cmid);
        $this->assertNotFalse(get_file_storage()->get_file($context->id, 'mod_folder', 'content', 0, '/', 'a.txt'));
    }

    public function test_book_chapters_are_added_edited_and_reordered(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $book = $this->getDataGenerator()->create_module('book', ['course' => $course->id]);
        $cmid = (int) $book->cmid;

        $result = add_book_chapters::execute($cmid, [
            ['title' => 'One', 'content' => '<p>1</p>'],
            ['title' => 'One.a', 'content' => '<p>1a</p>', 'subchapter' => 1],
            ['title' => 'Two', 'content' => '<p>2</p>'],
        ]);
        [$one, $onea, $two] = $result['chapterids'];
        $result = add_book_chapters::execute($cmid, [['title' => 'Zero', 'content' => '<p>0</p>']], 1);
        $zero = $result['chapterids'][0];
        $this->assertSame(['Zero', 'One', 'One.a', 'Two'], array_column($result['chapters'], 'title'));
        $this->assertSame([1, 2, 3, 4], array_column($result['chapters'], 'position'));

        $result = update_book_chapter::execute($cmid, $two, 'Two!', '', 1, 1);
        $this->assertSame(['Two!', true, true], [$result['chapters'][3]['title'], $result['chapters'][3]['subchapter'],
            $result['chapters'][3]['hidden']]);

        $result = reorder_book_chapters::execute($cmid, [$one, $onea, $zero, $two]);
        $this->assertSame(['One', 'One.a', 'Zero', 'Two!'], array_column($result['chapters'], 'title'));

        $this->expectExceptionMessage(get_string('error_bookorder', 'local_mcpconnector'));
        reorder_book_chapters::execute($cmid, [$one, $two]);
    }
}
