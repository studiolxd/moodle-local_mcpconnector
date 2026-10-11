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

use local_mcpconnector\external\purge_questions;

#[\PHPUnit\Framework\Attributes\CoversClass(purge_questions::class)]
/**
 * Tests for purge_questions, including working through a bank in rounds.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\external\purge_questions
 */
final class purge_questions_test extends \advanced_testcase {
    /**
     * A question category holding $count questions.
     *
     * @param int $count
     * @return \stdClass The category.
     */
    private function category_with_questions(int $count): \stdClass {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        // Moodle 5.0 moved question banks into qbank modules.
        if (class_exists('\core_question\local\bank\question_bank_helper')) {
            $qbank = $generator->create_module('qbank', ['course' => $course->id]);
            $context = \context_module::instance($qbank->cmid);
        } else {
            $context = \context_course::instance($course->id);
        }
        /** @var \core_question_generator $questions */
        $questions = $generator->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => $context->id]);
        for ($i = 0; $i < $count; $i++) {
            $questions->create_question('truefalse', null, ['category' => $category->id]);
        }
        return $category;
    }

    public function test_without_a_limit_everything_goes_in_one_call(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->category_with_questions(3);

        $result = purge_questions::execute((int) $category->id);

        $this->assertSame(3, $result['questionsdeleted']);
        $this->assertSame(0, $result['remaining']);
    }

    public function test_a_limit_works_through_the_bank_in_rounds(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->category_with_questions(3);

        // Deleting categories needs Moodle 4.5 (core_question\category_manager).
        $deletecategories = class_exists('\core_question\category_manager') ? 1 : 0;

        $first = purge_questions::execute((int) $category->id, [], 1, $deletecategories, 2);
        $this->assertSame(2, $first['questionsdeleted']);
        $this->assertSame(1, $first['remaining']);
        // Categories wait for the round that empties them.
        $this->assertSame(0, $first['categoriesdeleted']);

        $second = purge_questions::execute((int) $category->id, [], 1, $deletecategories, 2);
        $this->assertSame(1, $second['questionsdeleted']);
        $this->assertSame(0, $second['remaining']);
    }

    public function test_a_limit_applies_to_explicit_ids_too(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->category_with_questions(3);
        $ids = $DB->get_fieldset_sql(
            "SELECT qv.questionid
               FROM {question_versions} qv
               JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
              WHERE qbe.questioncategoryid = ?",
            [$category->id]
        );

        $result = purge_questions::execute(null, array_map('intval', $ids), 1, 0, 1);

        $this->assertSame(1, $result['questionsdeleted']);
        $this->assertSame(2, $result['remaining']);
    }

    public function test_a_negative_limit_is_rejected(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->category_with_questions(1);

        $this->expectException(\moodle_exception::class);
        purge_questions::execute((int) $category->id, [], 1, 0, -1);
    }
}
