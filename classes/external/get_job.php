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

namespace local_mcpconnector\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_mcpconnector\local\reject;

/**
 * Status and result of a background job started with async=1 by
 * backup_course, restore_course, copy_module, export_file,
 * export_module_package, restore_recyclebin_item or reset_course. Only the
 * user who started a job can read it.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_job extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'jobid' => new external_value(PARAM_INT, 'Job id returned by an async call', VALUE_REQUIRED),
        ]);
    }

    /**
     * Read the job.
     *
     * @param int $jobid
     * @return array
     */
    public static function execute(int $jobid): array {
        global $DB, $USER;

        ['jobid' => $jobid] = self::validate_parameters(self::execute_parameters(), ['jobid' => $jobid]);
        self::validate_context(\context_system::instance());

        $job = $DB->get_record('local_mcpconnector_jobs', ['id' => $jobid]);
        // Someone else's job answers exactly like a missing one.
        if (!$job || (int) $job->userid !== (int) $USER->id) {
            reject::because('error_jobnotfound', $jobid);
        }

        $result = json_decode((string) $job->result, true) ?: [];
        return [
            'jobid' => (int) $job->id,
            'type' => (string) $job->type,
            'status' => (string) $job->status,
            'error' => (string) ($job->error ?? ''),
            'courseid' => (int) ($result['courseid'] ?? 0),
            'fullname' => (string) ($result['fullname'] ?? ''),
            'shortname' => (string) ($result['shortname'] ?? ''),
            'cmid' => (int) ($result['cmid'] ?? 0),
            'name' => (string) ($result['name'] ?? ''),
            'filename' => (string) ($result['filename'] ?? ''),
            'size' => (int) ($result['size'] ?? 0),
            'timecreated' => (int) $job->timecreated,
            'timemodified' => (int) $job->timemodified,
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'jobid' => new external_value(PARAM_INT, 'Job id'),
            'type' => new external_value(
                PARAM_ALPHA,
                'backup, restore, copymodule, exportfile, exportpackage, recyclebinrestore or reset'
            ),
            'status' => new external_value(PARAM_ALPHA, 'queued, running, done or failed'),
            'error' => new external_value(PARAM_RAW, 'Why it failed (status failed), else empty'),
            'courseid' => new external_value(
                PARAM_INT,
                'Restore: the new course id; copymodule, recyclebinrestore, reset: its course (0 until done)'
            ),
            'fullname' => new external_value(PARAM_TEXT, 'Restore: the new course full name'),
            'shortname' => new external_value(PARAM_TEXT, 'Restore: the new course short name'),
            'cmid' => new external_value(PARAM_INT, 'copymodule, recyclebinrestore: the new course module id (0 until done)'),
            'name' => new external_value(PARAM_TEXT, 'copymodule, recyclebinrestore: its name; reset: what it reported'),
            'filename' => new external_value(PARAM_RAW, 'Backup and exports: the uploaded filename (empty until done)'),
            'size' => new external_value(PARAM_INT, 'Backup and exports: size in bytes (0 until done)'),
            'timecreated' => new external_value(PARAM_INT, 'When the job was queued'),
            'timemodified' => new external_value(PARAM_INT, 'Last status change'),
        ]);
    }
}
