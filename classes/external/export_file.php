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
 * Upload one file stored in Moodle to a presigned HTTPS PUT URL.
 *
 * core_files_get_files lists files, but their URLs need the web service token,
 * which an MCP client must not hand around: this sends the file itself to the
 * transfer slot (moodle_request_file_upload), with the same clean PUT as
 * backup_course. Exporting needs the right to manage the file's context (see
 * local\file_export): never less than downloading it from the interface.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export_file extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context id of the file (as core_files_get_files gives it)'),
            'component' => new external_value(PARAM_COMPONENT, 'Component, e.g. mod_resource'),
            'filearea' => new external_value(PARAM_AREA, 'File area, e.g. content'),
            'itemid' => new external_value(PARAM_INT, 'Item id'),
            'filepath' => new external_value(PARAM_PATH, 'Folder path, / for the root'),
            'filename' => new external_value(PARAM_FILE, 'File name'),
            'uploadurl' => new external_value(PARAM_RAW, 'Presigned HTTPS PUT URL (moodle_request_file_upload mints one)'),
            'async' => new external_value(
                PARAM_BOOL,
                'Run in the background (large files): returns a jobid at once; poll local_mcpconnector_get_job',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Upload the file.
     *
     * @param int $contextid
     * @param string $component
     * @param string $filearea
     * @param int $itemid
     * @param string $filepath
     * @param string $filename
     * @param string $uploadurl
     * @param bool $async
     * @return array
     */
    public static function execute(
        int $contextid,
        string $component,
        string $filearea,
        int $itemid,
        string $filepath,
        string $filename,
        string $uploadurl,
        bool $async = false
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'component' => $component,
            'filearea' => $filearea,
            'itemid' => $itemid,
            'filepath' => $filepath,
            'filename' => $filename,
            'uploadurl' => $uploadurl,
            'async' => $async,
        ]);
        self::validate_context(\context::instance_by_id($params['contextid']));
        if (stripos($params['uploadurl'], 'https://') !== 0) {
            reject::because('error_uploadurlhttps');
        }
        $where = array_diff_key($params, ['uploadurl' => 1, 'async' => 1]);
        $file = file_export::file(...array_values($where));

        if ($params['async']) {
            $jobid = jobs::queue('exportfile', $where + ['uploadurl' => $params['uploadurl']]);
            return ['success' => true, 'filename' => $file->get_filename(), 'size' => (int) $file->get_filesize(),
                'status' => 'queued', 'jobid' => $jobid];
        }
        return self::run($where, $params['uploadurl']) + ['status' => 'done', 'jobid' => 0];
    }

    /**
     * Uploads the file: the work itself, shared by the direct call and the
     * background job (which runs as the same user and checks again).
     *
     * @param array $where contextid, component, filearea, itemid, filepath, filename.
     * @param string $uploadurl
     * @return array{success: bool, filename: string, size: int}
     */
    public static function run(array $where, string $uploadurl): array {
        $file = file_export::file(
            (int) $where['contextid'],
            (string) $where['component'],
            (string) $where['filearea'],
            (int) $where['itemid'],
            (string) $where['filepath'],
            (string) $where['filename']
        );
        $path = file_export::to_temp($file);
        try {
            url_file::put_from_path($uploadurl, $path);
        } finally {
            @unlink($path);
        }
        return ['success' => true, 'filename' => $file->get_filename(), 'size' => (int) $file->get_filesize()];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the file was uploaded (async: whether it was queued)'),
            'filename' => new external_value(PARAM_FILE, 'File name'),
            'size' => new external_value(PARAM_INT, 'Size in bytes'),
            'status' => new external_value(PARAM_ALPHA, 'done, or queued when async'),
            'jobid' => new external_value(PARAM_INT, 'Async: the job to poll with local_mcpconnector_get_job'),
        ]);
    }
}
