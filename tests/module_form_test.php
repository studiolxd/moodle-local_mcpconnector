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

use local_mcpconnector\external\create_module;
use local_mcpconnector\external\get_module_form;
use local_mcpconnector\external\list_lti_tools;
use local_mcpconnector\external\update_module;
use local_mcpconnector\local\module_form;

#[\PHPUnit\Framework\Attributes\CoversClass(module_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_module_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(list_lti_tools::class)]
/**
 * The settings-form engine: describe any module's form, write any field
 * through it (create_module / update_module settings), validated by the
 * module's own form, all or nothing.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\module_form
 * @covers     \local_mcpconnector\external\get_module_form
 * @covers     \local_mcpconnector\external\list_lti_tools
 */
final class module_form_test extends \advanced_testcase {
    /**
     * Finds a field in a get_module_form result.
     *
     * @param array $form
     * @param string $name
     * @return array|null
     */
    private static function field(array $form, string $name): ?array {
        foreach ($form['fields'] as $field) {
            if ($field['name'] === $name) {
                return $field;
            }
        }
        return null;
    }

    public function test_describe_a_new_activity_returns_normalised_fields_and_sections(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        $form = get_module_form::execute(courseid: (int) $course->id, modname: 'assign', sectionnum: 1);
        $form = get_module_form::clean_returnvalue(get_module_form::execute_returns(), $form);

        $this->assertSame('assign', $form['modname']);
        $this->assertContains('availability', array_column($form['sections'], 'name'));
        $name = self::field($form, 'name');
        $this->assertTrue($name['required']);
        $this->assertSame('text', $name['type']);
        $duedate = self::field($form, 'duedate');
        $this->assertSame('datetime', $duedate['type']);
        $this->assertSame('availability', $duedate['section']);
        $this->assertNotNull(self::field($form, 'introeditor'));
        $this->assertSame('html', self::field($form, 'introeditor')['type']);
        // A field that only counts with another one says so.
        $gradepass = self::field($form, 'gradepass');
        $this->assertNotEmpty($gradepass);
        $completion = self::field($form, 'completion');
        $this->assertSame('select', $completion['type']);
        $this->assertContains('2', array_column($completion['options'], 'value'));

        // Only some sections.
        $timing = get_module_form::execute(
            courseid: (int) $course->id,
            modname: 'assign',
            sectionnum: 1,
            sections: ['availability'],
            includehelp: false
        );
        $this->assertSame(['availability'], array_values(array_unique(array_column($timing['fields'], 'section'))));
        $this->assertSame([''], array_values(array_unique(array_column($timing['fields'], 'help'))));
    }

    public function test_describe_an_existing_activity_returns_its_values(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $url = $this->getDataGenerator()->create_module('url', [
            'course' => $course->id,
            'externalurl' => 'https://moodle.org/',
            'display' => 5,
        ]);

        $form = get_module_form::execute(cmid: (int) $url->cmid, fields: ['externalurl', 'display']);

        $this->assertSame(['externalurl', 'display'], array_column($form['fields'], 'name'));
        $this->assertSame(json_encode('https://moodle.org/', JSON_UNESCAPED_SLASHES), self::field($form, 'externalurl')['value']);
        $this->assertSame('5', self::field($form, 'display')['value']);
    }

    public function test_describe_rejects_unknown_sections_and_missing_targets(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        try {
            get_module_form::execute(courseid: (int) $course->id, modname: 'forum', sections: ['nosuch']);
            $this->fail('An unknown section must be rejected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_formsectionunknown', $e->errorcode);
        }
        $this->expectException(\moodle_exception::class);
        get_module_form::execute();
    }

    public function test_a_completion_field_missing_because_completion_is_off_says_why(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 0]);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);

        // Off in the course: the error names the course and how to turn it on.
        foreach (
            [
                fn() => update_module::execute(cmid: (int) $assign->cmid, settings: json_encode(['completionsubmit' => 1])),
                fn() => get_module_form::execute(cmid: (int) $assign->cmid, fields: ['completionview']),
                fn() => create_module::execute(
                    courseid: (int) $course->id,
                    modname: 'assign',
                    sectionnum: 1,
                    name: 'New',
                    settings: json_encode(['completion' => 2]),
                    validateonly: true
                ),
            ] as $call
        ) {
            try {
                $call();
                $this->fail('A completion field must be refused while completion is off');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_settingunavailable', $e->errorcode);
                $this->assertStringContainsString('completion tracking is disabled in this course', $e->getMessage());
                $this->assertStringContainsString('"id": ' . $course->id . ', "enablecompletion": 1', $e->getMessage());
                $this->assertStringContainsString('core_course_update_courses', $e->getMessage());
            }
        }

        // Off on the site: a site setting, not the course's.
        $CFG->enablecompletion = 0;
        try {
            update_module::execute(cmid: (int) $assign->cmid, settings: json_encode(['completionsubmit' => 1]));
            $this->fail('A completion field must be refused while completion is off');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingunavailable', $e->errorcode);
            $this->assertStringContainsString('disabled on the site', $e->getMessage());
            $this->assertStringContainsString('{"enablecompletion": true}', $e->getMessage());
        }
        $CFG->enablecompletion = 1;

        // With completion on, a field the module does not have is still just unknown.
        $tracked = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $tracked->id]);
        try {
            update_module::execute(cmid: (int) $page->cmid, settings: json_encode(['completionsubmit' => 1]));
            $this->fail('A page has no completionsubmit');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingunknown', $e->errorcode);
        }
        $result = update_module::execute(
            cmid: (int) $page->cmid,
            settings: json_encode(['completion' => 2, 'completionview' => 1])
        );
        $this->assertContains('completionview', array_column($result['changes'], 'name'));
    }

    public function test_other_fields_missing_for_a_site_setting_say_why(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);

        $CFG->enableavailability = 0;
        $CFG->usetags = 0;
        $CFG->enableoutcomes = 0;
        foreach (
            [
                'availability' => 'enableavailability',
                'tags' => 'usetags',
                'outcome_3' => 'enableoutcomes',
            ] as $name => $setting
        ) {
            try {
                update_module::execute(cmid: (int) $forum->cmid, settings: json_encode([$name => '']));
                $this->fail("{$name} must be refused while {$setting} is off");
            } catch (\moodle_exception $e) {
                $this->assertSame('error_settingunavailable', $e->errorcode, $name);
                $this->assertStringContainsString($setting, $e->getMessage(), $name);
            }
        }
    }

    public function test_validate_only_names_the_form_of_each_function(): void {
        $activity = [
            'create_module', 'update_module', 'create_quiz', 'update_quiz', 'create_feedback', 'update_feedback',
            'create_coursecertificate', 'update_coursecertificate',
        ];
        $others = [
            'add_block' => 'block', 'configure_block' => 'block',
            'add_enrol_instance' => 'enrolment method', 'update_enrol_instance' => 'enrolment method',
            'create_badge' => 'badge', 'update_badge' => 'badge', 'set_badge_criteria' => 'criterion',
            'create_grade_item' => 'grade item', 'edit_grade_item' => 'grade item',
            'reset_course' => 'course reset form', 'set_site_config' => 'Site administration',
        ];
        foreach (array_merge(array_fill_keys($activity, null), $others) as $function => $form) {
            $class = '\\local_mcpconnector\\external\\' . $function;
            $description = $class::execute_parameters()->keys['validate_only']->desc;
            if ($form === null) {
                $this->assertMatchesRegularExpression("/the [a-z ]+'s own settings form/", $description, $function);
            } else {
                $this->assertStringNotContainsString('activity', $description, $function);
                $this->assertStringContainsString($form, $description, $function);
            }
        }
    }

    public function test_describe_needs_the_capability_to_edit_the_activity(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        get_module_form::execute(cmid: (int) $forum->cmid);
    }

    public function test_create_with_settings_saves_any_field_through_the_form(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $due = make_timestamp(2030, 6, 1, 12, 0);

        $result = create_module::execute(
            courseid: (int) $course->id,
            modname: 'assign',
            sectionnum: 1,
            name: 'Essay',
            settings: json_encode([
                'duedate' => $due,
                'cutoffdate' => null,
                'gradingduedate' => null,
                'assignsubmission_onlinetext_enabled' => 1,
                'grade' => 20,
                'gradepass' => 10,
            ])
        );
        $result = create_module::clean_returnvalue(create_module::execute_returns(), $result);

        $assign = $DB->get_record('assign', ['id' => $result['instanceid']], '*', MUST_EXIST);
        $this->assertSame('Essay', $assign->name);
        $this->assertSame($due, (int) $assign->duedate);
        $this->assertSame(0, (int) $assign->cutoffdate);
        $this->assertEquals(20, $assign->grade);
        $item = \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $assign->id, 'itemnumber' => 0]);
        $this->assertEquals(10, $item->gradepass);
        $this->assertContains('duedate', array_column($result['changes'], 'name'));
        $this->assertEmpty($result['warnings']);
    }

    public function test_update_with_settings_reports_the_changes(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'duedate' => 0]);
        $due = make_timestamp(2031, 1, 15, 9, 30);

        $result = update_module::execute(cmid: (int) $assign->cmid, settings: json_encode(['duedate' => $due]));
        $result = update_module::clean_returnvalue(update_module::execute_returns(), $result);

        $this->assertSame($due, (int) $DB->get_field('assign', 'duedate', ['id' => $assign->id]));
        $this->assertSame([[
            'name' => 'duedate',
            'label' => get_string('duedate', 'assign'),
            'before' => 'null',
            'after' => (string) $due,
        ]], $result['changes']);

        // Saving the same values again changes nothing.
        $again = update_module::execute(cmid: (int) $assign->cmid, settings: json_encode(['duedate' => $due]));
        $this->assertSame([], $again['changes']);
    }

    public function test_validate_only_saves_nothing(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id, 'name' => 'Before']);

        $result = update_module::execute(
            cmid: (int) $forum->cmid,
            settings: json_encode(['name' => 'After', 'maxattachments' => 3]),
            validateonly: true
        );

        $this->assertEqualsCanonicalizing(['name', 'maxattachments'], array_column($result['changes'], 'name'));
        $this->assertSame('Before', $DB->get_field('forum', 'name', ['id' => $forum->id]));

        $countbefore = $DB->count_records('course_modules');
        $new = create_module::execute(
            courseid: (int) $course->id,
            modname: 'page',
            sectionnum: 0,
            name: 'Not saved',
            content: '<p>Hi</p>',
            validateonly: true
        );
        $this->assertSame(0, $new['cmid']);
        $this->assertSame($countbefore, $DB->count_records('course_modules'));
    }

    public function test_invalid_values_are_rejected_naming_the_field_and_nothing_is_saved(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Kept']);

        // The module's own validation: grade to pass above the maximum grade.
        try {
            update_module::execute(
                cmid: (int) $assign->cmid,
                settings: json_encode(['name' => 'Changed', 'grade' => 10, 'gradepass' => 50])
            );
            $this->fail('The assignment form must reject it');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingsinvalid', $e->errorcode);
            $this->assertStringContainsString('gradepass', $e->getMessage());
        }
        $this->assertSame('Kept', $DB->get_field('assign', 'name', ['id' => $assign->id]));

        // An unknown field, a wrong option, a wrong type, settings that are not an object.
        foreach (
            [
                ['nosuchfield' => 1, 'error_settingunknown'],
                ['submissiondrafts' => 7, 'error_settingvalue'],
                ['duedate' => 'tomorrow', 'error_settingvalue'],
            ] as $case
        ) {
            $code = array_pop($case);
            try {
                update_module::execute(cmid: (int) $assign->cmid, settings: json_encode($case));
                $this->fail('Must be rejected: ' . json_encode($case));
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode, json_encode($case));
            }
        }
        $this->expectException(\moodle_exception::class);
        update_module::execute(cmid: (int) $assign->cmid, settings: '[1, 2]');
    }

    public function test_a_stored_value_the_form_refuses_is_reported_with_its_fix(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $scorm = $this->getDataGenerator()->create_module('scorm', [
            'course' => $course->id,
            'name' => 'Kept',
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionstatusrequired' => 6,
        ]);
        // As restored from an older site: "minimum score" on, with 0.
        $DB->set_field('scorm', 'completionscorerequired', 0, ['id' => $scorm->id]);

        try {
            update_module::execute(cmid: (int) $scorm->cmid, settings: json_encode(['name' => 'Renamed']));
            $this->fail('The scorm form refuses a minimum score of 0');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_settingsinvalid', $e->errorcode);
            $stored = get_string('error_settingstored', 'local_mcpconnector', (object) [
                'name' => 'completionscoreenabled/completionscorerequired',
                'message' => get_string('minimumscoregreater', 'scorm'),
                'fix' => '{"completionscoreenabled": 0} ' . get_string('fixhint_or', 'local_mcpconnector')
                    . ' {"completionscorerequired": <integer>}',
            ]);
            $this->assertStringContainsString($stored, $e->getMessage());
        }
        $this->assertSame('Kept', $DB->get_field('scorm', 'name', ['id' => $scorm->id]));

        // A field the call changes is reported plainly.
        try {
            update_module::execute(cmid: (int) $scorm->cmid, settings: json_encode(['completionscorerequired' => 0]));
            $this->fail('Still refused');
        } catch (\moodle_exception $e) {
            $this->assertStringNotContainsString('settings {', $e->getMessage());
        }

        // The suggested fix, in the same call, saves.
        $result = update_module::execute(
            cmid: (int) $scorm->cmid,
            settings: json_encode(['name' => 'Renamed', 'completionscoreenabled' => 0])
        );
        $this->assertTrue($result['success']);
        $this->assertSame('Renamed', $DB->get_field('scorm', 'name', ['id' => $scorm->id]));
        $this->assertNull($DB->get_field('scorm', 'completionscorerequired', ['id' => $scorm->id]));
    }

    public function test_a_setting_without_effect_is_reported(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);

        // Grade to pass only counts when the activity has a grade.
        $result = update_module::execute(
            cmid: (int) $assign->cmid,
            settings: json_encode(['grade' => 0, 'gradepass' => 5]),
            validateonly: true
        );

        $this->assertNotEmpty(array_filter($result['warnings'], fn($warning) => str_contains($warning, 'gradepass')));
        $this->assertNotContains('gradepass', array_column($result['changes'], 'name'));
    }

    public function test_url_shortcuts_change_an_existing_url(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $url = $this->getDataGenerator()->create_module('url', [
            'course' => $course->id,
            'externalurl' => 'https://moodle.org/',
            'display' => 0,
        ]);

        $result = update_module::execute(cmid: (int) $url->cmid, externalurl: 'https://moodle.com/', display: 5);

        $record = $DB->get_record('url', ['id' => $url->id]);
        $this->assertSame('https://moodle.com/', $record->externalurl);
        $this->assertSame(5, (int) $record->display);
        $this->assertEqualsCanonicalizing(['externalurl', 'display'], array_column($result['changes'], 'name'));

        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);
        $this->expectException(\moodle_exception::class);
        update_module::execute(cmid: (int) $forum->cmid, externalurl: 'https://moodle.com/');
    }

    /**
     * Modules whose form must round-trip: saved again unchanged, it changes nothing.
     *
     * @return array
     */
    public static function core_modules(): array {
        return array_map(fn($mod) => [$mod], [
            'assign', 'book', 'choice', 'data', 'feedback', 'folder', 'forum', 'glossary', 'label',
            'lesson', 'page', 'quiz', 'url', 'wiki', 'workshop',
        ]);
    }

    /**
     * Every core module: create through the form, rename through the form, and a no-op save.
     *
     * @param string $modname
     * @dataProvider core_modules
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('core_modules')]
    public function test_every_core_module_round_trips(string $modname): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $extra = [
            'choice' => ['option[0]' => 'Yes', 'option[1]' => 'No'],
            'page' => ['page' => '<p>Content</p>'],
            'url' => ['externalurl' => 'https://moodle.org/'],
            'wiki' => ['firstpagetitle' => 'Home'],
        ][$modname] ?? [];

        $created = module_form::for_new($course, $modname, 1)->apply(['name' => "New $modname"] + $extra);
        $cm = get_coursemodule_from_id($modname, $created['cmid'], 0, false, MUST_EXIST);
        $this->assertSame("New $modname", $DB->get_field($modname, 'name', ['id' => $cm->instance]));

        $updated = module_form::for_cm($cm, $course)->apply(['name' => "Renamed $modname"]);
        $this->assertSame(['name'], array_column($updated['changes'], 'name'));
        $this->assertSame("Renamed $modname", $DB->get_field($modname, 'name', ['id' => $cm->instance]));

        $cm = get_coursemodule_from_id($modname, $created['cmid'], 0, false, MUST_EXIST);
        $noop = module_form::for_cm($cm, $course)->apply([]);
        $this->assertSame([], $noop['changes']);
        $this->assertSame([], $noop['warnings']);
    }

    public function test_external_tools_are_created_from_a_preconfigured_tool(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $typeid = lti_add_type(
            (object) [
                'state' => LTI_TOOL_STATE_CONFIGURED,
                'course' => $course->id,
                'coursevisible' => LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
            ],
            (object) [
                'lti_typename' => 'Course tool',
                'lti_toolurl' => 'https://lti.example.com/launch',
                'lti_ltiversion' => LTI_VERSION_1,
                'lti_coursevisible' => LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
                'lti_launchcontainer' => LTI_LAUNCH_CONTAINER_DEFAULT,
            ]
        );

        $tools = list_lti_tools::execute((int) $course->id);
        $tools = list_lti_tools::clean_returnvalue(list_lti_tools::execute_returns(), $tools);
        $this->assertSame([$typeid], array_column($tools['tools'], 'typeid'));
        $this->assertFalse($tools['tools'][0]['sitetool']);

        try {
            create_module::execute(courseid: (int) $course->id, modname: 'lti', sectionnum: 1, name: 'Manual');
            $this->fail('Moodle no longer creates manually configured tools');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_ltineedstool', $e->errorcode);
        }

        $form = get_module_form::execute(courseid: (int) $course->id, modname: 'lti', typeid: $typeid);
        $this->assertContains('instructorcustomparameters', array_column($form['fields'], 'name'));

        $created = create_module::execute(
            courseid: (int) $course->id,
            modname: 'lti',
            sectionnum: 1,
            name: 'Tool',
            settings: json_encode(['typeid' => $typeid, 'instructorcustomparameters' => 'lang=es'])
        );
        $lti = $DB->get_record('lti', ['id' => $created['instanceid']], '*', MUST_EXIST);
        $this->assertSame($typeid, (int) $lti->typeid);
        $this->assertSame('lang=es', $lti->instructorcustomparameters);

        $updated = update_module::execute(
            cmid: $created['cmid'],
            settings: json_encode(['instructorcustomparameters' => 'lang=en'])
        );
        $this->assertSame(['instructorcustomparameters'], array_column($updated['changes'], 'name'));
        $this->assertSame('lang=en', $DB->get_field('lti', 'instructorcustomparameters', ['id' => $lti->id]));
    }

    public function test_subsections_are_edited_as_sections(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        if (!\core_component::get_component_directory('mod_subsection')) {
            $this->markTestSkipped('mod_subsection exists from Moodle 4.5');
        }
        $course = $this->getDataGenerator()->create_course();
        $subsection = $this->getDataGenerator()->create_module('subsection', ['course' => $course->id, 'section' => 1]);

        try {
            update_module::execute(cmid: (int) $subsection->cmid, settings: '{"name": "X"}');
            $this->fail('Subsections have no settings form of their own');
        } catch (\moodle_exception $e) {
            global $CFG;
            if ((int) $CFG->branch < 500) {
                // Moodle 4.5 (the first with subsections) already refuses the course module lookup.
                $this->assertContains($e->errorcode, ['error_moduleformredirects', 'invalidcoursemoduleid']);
            } else {
                $this->assertSame('error_moduleformredirects', $e->errorcode);
            }
        }
    }
}
