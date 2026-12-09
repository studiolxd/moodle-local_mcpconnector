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

use local_mcpconnector\external\create_supervideo;
use local_mcpconnector\external\update_supervideo;
use local_mcpconnector\local\url_file;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_mcpconnector\external\create_supervideo::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_mcpconnector\external\update_supervideo::class)]
/**
 * Create_supervideo / update_supervideo (1.7.0) against the real
 * mod_supervideo (3.4.2+): add_moduleinfo/update_moduleinfo, the plugin's
 * caption manager and its backup/restore.
 *
 * The HTTP leg of url_file is replaced (url_file::set_test_fetcher) by a map
 * URL => body; everything after it — HTTPS check, size cap, the payload
 * validators and the draft staging — is the production code.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\external\create_supervideo
 * @covers     \local_mcpconnector\external\update_supervideo
 */
final class supervideo_test extends \advanced_testcase {
    /** @var array URL => body served by the fake download. */
    private array $files = [];

    /** Base of the fake URLs. */
    private const BASE = 'https://files.example.com/u/abc/';

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        if (!file_exists($CFG->dirroot . '/mod/supervideo/classes/caption/manager.php')) {
            $this->markTestSkipped('mod_supervideo 3.4.2+ is not installed');
        }
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/completionlib.php');
        $this->files = [];
        url_file::set_test_fetcher(function (string $url): string {
            if (!array_key_exists($url, $this->files)) {
                throw new \moodle_exception('error_downloadfailed', 'local_mcpconnector', '', 'HTTP 404');
            }
            return $this->files[$url];
        });
    }

    protected function tearDown(): void {
        url_file::set_test_fetcher(null);
        parent::tearDown();
    }

    /**
     * Smallest payload finfo detects as video/mp4 (an ISO BMFF ftyp box).
     *
     * @param string $tag Varies the content.
     * @return string
     */
    private static function mp4(string $tag = 'a'): string {
        return "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat($tag, 64);
    }

    /**
     * A valid WebVTT track.
     *
     * @param string $text Cue text.
     * @return string
     */
    private static function vtt(string $text = 'Hola'): string {
        return "WEBVTT\n\n00:00.000 --> 00:02.000\n{$text}\n\n00:02.000 --> 00:04.000\n{$text} 2\n";
    }

    /**
     * Serves a body at BASE . $name and returns the URL.
     *
     * @param string $name
     * @param string $body
     * @return string
     */
    private function serve(string $name, string $body): string {
        $this->files[self::BASE . $name] = $body;
        return self::BASE . $name;
    }

    /**
     * A caption entry of the captions parameter.
     *
     * @param string $name File name served.
     * @param string $label
     * @param int $isdefault
     * @param string|null $body Defaults to a valid track.
     * @return array
     */
    private function caption(string $name, string $label, int $isdefault = 0, ?string $body = null): array {
        return [
            'url' => $this->serve($name, $body ?? self::vtt($label)),
            'label' => $label,
            'language' => 'es',
            'kind' => 'subtitles',
            'isdefault' => $isdefault,
            'filename' => null,
        ];
    }

    /**
     * Calls create_supervideo with named arguments over sensible defaults.
     *
     * @param \stdClass $course
     * @param array $over Parameter overrides.
     * @return array The cleaned return value.
     */
    private function create(\stdClass $course, array $over = []): array {
        $params = array_merge([
            'courseid' => (int) $course->id,
            'sectionnum' => 1,
            'name' => 'Tablas I',
            'videourl' => $this->serve('tables-1.mp4', self::mp4()),
            'videofilename' => null,
            'intro' => '',
            'visible' => 1,
            'captions' => [],
            'idnumber' => '',
            'transcriptenabled' => null,
            'transcriptdownload' => null,
            'completionpercent' => null,
            'grade_approval' => null,
            'showcontrols' => null,
            'autoplay' => null,
            'playersize' => null,
        ], $over);
        $result = create_supervideo::execute(...array_values($params));
        return \core_external\external_api::clean_returnvalue(create_supervideo::execute_returns(), $result);
    }

    /**
     * Calls update_supervideo with named arguments over "change nothing".
     *
     * @param int $cmid
     * @param array $over Parameter overrides.
     * @return array The cleaned return value.
     */
    private function update(int $cmid, array $over): array {
        $params = array_merge([
            'cmid' => $cmid,
            'name' => null,
            'intro' => null,
            'visible' => null,
            'videourl' => null,
            'videofilename' => null,
            'captionsmode' => 'keep',
            'captions' => [],
            'transcriptenabled' => null,
            'transcriptdownload' => null,
            'completionpercent' => null,
            'grade_approval' => null,
            'showcontrols' => null,
            'autoplay' => null,
            'playersize' => null,
        ], $over);
        $result = update_supervideo::execute(...array_values($params));
        return \core_external\external_api::clean_returnvalue(update_supervideo::execute_returns(), $result);
    }

    /**
     * Files in the activity's video area.
     *
     * @param int $cmid
     * @return \stored_file[]
     */
    private static function videos(int $cmid): array {
        $context = \context_module::instance($cmid);
        return array_values(get_file_storage()->get_area_files($context->id, 'mod_supervideo', 'content', false, 'id', false));
    }

    /**
     * Course with completion enabled and a section 1.
     *
     * @return \stdClass
     */
    private function course(): \stdClass {
        return $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'numsections' => 2]);
    }

    public function test_create_with_video_and_caption(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();

        $result = $this->create($course, [
            'captions' => [$this->caption('tables-1.es.vtt', 'Español', 1)],
            'completionpercent' => 100,
            'visible' => 0,
        ]);

        $this->assertSame('upload', $result['origem']);
        $this->assertSame('tables-1.mp4', $result['videofile']['filename']);
        $this->assertSame(strlen(self::mp4()), $result['videofile']['filesize']);
        $this->assertCount(1, self::videos($result['cmid']));
        $this->assertSame(1, $DB->count_records('supervideo_caption', ['supervideoid' => $result['instanceid']]));
        $this->assertCount(1, $result['captions']);
        $this->assertSame('Español', $result['captions'][0]['label']);
        $this->assertSame('es', $result['captions'][0]['language']);
        $this->assertSame('subtitles', $result['captions'][0]['kind']);
        $this->assertSame(1, $result['captions'][0]['isdefault']);
        $this->assertSame('tables-1.es.vtt', $result['captions'][0]['filename']);
        $this->assertSame(1, $result['transcriptenabled']);
        $this->assertSame(0, $result['transcriptdownload']);
        $this->assertSame(100, $result['completionpercent']);
        $this->assertSame(COMPLETION_TRACKING_AUTOMATIC, $result['completion']);
        $this->assertSame(0, $result['visible']);

        $record = $DB->get_record('supervideo', ['id' => $result['instanceid']]);
        $this->assertSame('file', $record->videourl);
        $this->assertEquals(1, $record->transcriptenabled);
        $this->assertEquals(100, $record->completionpercent);

        $cminfo = get_fast_modinfo($course->id)->get_cm($result['cmid']);
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $cminfo->completion);
        $this->assertEquals(0, $cminfo->completionview);
        $this->assertEquals(100, $cminfo->customdata['customcompletionrules']['completionpercent']);

        // The track is served by the plugin as its own file.
        $context = \context_module::instance($result['cmid']);
        $file = \mod_supervideo\caption\repository::file($cminfo, $context, $result['captions'][0]['id']);
        $this->assertNotNull($file);
        $this->assertSame(self::vtt('Español'), $file->get_content());
    }

    public function test_create_without_captions_defaults_transcript_off(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();

        $result = $this->create($course);

        $this->assertSame(0, $result['transcriptenabled']);
        $this->assertSame([], $result['captions']);
        $this->assertSame(0, $result['completion']);
        $this->assertCount(1, self::videos($result['cmid']));
    }

    public function test_create_transcript_without_captions_is_rejected(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();

        try {
            $this->create($course, ['transcriptenabled' => 1]);
            $this->fail('transcriptenabled=1 without captions must be rejected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_transcriptneedscaptions', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('supervideo'));
    }

    public function test_create_uses_site_defaults_and_fixes_filenames(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        set_config('showcontrols', 3, 'supervideo');
        set_config('autoplay', 1, 'supervideo');

        $result = $this->create($course, [
            'videourl' => $this->serve('download', self::mp4()),
            'captions' => [
                $this->caption('track-no-extension', 'Uno'),
                ['filename' => 'dos.es.vtt'] + $this->caption('x.txt', 'Dos'),
            ],
            'transcriptenabled' => 0,
            'idnumber' => 'SV-1',
        ]);

        $this->assertSame('video.mp4', $result['videofile']['filename']);
        $this->assertSame(['captions.vtt', 'dos.es.vtt'], array_column($result['captions'], 'filename'));
        $this->assertSame(0, $result['transcriptenabled']);
        $record = $DB->get_record('supervideo', ['id' => $result['instanceid']]);
        $this->assertEquals(1, $record->showcontrols);
        $this->assertEquals(1, $record->autoplay);
        $this->assertSame('', $record->markers);
        $this->assertSame('SV-1', $DB->get_field('course_modules', 'idnumber', ['id' => $result['cmid']]));

        try {
            $this->create($course, ['idnumber' => 'SV-1']);
            $this->fail('A duplicated idnumber must be rejected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_idnumbertaken', $e->errorcode);
        }
    }

    /**
     * Rejections of create_supervideo: [parameter overrides, error code].
     *
     * @return array
     */
    public static function create_rejections_provider(): array {
        return [
            'vtt without header' => [['badheader' => true], 'error_captioninvalid'],
            'vtt over 5 MiB' => [['bigvtt' => true], 'error_captiontoolarge'],
            'two default tracks' => [['twodefaults' => true], 'error_captiondefaults'],
            'http video' => [['videourl' => 'http://files.example.com/u/abc/v.mp4'], 'error_httpsurlrequired'],
            'http caption' => [['httpcaption' => true], 'error_httpsurlrequired'],
            'not a video' => [['textvideo' => true], 'error_notvideo'],
            'bad language' => [['badlanguage' => true], 'error_captionlanguage'],
            'bad kind' => [['badkind' => true], 'error_settingnotallowed'],
            'percent above 100' => [['completionpercent' => 101], 'error_completionpercentrange'],
            'section out of range' => [['sectionnum' => 5000], 'error_sectionnumoutofrange'],
            'download fails' => [['videourl' => 'https://files.example.com/u/abc/missing.mp4'], 'error_downloadfailed'],
        ];
    }

    /**
     * Each invalid request is rejected before anything is created.
     *
     * @param array $case
     * @param string $errorcode
     * @dataProvider create_rejections_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('create_rejections_provider')]
    public function test_create_rejections(array $case, string $errorcode): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();

        $over = array_intersect_key($case, array_flip(['videourl', 'completionpercent', 'sectionnum']));
        $caption = $this->caption('t.vtt', 'Español', 1);
        if (!empty($case['badheader'])) {
            $over['captions'] = [$this->caption('t.vtt', 'Español', 0, "00:00.000 --> 00:01.000\nHola\n")];
        } else if (!empty($case['bigvtt'])) {
            $over['captions'] = [$this->caption('t.vtt', 'Español', 0, "WEBVTT\n\n" . str_repeat('x', 5 * 1024 * 1024))];
        } else if (!empty($case['twodefaults'])) {
            $over['captions'] = [$caption, $this->caption('u.vtt', 'English', 1)];
        } else if (!empty($case['httpcaption'])) {
            $over['captions'] = [['url' => 'http://files.example.com/u/abc/t.vtt'] + $caption];
        } else if (!empty($case['textvideo'])) {
            $over['videourl'] = $this->serve('notvideo.mp4', str_repeat('hello world ', 20));
        } else if (!empty($case['badlanguage'])) {
            $over['captions'] = [['language' => 'es_ES!'] + $caption];
        } else if (!empty($case['badkind'])) {
            $over['captions'] = [['kind' => 'chapters'] + $caption];
        }

        try {
            $this->create($course, $over);
            $this->fail("Expected {$errorcode}");
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode, $e->getMessage());
        }
        $this->assertSame(0, $DB->count_records('supervideo'));
        $this->assertSame(0, $DB->count_records('supervideo_caption'));
    }

    public function test_create_rejects_old_supervideo(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        set_config('version', 2026100501, 'mod_supervideo');

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('3.4.2');
        $this->create($course);
    }

    public function test_create_rejects_missing_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->expectException(\dml_missing_record_exception::class);
        $this->create((object) ['id' => 987654]);
    }

    public function test_create_requires_capability(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        try {
            $this->create($course);
            $this->fail('A student must not create activities');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
            $this->assertStringContainsString(get_capability_string('moodle/course:manageactivities'), $e->getMessage());
        }
        $this->assertSame(0, $DB->count_records('supervideo'));
    }

    /**
     * Test observer: removes the caption rows the moment the activity is
     * created, so the post-creation check fails.
     *
     * @param \core\event\course_module_created $event
     */
    public static function sabotage_captions(\core\event\course_module_created $event): void {
        global $DB;
        if ($event->other['modulename'] === 'supervideo') {
            $DB->delete_records('supervideo_caption', ['supervideoid' => $event->other['instanceid']]);
        }
    }

    public function test_create_deletes_activity_when_check_after_creation_fails(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\core\event\course_module_created',
            'callback' => [self::class, 'sabotage_captions'],
        ]]);

        try {
            $this->create($course, ['captions' => [$this->caption('t.vtt', 'Español', 1)]]);
            $this->fail('The failed check must reject');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_supervideonotcreated', $e->errorcode);
        } finally {
            // The first reset after phpunit_replace_observers() keeps the
            // replacement; this one makes the end-of-test reset drop it.
            \core\event\manager::phpunit_reset();
        }
        $this->assertSame(0, $DB->count_records('supervideo'));
        $moduleid = $DB->get_field('modules', 'id', ['name' => 'supervideo']);
        $this->assertSame(0, $DB->count_records('course_modules', ['course' => $course->id, 'module' => $moduleid]));
    }

    public function test_update_video_keeps_views_and_leaves_one_file(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $created = $this->create($course, ['captions' => [$this->caption('t.vtt', 'Español', 1)]]);
        $view = (object) [
            'cm_id' => $created['cmid'], 'user_id' => $student->id, 'currenttime' => 30, 'duration' => 60,
            'percent' => 50, 'map' => '[1,1,0]', 'timecreated' => time(), 'timemodified' => time(),
        ];
        $view->id = $DB->insert_record('supervideo_view', $view);

        $result = $this->update($created['cmid'], [
            'videourl' => $this->serve('tables-1-v2.webm', "\x1a\x45\xdf\xa3\x9f\x42\x86\x81\x01\x42\xf7\x81\x01"
                . "\x42\xf2\x81\x04\x42\xf3\x81\x08\x42\x82\x84webm\x42\x87\x81\x02\x42\x85\x81\x02"),
        ]);

        $this->assertSame($created['cmid'], $result['cmid']);
        $this->assertTrue($result['replaced']['video']);
        $videos = self::videos($created['cmid']);
        $this->assertCount(1, $videos);
        $this->assertSame('tables-1-v2.webm', $videos[0]->get_filename());
        $this->assertSame('tables-1-v2.webm', $result['videofile']['filename']);
        $this->assertEquals($view, $DB->get_record('supervideo_view', ['id' => $view->id]));
        $this->assertSame(1, $DB->count_records('supervideo_view'));
        $this->assertCount(1, $result['captions'], 'Tracks are kept when only the video changes');
        $this->assertSame(1, $result['transcriptenabled']);
        $this->assertContains(get_string('warning_supervideoviews', 'local_mcpconnector'), $result['warnings']);
    }

    public function test_update_settings_only_keeps_existing_tracks(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        $created = $this->create($course, ['captions' => [
            $this->caption('a.vtt', 'Español', 1),
            $this->caption('b.vtt', 'English'),
        ]]);

        $result = $this->update($created['cmid'], [
            'transcriptdownload' => 1,
            'name' => 'Tablas I (v2)',
            'intro' => '<p>Nuevo</p>',
        ]);

        $this->assertSame(1, $result['transcriptdownload']);
        $this->assertSame($created['captions'], $result['captions']);
        $this->assertFalse($result['replaced']['video']);
        $this->assertSame(0, $result['replaced']['captions']);
        $this->assertSame($created['videofile'], $result['videofile']);
        $cm = get_fast_modinfo($course->id)->get_cm($created['cmid']);
        $this->assertSame('Tablas I (v2)', $cm->name);
        $record = \core\di::get(\moodle_database::class)->get_record('supervideo', ['id' => $created['instanceid']]);
        $this->assertSame('<p>Nuevo</p>', $record->intro);
    }

    public function test_update_replace_captions_leaves_only_new_ones(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        $created = $this->create($course, ['captions' => [
            $this->caption('a.vtt', 'Español', 1),
            $this->caption('b.vtt', 'English'),
        ]]);

        $result = $this->update($created['cmid'], [
            'captionsmode' => 'replace',
            'captions' => [$this->caption('c.vtt', 'Português', 1)],
        ]);

        $this->assertSame(2, $result['replaced']['captions']);
        $this->assertSame(1, $result['captionsadded']);
        $this->assertSame(['Português'], array_column($result['captions'], 'label'));
        $this->assertSame(1, $DB->count_records('supervideo_caption', ['supervideoid' => $created['instanceid']]));
        $context = \context_module::instance($created['cmid']);
        $files = get_file_storage()->get_area_files($context->id, 'mod_supervideo', 'captions', false, 'id', false);
        $this->assertCount(1, $files);
        $this->assertSame(self::vtt('Português'), reset($files)->get_content());
        $this->assertCount(1, self::videos($created['cmid']));

        // Replace with nothing: no tracks left, and the transcript goes off.
        $result = $this->update($created['cmid'], ['captionsmode' => 'replace']);
        $this->assertSame([], $result['captions']);
        $this->assertSame(0, $result['transcriptenabled']);
        $this->assertContains(get_string('warning_supervideotranscriptoff', 'local_mcpconnector'), $result['warnings']);
    }

    public function test_update_keep_captions_appends_and_moves_default(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        $created = $this->create($course, ['captions' => [$this->caption('a.vtt', 'Español', 1)]]);

        $result = $this->update($created['cmid'], [
            'captions' => [$this->caption('b.vtt', 'English', 1)],
        ]);

        $this->assertSame(0, $result['replaced']['captions']);
        $this->assertSame(['Español', 'English'], array_column($result['captions'], 'label'));
        $this->assertSame([0, 1], array_column($result['captions'], 'isdefault'));
        $this->assertSame($created['captions'][0]['id'], $result['captions'][0]['id']);

        // Two new defaults at once are refused, and nothing changes.
        try {
            $this->update($created['cmid'], ['captions' => [
                $this->caption('c.vtt', 'Français', 1),
                $this->caption('d.vtt', 'Deutsch', 1),
            ]]);
            $this->fail('Two default tracks must be rejected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_captiondefaults', $e->errorcode);
        }
        $this->assertCount(2, \mod_supervideo\caption\repository::all($created['instanceid']));
    }

    public function test_update_completion_only_unlocks_when_needed(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        // Automatic already: only the instance changes, recorded completions stay.
        $auto = $this->create($course, ['completionpercent' => 100]);
        $DB->insert_record('course_modules_completion', (object) [
            'coursemoduleid' => $auto['cmid'], 'userid' => $student->id,
            'completionstate' => COMPLETION_COMPLETE, 'timemodified' => time(),
        ]);
        $result = $this->update($auto['cmid'], ['completionpercent' => 80]);
        $this->assertSame(80, $result['completionpercent']);
        $this->assertSame(COMPLETION_TRACKING_AUTOMATIC, $result['completion']);
        $this->assertContains(get_string('warning_supervideocompletionkept', 'local_mcpconnector'), $result['warnings']);
        $this->assertEquals(COMPLETION_COMPLETE, $DB->get_field(
            'course_modules_completion',
            'completionstate',
            ['coursemoduleid' => $auto['cmid'], 'userid' => $student->id]
        ));
        $cminfo = get_fast_modinfo($course->id)->get_cm($auto['cmid']);
        $this->assertEquals(80, $cminfo->customdata['customcompletionrules']['completionpercent']);

        // No completion yet: switching to automatic resets (and says so).
        $none = $this->create($course);
        $result = $this->update($none['cmid'], ['completionpercent' => 50]);
        $this->assertSame(COMPLETION_TRACKING_AUTOMATIC, $result['completion']);
        $this->assertSame(50, $result['completionpercent']);
        $this->assertContains(get_string('warning_supervideocompletionreset', 'local_mcpconnector'), $result['warnings']);
    }

    public function test_update_gradepass_with_decimal_comma(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        $created = $this->create($course, ['grade_approval' => 1]);

        // A locale whose decimal separator is a comma, as in production (es).
        $this->get_mocked_string_manager()->mock_string('decsep', 'langconfig', ',');
        $result = $this->update($created['cmid'], ['grade_approval' => 0]);
        $this->assertSame($created['cmid'], $result['cmid']);
    }

    public function test_update_rejections(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        $created = $this->create($course);

        $cases = [
            'error_supervideonothingtoupdate' => [],
            'error_transcriptneedscaptions' => ['transcriptenabled' => 1],
            'error_settingnotallowed' => ['captionsmode' => 'merge'],
            'error_httpsurlrequired' => ['videourl' => 'http://files.example.com/u/abc/v.mp4'],
        ];
        foreach ($cases as $errorcode => $over) {
            try {
                $this->update($created['cmid'], $over);
                $this->fail("Expected {$errorcode}");
            } catch (\moodle_exception $e) {
                $this->assertSame($errorcode, $e->errorcode, $e->getMessage());
            }
        }

        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $this->expectException(\dml_missing_record_exception::class);
        $this->update((int) $page->cmid, ['name' => 'x']);
    }

    public function test_backup_and_restore_keep_video_and_tracks(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course();
        $created = $this->create($course, [
            'captions' => [$this->caption('a.vtt', 'Español', 1), $this->caption('b.vtt', 'English')],
            'completionpercent' => 90,
        ]);

        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $created['cmid'],
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();

        $target = $this->course();
        $rc = new \restore_controller(
            $backupid,
            $target->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $instance = $DB->get_record('supervideo', ['course' => $target->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('supervideo', $instance->id, $target->id, false, MUST_EXIST);
        $restored = \local_mcpconnector\local\supervideo_media::describe($cm);
        $this->assertSame($created['videofile'], $restored['videofile']);
        $this->assertSame(['Español', 'English'], array_column($restored['captions'], 'label'));
        $this->assertSame(['a.vtt', 'b.vtt'], array_column($restored['captions'], 'filename'));
        $this->assertSame(1, $restored['transcriptenabled']);
        $this->assertSame(90, $restored['completionpercent']);
        $context = \context_module::instance($cm->id);
        foreach ($restored['captions'] as $track) {
            $this->assertNotNull(\mod_supervideo\caption\repository::file(
                get_fast_modinfo($target->id)->get_cm($cm->id),
                $context,
                $track['id']
            ));
        }
    }
}
