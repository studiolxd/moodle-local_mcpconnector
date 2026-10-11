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

use local_mcpconnector\external\backup_course;
use local_mcpconnector\external\get_job;
use local_mcpconnector\external\restore_course;

#[\PHPUnit\Framework\Attributes\CoversClass(local\jobs::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\course_transfer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_job::class)]
/**
 * Tests for async course backup/restore: the job record, the task that runs
 * it as the requesting user, and get_job.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\jobs
 * @covers     \local_mcpconnector\task\course_transfer
 * @covers     \local_mcpconnector\external\get_job
 */
final class async_jobs_test extends \advanced_testcase {
    public function test_async_backup_is_queued_then_run_by_the_task(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        $queued = backup_course::execute((int) $course->id, 'https://bucket.example.com/put', 0, true);

        $this->assertSame('queued', $queued['status']);
        $this->assertGreaterThan(0, $queued['jobid']);
        $this->assertSame('queued', get_job::execute($queued['jobid'])['status']);
        // The URL travels with the job until it runs.
        $this->assertStringContainsString('bucket.example.com', $DB->get_field(
            'local_mcpconnector_jobs',
            'params',
            ['id' => $queued['jobid']]
        ));

        // The upload (a PUT to the bucket) answers 200.
        \curl::mock_response('');
        $this->expectOutputRegex('/done/');
        $this->runAdhocTasks(task\course_transfer::class);

        $job = get_job::execute($queued['jobid']);
        $this->assertSame('done', $job['status'], $job['error']);
        $this->assertStringEndsWith('.mbz', $job['filename']);
        $this->assertGreaterThan(0, $job['size']);
        // Transfer URLs do not outlive the transfer.
        $this->assertNull($DB->get_field('local_mcpconnector_jobs', 'params', ['id' => $queued['jobid']]));
    }

    public function test_a_failed_job_reports_why_and_is_not_retried(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();

        $queued = restore_course::execute('https://bucket.example.com/missing.mbz', (int) $category->id, '', '', true);
        $this->assertSame(0, $queued['courseid']);

        // The download comes back empty: not a backup.
        \curl::mock_response('');
        $this->expectOutputRegex('/failed/');
        $this->runAdhocTasks(task\course_transfer::class);

        $job = get_job::execute($queued['jobid']);
        $this->assertSame('failed', $job['status']);
        $this->assertNotSame('', $job['error']);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(task\course_transfer::class));
    }

    public function test_jobs_are_private_to_whoever_started_them(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $queued = backup_course::execute((int) $course->id, 'https://bucket.example.com/put', 0, true);

        $this->setUser($this->getDataGenerator()->create_user());
        try {
            get_job::execute($queued['jobid']);
            $this->fail('Another user must not read the job.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_jobnotfound', $e->errorcode);
        }
    }

    public function test_finished_jobs_are_purged_after_the_retention(): void {
        global $DB;
        $this->resetAfterTest();
        $old = time() - local\jobs::RETENTION - DAYSECS;
        foreach (['done' => $old, 'failed' => time(), 'queued' => $old] as $status => $modified) {
            $DB->insert_record('local_mcpconnector_jobs', (object) [
                'userid' => 2,
                'type' => 'backup',
                'status' => $status,
                'timecreated' => $modified,
                'timemodified' => $modified,
            ]);
        }

        $this->assertSame(1, local\jobs::purge_old());
        $this->assertSame(2, $DB->count_records('local_mcpconnector_jobs'));
    }
}
