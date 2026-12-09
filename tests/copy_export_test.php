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

use local_mcpconnector\external\copy_module;
use local_mcpconnector\external\export_file;
use local_mcpconnector\external\export_module_package;
use local_mcpconnector\external\get_job;
use local_mcpconnector\local\file_export;

#[\PHPUnit\Framework\Attributes\CoversClass(copy_module::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(export_file::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(export_module_package::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(file_export::class)]
/**
 * Copying an activity into a course, and files out of Moodle by presigned
 * URL (export_file, export_module_package), direct and as jobs.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\external\copy_module
 * @covers     \local_mcpconnector\external\export_file
 * @covers     \local_mcpconnector\external\export_module_package
 * @covers     \local_mcpconnector\local\file_export
 */
final class copy_export_test extends \advanced_testcase {
    /** A presigned upload URL as moodle_request_file_upload gives them. */
    private const URL = 'https://bucket.example.com/slot/file?X-Amz-Signature=abc';

    public function test_an_activity_is_copied_into_another_course_and_section(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $from = $this->getDataGenerator()->create_course();
        $to = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $from->id,
            'name' => 'Guide',
            'content' => '<p>Hi</p>',
        ]);

        $result = copy_module::execute((int) $page->cmid, (int) $to->id, 3);
        $result = copy_module::clean_returnvalue(copy_module::execute_returns(), $result);

        $cm = get_fast_modinfo($to->id)->get_cm($result['cmid']);
        $this->assertSame('Guide', $cm->name);
        $this->assertSame(3, (int) $cm->sectionnum);
        $this->assertSame('<p>Hi</p>', $DB->get_field('page', 'content', ['id' => $cm->instance]));

        // In its own course, Moodle's "(copy)" name, unless one is given.
        $same = copy_module::execute((int) $page->cmid, (int) $from->id, 0);
        $this->assertSame(get_string('duplicatedmodule', 'moodle', 'Guide'), $same['name']);
        $named = copy_module::execute((int) $page->cmid, (int) $from->id, 0, 'Guide 2');
        $this->assertSame('Guide 2', $named['name']);
    }

    public function test_a_copy_can_run_as_a_job(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $from = $this->getDataGenerator()->create_course();
        $to = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $from->id, 'name' => 'Later']);

        $queued = copy_module::execute((int) $page->cmid, (int) $to->id, 1, '', true);
        $this->assertSame('queued', $queued['status']);
        $this->runAdhocTasks(task\course_transfer::class);
        $this->expectOutputRegex('/copymodule\) done/');

        $job = get_job::execute($queued['jobid']);
        $this->assertSame('done', $job['status']);
        $this->assertSame('Later', get_fast_modinfo($to->id)->get_cm($job['cmid'])->name);
    }

    public function test_copying_needs_the_import_capabilities_in_both_courses(): void {
        $this->resetAfterTest();
        $from = $this->getDataGenerator()->create_course();
        $to = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $from->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($from, 'editingteacher');
        $this->setUser($teacher);

        $this->expectException(\require_login_exception::class);
        copy_module::execute((int) $page->cmid, (int) $to->id, 0);
    }

    public function test_a_file_is_uploaded_by_whoever_manages_its_context(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $resource = $this->getDataGenerator()->create_module('resource', ['course' => $course->id]);
        $context = \context_module::instance($resource->cmid);
        $file = get_file_storage()->get_area_files($context->id, 'mod_resource', 'content', 0, 'id', false);
        $file = reset($file);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        \curl::mock_response('');
        $result = export_file::execute(
            $context->id,
            'mod_resource',
            'content',
            0,
            $file->get_filepath(),
            $file->get_filename(),
            self::URL
        );
        $this->assertSame($file->get_filename(), $result['filename']);
        $this->assertSame((int) $file->get_filesize(), $result['size']);

        // A student can download it, but not export it.
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        try {
            export_file::execute($context->id, 'mod_resource', 'content', 0, '/', $file->get_filename(), self::URL);
            $this->fail('Exporting needs to manage the activity');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
    }

    public function test_a_missing_file_or_a_plain_http_url_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        try {
            export_file::execute($context->id, 'course', 'overviewfiles', 0, '/', 'none.png', self::URL);
            $this->fail('No such file');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_exportfilenotfound', $e->errorcode);
        }
        $this->expectExceptionMessage(get_string('error_uploadurlhttps', 'local_mcpconnector'));
        export_file::execute($context->id, 'course', 'overviewfiles', 0, '/', 'none.png', 'http://bucket.example.com/x');
    }

    public function test_the_package_of_each_kind_of_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $fs = get_file_storage();

        $folder = $this->getDataGenerator()->create_module('folder', ['course' => $course->id, 'name' => 'Docs']);
        $context = \context_module::instance($folder->cmid);
        foreach (['/a.txt' => 'A', '/sub/b.txt' => 'B'] as $path => $content) {
            $fs->create_file_from_string([
                'contextid' => $context->id, 'component' => 'mod_folder', 'filearea' => 'content', 'itemid' => 0,
                'filepath' => dirname($path) === '/' ? '/' : dirname($path) . '/', 'filename' => basename($path),
            ], $content);
        }
        [$path, $name] = file_export::package(get_fast_modinfo($course)->get_cm($folder->cmid));
        $this->assertSame('Docs.zip', $name);
        $entries = array_column(get_file_packer('application/zip')->list_files($path), 'pathname');
        $this->assertContains('a.txt', $entries);
        $this->assertContains('sub/b.txt', $entries);
        unlink($path);

        $resource = $this->getDataGenerator()->create_module('resource', ['course' => $course->id]);
        \curl::mock_response('');
        $result = export_module_package::execute((int) $resource->cmid, self::URL);
        $this->assertTrue($result['success']);
        $this->assertGreaterThan(0, $result['size']);

        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        try {
            export_module_package::execute((int) $page->cmid, self::URL);
            $this->fail('A page has no package');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_exportnopackage', $e->errorcode);
        }
    }

    public function test_a_package_export_can_run_as_a_job(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $resource = $this->getDataGenerator()->create_module('resource', ['course' => $course->id]);

        $queued = export_module_package::execute((int) $resource->cmid, self::URL, true);
        \curl::mock_response('');
        $this->runAdhocTasks(task\course_transfer::class);
        $this->expectOutputRegex('/exportpackage\) done/');
        $job = get_job::execute($queued['jobid']);
        $this->assertSame('done', $job['status']);
        $this->assertNotSame('', $job['filename']);
    }
}
