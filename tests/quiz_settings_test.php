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

use local_mcpconnector\external\create_quiz;
use local_mcpconnector\external\update_quiz;
use local_mcpconnector\local\quiz_settings;
use mod_quiz\question\display_options;

#[\PHPUnit\Framework\Attributes\CoversClass(create_quiz::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(update_quiz::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quiz_settings::class)]
/**
 * create_quiz / update_quiz: site defaults, readable review options and
 * overall feedback, the quiz's review rules, the maximum grade.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\external\create_quiz
 * @covers     \local_mcpconnector\external\update_quiz
 * @covers     \local_mcpconnector\local\quiz_settings
 */
final class quiz_settings_test extends \advanced_testcase {
    /**
     * A course and an admin session.
     *
     * @return \stdClass
     */
    private function course(): \stdClass {
        $this->resetAfterTest();
        $this->setAdminUser();
        return $this->getDataGenerator()->create_course();
    }

    public function test_create_starts_from_the_site_defaults(): void {
        global $DB;
        $course = $this->course();
        // The site shows the right answer only right after the attempt.
        set_config('reviewrightanswer', display_options::IMMEDIATELY_AFTER, 'quiz');
        set_config('attempts', 3, 'quiz');

        $result = create_quiz::execute(courseid: (int) $course->id, sectionnum: 1, name: 'Defaults');

        $quiz = $DB->get_record('quiz', ['id' => $result['instanceid']], '*', MUST_EXIST);
        $this->assertSame(display_options::IMMEDIATELY_AFTER, (int) $quiz->reviewrightanswer);
        $this->assertSame(3, (int) $quiz->attempts);
    }

    public function test_create_with_readable_review_and_overall_feedback(): void {
        global $DB;
        $course = $this->course();
        $close = make_timestamp(2031, 1, 1, 10, 0);

        $result = create_quiz::execute(
            courseid: (int) $course->id,
            sectionnum: 1,
            name: 'Readable',
            timeclose: $close,
            timelimit: 1800,
            attempts: 2,
            grade: 20,
            gradepass: 10,
            password: 'secret',
            review: [
                'attempt' => ['immediately' => true, 'open' => true, 'closed' => true],
                'rightanswer' => ['immediately' => false, 'open' => false, 'closed' => true],
                'maxmarks' => ['closed' => true],
                'marks' => ['closed' => true],
            ],
            overallfeedback: [
                ['text' => '<p>Review the unit</p>', 'mingrade' => 0],
                ['text' => '<p>Well done</p>', 'mingrade' => 50],
            ]
        );
        $result = create_quiz::clean_returnvalue(create_quiz::execute_returns(), $result);

        $quiz = $DB->get_record('quiz', ['id' => $result['instanceid']], '*', MUST_EXIST);
        $this->assertSame($close, (int) $quiz->timeclose);
        $this->assertSame(1800, (int) $quiz->timelimit);
        $this->assertSame('secret', $quiz->password);
        $this->assertEquals(20, $quiz->grade);
        $rightanswer = (int) $quiz->reviewrightanswer;
        $this->assertSame(display_options::AFTER_CLOSE, $rightanswer & ~display_options::DURING);
        $this->assertNotEmpty((int) $quiz->reviewmarks & display_options::AFTER_CLOSE);

        $bands = array_values($DB->get_records('quiz_feedback', ['quizid' => $quiz->id], 'mingrade DESC'));
        $this->assertCount(2, $bands);
        $this->assertSame('<p>Well done</p>', $bands[0]->feedbacktext);
        $this->assertEquals(10, $bands[0]->mingrade);
        $this->assertEquals(0, $bands[1]->mingrade);
    }

    /**
     * Requests that break a review rule of the quiz.
     *
     * @return array
     */
    public static function broken_rules(): array {
        return [
            'attempt during off' => [['attempt' => ['during' => false]], 'review.attempt.during'],
            'overall feedback during' => [['overallfeedback' => ['during' => true]], 'review.overallfeedback.during'],
            'closed without close date' => [['attempt' => ['closed' => true]], 'review.attempt.closed'],
            'marks without maxmarks' => [
                ['attempt' => ['open' => true], 'maxmarks' => ['open' => false], 'marks' => ['open' => true]],
                'review.marks.open',
            ],
            'nothing without attempt' => [
                ['attempt' => ['open' => false], 'rightanswer' => ['open' => true]],
                'review.rightanswer.open',
            ],
        ];
    }

    /**
     * Review rules are enforced: nothing is saved.
     *
     * @param array $review
     * @param string $name
     * @dataProvider broken_rules
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('broken_rules')]
    public function test_review_rules_are_enforced(array $review, string $name): void {
        global $DB;
        $course = $this->course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'name' => 'Kept']);

        try {
            update_quiz::execute(cmid: (int) $quiz->cmid, name: 'Changed', review: $review);
            $this->fail('Must be rejected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingvalue', $e->errorcode);
            $this->assertStringContainsString($name, $e->getMessage());
        }
        $this->assertSame('Kept', $DB->get_field('quiz', 'name', ['id' => $quiz->id]));
    }

    public function test_update_changes_the_maximum_grade_and_the_bands(): void {
        global $DB;
        $course = $this->course();
        $created = create_quiz::execute(
            courseid: (int) $course->id,
            sectionnum: 1,
            name: 'Graded',
            grade: 10,
            overallfeedback: [['text' => 'Pass', 'mingrade' => 50], ['text' => 'Fail']]
        );

        $result = update_quiz::execute(
            cmid: $created['cmid'],
            grade: 40,
            gradepass: 20,
            overallfeedback: [['text' => 'A', 'mingrade' => 80], ['text' => 'B', 'mingrade' => 40], ['text' => 'C']]
        );
        $result = update_quiz::clean_returnvalue(update_quiz::execute_returns(), $result);

        $this->assertEquals(40, $DB->get_field('quiz', 'grade', ['id' => $created['instanceid']]));
        $this->assertSame('grade', $result['changes'][0]['name']);
        $bands = array_values($DB->get_records('quiz_feedback', ['quizid' => $created['instanceid']], 'mingrade DESC'));
        $this->assertSame(['A', 'B', 'C'], array_column($bands, 'feedbacktext'));
        $this->assertEquals([32, 16, 0], array_map('floatval', array_column($bands, 'mingrade')));
        $item = \grade_item::fetch(['itemmodule' => 'quiz', 'iteminstance' => $created['instanceid'], 'itemnumber' => 0]);
        $this->assertEquals(40, $item->grademax);
        $this->assertEquals(20, $item->gradepass);
    }

    public function test_a_failed_update_keeps_the_maximum_grade(): void {
        global $DB;
        // Checks what a rollback undoes: on PostgreSQL the test itself runs in a transaction that would hide it.
        $this->preventResetByRollback();
        $course = $this->course();
        $created = create_quiz::execute(courseid: (int) $course->id, sectionnum: 1, name: 'Graded', grade: 10);

        try {
            // Grade to pass above the new maximum: the form rejects it.
            update_quiz::execute(cmid: $created['cmid'], grade: 40, gradepass: 50);
            $this->fail('Must be rejected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingsinvalid', $e->errorcode);
        }
        $this->assertEquals(10, $DB->get_field('quiz', 'grade', ['id' => $created['instanceid']]));
    }

    public function test_update_with_validate_only_and_settings(): void {
        global $DB;
        $course = $this->course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'navmethod' => 'free']);

        $result = update_quiz::execute(
            cmid: (int) $quiz->cmid,
            navmethod: 'sequential',
            settings: json_encode(['questionsperpage' => 5]),
            validateonly: true
        );

        $this->assertEqualsCanonicalizing(['navmethod', 'questionsperpage'], array_column($result['changes'], 'name'));
        $this->assertSame('free', $DB->get_field('quiz', 'navmethod', ['id' => $quiz->id]));

        $this->expectException(\moodle_exception::class);
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);
        update_quiz::execute(cmid: (int) $forum->cmid, name: 'Not a quiz');
    }

    public function test_review_without_max_marks_follows_the_quiz_form_before_moodle_4_3(): void {
        $method = new \ReflectionMethod(\local_mcpconnector\local\quiz_settings::class, 'review_settings');
        // A Moodle 4.2 form: no maxmarks* review fields.
        $current = ['attemptimmediately' => 1, 'marksimmediately' => 0];
        $settings = $method->invoke(null, ['marks' => ['immediately' => true]], $current, false);
        $this->assertSame(['marksimmediately' => 1], $settings);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('Moodle 4.3');
        $method->invoke(null, ['maxmarks' => ['immediately' => true]], $current, false);
    }
}
