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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_mcpconnector\local\reject;
use local_mcpconnector\local\url_file;

/**
 * Add, replace and delete files of a Folder activity, as its "Edit" page:
 * files arrive by HTTPS URL (downloaded by Moodle, see url_file), a file
 * with the same path and name is replaced, subfolders are created as
 * needed. Every download happens before anything changes; all or nothing.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_folder_files extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the folder'),
            'add' => new external_multiple_structure(new external_single_structure([
                'fileurl' => new external_value(PARAM_RAW, 'HTTPS URL of the file'),
                'filename' => new external_value(PARAM_FILE, 'File name in the folder; empty = from the URL', VALUE_DEFAULT, ''),
                'filepath' => new external_value(PARAM_PATH, 'Subfolder, e.g. /docs/ (default / = the root)', VALUE_DEFAULT, '/'),
            ]), 'Files to add; one with the same path and name replaces it', VALUE_DEFAULT, []),
            'delete' => new external_multiple_structure(new external_single_structure([
                'filename' => new external_value(PARAM_FILE, 'File name'),
                'filepath' => new external_value(PARAM_PATH, 'Its subfolder (default /)', VALUE_DEFAULT, '/'),
            ]), 'Files to delete (core_course_get_contents lists them)', VALUE_DEFAULT, []),
        ]);
    }

    /**
     * Change the files.
     *
     * @param int $cmid
     * @param array $add
     * @param array $delete
     * @return array
     */
    public static function execute(int $cmid, array $add = [], array $delete = []): array {
        global $CFG, $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'add' => $add, 'delete' => $delete]);
        [, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'folder');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/folder:managefiles', $context);
        if (!$params['add'] && !$params['delete']) {
            reject::because('error_foldernothing');
        }
        $fs = get_file_storage();
        $path = fn(string $p) => '/' . trim($p, '/') . (trim($p, '/') === '' ? '' : '/');

        foreach ($params['delete'] as $file) {
            if (!$fs->get_file($context->id, 'mod_folder', 'content', 0, $path($file['filepath']), $file['filename'])) {
                reject::because('error_folderfilenotfound', $path($file['filepath']) . $file['filename']);
            }
        }

        // Download everything first: a failed download changes nothing.
        $maxbytes = get_user_max_upload_file_size($context, $CFG->maxbytes);
        $staged = [];
        try {
            foreach ($params['add'] as $file) {
                $tmp = url_file::fetch_to_temp($file['fileurl']);
                $staged[] = ['tmp' => $tmp, 'filepath' => $path($file['filepath']),
                    'filename' => url_file::filename($file['fileurl'], $file['filename'] ?: null, 'file.bin')];
                if ($maxbytes > 0 && filesize($tmp) > $maxbytes) {
                    reject::because('error_filetoolargehere', (object) [
                        'size' => display_size(filesize($tmp)),
                        'max' => display_size($maxbytes),
                    ]);
                }
            }

            $transaction = $DB->start_delegated_transaction();
            $deleted = 0;
            foreach ($params['delete'] as $file) {
                $fs->get_file($context->id, 'mod_folder', 'content', 0, $path($file['filepath']), $file['filename'])->delete();
                $deleted++;
            }
            $added = 0;
            $replaced = 0;
            foreach ($staged as $file) {
                $existing = $fs->get_file($context->id, 'mod_folder', 'content', 0, $file['filepath'], $file['filename']);
                if ($existing) {
                    $existing->delete();
                    $replaced++;
                } else {
                    $added++;
                }
                if ($file['filepath'] !== '/') {
                    $fs->create_directory($context->id, 'mod_folder', 'content', 0, $file['filepath']);
                }
                $fs->create_file_from_pathname([
                    'contextid' => $context->id,
                    'component' => 'mod_folder',
                    'filearea' => 'content',
                    'itemid' => 0,
                    'filepath' => $file['filepath'],
                    'filename' => $file['filename'],
                ], $file['tmp']);
            }

            // As the folder's Edit page: a new revision, so browsers fetch
            // the new files, and its event.
            $folder = $DB->get_record('folder', ['id' => $cm->instance], '*', MUST_EXIST);
            $folder->timemodified = time();
            $folder->revision++;
            $DB->update_record('folder', $folder);
            $event = \mod_folder\event\folder_updated::create(['context' => $context, 'objectid' => $folder->id]);
            $event->add_record_snapshot('folder', $folder);
            $event->trigger();
            $transaction->allow_commit();
        } finally {
            foreach ($staged as $file) {
                @unlink($file['tmp']);
            }
        }

        $files = [];
        foreach ($fs->get_area_files($context->id, 'mod_folder', 'content', 0, 'filepath, filename', false) as $file) {
            $files[] = [
                'filepath' => $file->get_filepath(),
                'filename' => $file->get_filename(),
                'size' => (int) $file->get_filesize(),
            ];
        }
        return ['added' => $added, 'replaced' => $replaced, 'deleted' => $deleted, 'files' => $files];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'added' => new external_value(PARAM_INT, 'Files added'),
            'replaced' => new external_value(PARAM_INT, 'Files replaced'),
            'deleted' => new external_value(PARAM_INT, 'Files deleted'),
            'files' => new external_multiple_structure(new external_single_structure([
                'filepath' => new external_value(PARAM_PATH, 'Subfolder'),
                'filename' => new external_value(PARAM_FILE, 'Name'),
                'size' => new external_value(PARAM_INT, 'Size in bytes'),
            ]), 'The folder\'s files now'),
        ]);
    }
}
