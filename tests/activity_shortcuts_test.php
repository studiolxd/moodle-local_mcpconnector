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

use local_mcpconnector\external\create_coursecertificate;
use local_mcpconnector\external\create_feedback;
use local_mcpconnector\external\create_module;
use local_mcpconnector\external\get_module_form;
use local_mcpconnector\external\list_certificate_templates;
use local_mcpconnector\external\update_coursecertificate;
use local_mcpconnector\external\update_feedback;
use local_mcpconnector\external\update_module;
use local_mcpconnector\local\activity_settings;

#[\PHPUnit\Framework\Attributes\CoversClass(create_feedback::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(update_feedback::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(create_coursecertificate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(update_coursecertificate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(list_certificate_templates::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(activity_settings::class)]
/**
 * Readable shortcuts on the settings-form engine: feedback and course certificate.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\external\create_feedback
 * @covers     \local_mcpconnector\external\update_feedback
 * @covers     \local_mcpconnector\external\create_coursecertificate
 * @covers     \local_mcpconnector\external\update_coursecertificate
 * @covers     \local_mcpconnector\external\list_certificate_templates
 * @covers     \local_mcpconnector\local\activity_settings
 */
final class activity_shortcuts_test extends \advanced_testcase {
    public function test_create_and_update_a_feedback(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $close = make_timestamp(2031, 3, 1, 18, 0);

        $created = create_feedback::execute(
            courseid: (int) $course->id,
            sectionnum: 1,
            name: 'Course survey',
            anonymous: false,
            multiplesubmit: true,
            autonumbering: false,
            pageaftersubmit: '<p>Thanks!</p>',
            emailnotification: true,
            timeclose: $close,
            completionsubmit: true
        );
        $created = create_feedback::clean_returnvalue(create_feedback::execute_returns(), $created);

        $feedback = $DB->get_record('feedback', ['id' => $created['instanceid']], '*', MUST_EXIST);
        $this->assertSame(2, (int) $feedback->anonymous);
        $this->assertSame(1, (int) $feedback->multiple_submit);
        $this->assertSame(0, (int) $feedback->autonumbering);
        $this->assertSame('<p>Thanks!</p>', $feedback->page_after_submit);
        $this->assertSame(1, (int) $feedback->email_notification);
        $this->assertSame($close, (int) $feedback->timeclose);
        $this->assertSame(1, (int) $feedback->completionsubmit);
        $completion = (int) $DB->get_field('course_modules', 'completion', ['id' => $created['cmid']]);
        $this->assertSame(COMPLETION_TRACKING_AUTOMATIC, $completion);

        $updated = update_feedback::execute(cmid: $created['cmid'], anonymous: true, timeclose: 0, publishstats: true);
        $updated = update_feedback::clean_returnvalue(update_feedback::execute_returns(), $updated);

        $feedback = $DB->get_record('feedback', ['id' => $created['instanceid']], '*', MUST_EXIST);
        $this->assertSame(1, (int) $feedback->anonymous);
        $this->assertSame(0, (int) $feedback->timeclose);
        $this->assertSame(1, (int) $feedback->publish_stats);
        $this->assertEqualsCanonicalizing(['anonymous', 'timeclose', 'publish_stats'], array_column($updated['changes'], 'name'));
    }

    /**
     * Skips when the certificate plugins are not installed.
     */
    private function require_certificates(): void {
        $installed = \core_component::get_component_directory('mod_coursecertificate')
            && \core_component::get_component_directory('tool_certificate');
        if (!$installed) {
            $this->markTestSkipped('mod_coursecertificate and tool_certificate are not installed');
        }
    }

    public function test_certificate_templates_are_listed_for_the_course(): void {
        $this->resetAfterTest();
        $this->require_certificates();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $template = $this->getDataGenerator()->get_plugin_generator('tool_certificate')->create_template(['name' => 'Diploma']);

        $result = list_certificate_templates::execute((int) $course->id);
        $result = list_certificate_templates::clean_returnvalue(list_certificate_templates::execute_returns(), $result);

        $this->assertContains($template->get_id(), array_column($result['templates'], 'id'));
    }

    public function test_create_and_update_a_course_certificate(): void {
        global $DB;
        $this->resetAfterTest();
        $this->require_certificates();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template(['name' => 'Diploma']);
        $other = $generator->create_template(['name' => 'Other']);
        $availability = '{"op":"&","c":[{"type":"date","d":">=","t":1767225600}],"showc":[true]}';

        $created = create_coursecertificate::execute(
            courseid: (int) $course->id,
            sectionnum: 1,
            name: 'Certificate',
            template: $template->get_id(),
            automaticsend: true,
            expiry: ['type' => 'after', 'seconds' => 14 * DAYSECS],
            availability: $availability,
            completion: COMPLETION_TRACKING_AUTOMATIC,
            completionview: true
        );
        // The plugin's own API still loads the legacy external_api class name.
        $this->resetDebugging();
        $created = create_coursecertificate::clean_returnvalue(create_coursecertificate::execute_returns(), $created);

        $record = $DB->get_record('coursecertificate', ['id' => $created['instanceid']], '*', MUST_EXIST);
        $this->assertSame($template->get_id(), (int) $record->template);
        $this->assertSame(1, (int) $record->automaticsend);
        $this->assertSame(2, (int) $record->expirydatetype);
        $this->assertSame(14 * DAYSECS, (int) $record->expirydateoffset);
        $cm = $DB->get_record('course_modules', ['id' => $created['cmid']]);
        $this->assertSame($availability, $cm->availability);
        $this->assertSame(1, (int) $cm->completionview);

        $expires = make_timestamp(2032, 1, 1, 0, 0);
        $updated = update_coursecertificate::execute(
            cmid: $created['cmid'],
            template: $other->get_id(),
            automaticsend: false,
            expiry: ['type' => 'date', 'date' => $expires],
            availability: ''
        );
        $this->resetDebugging();
        $record = $DB->get_record('coursecertificate', ['id' => $created['instanceid']], '*', MUST_EXIST);
        $this->assertSame($other->get_id(), (int) $record->template);
        $this->assertSame(0, (int) $record->automaticsend);
        $this->assertSame(1, (int) $record->expirydatetype);
        $this->assertSame($expires, (int) $record->expirydateoffset);
        $this->assertNull($DB->get_field('course_modules', 'availability', ['id' => $created['cmid']]));
        $this->assertContains('automaticsend', array_column($updated['changes'], 'name'));
    }

    public function test_automatic_sending_is_a_setting_of_the_certificate_form(): void {
        global $DB;
        $this->resetAfterTest();
        $this->require_certificates();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $template = $this->getDataGenerator()->get_plugin_generator('tool_certificate')->create_template(['name' => 'Diploma']);

        // A new certificate: described with its default.
        $form = get_module_form::execute(courseid: (int) $course->id, modname: 'coursecertificate', sectionnum: 1);
        $field = array_values(array_filter($form['fields'], fn($field) => $field['name'] === 'automaticsend'))[0] ?? null;
        $this->assertNotNull($field);
        $this->assertSame('boolean', $field['type']);
        $this->assertSame('0', $field['value']);
        $this->assertSame('general', $field['section']);
        $this->assertNotContains('automaticsend', array_column($form['unsupported'], 'name'));
        $form = get_module_form::clean_returnvalue(get_module_form::execute_returns(), $form);

        // Created through settings, like any field of the form.
        $created = create_module::execute(
            courseid: (int) $course->id,
            modname: 'coursecertificate',
            sectionnum: 1,
            name: 'Certificate',
            settings: json_encode(['template' => $template->get_id(), 'automaticsend' => 1])
        );
        $this->resetDebugging();
        $this->assertSame(1, (int) $DB->get_field('coursecertificate', 'automaticsend', ['id' => $created['instanceid']]));
        $this->assertContains('automaticsend', array_column($created['changes'], 'name'));

        // Described with its current value; only it can be asked for.
        $form = get_module_form::execute(cmid: $created['cmid'], fields: ['automaticsend']);
        $this->assertSame(['automaticsend'], array_column($form['fields'], 'name'));
        $this->assertSame('1', $form['fields'][0]['value']);

        // With validate_only it is reported and nothing is saved.
        $checked = update_module::execute(
            cmid: $created['cmid'],
            settings: json_encode(['automaticsend' => false]),
            validateonly: true
        );
        $change = array_values(array_filter($checked['changes'], fn($change) => $change['name'] === 'automaticsend'));
        $this->assertSame(['1', '0'], [$change[0]['before'], $change[0]['after']]);
        $this->assertSame(1, (int) $DB->get_field('coursecertificate', 'automaticsend', ['id' => $created['instanceid']]));

        // The settings parameter wins over the named one, as for every field.
        update_coursecertificate::execute(
            cmid: $created['cmid'],
            automaticsend: true,
            settings: json_encode(['automaticsend' => 0])
        );
        $this->resetDebugging();
        $this->assertSame(0, (int) $DB->get_field('coursecertificate', 'automaticsend', ['id' => $created['instanceid']]));

        $this->expectException(\moodle_exception::class);
        update_module::execute(cmid: $created['cmid'], settings: json_encode(['automaticsend' => 'sometimes']));
    }

    public function test_certificate_template_checks(): void {
        global $DB;
        $this->resetAfterTest();
        $this->require_certificates();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template(['name' => 'Diploma']);
        $other = $generator->create_template(['name' => 'Other']);

        try {
            create_coursecertificate::execute(courseid: (int) $course->id, sectionnum: 1, name: 'X', template: 999999);
            $this->fail('An unknown template must be rejected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_certtemplatenotavailable', $e->errorcode);
        }

        $created = create_coursecertificate::execute(
            courseid: (int) $course->id,
            sectionnum: 1,
            name: 'Certificate',
            template: $template->get_id()
        );
        // Once a certificate is issued from it, the template stays.
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $template->issue_certificate($student->id, null, [], 'mod_coursecertificate', $course->id);
        try {
            update_coursecertificate::execute(cmid: $created['cmid'], template: $other->get_id());
            $this->fail('The template cannot change after issuing');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_certtemplatehasissues', $e->errorcode);
        }
        $stored = (int) $DB->get_field('coursecertificate', 'template', ['id' => $created['instanceid']]);
        $this->assertSame($template->get_id(), $stored);

        $this->expectException(\moodle_exception::class);
        update_coursecertificate::execute(cmid: $created['cmid'], expiry: ['type' => 'after']);
    }
}
