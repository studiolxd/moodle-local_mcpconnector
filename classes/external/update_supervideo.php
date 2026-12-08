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
use local_mcpconnector\local\supervideo_media;

/**
 * Replace the video and/or the caption tracks of an existing Super Video
 * activity, or change its settings, keeping its cmid, views and completions.
 *
 * Same path as the settings form: get_moduleinfo_data() + the plugin's own
 * caption_fields::prepare() (every existing track comes in the form, as
 * mod_supervideo requires) + update_moduleinfo(), so
 * supervideo_update_instance(), supervideo_set_mainfile() and the caption
 * manager do the saving. The views table (supervideo_view) is never touched.
 *
 * Completion: the activity's tracking mode (course_modules.completion) is
 * only unlocked when it has to change — a completionpercent above 0 on an
 * activity without automatic completion — because unlocking makes
 * update_moduleinfo() reset and recalculate every user's completion state.
 * Changing only completionpercent updates the instance; completions already
 * recorded are not recalculated (both cases are reported in warnings).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_supervideo extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the Super Video activity', VALUE_REQUIRED),
            'name' => new external_value(PARAM_TEXT, 'New activity name', VALUE_DEFAULT, null),
            'intro' => new external_value(PARAM_RAW, 'New description (HTML)', VALUE_DEFAULT, null),
            'visible' => new external_value(PARAM_INT, 'Visibility: 1 visible, 0 hidden', VALUE_DEFAULT, null),
            'videourl' => new external_value(
                PARAM_URL,
                'HTTPS URL of a replacement video (MP4, M4V or WebM, up to 512 MiB). An activity that '
                . 'played from another source (YouTube, link…) becomes an uploaded video. Omit to keep the video.',
                VALUE_DEFAULT,
                null
            ),
            'videofilename' => new external_value(
                PARAM_FILE,
                'Name to store the replacement video under. Default: the URL\'s file name.',
                VALUE_DEFAULT,
                null
            ),
            'captionsmode' => new external_value(
                PARAM_ALPHA,
                "'keep' (default): existing tracks stay and the given ones are added after them; a new "
                . "default track takes the default mark from the existing ones. 'replace': existing tracks "
                . "are deleted and only the given ones remain (none given = no tracks).",
                VALUE_DEFAULT,
                'keep'
            ),
            'captions' => create_supervideo::captions_parameter(),
        ] + create_supervideo::settings_parameters());
    }

    /**
     * Update the activity.
     *
     * @param int $cmid
     * @param string|null $name
     * @param string|null $intro
     * @param int|null $visible
     * @param string|null $videourl
     * @param string|null $videofilename
     * @param string $captionsmode
     * @param array $captions
     * @param int|null $transcriptenabled
     * @param int|null $transcriptdownload
     * @param int|null $completionpercent
     * @param int|null $gradeapproval
     * @param int|null $showcontrols
     * @param int|null $autoplay
     * @param string|null $playersize
     * @return array
     */
    public static function execute(
        int $cmid,
        ?string $name = null,
        ?string $intro = null,
        ?int $visible = null,
        ?string $videourl = null,
        ?string $videofilename = null,
        string $captionsmode = 'keep',
        array $captions = [],
        ?int $transcriptenabled = null,
        ?int $transcriptdownload = null,
        ?int $completionpercent = null,
        ?int $gradeapproval = null,
        ?int $showcontrols = null,
        ?int $autoplay = null,
        ?string $playersize = null
    ): array {
        global $CFG, $DB, $PAGE;

        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/filelib.php');
        require_once($CFG->libdir . '/completionlib.php');

        $args = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'name' => $name,
            'intro' => $intro,
            'visible' => $visible,
            'videourl' => $videourl,
            'videofilename' => $videofilename,
            'captionsmode' => $captionsmode,
            'captions' => $captions,
            'transcriptenabled' => $transcriptenabled,
            'transcriptdownload' => $transcriptdownload,
            'completionpercent' => $completionpercent,
            'grade_approval' => $gradeapproval,
            'showcontrols' => $showcontrols,
            'autoplay' => $autoplay,
            'playersize' => $playersize,
        ]);
        $captions = array_values($args['captions']);
        $mode = $args['captionsmode'];

        $cm = get_coursemodule_from_id('supervideo', $args['cmid'], 0, false, MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        $modcontext = \context_module::instance($cm->id);

        self::validate_context($modcontext);
        require_capability('moodle/course:manageactivities', $modcontext);
        supervideo_media::require_version();

        if (!in_array($mode, ['keep', 'replace'], true)) {
            reject::because('error_settingnotallowed', (object) [
                'name' => 'captionsmode',
                'allowed' => 'keep, replace',
                'value' => $mode,
            ]);
        }
        $settingkeys = array_keys(create_supervideo::settings_parameters());
        $touches = $args['videourl'] !== null || $captions || $mode === 'replace'
            || ($args['name'] !== null && $args['name'] !== '') || $args['intro'] !== null || $args['visible'] !== null;
        foreach ($settingkeys as $key) {
            $touches = $touches || $args[$key] !== null;
        }
        if (!$touches) {
            reject::because('error_supervideonothingtoupdate');
        }

        // Everything that can be checked without downloading, first.
        $instance = $DB->get_record('supervideo', ['id' => $cm->instance], '*', MUST_EXIST);
        $existing = \mod_supervideo\caption\repository::all((int) $instance->id);
        $kept = $mode === 'keep' ? count($existing) : 0;
        if ($args['videourl'] !== null && !\mod_supervideo\caption\validator::url($args['videourl'])) {
            reject::because('error_httpsurlrequired', 'videourl');
        }
        supervideo_media::validate_captions($captions, $kept);
        create_supervideo::validate_settings($args, $course);

        $origem = $args['videourl'] !== null ? 'upload' : (string) $instance->origem;
        $captionsupported = in_array($origem, ['upload', 'link'], true);
        $touchescaptions = $captions || $mode === 'replace' || $args['transcriptenabled'] !== null
            || $args['transcriptdownload'] !== null;
        if ($touchescaptions && !$captionsupported) {
            reject::because('error_captionsneedupload', $origem);
        }
        $trackcount = $kept + count($captions);
        if ($args['transcriptenabled'] && $trackcount === 0) {
            reject::because('error_transcriptneedscaptions');
        }
        if ($args['visible'] !== null && (int) (bool) $args['visible'] !== (int) $cm->visible) {
            require_capability('moodle/course:activityvisibility', $modcontext);
        }

        // Downloads (each validated) into draft areas, BEFORE touching the
        // activity: a rejected file leaves it as it was.
        $videodraft = null;
        $videoname = null;
        if ($args['videourl'] !== null) {
            [$videodraft, $videoname] = supervideo_media::fetch_video($args['videourl'], $args['videofilename']);
        }
        $drafts = [];
        foreach ($captions as $caption) {
            $drafts[] = supervideo_media::fetch_caption($caption);
        }

        // Load exactly as the settings form would; only what is passed changes.
        $PAGE->set_context($modcontext);
        [$cm, , , $data] = get_moduleinfo_data($cm, $course);

        // Super Video always has a grade item, so gradepass is always there,
        // prefilled LOCALE-FORMATTED ('0,00' in es): undo it like the form does.
        if (isset($data->gradepass)) {
            $data->gradepass = unformat_float($data->gradepass);
        }
        if ($args['name'] !== null && $args['name'] !== '') {
            $data->name = $args['name'];
        }
        if ($args['intro'] !== null && isset($data->introeditor) && is_array($data->introeditor)) {
            $data->introeditor['text'] = $args['intro'];
        }
        if ($args['visible'] !== null) {
            $data->visible = $args['visible'] ? 1 : 0;
        }
        foreach (['grade_approval', 'showcontrols', 'autoplay'] as $key) {
            if ($args[$key] !== null) {
                $data->$key = $args[$key] ? 1 : 0;
            }
        }
        if ($args['playersize'] !== null) {
            $data->playersize = $args['playersize'];
        }
        // Without a new video, videofile stays unset: supervideo_set_mainfile()
        // then leaves the current file alone.
        unset($data->videofile);
        if ($videodraft !== null) {
            $data->origem = 'upload';
            $data->videourl = 'file';
            // File_save_draft_area_files() makes the area match the draft:
            // the previous video goes, the new one stays.
            $data->videofile = $videodraft;
        }

        // Caption form: ALWAYS complete (every existing track, with a draft
        // holding its .vtt), or the plugin rejects it as truncated.
        $form = [];
        \mod_supervideo\form\caption_fields::prepare($form, (int) $instance->id, $modcontext->id, []);
        foreach ($form as $field => $values) {
            $data->$field = $values;
        }
        $data->captionform = 1;
        $count = count($existing);
        $newdefault = false;
        foreach ($captions as $caption) {
            $newdefault = $newdefault || !empty($caption['isdefault']);
        }
        $data->captiondelete = [];
        for ($i = 0; $i < $count; $i++) {
            $data->captiondelete[$i] = $mode === 'replace' ? 1 : 0;
            if ($newdefault) {
                // One default only: a new default track takes the mark.
                $data->captiondefault[$i] = 0;
            }
        }
        $order = 0;
        if ($mode === 'keep') {
            foreach ($existing as $row) {
                $order = max($order, (int) $row->sortorder + 1);
            }
        }
        create_supervideo::add_caption_rows($data, $captions, $drafts, $count, $order);

        $warnings = [];
        if ($args['transcriptenabled'] !== null) {
            $data->transcriptenabled = $args['transcriptenabled'] ? 1 : 0;
        } else if (!empty($data->transcriptenabled) && $trackcount === 0) {
            $data->transcriptenabled = 0;
            $warnings[] = get_string('warning_supervideotranscriptoff', 'local_mcpconnector');
        }
        if ($args['transcriptdownload'] !== null) {
            $data->transcriptdownload = $args['transcriptdownload'] ? 1 : 0;
        }

        // Completion: see the class comment.
        if ($args['completionpercent'] !== null) {
            $data->completionpercent = $args['completionpercent'];
            if ($args['completionpercent'] > 0 && (int) $cm->completion !== COMPLETION_TRACKING_AUTOMATIC) {
                $data->completionunlocked = 1;
                $data->completion = COMPLETION_TRACKING_AUTOMATIC;
                $warnings[] = get_string('warning_supervideocompletionreset', 'local_mcpconnector');
            } else if ((int) $instance->completionpercent !== $args['completionpercent']) {
                $warnings[] = get_string('warning_supervideocompletionkept', 'local_mcpconnector');
            }
        }

        // The plugin's own caption validation, before saving anything.
        create_supervideo::inspect_captions($data, (int) $instance->id);

        update_moduleinfo($cm, $data, $course, null);

        $result = supervideo_media::describe($cm);
        $videofiles = count(supervideo_media::content_files($modcontext->id));
        if ($videodraft !== null) {
            $warnings[] = get_string('warning_supervideoviews', 'local_mcpconnector');
            if ($videoname !== ($args['videofilename'] ?? $videoname)) {
                $warnings[] = get_string('warning_supervideofilename', 'local_mcpconnector', $videoname);
            }
        }
        if ($result['origem'] === 'upload' && $videofiles !== 1) {
            $warnings[] = get_string('warning_supervideovideofiles', 'local_mcpconnector', $videofiles);
        }

        return $result + [
            'replaced' => [
                'video' => $videodraft !== null,
                'captions' => $mode === 'replace' ? $count : 0,
            ],
            'captionsadded' => count($captions),
            'warnings' => $warnings,
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(create_supervideo::result_fields() + [
            'replaced' => new external_single_structure([
                'video' => new external_value(PARAM_BOOL, 'Whether the video file was replaced'),
                'captions' => new external_value(PARAM_INT, 'Existing caption tracks deleted (captionsmode=replace)'),
            ]),
            'captionsadded' => new external_value(PARAM_INT, 'Caption tracks added by this call'),
        ]);
    }
}
