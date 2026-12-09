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
 * Update an existing course module (name, intro, visibility, completion, idnumber).
 *
 * Fills a Moodle core gap: there is no core webservice able to edit an
 * activity's intro. Uses the supported get_moduleinfo_data/update_moduleinfo
 * pair so files, caches, events and completion recalculation behave exactly
 * like a save from the settings form.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_module extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id', VALUE_REQUIRED),
            'name' => new external_value(PARAM_TEXT, 'New activity name', VALUE_DEFAULT, null),
            'intro' => new external_value(PARAM_RAW, 'New description (HTML)', VALUE_DEFAULT, null),
            'introformat' => new external_value(PARAM_INT, 'Format of intro (1 = HTML)', VALUE_DEFAULT, null),
            'visible' => new external_value(PARAM_INT, 'Visibility: 1 visible, 0 hidden', VALUE_DEFAULT, null),
            'idnumber' => new external_value(PARAM_RAW, 'ID number (gradebook/reporting identifier)', VALUE_DEFAULT, null),
            'completion' => new external_value(
                PARAM_INT,
                'Completion tracking: 0 none, 1 manual, 2 automatic',
                VALUE_DEFAULT,
                null
            ),
            'content' => new external_value(
                PARAM_RAW,
                "New main body (HTML). Only for content modules (currently mod_page); a label's body is its intro",
                VALUE_DEFAULT,
                null
            ),
            'completionview' => new external_value(
                PARAM_INT,
                'Automatic rule "student must view": 1 on, 0 off (implies completion=2)',
                VALUE_DEFAULT,
                null
            ),
            'completionusegrade' => new external_value(
                PARAM_INT,
                'Automatic rule "student must receive a grade": 1 on, 0 off (implies completion=2)',
                VALUE_DEFAULT,
                null
            ),
            'completionpassgrade' => new external_value(
                PARAM_INT,
                'Automatic rule "student must PASS" (needs a gradepass on the grade item): 1 on, 0 off',
                VALUE_DEFAULT,
                null
            ),
            'completionexpected' => new external_value(
                PARAM_INT,
                'Expected completion date (unix timestamp; 0 = none)',
                VALUE_DEFAULT,
                null
            ),
            'completionscormstatus' => new external_value(
                PARAM_ALPHA,
                "SCORM-only automatic rule 'require status': 'passed', 'completed', "
                . "'passedorcompleted' (either counts) or 'none' (rule off). Implies completion=2",
                VALUE_DEFAULT,
                null
            ),
            'completionstatusallscos' => new external_value(
                PARAM_INT,
                'SCORM-only: the required status must be reached in ALL SCOs, 1 yes, 0 no',
                VALUE_DEFAULT,
                null
            ),
            'completionpassorattemptsexhausted' => new external_value(
                PARAM_INT,
                'QUIZ-only automatic rule: completed when the student PASSES OR runs out of attempts. '
                . '1 on (also enables usegrade+passgrade — Moodle requires them for this rule), 0 off',
                VALUE_DEFAULT,
                null
            ),
            'completionminattempts' => new external_value(
                PARAM_INT,
                'QUIZ-only automatic rule: require at least N attempts (0 = rule off)',
                VALUE_DEFAULT,
                null
            ),
            'availability' => new external_value(
                PARAM_RAW,
                'Access restrictions: Moodle availability JSON tree as a STRING, e.g. '
                . '{"op":"&","c":[{"type":"completion","cm":123,"e":1}],"showc":[true]}. '
                . 'Empty string removes all restrictions.',
                VALUE_DEFAULT,
                null
            ),
            'externalurl' => new external_value(
                PARAM_RAW,
                'URL-module only: new external http(s) address the resource opens',
                VALUE_DEFAULT,
                null
            ),
            'display' => new external_value(
                PARAM_INT,
                'URL-module only: how it opens (0 automatic, 1 embed, 3 in a new window, 5 open in the same '
                . 'window, 6 in a pop-up; only the modes the site allows)',
                VALUE_DEFAULT,
                null
            ),
            'settings' => module_form::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the activity\'s own settings form'),
        ]);
    }

    /**
     * Update the module.
     *
     * @param int $cmid
     * @param string|null $name
     * @param string|null $intro
     * @param int|null $introformat
     * @param int|null $visible
     * @param string|null $idnumber
     * @param int|null $completion
     * @param string|null $content
     * @param int|null $completionview
     * @param int|null $completionusegrade
     * @param int|null $completionpassgrade
     * @param int|null $completionexpected
     * @param string|null $completionscormstatus
     * @param int|null $completionstatusallscos
     * @param int|null $completionpassorattemptsexhausted
     * @param int|null $completionminattempts
     * @param string|null $availability
     * @param string|null $externalurl
     * @param int|null $display
     * @param string|null $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(
        int $cmid,
        ?string $name = null,
        ?string $intro = null,
        ?int $introformat = null,
        ?int $visible = null,
        ?string $idnumber = null,
        ?int $completion = null,
        ?string $content = null,
        ?int $completionview = null,
        ?int $completionusegrade = null,
        ?int $completionpassgrade = null,
        ?int $completionexpected = null,
        ?string $completionscormstatus = null,
        ?int $completionstatusallscos = null,
        ?int $completionpassorattemptsexhausted = null,
        ?int $completionminattempts = null,
        ?string $availability = null,
        ?string $externalurl = null,
        ?int $display = null,
        ?string $settings = null,
        bool $validateonly = false
    ): array {
        global $CFG, $DB, $PAGE;

        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/filelib.php');
        require_once($CFG->libdir . '/completionlib.php');

        [
            'cmid' => $cmid,
            'name' => $name,
            'intro' => $intro,
            'introformat' => $introformat,
            'visible' => $visible,
            'idnumber' => $idnumber,
            'completion' => $completion,
            'content' => $content,
            'completionview' => $completionview,
            'completionusegrade' => $completionusegrade,
            'completionpassgrade' => $completionpassgrade,
            'completionexpected' => $completionexpected,
            'completionscormstatus' => $completionscormstatus,
            'completionstatusallscos' => $completionstatusallscos,
            'completionpassorattemptsexhausted' => $completionpassorattemptsexhausted,
            'completionminattempts' => $completionminattempts,
            'availability' => $availability,
            'externalurl' => $externalurl,
            'display' => $display,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'name' => $name,
            'intro' => $intro,
            'introformat' => $introformat,
            'visible' => $visible,
            'idnumber' => $idnumber,
            'completion' => $completion,
            'content' => $content,
            'completionview' => $completionview,
            'completionusegrade' => $completionusegrade,
            'completionpassgrade' => $completionpassgrade,
            'completionexpected' => $completionexpected,
            'completionscormstatus' => $completionscormstatus,
            'completionstatusallscos' => $completionstatusallscos,
            'completionpassorattemptsexhausted' => $completionpassorattemptsexhausted,
            'completionminattempts' => $completionminattempts,
            'availability' => $availability,
            'externalurl' => $externalurl,
            'display' => $display,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ]);

        $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        $modcontext = \context_module::instance($cm->id);

        self::validate_context($modcontext);
        require_capability('moodle/course:manageactivities', $modcontext);

        if ($content !== null && $cm->modname !== 'page') {
            reject::because('error_contentpageonly', $cm->modname);
        }
        if (($externalurl !== null || $display !== null) && $cm->modname !== 'url') {
            reject::because('error_urlonlyparams', $cm->modname);
        }

        $scormrules = $completionscormstatus !== null || $completionstatusallscos !== null;
        if ($scormrules && $cm->modname !== 'scorm') {
            reject::because('error_scormrulesonly', $cm->modname);
        }
        $quizrules = $completionpassorattemptsexhausted !== null || $completionminattempts !== null;
        if ($quizrules && $cm->modname !== 'quiz') {
            reject::because('error_quizrulesonly', $cm->modname);
        }
        if (
            $completionscormstatus !== null
                && !in_array($completionscormstatus, ['passed', 'completed', 'passedorcompleted', 'none'], true)
        ) {
            reject::because('error_completionscormstatus');
        }

        // Showing/hiding is its own capability in core (the settings form
        // drops the visibility field without it, update_moduleinfo skips it):
        // require it only when the visibility actually changes.
        if ($visible !== null && (int) (bool) $visible !== (int) $cm->visible) {
            require_capability('moodle/course:activityvisibility', $modcontext);
        }

        // The ID number must stay unique in the course (course modules AND
        // grade items) — the settings form's own validation.
        if ($idnumber !== null) {
            require_once($CFG->libdir . '/gradelib.php');
            $gradeitem = \grade_item::fetch([
                'itemtype' => 'mod',
                'itemmodule' => $cm->modname,
                'iteminstance' => $cm->instance,
                'itemnumber' => 0,
                'courseid' => $course->id,
            ]);
            if (!grade_verify_idnumber($idnumber, $course->id, $gradeitem ?: null, $cm)) {
                reject::because(
                    'error_idnumbertaken',
                    (object) ['idnumber' => $idnumber, 'courseid' => $course->id]
                );
            }
        }

        if ($settings !== null || $validateonly || $externalurl !== null || $display !== null) {
            return self::through_form($cm, $course, module_form::decode_settings($settings), [
                'name' => $name === '' ? null : $name,
                'intro' => $intro === null ? null : ['text' => $intro, 'format' => $introformat ?? FORMAT_HTML],
                'visible' => $visible,
                'cmidnumber' => $idnumber,
                'completion' => $completion,
                'page' => $content,
                'completionview' => $completionview,
                'completionusegrade' => $completionusegrade,
                'completionpassgrade' => $completionpassgrade,
                'completionexpected' => $completionexpected === null ? null : ($completionexpected ?: false),
                'completionscormstatus' => $completionscormstatus,
                'completionstatusallscos' => $completionstatusallscos,
                'completionpassorattemptsexhausted' => $completionpassorattemptsexhausted,
                'completionminattempts' => $completionminattempts,
                'availabilityconditionsjson' => $availability === null ? null : trim($availability),
                'externalurl' => $externalurl,
                'display' => $display,
            ], $validateonly);
        }

        if ($availability !== null) {
            $availability = self::check_availability($availability);
        }

        $completionrules = $completionview !== null || $completionusegrade !== null
            || $completionpassgrade !== null || $scormrules || $quizrules;
        // Only ENABLING a rule implies automatic tracking (turning one off
        // must not flip a module to automatic).
        $enablesrule = $completionview === 1 || $completionusegrade === 1
            || $completionpassgrade === 1 || $completionstatusallscos === 1
            || ($completionscormstatus !== null && $completionscormstatus !== 'none')
            || $completionpassorattemptsexhausted === 1
            || ($completionminattempts !== null && $completionminattempts > 0);
        $touchescompletion = $completion !== null || $completionrules || $completionexpected !== null;

        if ($touchescompletion && empty($course->enablecompletion)) {
            reject::because('error_coursecompletiondisabled');
        }

        $needsfullupdate = $intro !== null || $introformat !== null
            || $idnumber !== null || $touchescompletion || $content !== null
            || $availability !== null;

        if (!$needsfullupdate) {
            // Fast path: name/visibility have dedicated core setters that avoid
            // the whole moduleinfo machinery (and its introeditor requirement).
            if ($name !== null && $name !== '') {
                set_coursemodule_name($cm->id, $name);
            }
            if ($visible !== null) {
                set_coursemodule_visible($cm->id, $visible ? 1 : 0);
            }
            return ['success' => true, 'cmid' => $cm->id, 'changes' => [], 'warnings' => []];
        }

        // Full path: load the module exactly as the settings form would —
        // get_moduleinfo_data returns $data prefilled including a valid
        // introeditor draft (update_moduleinfo unconditionally expects it for
        // modules with FEATURE_MOD_INTRO) — then override only what changed.
        $PAGE->set_context($modcontext);
        [$cm, , , $data] = get_moduleinfo_data($cm, $course);

        // Above, get_moduleinfo_data prefilled gradepass LOCALE-FORMATTED for the
        // form ('0,00' in es) — the form undoes it with unformat_float; we must
        // too, or graded modules crash with a DB truncation error on update.
        if (isset($data->gradepass)) {
            $data->gradepass = unformat_float($data->gradepass);
        }

        if ($cm->modname === 'quiz') {
            // Several fields needed by quiz_update_instance are only seeded by
            // the mod_form; without them the update CRASHES (password NOT NULL)
            // or silently WIPES settings. Seed them from the current record,
            // mirroring mod_form's data_preprocessing.
            require_once($CFG->dirroot . '/mod/quiz/lib.php');

            // 1. quiz_process_options does $quiz->password = $quiz->quizpassword
            // unconditionally.
            $data->quizpassword = (string) ($data->password ?? '');

            // 2. Review options are rebuilt from the form's checkbox fields —
            // absent fields would zero every review bitmask.
            $times = [
                'during' => \mod_quiz\question\display_options::DURING,
                'immediately' => \mod_quiz\question\display_options::IMMEDIATELY_AFTER,
                'open' => \mod_quiz\question\display_options::LATER_WHILE_OPEN,
                'closed' => \mod_quiz\question\display_options::AFTER_CLOSE,
            ];
            $reviewfields = ['attempt', 'correctness', 'maxmarks', 'marks',
                'specificfeedback', 'generalfeedback', 'rightanswer', 'overallfeedback'];
            foreach ($reviewfields as $field) {
                $dbvalue = (int) ($data->{'review' . $field} ?? 0);
                foreach ($times as $whenname => $when) {
                    $data->{$field . $whenname} = ($dbvalue & $when) ? 1 : 0;
                }
            }
            // The form hard-codes these two.
            $data->attemptduring = 1;
            $data->overallfeedbackduring = 0;

            // Completionminattempts is zeroed by quiz_process_options when its
            // 'enabled' form checkbox is absent (and completion is unlocked) —
            // derive it from the current value so unrelated completion
            // updates don't wipe the rule.
            $data->completionminattemptsenabled = !empty($data->completionminattempts) ? 1 : 0;

            // 3. quiz_after_add_or_update DELETES all quiz_feedback rows and
            // recreates them from these arrays — absent = overall feedback
            // silently wiped. Rebuild them from the existing rows, carrying
            // embedded files through a draft area.
            $feedbackrows = array_values(
                $DB->get_records('quiz_feedback', ['quizid' => $cm->instance], 'mingrade DESC')
            );
            $data->feedbacktext = [];
            $data->feedbackboundaries = [];
            if ($feedbackrows === []) {
                $data->feedbacktext[0] = ['text' => '', 'format' => FORMAT_HTML,
                    'itemid' => file_get_unused_draft_itemid()];
            } else {
                foreach ($feedbackrows as $i => $row) {
                    $draftid = null;
                    file_prepare_draft_area(
                        $draftid,
                        $modcontext->id,
                        'mod_quiz',
                        'feedback',
                        (int) $row->id,
                        ['subdirs' => false]
                    );
                    $data->feedbacktext[$i] = [
                        'text' => $row->feedbacktext,
                        'format' => $row->feedbacktextformat,
                        'itemid' => $draftid,
                    ];
                    if ($i < count($feedbackrows) - 1) {
                        // Boundaries are every band's lower edge except the
                        // last one (always 0).
                        $data->feedbackboundaries[$i] = $row->mingrade + 0;
                    }
                }
            }
        }

        if ($name !== null && $name !== '') {
            $data->name = $name;
        }
        if (isset($data->introeditor) && is_array($data->introeditor)) {
            if ($intro !== null) {
                $data->introeditor['text'] = $intro;
            }
            if ($introformat !== null) {
                $data->introeditor['format'] = $introformat;
            }
        }
        if ($visible !== null) {
            $data->visible = $visible ? 1 : 0;
        }
        if ($idnumber !== null) {
            $data->cmidnumber = $idnumber;
        }
        if ($availability !== null) {
            // This is update_moduleinfo's own path: validates with
            // core_availability\tree, treats '' as remove (NULL), saves and
            // rebuilds the course cache — the same code the settings form runs.
            $data->availabilityconditionsjson = $availability;
        }
        if ($touchescompletion) {
            // The completion/completionview/completionusegrade/completionpassgrade
            // fields are only applied by update_moduleinfo when the form flags
            // them as unlocked — without this, they are silently preserved.
            $data->completionunlocked = 1;
            // Rules imply automatic tracking unless the caller says otherwise.
            $data->completion = $completion
                ?? ($enablesrule ? COMPLETION_TRACKING_AUTOMATIC : $data->completion);
            if ($completionview !== null) {
                $data->completionview = $completionview ? 1 : 0;
            }
            if ($completionpassgrade !== null && $completionpassgrade) {
                // Must-pass needs the grade rule on (gradeitemnumber set).
                $completionusegrade = 1;
            }
            if ($completionusegrade !== null) {
                $data->completionusegrade = $completionusegrade ? 1 : 0;
                $data->completiongradeitemnumber = $completionusegrade ? 0 : null;
            }
            if ($completionpassgrade !== null) {
                $data->completionpassgrade = $completionpassgrade ? 1 : 0;
            }
            if ($completionexpected !== null) {
                $data->completionexpected = $completionexpected;
            }
            if ($completionscormstatus !== null) {
                // Scorm table column: bitmask of scorm_status_options()
                // (2 = passed, 4 = completed); null = rule off.
                $data->completionstatusrequired = [
                    'passed' => 2,
                    'completed' => 4,
                    'passedorcompleted' => 6,
                    'none' => null,
                ][$completionscormstatus];
            }
            if ($completionstatusallscos !== null) {
                $data->completionstatusallscos = $completionstatusallscos ? 1 : 0;
            }
            if ($completionpassorattemptsexhausted !== null) {
                if ($completionpassorattemptsexhausted) {
                    // Completionattemptsexhausted is zeroed by
                    // quiz_process_options unless usegrade AND passgrade are on
                    // — the OR with 'attempts exhausted' is exactly what softens
                    // the pass requirement into 'done'.
                    $data->completionusegrade = 1;
                    $data->completiongradeitemnumber = 0;
                    $data->completionpassgrade = 1;
                    $data->completionattemptsexhausted = 1;
                } else {
                    $data->completionattemptsexhausted = 0;
                }
            }
            if ($completionminattempts !== null) {
                $data->completionminattemptsenabled = $completionminattempts > 0 ? 1 : 0;
                $data->completionminattempts = $completionminattempts;
            }
        }
        if ($cm->modname === 'page') {
            // Page_get_editor_options(), called by page_update_instance, lives in
            // locallib.php — loaded by the mod_form flow but NOT by
            // update_moduleinfo (it only includes the module's lib.php).
            require_once($CFG->dirroot . '/mod/page/locallib.php');

            // Unconditionally, page_update_instance reads $data->page['itemid']
            // and the display fields (normally seeded by the mod_form's
            // data_preprocessing, which we bypass with $mform = null) — so the
            // page array must be seeded on EVERY full update, keeping the
            // existing body when content isn't being changed.
            // An EMPTY draft id makes file_prepare_draft_area create the area
            // AND copy the existing embedded files into it, so @@PLUGINFILE@@
            // references keep resolving.
            $draftid = null;
            file_prepare_draft_area($draftid, $modcontext->id, 'mod_page', 'content', 0, ['subdirs' => true]);
            $data->page = [
                'text' => $content ?? $data->content,
                'format' => $content !== null ? FORMAT_HTML : ($data->contentformat ?? FORMAT_HTML),
                'itemid' => $draftid,
            ];

            // Read through unserialize_array(), not unserialize(): a restored
            // .mbz can put arbitrary bytes in this column (mod_page's restore
            // step inserts the record verbatim), and plain unserialize() would
            // instantiate whatever objects they describe. Core reads it the
            // same way — see mod/page/view.php.
            $opts = empty($data->displayoptions) ? [] : (array) unserialize_array($data->displayoptions);
            $data->printintro = $opts['printintro'] ?? 0;
            $data->printlastmodified = $opts['printlastmodified'] ?? 1;
            $data->popupwidth = $opts['popupwidth'] ?? 620;
            $data->popupheight = $opts['popupheight'] ?? 450;
        }

        if ($cm->modname === 'assign') {
            // Without this, Moodle 5.2+ resets multiple marking to a single
            // marker on every save that does not come from the form.
            update_assign::preserve_multimarking($data, $cm, $modcontext);
        }

        update_moduleinfo($cm, $data, $course, null);

        return ['success' => true, 'cmid' => $cm->id, 'changes' => [], 'warnings' => []];
    }

    /**
     * Checks an availability tree given as a JSON string; '' and 'null' mean "no restrictions".
     *
     * Validated before saving: a corrupt tree stored in the database breaks
     * the course page, and core's own failure is an opaque coding_exception.
     *
     * @param string $availability
     * @return string The tree, or '' for none.
     */
    public static function check_availability(string $availability): string {
        global $CFG;
        if (empty($CFG->enableavailability)) {
            reject::because('error_availabilitydisabled');
        }
        $availability = trim($availability);
        // Accept the JSON literal null as "remove", like the empty string.
        if ($availability === 'null' || $availability === '') {
            return '';
        }
        $decoded = json_decode($availability);
        if (!is_object($decoded)) {
            reject::because('error_availabilitynotjson');
        }
        try {
            new \core_availability\tree($decoded);
        } catch (\Throwable $e) {
            reject::because('error_availabilityinvalid', $e->getMessage());
        }
        return $availability;
    }

    /**
     * Update through the module's own settings form.
     *
     * The named parameters become form settings; settings given in the JSON
     * win. The SCORM and quiz completion shortcuts keep their meaning: they
     * are translated to the form's own fields.
     *
     * @param \stdClass $cm
     * @param \stdClass $course
     * @param array $settings Decoded settings.
     * @param array $named Named parameters, null when not given.
     * @param bool $validateonly
     * @return array
     */
    private static function through_form(
        \stdClass $cm,
        \stdClass $course,
        array $settings,
        array $named,
        bool $validateonly
    ): array {
        $named = array_filter($named, fn($value) => $value !== null);
        if (($named['completionexpected'] ?? null) === false) {
            $named['completionexpected'] = null;
        }
        if (($named['availabilityconditionsjson'] ?? null) === 'null') {
            $named['availabilityconditionsjson'] = '';
        }
        if (isset($named['completionscormstatus'])) {
            // The form's checkboxes: completionstatusrequired[2] passed, [4] completed.
            $status = $named['completionscormstatus'];
            unset($named['completionscormstatus']);
            $named['completionstatusrequired[2]'] = (int) in_array($status, ['passed', 'passedorcompleted'], true);
            $named['completionstatusrequired[4]'] = (int) in_array($status, ['completed', 'passedorcompleted'], true);
        }
        if (isset($named['completionminattempts'])) {
            $named['completionminattemptsenabled'] = (int) ($named['completionminattempts'] > 0);
            if ($named['completionminattempts'] <= 0) {
                unset($named['completionminattempts']);
            }
        }
        $result = module_form::for_cm($cm, $course)->apply($settings + $named, $validateonly);
        return [
            'success' => true,
            'cmid' => (int) $cm->id,
            'changes' => $result['changes'],
            'warnings' => $result['warnings'],
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(
                PARAM_BOOL,
                'Whether the update was applied (with validate_only: whether it would be)'
            ),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ] + module_form::result_returns());
    }
}
