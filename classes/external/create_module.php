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
use local_mcpconnector\local\module_form;
use local_mcpconnector\local\reject;

/**
 * Create an activity module in a course section with sensible defaults.
 *
 * Fills a Moodle core gap: core_courseformat_new_module/create_module require
 * FEATURE_QUICKCREATE, which in practice only mod_subsection declares — so no
 * core webservice can create a forum, assignment, etc. This uses the supported
 * add_moduleinfo() path (the same machinery as the settings form) with the
 * module type's defaults.
 *
 * With settings (or validate_only) the activity is built through its own
 * settings form instead (local\module_form): the site's defaults for that
 * module, any field of the form, and the module's own validation.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_module extends external_api {
    /**
     * Extra defaults some module types need beyond the common fields. Extend as
     * real usage surfaces modules whose *_add_instance expects more.
     */
    private const MODULE_DEFAULTS = [
        // The whole-forum grade (grade_forum) is read unconditionally by
        // forum_grade_item_update(); 0 = not graded.
        'forum' => [
            'type' => 'general',
            'forcesubscribe' => 0,
            'assessed' => 0,
            'scale' => 0,
            'grade_forum' => 0,
        ],
        // These are read unconditionally by page_add_instance (mod/page/lib.php).
        // Display 0 = RESOURCELIB_DISPLAY_AUTO; contentformat 1 = HTML.
        'page' => [
            'content' => '',
            'contentformat' => 1,
            'display' => 0,
            'printintro' => 0,
            'printlastmodified' => 1,
        ],
        // Read by url_add_instance: display unconditionally, and the popup sizes
        // only when display is popup (mod/url/lib.php). The externalurl arrives
        // via the dedicated parameter; display 0 = RESOURCELIB_DISPLAY_AUTO.
        'url' => [
            'externalurl' => '',
            'display' => 0,
            'printintro' => 0,
            'popupwidth' => 620,
            'popupheight' => 450,
        ],
        // Most quiz fields are read unconditionally by quiz_add_instance and
        // quiz_process_options — full canonical map (create_quiz is the rich API).
        'quiz' => create_quiz::QUIZ_DEFAULTS,
        // These are read unconditionally by assign::add_instance (mod/assign
        // generator map), which also DISABLES every submission/feedback plugin
        // without an _enabled field, so file submissions are enabled by default
        // here (update_assign is the rich API).
        'assign' => [
            'alwaysshowdescription' => 1,
            'submissiondrafts' => 0,
            'requiresubmissionstatement' => 0,
            'sendnotifications' => 0,
            'sendstudentnotifications' => 1,
            'sendlatenotifications' => 0,
            'duedate' => 0,
            'allowsubmissionsfromdate' => 0,
            'grade' => 100,
            'cutoffdate' => 0,
            'gradingduedate' => 0,
            'teamsubmission' => 0,
            'requireallteammemberssubmit' => 0,
            'teamsubmissiongroupingid' => 0,
            'blindmarking' => 0,
            'attemptreopenmethod' => 'none',
            'maxattempts' => -1,
            'markingworkflow' => 0,
            'markingallocation' => 0,
            'markinganonymous' => 0,
            'timelimit' => 0,
            'submissionattachments' => 0,
            'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 20,
            'assignsubmission_file_maxsizebytes' => 0,
            'assignsubmission_file_filetypes' => '',
            'assignfeedback_comments_enabled' => 1,
            'assignfeedback_comments_commentinline' => 0,
        ],
    ];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_REQUIRED),
            'modname' => new external_value(PARAM_PLUGIN, "Module type (e.g. 'forum', 'assign')", VALUE_REQUIRED),
            'sectionnum' => new external_value(PARAM_INT, 'Section NUMBER (0 = General)', VALUE_REQUIRED),
            'name' => new external_value(PARAM_TEXT, 'Activity name', VALUE_REQUIRED),
            'intro' => new external_value(PARAM_RAW, 'Description (HTML)', VALUE_DEFAULT, ''),
            'visible' => new external_value(PARAM_INT, 'Visibility: 1 visible, 0 hidden', VALUE_DEFAULT, 1),
            'content' => new external_value(
                PARAM_RAW,
                "Main body (HTML) for content-based modules like 'page' (the intro is only the description)",
                VALUE_DEFAULT,
                null
            ),
            'externalurl' => new external_value(
                PARAM_RAW,
                "URL-module only: the external http(s) address the resource opens",
                VALUE_DEFAULT,
                null
            ),
            'display' => new external_value(
                PARAM_INT,
                'URL-module only: display mode (0 auto, 1 embed, 3 new window, 5 open, 6 popup)',
                VALUE_DEFAULT,
                null
            ),
            'settings' => module_form::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the activity\'s own settings form'),
        ]);
    }

    /**
     * Create the module.
     *
     * @param int $courseid
     * @param string $modname
     * @param int $sectionnum
     * @param string $name
     * @param string $intro
     * @param int $visible
     * @param string|null $content
     * @param string|null $externalurl
     * @param int|null $display
     * @param string|null $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(
        int $courseid,
        string $modname,
        int $sectionnum,
        string $name,
        string $intro = '',
        int $visible = 1,
        ?string $content = null,
        ?string $externalurl = null,
        ?int $display = null,
        ?string $settings = null,
        bool $validateonly = false
    ): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/filelib.php');

        [
            'courseid' => $courseid,
            'modname' => $modname,
            'sectionnum' => $sectionnum,
            'name' => $name,
            'intro' => $intro,
            'visible' => $visible,
            'content' => $content,
            'externalurl' => $externalurl,
            'display' => $display,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'modname' => $modname,
            'sectionnum' => $sectionnum,
            'name' => $name,
            'intro' => $intro,
            'visible' => $visible,
            'content' => $content,
            'externalurl' => $externalurl,
            'display' => $display,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ]);

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        $coursecontext = \context_course::instance($course->id);

        self::validate_context($coursecontext);
        self::require_can_add($course, $modname, $sectionnum);

        if (($externalurl !== null || $display !== null) && $modname !== 'url') {
            reject::because('error_urlonlyparams', $modname);
        }
        if ($content !== null && $modname !== 'page') {
            reject::because('error_contentpageonly', $modname);
        }

        if ($modname === 'lti' && !array_key_exists('typeid', module_form::decode_settings($settings))) {
            // Moodle no longer creates manually configured tools: an External
            // tool activity comes from a preconfigured tool.
            reject::because('error_ltineedstool');
        }

        if ($settings !== null || $validateonly) {
            $values = module_form::decode_settings($settings);
            $legacy = ['name' => $name, 'visible' => $visible];
            if ($intro !== '' && !array_key_exists('introeditor', $values)) {
                $legacy['intro'] = $intro;
            }
            if ($content !== null) {
                $legacy['page'] = $content;
            }
            if ($externalurl !== null) {
                $legacy['externalurl'] = $externalurl;
            }
            if ($display !== null) {
                $legacy['display'] = $display;
            }
            $result = module_form::for_new($course, $modname, $sectionnum)->apply($values + $legacy, $validateonly);
            return [
                'cmid' => $result['cmid'],
                'instanceid' => $result['instanceid'],
                'changes' => $result['changes'],
                'warnings' => $result['warnings'],
            ];
        }
        if ($modname === 'url') {
            // A url resource without a destination is useless — require it.
            $externalurl = trim((string) $externalurl);
            if (
                $externalurl === '' || !preg_match('~^https?://~i', $externalurl)
                    || clean_param($externalurl, PARAM_URL) !== $externalurl
            ) {
                reject::because('error_externalurlinvalid');
            }
        }

        $extra = $content !== null ? ['content' => $content, 'contentformat' => FORMAT_HTML] : [];
        if ($modname === 'url') {
            $extra['externalurl'] = $externalurl;
            if ($display !== null) {
                $extra['display'] = $display;
            }
        }
        $created = self::add($course, $modname, $sectionnum, $name, $intro, $visible, $extra);

        return [
            'cmid' => (int) $created->coursemodule,
            'instanceid' => (int) $created->instance,
            'changes' => [],
            'warnings' => [],
        ];
    }

    /**
     * Permission and sanity checks every creator runs BEFORE doing any work
     * (downloads, parsing): the ones core runs before the "add an activity"
     * form — manageactivities, mod/X:addinstance and the module being enabled
     * (course_allowed_module) — plus a bound on the section number: a missing
     * section is created together with every section before it
     * (course_create_sections_if_missing), so an absurd number would create
     * thousands of sections.
     *
     * @param \stdClass $course
     * @param string $modname
     * @param int $sectionnum
     */
    public static function require_can_add(\stdClass $course, string $modname, int $sectionnum): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/course/lib.php');

        $coursecontext = \context_course::instance($course->id);
        require_capability('moodle/course:manageactivities', $coursecontext);

        $module = $DB->get_record('modules', ['name' => $modname], 'id, visible');
        if (!$module) {
            reject::because('error_unknownmodule', $modname);
        }
        // Disabled site-wide: modules.visible is what "Manage activities"
        // (plugininfo\mod::enable_plugin) toggles, on every supported release.
        if (empty($module->visible)) {
            reject::because('error_moduledisabled', $modname);
        }
        if (!course_allowed_module($course, $modname)) {
            // No mod/X:addinstance in this course: the standard capability error.
            require_capability('mod/' . $modname . ':addinstance', $coursecontext);
        }

        // Existing sections are always fine (delegated sections such as
        // subsections may legitimately sit above the limit); new ones must
        // stay within the site's maximum number of sections.
        $maxsections = (int) (get_config('moodlecourse', 'maxsections') ?: 52);
        $exists = $DB->record_exists('course_sections', ['course' => $course->id, 'section' => $sectionnum]);
        if ($sectionnum < 0 || ($sectionnum > $maxsections && !$exists)) {
            reject::because(
                'error_sectionnumoutofrange',
                (object) ['sectionnum' => $sectionnum, 'max' => $maxsections]
            );
        }
    }

    /**
     * Shared creation helper (also used by create_scorm).
     *
     * @param \stdClass $course
     * @param string $modname
     * @param int $sectionnum
     * @param string $name
     * @param string $intro
     * @param int $visible
     * @param array $extra Module-specific fields merged over the defaults.
     * @return \stdClass The moduleinfo returned by add_moduleinfo (with coursemodule/instance).
     */
    public static function add(
        \stdClass $course,
        string $modname,
        int $sectionnum,
        string $name,
        string $intro,
        int $visible,
        array $extra = []
    ): \stdClass {
        global $CFG, $PAGE;

        require_once($CFG->dirroot . '/course/modlib.php');

        self::require_can_add($course, $modname, $sectionnum);
        // Core's own pre-add check (course/modlib.php): capabilities, module
        // enabled, and the target section created if it is missing.
        [$module] = can_add_moduleinfo($course, $modname, $sectionnum);

        $coursecontext = \context_course::instance($course->id);
        $PAGE->set_context($coursecontext);

        $moduleinfo = new \stdClass();
        $moduleinfo->modulename = $modname;
        $moduleinfo->module = $module->id;
        $moduleinfo->course = $course->id;
        $moduleinfo->section = $sectionnum;
        $moduleinfo->name = $name;
        $moduleinfo->visible = $visible ? 1 : 0;
        $moduleinfo->visibleoncoursepage = 1;
        $moduleinfo->cmidnumber = '';
        if (plugin_supports('mod', $modname, FEATURE_MOD_INTRO, true)) {
            $moduleinfo->introeditor = [
                'text' => $intro,
                'format' => FORMAT_HTML,
                'itemid' => file_get_unused_draft_itemid(),
            ];
        }
        foreach ((self::MODULE_DEFAULTS[$modname] ?? []) as $field => $value) {
            $moduleinfo->$field = $value;
        }
        foreach ($extra as $field => $value) {
            $moduleinfo->$field = $value;
        }

        return add_moduleinfo($moduleinfo, $course, null);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'New course module id (0 with validate_only)'),
            'instanceid' => new external_value(PARAM_INT, 'New module instance id (0 with validate_only)'),
        ] + module_form::result_returns());
    }
}
