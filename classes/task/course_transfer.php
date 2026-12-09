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

namespace local_mcpconnector\task;

use core\task\adhoc_task;
use local_mcpconnector\local\jobs;

/**
 * Runs an async job (see \local_mcpconnector\local\jobs): course backup or
 * restore, activity copy, file or package export.
 *
 * Runs as the user who requested it, and re-checks their capabilities: they
 * may have lost them since. Failures are recorded on the job, never thrown: a
 * retry could re-upload to a URL that has expired, or restore a second copy of
 * the course, and the caller polls the job to learn what happened.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_transfer extends adhoc_task {
    /**
     * Name shown in the task admin pages.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_course_transfer', 'local_mcpconnector');
    }

    /**
     * Execute the task.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        $jobid = (int) ($this->get_custom_data()->jobid ?? 0);
        $job = $DB->get_record('local_mcpconnector_jobs', ['id' => $jobid]);
        if (!$job || $job->status !== 'queued') {
            return;
        }
        $params = json_decode((string) $job->params, true) ?: [];

        jobs::set_status($jobid, 'running');
        try {
            if ($job->type === 'backup') {
                $result = \local_mcpconnector\external\backup_course::run(
                    (int) $params['courseid'],
                    (string) $params['uploadurl'],
                    (bool) $params['includeusers']
                );
            } else if ($job->type === 'restore') {
                $result = \local_mcpconnector\external\restore_course::run(
                    (string) $params['fileurl'],
                    (int) $params['categoryid'],
                    (string) $params['fullname'],
                    (string) $params['shortname']
                );
            } else if ($job->type === 'copymodule') {
                $result = \local_mcpconnector\external\copy_module::run(
                    (int) $params['cmid'],
                    (int) $params['targetcourseid'],
                    (int) $params['sectionnum'],
                    (string) $params['name']
                );
            } else if ($job->type === 'exportfile') {
                $result = \local_mcpconnector\external\export_file::run($params, (string) $params['uploadurl']);
            } else if ($job->type === 'exportpackage') {
                $result = \local_mcpconnector\external\export_module_package::run(
                    (int) $params['cmid'],
                    (string) $params['uploadurl']
                );
            } else if ($job->type === 'recyclebinrestore') {
                $result = \local_mcpconnector\local\recyclebin::restore(
                    (int) $params['courseid'],
                    (int) $params['categoryid'],
                    (int) $params['itemid'],
                    false
                );
            } else if ($job->type === 'reset') {
                $status = \local_mcpconnector\local\reset_form::run((object) $params['data']);
                $failed = array_filter($status, fn($line) => $line['error'] !== '');
                $result = ['courseid' => (int) $params['courseid'], 'name' => count($status) . ' done, '
                    . count($failed) . ' failed' . ($failed ? ': ' . implode('; ', array_column($failed, 'error')) : '')];
            } else {
                throw new \coding_exception('Unknown job type ' . $job->type);
            }
            jobs::set_status($jobid, 'done', $result);
            mtrace('local_mcpconnector: job ' . $jobid . ' (' . $job->type . ') done.');
        } catch (\Throwable $e) {
            jobs::set_status($jobid, 'failed', null, $e->getMessage());
            mtrace('local_mcpconnector: job ' . $jobid . ' (' . $job->type . ') failed: ' . $e->getMessage());
        }
    }
}
