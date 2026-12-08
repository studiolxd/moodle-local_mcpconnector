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

use local_mcpconnector\external\add_feedback_items;
use local_mcpconnector\external\copy_feedback_items;
use local_mcpconnector\external\list_feedback_templates;
use local_mcpconnector\external\use_feedback_template;
use local_mcpconnector\local\feedback_items;
use local_mcpconnector\local\posted_form;

/**
 * Feedback questions: readable items saved through each type's own form,
 * copies between activities and templates.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\feedback_items
 * @covers     \local_mcpconnector\local\posted_form
 * @covers     \local_mcpconnector\external\add_feedback_items
 * @covers     \local_mcpconnector\external\copy_feedback_items
 * @covers     \local_mcpconnector\external\list_feedback_templates
 * @covers     \local_mcpconnector\external\use_feedback_template
 */
#[\PHPUnit\Framework\Attributes\CoversClass(feedback_items::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(posted_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(add_feedback_items::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(copy_feedback_items::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(list_feedback_templates::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(use_feedback_template::class)]
final class feedback_items_test extends \advanced_testcase {
    /**
     * A feedback with the given questions.
     *
     * @param \stdClass $course
     * @param array $items
     * @return \stdClass The feedback, with cmid.
     */
    private function feedback(\stdClass $course, array $items = []): \stdClass {
        $feedback = $this->getDataGenerator()->create_module('feedback', ['course' => $course->id, 'anonymous' => 2]);
        if ($items) {
            add_feedback_items::execute((int) $feedback->cmid, $items);
        }
        return $feedback;
    }

    /**
     * The stored items of a feedback, in order.
     *
     * @param \stdClass $feedback
     * @return array
     */
    private function items(\stdClass $feedback): array {
        global $DB;
        return array_values($DB->get_records('feedback_item', ['feedback' => $feedback->id], 'position'));
    }

    public function test_each_type_is_stored_as_its_own_form_stores_it(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $feedback = $this->feedback($course, [
            ['type' => 'label', 'content' => '<p>Welcome</p>'],
            ['type' => 'multichoice', 'name' => 'How?', 'label' => 'how', 'options' => ['Web', 'Friend', 'Other'],
                'required' => 1],
            ['type' => 'pagebreak'],
            ['type' => 'textarea', 'name' => 'Which?', 'dependson' => 'how', 'dependvalue' => 'Other', 'rows' => 6],
            ['type' => 'multichoicerated', 'name' => 'Rate', 'options' => ['Low', 'High'], 'variant' => 'dropdown'],
            ['type' => 'numeric', 'name' => 'Age', 'min' => '18', 'max' => '99'],
            ['type' => 'textfield', 'name' => 'Name', 'size' => 40, 'maxlength' => 100],
            ['type' => 'info', 'name' => 'Course', 'infotype' => 'course'],
            ['type' => 'multichoice', 'name' => 'First', 'options' => ['a', 'b'], 'variant' => 'checkbox', 'position' => 1],
        ]);

        $stored = array_map(fn($i) => [$i->typ, $i->presentation], $this->items($feedback));
        $this->assertSame([
            ['multichoice', 'c>>>>>a|b'],
            ['label', '<p>Welcome</p>'],
            ['multichoice', 'r>>>>>Web|Friend|Other'],
            ['pagebreak', ''],
            ['textarea', '30|6'],
            ['multichoicerated', 'd>>>>>1####Low|2####High'],
            ['numeric', '18|99'],
            ['textfield', '40|100'],
            ['info', '2'],
        ], $stored);
        $items = $this->items($feedback);
        $this->assertSame((int) $items[2]->id, (int) $items[4]->dependitem);
        $this->assertSame('Other', $items[4]->dependvalue);
        $this->assertSame('1', (string) $items[2]->required);
    }

    public function test_a_bad_item_saves_nothing_and_says_which(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $feedback = $this->getDataGenerator()->create_module('feedback', ['course' => $course->id, 'anonymous' => 1]);
        try {
            add_feedback_items::execute((int) $feedback->cmid, [
                ['type' => 'textfield', 'name' => 'Ok'],
                ['type' => 'info', 'name' => 'When', 'infotype' => 'responsetime'],
            ]);
            $this->fail('An anonymous feedback does not offer the response time');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_feedbackitem', $e->errorcode);
            $this->assertStringContainsString('Item 2', $e->getMessage());
        }
        // The web service layer rolls the transaction back; here it is still open.
        $this->assertCount(1, $this->items($feedback));
    }

    public function test_items_are_copied_with_their_dependencies(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $from = $this->feedback($course, [
            ['type' => 'multichoice', 'name' => 'Q', 'label' => 'q', 'options' => ['Yes', 'No']],
            ['type' => 'pagebreak'],
            ['type' => 'textfield', 'name' => 'Why', 'dependson' => 'q', 'dependvalue' => 'No'],
        ]);
        $to = $this->feedback($other, [['type' => 'textfield', 'name' => 'Existing']]);

        $result = copy_feedback_items::execute((int) $from->cmid, (int) $to->cmid);
        $this->assertSame(3, $result['copied']);
        $this->assertSame(4, $result['itemcount']);
        $items = $this->items($to);
        $this->assertSame('Existing', $items[0]->name);
        $this->assertSame((int) $items[1]->id, (int) $items[3]->dependitem);

        copy_feedback_items::execute((int) $from->cmid, (int) $to->cmid, 'replace');
        $this->assertSame(['Q', '', 'Why'], array_column($this->items($to), 'name'));

        // Replacing would delete responses: refused.
        $DB->insert_record('feedback_completed', (object) ['feedback' => $to->id, 'userid' => 2, 'timemodified' => time()]);
        $this->expectExceptionMessage(get_string('error_feedbackhasresponses', 'local_mcpconnector'));
        copy_feedback_items::execute((int) $from->cmid, (int) $to->cmid, 'replace');
    }

    public function test_templates_are_listed_and_used(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/feedback/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $source = $this->feedback($course, [['type' => 'textfield', 'name' => 'T1'], ['type' => 'textarea', 'name' => 'T2']]);
        feedback_save_as_template($source, 'Standard', 0);

        $templates = list_feedback_templates::execute((int) $course->id)['templates'];
        $this->assertSame(['Standard'], array_column($templates, 'name'));
        $this->assertSame(2, $templates[0]['itemcount']);

        $target = $this->feedback($course, [['type' => 'textfield', 'name' => 'Old']]);
        $result = use_feedback_template::execute((int) $target->cmid, $templates[0]['id'], 'replace');
        $this->assertSame(2, $result['itemcount']);
        $this->assertSame(['T1', 'T2'], array_column($this->items($target), 'name'));

        $this->expectExceptionMessage(get_string('error_feedbacktemplate', 'local_mcpconnector', 999));
        use_feedback_template::execute((int) $target->cmid, 999);
    }
}
