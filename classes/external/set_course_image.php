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
use local_mcpconnector\local\url_file;

/**
 * Set or remove the course image (the "Course image" field of the course
 * settings, overviewfiles), from an HTTPS URL that Moodle downloads. The
 * image replaces whatever the field held. The site's limits apply: the
 * field enabled (courseoverviewfileslimit), its file types
 * (courseoverviewfilesext) and the maximum upload size.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class set_course_image extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'fileurl' => new external_value(
                PARAM_RAW,
                'HTTPS URL of the image; empty = remove the course image',
                VALUE_DEFAULT,
                ''
            ),
            'filename' => new external_value(PARAM_FILE, 'File name to store; empty = from the URL', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Set the image.
     *
     * @param int $courseid
     * @param string $fileurl
     * @param string $filename
     * @return array
     */
    public static function execute(int $courseid, string $fileurl = '', string $filename = ''): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'fileurl' => $fileurl,
            'filename' => $filename,
        ]);
        $course = get_course($params['courseid']);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        // As the course settings page.
        require_capability('moodle/course:update', $context);
        $options = course_overviewfiles_options($course);
        if ($options === null) {
            reject::because('error_courseimagedisabled');
        }

        $tmp = null;
        if ($params['fileurl'] !== '') {
            $name = url_file::filename($params['fileurl'], $params['filename'] ?: null, 'course-image');
            $types = $options['accepted_types'];
            if ($types !== '*' && !(new \core_form\filetypes_util())->is_allowed_file_type($name, $types)) {
                reject::because('error_courseimagetype', (object) ['name' => $name, 'types' => implode(' ', (array) $types)]);
            }
            $tmp = url_file::fetch_to_temp($params['fileurl']);
            $maxbytes = get_user_max_upload_file_size($context, $CFG->maxbytes, $course->maxbytes);
            if ($maxbytes > 0 && filesize($tmp) > $maxbytes) {
                $size = filesize($tmp);
                @unlink($tmp);
                reject::because('error_filetoolargehere', (object) [
                    'size' => display_size($size),
                    'max' => display_size($maxbytes),
                ]);
            }
            $mime = mimeinfo('type', $name);
            if (!str_starts_with($mime, 'image/') || ($mime !== 'image/svg+xml' && @getimagesize($tmp) === false)) {
                @unlink($tmp);
                reject::because('error_courseimagenotimage', $name);
            }
        }

        $fs = get_file_storage();
        $transaction = $DB->start_delegated_transaction();
        $removed = count($fs->get_area_files($context->id, 'course', 'overviewfiles', 0, 'id', false));
        $fs->delete_area_files($context->id, 'course', 'overviewfiles', 0);
        $url = '';
        if ($tmp !== null) {
            $file = $fs->create_file_from_pathname([
                'contextid' => $context->id,
                'component' => 'course',
                'filearea' => 'overviewfiles',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $name,
            ], $tmp);
            @unlink($tmp);
            $url = \moodle_url::make_pluginfile_url($context->id, 'course', 'overviewfiles', null, '/', $name)->out(false);
        }
        // As update_course(): the course changed, its image cache and event.
        $DB->set_field('course', 'timemodified', time(), ['id' => $course->id]);
        \cache::make('core', 'course_image')->delete($course->id);
        \core\event\course_updated::create([
            'objectid' => $course->id,
            'context' => $context,
            'other' => ['shortname' => $course->shortname, 'fullname' => $course->fullname, 'updatedfields' => []],
        ])->trigger();
        $transaction->allow_commit();

        return [
            'success' => true,
            'filename' => $tmp !== null ? $file->get_filename() : '',
            'url' => $url,
            'replaced' => $removed,
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the course image was set (or removed)'),
            'filename' => new external_value(PARAM_FILE, 'Stored file name; empty when removed'),
            'url' => new external_value(PARAM_URL, 'Its URL (needs a login, like the course page); empty when removed'),
            'replaced' => new external_value(PARAM_INT, 'Files the field held before, now removed'),
        ]);
    }
}
