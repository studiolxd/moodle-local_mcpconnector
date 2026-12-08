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
use local_mcpconnector\local\supervideo_media;

/**
 * Create a Super Video (mod_supervideo) activity from an uploaded video, with
 * WebVTT caption tracks, transcript and completion by percentage watched.
 *
 * Neither core nor mod_supervideo can do it through the API: create_module
 * only sets the common fields, and the only upload path would be the file
 * travelling base64-encoded inside the call. Here the caller passes HTTPS
 * URLs (normally fileUrl values from the transfer bucket) and the Moodle
 * server downloads them (url_file: SSRF guard, size cap). The activity is
 * then built exactly as the settings form submits it and goes through
 * add_moduleinfo(), so supervideo_add_instance(), supervideo_set_mainfile()
 * and the plugin's own caption manager do the saving; this never writes to
 * Super Video's tables or file areas. Requires mod_supervideo 3.4.2
 * (2026112500), the first version with caption tracks.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class create_supervideo extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_REQUIRED),
            'sectionnum' => new external_value(PARAM_INT, 'Section NUMBER (0 = General)', VALUE_REQUIRED),
            'name' => new external_value(PARAM_TEXT, 'Activity name', VALUE_REQUIRED),
            'videourl' => new external_value(
                PARAM_URL,
                'HTTPS URL of the video (MP4, M4V or WebM, up to 512 MiB). The Moodle server downloads it.',
                VALUE_REQUIRED
            ),
            'videofilename' => new external_value(
                PARAM_FILE,
                'Name to store the video under (e.g. tables-1.mp4). Default: the URL\'s file name; '
                . 'video.mp4 if that does not end in .mp4, .m4v or .webm.',
                VALUE_DEFAULT,
                null
            ),
            'intro' => new external_value(PARAM_RAW, 'Description (HTML)', VALUE_DEFAULT, ''),
            'visible' => new external_value(PARAM_INT, 'Visibility: 1 visible, 0 hidden', VALUE_DEFAULT, 1),
            'captions' => self::captions_parameter(),
            'idnumber' => new external_value(
                PARAM_RAW,
                'ID number (gradebook/reporting identifier), unique in the course. Default: none.',
                VALUE_DEFAULT,
                ''
            ),
        ] + self::settings_parameters());
    }

    /**
     * The captions parameter, shared with update_supervideo.
     *
     * @return external_multiple_structure
     */
    public static function captions_parameter(): external_multiple_structure {
        return new external_multiple_structure(
            new external_single_structure([
                'url' => new external_value(
                    PARAM_URL,
                    'HTTPS URL of the WebVTT (.vtt) file, up to 5 MiB. The Moodle server downloads it.',
                    VALUE_REQUIRED
                ),
                'label' => new external_value(
                    PARAM_TEXT,
                    'Track label shown in the player (max 255), e.g. "Español"',
                    VALUE_REQUIRED
                ),
                'language' => new external_value(PARAM_TEXT, 'BCP 47 language tag, e.g. es, en, pt-BR', VALUE_REQUIRED),
                'kind' => new external_value(
                    PARAM_ALPHA,
                    "'subtitles' (default) or 'captions' (closed captions)",
                    VALUE_DEFAULT,
                    'subtitles'
                ),
                'isdefault' => new external_value(
                    PARAM_INT,
                    'Shown by default: 1 yes, 0 no. At most one default track.',
                    VALUE_DEFAULT,
                    0
                ),
                'filename' => new external_value(
                    PARAM_FILE,
                    'Name to store the track under (e.g. tables-1.es.vtt). Default: the URL\'s file name; '
                    . 'captions.vtt if that does not end in .vtt.',
                    VALUE_DEFAULT,
                    null
                ),
            ]),
            'Caption tracks (max 20 per activity)',
            VALUE_DEFAULT,
            []
        );
    }

    /**
     * Super Video settings shared by create_supervideo and update_supervideo,
     * all optional. In create, an omitted setting takes the default described;
     * in update it keeps its current value.
     *
     * @return array
     */
    public static function settings_parameters(): array {
        return [
            'transcriptenabled' => new external_value(
                PARAM_INT,
                'Interactive transcript (built from the caption tracks): 1 on, 0 off. Needs at least one track. '
                . 'Default on create: 1 if there are captions, else 0.',
                VALUE_DEFAULT,
                null
            ),
            'transcriptdownload' => new external_value(
                PARAM_INT,
                'Allow downloading the transcript: 1 yes, 0 no (only with the transcript on). Default on create: 0.',
                VALUE_DEFAULT,
                null
            ),
            'completionpercent' => new external_value(
                PARAM_INT,
                'Completion rule: percentage of the video watched (1-100); 0 = no rule. Above 0 the activity '
                . 'uses automatic completion (the course must have completion enabled). Default on create: 0.',
                VALUE_DEFAULT,
                null
            ),
            'grade_approval' => new external_value(
                PARAM_INT,
                'Grade = percentage watched: 1 yes, 0 no. Default on create: 0.',
                VALUE_DEFAULT,
                null
            ),
            'showcontrols' => new external_value(
                PARAM_INT,
                'Show player controls: 1 yes, 0 no. Default on create: the site\'s Super Video default.',
                VALUE_DEFAULT,
                null
            ),
            'autoplay' => new external_value(
                PARAM_INT,
                'Autoplay: 1 yes, 0 no. Default on create: the site\'s Super Video default.',
                VALUE_DEFAULT,
                null
            ),
            'playersize' => new external_value(
                PARAM_ALPHANUMEXT,
                "Player aspect: '16x9', '4x3' or 'pdf'. Default on create: the form's default.",
                VALUE_DEFAULT,
                null
            ),
        ];
    }

    /** Player sizes the settings form offers. */
    public const PLAYER_SIZES = ['16x9', '4x3', 'pdf'];

    /**
     * Range checks of the shared settings (fail before anything is downloaded).
     *
     * @param array $args Validated parameters.
     * @param \stdClass $course
     */
    public static function validate_settings(array $args, \stdClass $course): void {
        $percent = $args['completionpercent'];
        if ($percent !== null && ($percent < 0 || $percent > 100)) {
            reject::because('error_completionpercentrange', $percent);
        }
        if ($percent !== null && $percent > 0 && empty($course->enablecompletion)) {
            reject::because('error_coursecompletiondisabled');
        }
        if ($args['playersize'] !== null && !in_array($args['playersize'], self::PLAYER_SIZES, true)) {
            reject::because('error_settingnotallowed', (object) [
                'name' => 'playersize',
                'allowed' => implode(', ', self::PLAYER_SIZES),
                'value' => $args['playersize'],
            ]);
        }
    }

    /**
     * The site's default for showcontrols/autoplay: 0/1 are form defaults,
     * 2 and 3 force off/on (the player applies the forced value anyway).
     *
     * @param mixed $configvalue get_config('supervideo', ...)
     * @return int
     */
    private static function site_flag($configvalue): int {
        $value = (int) $configvalue;
        if ($value === 3) {
            return 1;
        }
        return $value === 1 ? 1 : 0;
    }

    /**
     * Fills the caption*[] arrays of the form for new tracks, from index $start.
     *
     * @param \stdClass $data Moduleinfo being built.
     * @param array $captions Captions parameter.
     * @param int[] $drafts Draft item id of each track.
     * @param int $start First free row of the form.
     * @param int $order First sort order to use.
     */
    public static function add_caption_rows(\stdClass $data, array $captions, array $drafts, int $start, int $order): void {
        $fields = ['captionid', 'captionsource', 'captiondraft', 'captionurl', 'captionlabel', 'captionlanguage',
            'captionkind', 'captiondefault', 'captionorder', 'captiondelete'];
        foreach ($fields as $field) {
            if (!isset($data->$field) || !is_array($data->$field)) {
                $data->$field = [];
            }
        }
        foreach (array_values($captions) as $j => $caption) {
            $i = $start + $j;
            $data->captionid[$i] = 0;
            $data->captionsource[$i] = 'file';
            $data->captiondraft[$i] = $drafts[$j];
            $data->captionurl[$i] = '';
            $data->captionlabel[$i] = trim($caption['label']);
            $data->captionlanguage[$i] = trim($caption['language']);
            $data->captionkind[$i] = $caption['kind'];
            $data->captiondefault[$i] = empty($caption['isdefault']) ? 0 : 1;
            $data->captionorder[$i] = $order + $j;
            $data->captiondelete[$i] = 0;
        }
        $data->captioncount = $start + count($captions);
    }

    /**
     * Runs mod_supervideo's own caption validation on the form data and turns
     * its errors into one rejection naming each track.
     *
     * @param \stdClass $data Moduleinfo.
     * @param int $instanceid Existing instance, 0 when creating.
     */
    public static function inspect_captions(\stdClass $data, int $instanceid): void {
        [, $errors] = \mod_supervideo\caption\manager::inspect((array) $data, $instanceid);
        if (!$errors) {
            return;
        }
        $labels = [];
        $reasons = [];
        foreach ($errors as $field => $message) {
            $label = '';
            if (preg_match('/\[(\d+)\]$/', $field, $m)) {
                $label = trim((string) ($data->captionlabel[(int) $m[1]] ?? ''));
            }
            if ($label !== '') {
                $labels[$label] = $label;
            }
            $reasons[] = ($label !== '' ? "{$label}: " : '') . $message;
        }
        reject::because('error_captioninvalid', (object) [
            'label' => $labels ? implode(', ', $labels) : '-',
            'reason' => implode('; ', array_unique($reasons)),
        ]);
    }

    /**
     * Create the Super Video activity.
     *
     * @param int $courseid
     * @param int $sectionnum
     * @param string $name
     * @param string $videourl
     * @param string|null $videofilename
     * @param string $intro
     * @param int $visible
     * @param array $captions
     * @param string $idnumber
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
        int $courseid,
        int $sectionnum,
        string $name,
        string $videourl,
        ?string $videofilename = null,
        string $intro = '',
        int $visible = 1,
        array $captions = [],
        string $idnumber = '',
        ?int $transcriptenabled = null,
        ?int $transcriptdownload = null,
        ?int $completionpercent = null,
        ?int $gradeapproval = null,
        ?int $showcontrols = null,
        ?int $autoplay = null,
        ?string $playersize = null
    ): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/filelib.php');
        require_once($CFG->libdir . '/gradelib.php');

        $args = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'sectionnum' => $sectionnum,
            'name' => $name,
            'videourl' => $videourl,
            'videofilename' => $videofilename,
            'intro' => $intro,
            'visible' => $visible,
            'captions' => $captions,
            'idnumber' => $idnumber,
            'transcriptenabled' => $transcriptenabled,
            'transcriptdownload' => $transcriptdownload,
            'completionpercent' => $completionpercent,
            'grade_approval' => $gradeapproval,
            'showcontrols' => $showcontrols,
            'autoplay' => $autoplay,
            'playersize' => $playersize,
        ]);
        $captions = array_values($args['captions']);
        $idnumber = trim((string) $args['idnumber']);

        $course = $DB->get_record('course', ['id' => $args['courseid']], '*', MUST_EXIST);
        $coursecontext = \context_course::instance($course->id);

        self::validate_context($coursecontext);
        create_module::require_can_add($course, 'supervideo', $args['sectionnum']);
        supervideo_media::require_version();

        // Everything that can be checked without downloading, first.
        if (!\mod_supervideo\caption\validator::url($args['videourl'])) {
            reject::because('error_httpsurlrequired', 'videourl');
        }
        supervideo_media::validate_captions($captions);
        self::validate_settings($args, $course);
        $transcript = $args['transcriptenabled'] ?? ($captions ? 1 : 0);
        if ($transcript && !$captions) {
            reject::because('error_transcriptneedscaptions');
        }
        if ($idnumber !== '' && !grade_verify_idnumber($idnumber, $course->id)) {
            reject::because('error_idnumbertaken', (object) ['idnumber' => $idnumber, 'courseid' => $course->id]);
        }

        // Downloads (each validated) into draft areas.
        [$videodraft, $videoname] = supervideo_media::fetch_video($args['videourl'], $args['videofilename']);
        $drafts = [];
        foreach ($captions as $caption) {
            $drafts[] = supervideo_media::fetch_caption($caption);
        }

        // The moduleinfo the settings form would submit.
        $cfg = get_config('supervideo');
        $percent = (int) ($args['completionpercent'] ?? 0);
        $data = (object) [
            'origem' => 'upload',
            'videourl' => 'file',
            'videofile' => $videodraft,
            // Read without isset() by supervideo_add_instance / the player.
            'ottflix_ia' => '',
            'markers' => '',
            'playersize' => $args['playersize'] ?? 1,
            'showcontrols' => $args['showcontrols'] ?? self::site_flag($cfg->showcontrols ?? 1),
            'autoplay' => $args['autoplay'] ?? self::site_flag($cfg->autoplay ?? 0),
            'grade_approval' => empty($args['grade_approval']) ? 0 : 1,
            'completionpercent' => $percent,
            'captionform' => 1,
            'transcriptenabled' => $transcript ? 1 : 0,
            'transcriptdownload' => empty($args['transcriptdownload']) ? 0 : 1,
            'cmidnumber' => $idnumber,
        ];
        $data->showcontrols = empty($data->showcontrols) ? 0 : 1;
        $data->autoplay = empty($data->autoplay) ? 0 : 1;
        if ($percent > 0) {
            $data->completion = COMPLETION_TRACKING_AUTOMATIC;
            $data->completionview = COMPLETION_VIEW_NOT_REQUIRED;
        }
        self::add_caption_rows($data, $captions, $drafts, 0, 0);

        // The plugin's own validation of the tracks, before anything is created.
        self::inspect_captions($data, 0);

        // Add_moduleinfo runs in a transaction: if supervideo_add_instance or
        // the caption manager throws, nothing is left behind.
        $created = create_module::add(
            $course,
            'supervideo',
            $args['sectionnum'],
            $args['name'],
            $args['intro'],
            $args['visible'],
            (array) $data
        );
        $cm = (object) ['id' => (int) $created->coursemodule, 'instance' => (int) $created->instance];

        // Check the result; an activity that did not come out as asked is
        // deleted rather than left half-done.
        $result = supervideo_media::describe($cm);
        $problems = [];
        if ($result['videofile']['filename'] === '') {
            $problems[] = 'video file missing';
        }
        if (count($result['captions']) !== count($captions)) {
            $problems[] = 'expected ' . count($captions) . ' caption tracks, found ' . count($result['captions']);
        }
        if ($result['transcriptenabled'] !== (int) $data->transcriptenabled) {
            $problems[] = 'transcriptenabled not saved';
        }
        if ($result['completionpercent'] !== $percent) {
            $problems[] = 'completionpercent not saved';
        }
        if ($problems) {
            if (method_exists('\\core_courseformat\\local\\cmactions', 'delete')) {
                // Moodle 5.2+: course_delete_module() is deprecated in favour of this.
                \core_courseformat\formatactions::cm($course->id)->delete($cm->id);
            } else {
                course_delete_module($cm->id);
            }
            reject::because('error_supervideonotcreated', implode('; ', $problems));
        }

        $warnings = [];
        if ($videoname !== ($args['videofilename'] ?? $videoname)) {
            $warnings[] = get_string('warning_supervideofilename', 'local_mcpconnector', $videoname);
        }
        return $result + ['warnings' => $warnings];
    }

    /**
     * Activity state as create_supervideo and update_supervideo return it.
     *
     * @return array
     */
    public static function result_fields(): array {
        return [
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'instanceid' => new external_value(PARAM_INT, 'Super Video instance id'),
            'origem' => new external_value(PARAM_ALPHANUMEXT, "Video source ('upload' for an uploaded file)"),
            'videofile' => new external_single_structure([
                'filename' => new external_value(PARAM_FILE, 'Stored video file name (empty if none)'),
                'filesize' => new external_value(PARAM_INT, 'Size in bytes (0 if none)'),
            ]),
            'captions' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Caption track id'),
                'label' => new external_value(PARAM_TEXT, 'Label'),
                'language' => new external_value(PARAM_TEXT, 'BCP 47 language tag'),
                'kind' => new external_value(PARAM_ALPHA, 'subtitles or captions'),
                'isdefault' => new external_value(PARAM_INT, '1 if shown by default'),
                'filename' => new external_value(PARAM_FILE, 'Stored .vtt file name'),
            ]), 'Caption tracks, in display order'),
            'transcriptenabled' => new external_value(PARAM_INT, 'Interactive transcript on'),
            'transcriptdownload' => new external_value(PARAM_INT, 'Transcript download allowed'),
            'completionpercent' => new external_value(PARAM_INT, 'Percentage watched required (0 = no rule)'),
            'completion' => new external_value(PARAM_INT, 'Completion tracking: 0 none, 1 manual, 2 automatic'),
            'visible' => new external_value(PARAM_INT, 'Visible to students'),
            'warnings' => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Warning'),
                'Things the caller should know (nothing failed)'
            ),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(self::result_fields());
    }
}
