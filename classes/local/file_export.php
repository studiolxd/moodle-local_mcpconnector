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
 * Files out of Moodle: the access rule and the "main package" of an activity
 * for export_file and export_module_package.
 *
 * Downloading a file from Moodle's interface goes through each component's
 * pluginfile callback, which decides by its own rules (and sends the file).
 * Those rules cannot be asked without sending, so exporting asks for more:
 * the right to manage the file's context — edit the activity, the course, the
 * category or the site; a user's files only by that user. Anyone who can do
 * that can already reach every file of the context through its editing pages
 * or a backup.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class file_export {
    /**
     * Checks the current user may export files of a context; throws if not.
     *
     * @param \context $context
     */
    public static function require_access(\context $context): void {
        global $USER;
        switch ($context->contextlevel) {
            case CONTEXT_MODULE:
                require_capability('moodle/course:manageactivities', $context);
                return;
            case CONTEXT_COURSE:
                require_capability('moodle/course:update', $context);
                return;
            case CONTEXT_BLOCK:
                require_capability('moodle/site:manageblocks', $context);
                return;
            case CONTEXT_COURSECAT:
                require_capability('moodle/category:manage', $context);
                return;
            case CONTEXT_SYSTEM:
                require_capability('moodle/site:config', $context);
                return;
            case CONTEXT_USER:
                if ((int) $context->instanceid === (int) $USER->id) {
                    return;
                }
        }
        reject::because('error_exportnotallowed');
    }

    /**
     * The stored file named by its full path, after the access check.
     *
     * @param int $contextid
     * @param string $component
     * @param string $filearea
     * @param int $itemid
     * @param string $filepath
     * @param string $filename
     * @return \stored_file
     */
    public static function file(
        int $contextid,
        string $component,
        string $filearea,
        int $itemid,
        string $filepath,
        string $filename
    ): \stored_file {
        $context = \context::instance_by_id($contextid);
        self::require_access($context);
        $filepath = '/' . trim($filepath, '/') . '/';
        $filepath = $filepath === '//' ? '/' : $filepath;
        $file = get_file_storage()->get_file($context->id, $component, $filearea, $itemid, $filepath, $filename);
        if (!$file || $file->is_directory()) {
            reject::because('error_exportfilenotfound', (object) [
                'path' => "{$component}/{$filearea}/{$itemid}{$filepath}{$filename}",
            ]);
        }
        return $file;
    }

    /**
     * The main package of an activity, staged to a temp path the CALLER
     * unlinks: the SCORM or H5P package, the main file of a File resource,
     * the IMS content package, or a folder's files zipped.
     *
     * @param \cm_info $cm
     * @return array{0: string, 1: string} [temp path, filename]
     */
    public static function package(\cm_info $cm): array {
        global $DB;
        $context = \context_module::instance($cm->id);
        self::require_access($context);
        $fs = get_file_storage();
        $file = null;
        switch ($cm->modname) {
            case 'scorm':
                $file = self::first($fs->get_area_files($context->id, 'mod_scorm', 'package', 0, 'id ASC', false));
                if (!$file) {
                    $reference = (string) $DB->get_field('scorm', 'reference', ['id' => $cm->instance]);
                    reject::because('error_exportnopackage', (object) [
                        'modname' => $cm->modname,
                        'reason' => 'the package is not stored in Moodle (external or repository package: ' . $reference . ')',
                    ]);
                }
                break;
            case 'h5pactivity':
                $file = self::first($fs->get_area_files($context->id, 'mod_h5pactivity', 'package', 0, 'id ASC', false));
                break;
            case 'resource':
                // The main file is the one with the highest sortorder, as
                // the resource's own view picks it.
                $file = self::first(
                    $fs->get_area_files($context->id, 'mod_resource', 'content', 0, 'sortorder DESC, id ASC', false)
                );
                break;
            case 'imscp':
                // The uploaded package of the current revision.
                $file = self::first($fs->get_area_files($context->id, 'mod_imscp', 'backup', false, 'itemid DESC, id ASC', false));
                break;
            case 'folder':
                return self::zip_area($context, 'mod_folder', 'content', 0, clean_filename($cm->name) . '.zip');
            default:
                reject::because('error_exportnopackage', (object) [
                    'modname' => $cm->modname,
                    'reason' => 'only scorm, h5pactivity, resource, imscp and folder have one; use export_file for other files',
                ]);
        }
        if (!$file) {
            reject::because('error_exportnopackage', (object) ['modname' => $cm->modname, 'reason' => 'no file is stored']);
        }
        return [self::to_temp($file), $file->get_filename()];
    }

    /**
     * Copies a stored file to a temp path the CALLER unlinks.
     *
     * @param \stored_file $file
     * @return string
     */
    public static function to_temp(\stored_file $file): string {
        $path = tempnam(make_temp_directory('mcpconnector'), 'export');
        $file->copy_content_to($path);
        return $path;
    }

    /**
     * Zips a file area (keeping its folders) to a temp path.
     *
     * @param \context $context
     * @param string $component
     * @param string $filearea
     * @param int $itemid
     * @param string $zipname
     * @return array{0: string, 1: string}
     */
    private static function zip_area(\context $context, string $component, string $filearea, int $itemid, string $zipname): array {
        $files = [];
        $area = get_file_storage()->get_area_files($context->id, $component, $filearea, $itemid, 'filepath, filename', false);
        foreach ($area as $file) {
            $files[ltrim($file->get_filepath(), '/') . $file->get_filename()] = $file;
        }
        if (!$files) {
            reject::because('error_exportnopackage', (object) ['modname' => 'folder', 'reason' => 'the folder is empty']);
        }
        $path = tempnam(make_temp_directory('mcpconnector'), 'exportzip');
        $packer = get_file_packer('application/zip');
        if (!$packer->archive_to_pathname($files, $path)) {
            @unlink($path);
            reject::because('error_exportnopackage', (object) ['modname' => 'folder', 'reason' => 'the zip could not be made']);
        }
        return [$path, $zipname];
    }

    /**
     * The first element of a list, or null.
     *
     * @param array $files
     * @return \stored_file|null
     */
    private static function first(array $files): ?\stored_file {
        return $files ? reset($files) : null;
    }
}
