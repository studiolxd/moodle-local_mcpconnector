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
 * Any activity's settings, read and written through its own settings form.
 *
 * Every module ships a settings form (mod/X/mod_form.php) that knows its
 * fields, their defaults (site defaults included), their validation and how
 * the module wants them saved. This drives that form exactly as
 * course/modedit.php does (see settings_form): built with the activity's
 * current values (get_moduleinfo_data) or the defaults for a new one
 * (prepare_new_moduleinfo_data), and saved with add_moduleinfo() or
 * update_moduleinfo(), the same calls modedit.php makes.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class module_form extends settings_form {
    /** Modules whose settings page redirects elsewhere once the activity exists. */
    private const EDITED_ELSEWHERE = ['subsection'];

    /** Settings names accepted as synonyms of the form's own names. */
    private const ALIASES = [
        'intro' => 'introeditor',
        'idnumber' => 'cmidnumber',
        'availability' => 'availabilityconditionsjson',
    ];

    /**
     * Settings that, for a NEW activity, are parameters of the settings page
     * rather than form fields: the page reads them while building the form.
     * External tools are created from a preconfigured tool (typeid, from the
     * activity chooser); Moodle refuses the form without it.
     */
    public const PAGE_PARAMS = ['lti' => ['typeid']];

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass|null The course module being edited; null for a new one. */
    private ?\stdClass $cm;

    /** @var string Module name (forum, quiz…). */
    private string $modname;

    /** @var \stdClass The data modedit.php passes to the form. */
    private \stdClass $data;

    /** @var int Section number. */
    private int $sectionnum;

    /** @var array|null The ids of the activity saved by apply(). */
    private ?array $savedids = null;

    /**
     * Private: use for_cm() or for_new().
     *
     * @param \stdClass $course
     * @param \stdClass|null $cm
     * @param string $modname
     * @param \stdClass $data
     * @param int $sectionnum
     */
    private function __construct(\stdClass $course, ?\stdClass $cm, string $modname, \stdClass $data, int $sectionnum) {
        $this->course = $course;
        $this->cm = $cm;
        $this->modname = $modname;
        $this->data = $data;
        $this->sectionnum = $sectionnum;
    }

    /**
     * The settings form of an existing activity, with its current values.
     *
     * @param \stdClass $cm Course module record (get_coursemodule_from_id).
     * @param \stdClass $course
     * @return self
     */
    public static function for_cm(\stdClass $cm, \stdClass $course): self {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/lib.php');

        if (in_array($cm->modname, self::EDITED_ELSEWHERE, true)) {
            reject::because('error_moduleformredirects', $cm->modname);
        }
        [$cm, , , $data, $cw] = get_moduleinfo_data($cm, $course);
        $data->return = 0;
        $data->update = $cm->id;

        return new self($course, $cm, $cm->modname, $data, (int) $cw->section);
    }

    /**
     * The settings form of a new activity, with the defaults the site gives it.
     *
     * @param \stdClass $course
     * @param string $modname
     * @param int $sectionnum
     * @return self
     */
    public static function for_new(\stdClass $course, string $modname, int $sectionnum): self {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/lib.php');

        if (!\course_modinfo::is_mod_type_visible_on_course($modname)) {
            // Modules that are not shown on the course page (question banks)
            // always live in section 0.
            $sectionnum = 0;
        }
        // As course/modedit.php: adding to a section that does not exist yet creates it.
        course_create_sections_if_missing($course, $sectionnum);
        [, , $cw, , $data] = prepare_new_moduleinfo_data($course, $modname, $sectionnum);
        $data->return = 0;
        $data->add = $modname;
        $data->beforemod = 0;

        return new self($course, null, $modname, $data, (int) $cw->section);
    }

    /**
     * Moves the page parameters of a new activity (PAGE_PARAMS) out of the
     * settings and into the request the form is built from.
     *
     * @param array $settings
     * @return array The settings without them.
     */
    public function take_page_params(array $settings): array {
        if ($this->cm) {
            return $settings;
        }
        $params = [];
        foreach (self::PAGE_PARAMS[$this->modname] ?? [] as $name) {
            if (array_key_exists($name, $settings)) {
                $value = $settings[$name];
                if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
                    reject::because('error_settingvalue', (object) ['name' => $name, 'reason' => 'must be an integer id']);
                }
                $params[$name] = (int) $value;
                unset($settings[$name]);
            }
        }
        if ($params && array_diff_assoc($params, $this->extrapost)) {
            $this->set_request_params($params + $this->extrapost);
        }
        return $settings;
    }

    /**
     * Module name.
     *
     * @return string
     */
    public function modname(): string {
        return $this->modname;
    }

    /**
     * What the form is about, for messages.
     *
     * @return string
     */
    public function label(): string {
        return $this->modname;
    }

    /**
     * The function that lists the fields.
     *
     * @return string
     */
    protected function lister(): string {
        return 'local_mcpconnector_get_module_form';
    }

    /**
     * Synonyms of the settings names.
     *
     * @return array<string,string>
     */
    protected function aliases(): array {
        return self::ALIASES;
    }

    /**
     * The page parameters of a new activity are not form fields.
     *
     * @param array $settings
     * @return array
     */
    protected function before_apply(array $settings): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        return $this->take_page_params($settings);
    }

    /**
     * The form class of the module, loading its file.
     *
     * @return string
     */
    protected function formclass(): string {
        global $CFG;

        $file = $CFG->dirroot . '/mod/' . $this->modname . '/mod_form.php';
        if (!file_exists($file)) {
            reject::because('error_moduleformmissing', $this->modname);
        }
        require_once($CFG->dirroot . '/course/moodleform_mod.php');
        require_once($file);

        return 'mod_' . $this->modname . '_mod_form';
    }

    /**
     * Sets up the page as course/modedit.php.
     */
    protected function prepare_page(): void {
        global $PAGE;
        if (!$PAGE->has_set_url()) {
            $PAGE->set_url(new \moodle_url('/course/modedit.php', $this->cm
                ? ['update' => $this->cm->id]
                : ['add' => $this->modname, 'course' => $this->course->id, 'section' => $this->sectionnum]));
        }
        if ((int) $PAGE->course->id !== (int) $this->course->id && $PAGE->get_where_theme_was_initialised() === null) {
            // The settings page runs in its course (require_login in
            // modedit.php); without it the page falls back to the site course
            // as soon as the form touches the output, and $COURSE with it.
            $PAGE->set_course($this->course_record());
        }
    }

    /**
     * The module's settings form, as course/modedit.php builds it.
     *
     * @return \moodleform
     */
    protected function make_form(): \moodleform {
        global $COURSE;
        $class = $this->formclass();
        try {
            $form = new $class(clone $this->data, $this->sectionnum, $this->cm, clone $COURSE);
            $form->set_data(clone $this->data);
        } catch (\moodle_exception $e) {
            if ($e->errorcode === 'redirecterrordetected') {
                // The module sends its settings page somewhere else (subsections
                // are edited as course sections).
                reject::because('error_moduleformredirects', $this->modname);
            }
            throw $e;
        }
        return $form;
    }

    /**
     * The course as the settings page has it in $COURSE: moodleform_mod and
     * module forms read the global (the course's modinfo, its format...).
     * Read again, so that it sees activities created a moment ago.
     *
     * @return \stdClass
     */
    protected function course_record(): \stdClass {
        global $DB;
        return $DB->get_record('course', ['id' => $this->course->id], '*', MUST_EXIST);
    }

    /**
     * Saves as course/modedit.php.
     *
     * @param \stdClass $fromform
     * @param \moodleform $form
     */
    protected function save(\stdClass $fromform, \moodleform $form): void {
        if ($this->cm) {
            update_moduleinfo($this->cm, $fromform, $this->course, $form);
            $cmid = (int) $this->cm->id;
        } else {
            $created = add_moduleinfo($fromform, $this->course, $form);
            $cmid = (int) $created->coursemodule;
        }
        $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
        $this->savedids = ['cmid' => $cmid, 'instanceid' => (int) $cm->instance];
    }

    /**
     * The settings form of the activity just saved.
     *
     * @return settings_form|null
     */
    protected function saved(): ?settings_form {
        global $DB;
        if (in_array($this->modname, self::EDITED_ELSEWHERE, true)) {
            return null;
        }
        $cm = get_coursemodule_from_id('', $this->savedids['cmid'], 0, false, MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        return self::for_cm($cm, $course);
    }

    /**
     * cmid and instanceid (0 for a new activity not saved).
     *
     * @return array<string,int>
     */
    protected function ids(): array {
        return $this->savedids ?? [
            'cmid' => $this->cm ? (int) $this->cm->id : 0,
            'instanceid' => $this->cm ? (int) $this->cm->instance : 0,
        ];
    }

    /**
     * The settings parameter shared by every function that writes activity settings.
     *
     * @return \core_external\external_value
     */
    public static function settings_parameter(): \core_external\external_value {
        return new \core_external\external_value(
            PARAM_RAW,
            'Any setting of the activity\'s own settings form, as a JSON object in a string: {"field": value, ...}. '
            . 'Field names, types, valid options and current values come from local_mcpconnector_get_module_form. '
            . 'Values: dates as unix timestamps in seconds (null switches an optional date off), durations in seconds '
            . '(null = off), HTML for text editors, 1/0 for checkboxes, an option value for selects, HTTPS URLs for '
            . 'files (the server downloads them). Only the fields given change; the activity is validated by its '
            . 'own form and nothing is saved if a value is not valid. Fields given here win over the other parameters.',
            VALUE_DEFAULT,
            null
        );
    }

    /**
     * The validate_only parameter.
     *
     * @return \core_external\external_value
     */
    public static function validate_only_parameter(): \core_external\external_value {
        return new \core_external\external_value(
            PARAM_BOOL,
            'true = check the values with the activity\'s own form and report in changes what would be saved, '
            . 'without saving anything',
            VALUE_DEFAULT,
            false
        );
    }

    /**
     * Return keys shared by every function that writes activity settings.
     *
     * @return array<string,\core_external\external_description>
     */
    public static function result_returns(): array {
        return [
            'changes' => new \core_external\external_multiple_structure(
                new \core_external\external_single_structure([
                    'name' => new \core_external\external_value(PARAM_RAW, 'Field name in the settings form'),
                    'label' => new \core_external\external_value(PARAM_TEXT, 'Field label, as the form shows it'),
                    'before' => new \core_external\external_value(PARAM_RAW, 'Value before, as JSON (on create: the default)'),
                    'after' => new \core_external\external_value(
                        PARAM_RAW,
                        'Value stored, as JSON (with validate_only: the value that would be stored)'
                    ),
                ]),
                'Settings that changed. Empty when the call used none of the form-based options '
                . '(settings, validate_only and the shortcuts built on them)'
            ),
            'warnings' => new \core_external\external_multiple_structure(
                new \core_external\external_value(PARAM_TEXT, 'Warning'),
                'Things to know: settings that have no effect with the other values, values the activity adjusted, '
                . 'completion unlocked...'
            ),
        ];
    }
}
