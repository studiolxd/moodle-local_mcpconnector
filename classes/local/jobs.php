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

namespace local_mcpconnector\local;

/**
 * Background jobs started from the webservices (async course backup/restore,
 * activity copy, file and package export).
 *
 * A whole-course backup or restore can outlast any HTTP timeout between the
 * MCP client and Moodle. With async=1 the webservice only validates the
 * request, records a job and queues \local_mcpconnector\task\course_transfer;
 * the caller polls local_mcpconnector_get_job for the outcome. The task runs as
 * the user who asked, so the same capabilities apply.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class jobs {
    /** How long finished jobs are kept for polling before they are purged. */
    public const RETENTION = 30 * DAYSECS;

    /**
     * Records a job and queues the task that runs it, as the current user.
     *
     * @param string $type backup, restore, copymodule, exportfile, exportpackage, recyclebinrestore or reset.
     * @param array $params What the task needs to run it.
     * @return int Job id.
     */
    public static function queue(string $type, array $params): int {
        global $DB, $USER;

        $now = time();
        $jobid = (int) $DB->insert_record('local_mcpconnector_jobs', (object) [
            'userid' => (int) $USER->id,
            'type' => $type,
            'status' => 'queued',
            'params' => json_encode($params),
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $task = new \local_mcpconnector\task\course_transfer();
        $task->set_custom_data(['jobid' => $jobid]);
        $task->set_userid((int) $USER->id);
        $task->set_component('local_mcpconnector');
        \core\task\manager::queue_adhoc_task($task);

        return $jobid;
    }

    /**
     * Updates a job's status, storing its result or error when it ends.
     *
     * The parameters are dropped once the job ends: they carry presigned
     * transfer URLs, which have no business outliving the transfer.
     *
     * @param int $jobid
     * @param string $status running, done or failed.
     * @param array|null $result Result when done.
     * @param string|null $error Message when failed.
     */
    public static function set_status(int $jobid, string $status, ?array $result = null, ?string $error = null): void {
        global $DB;

        $update = ['id' => $jobid, 'status' => $status, 'timemodified' => time()];
        if ($status === 'done' || $status === 'failed') {
            $update['params'] = null;
            $update['result'] = $result !== null ? json_encode($result) : null;
            $update['error'] = $error;
        }
        $DB->update_record('local_mcpconnector_jobs', (object) $update);
    }

    /**
     * Deletes jobs that ended more than RETENTION ago.
     *
     * @return int Jobs deleted.
     */
    public static function purge_old(): int {
        global $DB;

        $select = "status IN ('done', 'failed') AND timemodified < :cutoff";
        $params = ['cutoff' => time() - self::RETENTION];
        $count = $DB->count_records_select('local_mcpconnector_jobs', $select, $params);
        if ($count > 0) {
            $DB->delete_records_select('local_mcpconnector_jobs', $select, $params);
        }
        return $count;
    }
}
