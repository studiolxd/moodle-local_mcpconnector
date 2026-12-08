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
use local_mcpconnector\local\file_export;
use local_mcpconnector\local\jobs;
use local_mcpconnector\local\reject;
use local_mcpconnector\local\url_file;

/**
 * Upload an activity's main package to a presigned HTTPS PUT URL: the SCORM
 * or H5P package, the main file of a File resource, the uploaded IMS content
 * package, or a folder's files as a zip. A shortcut for export_file, with the
 * same access rule (manage the activity).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export_module_package extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id (scorm, h5pactivity, resource, imscp or folder)'),
            'uploadurl' => new external_value(PARAM_RAW, 'Presigned HTTPS PUT URL (moodle_request_file_upload mints one)'),
            'async' => new external_value(
                PARAM_BOOL,
                'Run in the background (large packages): returns a jobid at once; poll local_mcpconnector_get_job',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Upload the package.
     *
     * @param int $cmid
     * @param string $uploadurl
     * @param bool $async
     * @return array
     */
    public static function execute(int $cmid, string $uploadurl, bool $async = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'uploadurl' => $uploadurl,
            'async' => $async,
        ]);
        [, $cm] = get_course_and_cm_from_cmid($params['cmid']);
        self::validate_context(\context_module::instance($cm->id));
        file_export::require_access(\context_module::instance($cm->id));
        if (stripos($params['uploadurl'], 'https://') !== 0) {
            reject::because('error_uploadurlhttps');
        }

        if ($params['async']) {
            if (!in_array($cm->modname, ['scorm', 'h5pactivity', 'resource', 'imscp', 'folder'], true)) {
                // Fail now rather than in the job.
                file_export::package($cm);
            }
            $jobid = jobs::queue('exportpackage', ['cmid' => (int) $cm->id, 'uploadurl' => $params['uploadurl']]);
            return ['success' => true, 'filename' => '', 'size' => 0, 'status' => 'queued', 'jobid' => $jobid];
        }
        return self::run((int) $cm->id, $params['uploadurl']) + ['status' => 'done', 'jobid' => 0];
    }

    /**
     * Uploads the package: shared by the direct call and the background job.
     *
     * @param int $cmid
     * @param string $uploadurl
     * @return array{success: bool, filename: string, size: int}
     */
    public static function run(int $cmid, string $uploadurl): array {
        [, $cm] = get_course_and_cm_from_cmid($cmid);
        [$path, $filename] = file_export::package($cm);
        try {
            $size = (int) filesize($path);
            url_file::put_from_path($uploadurl, $path);
        } finally {
            @unlink($path);
        }
        return ['success' => true, 'filename' => $filename, 'size' => $size];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the package was uploaded (async: whether it was queued)'),
            'filename' => new external_value(PARAM_FILE, 'File name of the package; empty when async'),
            'size' => new external_value(PARAM_INT, 'Size in bytes; 0 when async'),
            'status' => new external_value(PARAM_ALPHA, 'done, or queued when async'),
            'jobid' => new external_value(PARAM_INT, 'Async: the job to poll with local_mcpconnector_get_job'),
        ]);
    }
}
