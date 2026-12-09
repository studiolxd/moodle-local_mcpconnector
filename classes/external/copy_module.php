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
use local_mcpconnector\local\jobs;
use local_mcpconnector\local\reject;

/**
 * Copy one activity into a course (the same or another) and section.
 *
 * Core's duplicate only copies within the same course, and its import copies
 * whole courses. This runs the same engine as both — a one-activity backup in
 * import mode (content, no user data) restored at once into the target
 * course — so everything the activity's backup carries comes along: settings,
 * files, questions, items, grading and restrictions (the ones that point to
 * activities of another course are dropped by the restore, as on import).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class copy_module extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the activity to copy', VALUE_REQUIRED),
            'targetcourseid' => new external_value(PARAM_INT, 'Course to copy it into (may be its own course)', VALUE_REQUIRED),
            'sectionnum' => new external_value(
                PARAM_INT,
                'Section number in the target course (created if missing). Activities that are not shown on '
                    . 'the course page (question banks) always go to section 0',
                VALUE_REQUIRED
            ),
            'name' => new external_value(
                PARAM_TEXT,
                'Name of the copy. Empty: the same name in another course, Moodle\'s "(copy)" name in the same course',
                VALUE_DEFAULT,
                ''
            ),
            'async' => new external_value(
                PARAM_BOOL,
                'Run in the background: returns a jobid at once; poll local_mcpconnector_get_job for the new cmid',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Copy the activity.
     *
     * @param int $cmid
     * @param int $targetcourseid
     * @param int $sectionnum
     * @param string $name
     * @param bool $async
     * @return array
     */
    public static function execute(int $cmid, int $targetcourseid, int $sectionnum, string $name = '', bool $async = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'targetcourseid' => $targetcourseid,
            'sectionnum' => $sectionnum,
            'name' => $name,
            'async' => $async,
        ]);

        global $DB;
        [$cm, $target] = self::check((int) $params['cmid'], (int) $params['targetcourseid'], true);
        // As create_module: existing sections are fine, new ones stay within
        // the site's maximum.
        $maxsections = (int) (get_config('moodlecourse', 'maxsections') ?: 52);
        $exists = $DB->record_exists('course_sections', ['course' => $target->id, 'section' => $params['sectionnum']]);
        if ($params['sectionnum'] < 0 || ($params['sectionnum'] > $maxsections && !$exists)) {
            reject::because(
                'error_sectionnumoutofrange',
                (object) ['sectionnum' => $params['sectionnum'], 'max' => $maxsections]
            );
        }

        if ($params['async']) {
            $jobid = jobs::queue('copymodule', [
                'cmid' => (int) $cm->id,
                'targetcourseid' => (int) $target->id,
                'sectionnum' => (int) $params['sectionnum'],
                'name' => (string) $params['name'],
            ]);
            return ['success' => true, 'cmid' => 0, 'courseid' => (int) $target->id, 'name' => '', 'status' => 'queued',
                'jobid' => $jobid];
        }

        return self::run((int) $cm->id, (int) $target->id, (int) $params['sectionnum'], (string) $params['name'])
            + ['status' => 'done', 'jobid' => 0];
    }

    /**
     * Checks the user may copy this activity into that course: the
     * capabilities of core's import (backup from the source course, restore
     * into the target), plus adding activities to the target.
     *
     * @param int $cmid
     * @param int $targetcourseid
     * @param bool $validatecontext Whether to validate the contexts (the web service call; the job runs without a page).
     * @return array{0: \cm_info, 1: \stdClass}
     */
    private static function check(int $cmid, int $targetcourseid, bool $validatecontext): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        [$course, $cm] = get_course_and_cm_from_cmid($cmid);
        $target = $DB->get_record('course', ['id' => $targetcourseid], '*', MUST_EXIST);
        $source = \context_course::instance($course->id);
        $targetcontext = \context_course::instance($target->id);
        if ($validatecontext) {
            self::validate_context(\context_module::instance($cm->id));
            self::validate_context($targetcontext);
        }
        require_capability('moodle/backup:backuptargetimport', $source);
        require_capability('moodle/restore:restoretargetimport', $targetcontext);
        require_capability('moodle/course:manageactivities', $targetcontext);
        if (!course_allowed_module($target, $cm->modname)) {
            require_capability('mod/' . $cm->modname . ':addinstance', $targetcontext);
        }
        if (!plugin_supports('mod', $cm->modname, FEATURE_BACKUP_MOODLE2)) {
            reject::because('error_copynotsupported', $cm->modname);
        }
        return [$cm, $target];
    }

    /**
     * Copies the activity: the work itself, shared by the direct call and the
     * background job (which runs as the same user and checks again).
     *
     * @param int $cmid
     * @param int $targetcourseid
     * @param int $sectionnum
     * @param string $name
     * @return array{success: bool, cmid: int, courseid: int, name: string}
     */
    public static function run(int $cmid, int $targetcourseid, int $sectionnum, string $name): array {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/course/lib.php');

        [$cm, $target] = self::check($cmid, $targetcourseid, false);
        \core_php_time_limit::raise(300);

        $sourcecontext = \context_module::instance($cm->id);
        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $cm->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $basepath = $bc->get_plan()->get_basepath();
        try {
            $bc->execute_plan();
        } finally {
            $bc->destroy();
        }

        $newcmid = 0;
        try {
            $rc = new \restore_controller(
                $backupid,
                $target->id,
                \backup::INTERACTIVE_NO,
                \backup::MODE_IMPORT,
                $USER->id,
                \backup::TARGET_CURRENT_ADDING
            );
            try {
                if (!$rc->execute_precheck()) {
                    $results = $rc->get_precheck_results();
                    if (!empty($results['errors'])) {
                        reject::because('error_copyfailed', implode('; ', $results['errors']));
                    }
                }
                $rc->execute_plan();
                foreach ($rc->get_plan()->get_tasks() as $task) {
                    if ($task instanceof \restore_activity_task && $task->get_old_contextid() == $sourcecontext->id) {
                        $newcmid = (int) $task->get_moduleid();
                        break;
                    }
                }
            } finally {
                $rc->destroy();
            }
        } finally {
            if (empty($CFG->keeptempdirectoriesonbackup)) {
                fulldelete($basepath);
            }
        }
        if (!$newcmid) {
            reject::because('error_copyfailed', 'the restore did not create the activity');
        }

        if (!\local_mcpconnector\local\compat::is_mod_type_visible_on_course($cm->modname)) {
            $sectionnum = 0;
        }
        course_create_sections_if_missing($target, $sectionnum);
        $section = get_fast_modinfo($target)->get_section_info($sectionnum, MUST_EXIST);
        self::move_to_section($target, $newcmid, $section);

        if ($name === '' && (int) $target->id === (int) $cm->course) {
            $name = get_string('duplicatedmodule', 'moodle', $cm->name);
        }
        if ($name !== '') {
            set_coursemodule_name($newcmid, $name);
        }

        $newcm = get_fast_modinfo($target->id)->get_cm($newcmid);
        return [
            'success' => true,
            'cmid' => $newcmid,
            'courseid' => (int) $target->id,
            'name' => (string) $newcm->name,
        ];
    }

    /**
     * Moves an activity to the end of a section.
     *
     * @param \stdClass $course
     * @param int $cmid
     * @param \section_info $section
     */
    private static function move_to_section(\stdClass $course, int $cmid, \section_info $section): void {
        global $DB;
        if ((int) $DB->get_field('course_modules', 'section', ['id' => $cmid]) === (int) $section->id) {
            return;
        }
        if (method_exists(\core_courseformat\local\cmactions::class, 'move_end_section')) {
            // Moodle 5.2+: moveto_module() is deprecated.
            \core_courseformat\formatactions::cm($course->id)->move_end_section($cmid, $section->id);
            return;
        }
        // With modname: moveto_module() reads it from Moodle 5.0.
        $cm = get_coursemodule_from_id('', $cmid, $course->id, false, MUST_EXIST);
        moveto_module($cm, $section);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the activity was copied (async: whether it was queued)'),
            'cmid' => new external_value(PARAM_INT, 'Course module id of the copy; 0 when async'),
            'courseid' => new external_value(PARAM_INT, 'Course of the copy'),
            'name' => new external_value(PARAM_TEXT, 'Name of the copy; empty when async'),
            'status' => new external_value(PARAM_ALPHA, 'done, or queued when async'),
            'jobid' => new external_value(PARAM_INT, 'Async: the job to poll with local_mcpconnector_get_job'),
        ]);
    }
}
