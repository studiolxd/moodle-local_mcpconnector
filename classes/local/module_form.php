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
 * the module wants them saved. Instead of programming each module's settings
 * one by one, this class drives that form exactly as course/modedit.php does:
 *
 * 1. Build the form with the activity's current values (get_moduleinfo_data)
 *    or the defaults for a new one (prepare_new_moduleinfo_data), and finish
 *    it as the page does before rendering (definition_after_data).
 * 2. Read what a browser would submit if the user pressed Save without
 *    touching anything — every input with its current value.
 * 3. Change only the fields the caller passed, translated from a normalised
 *    form (timestamps, seconds, HTML, URLs…) to the inputs the form expects.
 * 4. Submit that to a second instance of the form, so the module's own
 *    validation runs, and save the result with add_moduleinfo() or
 *    update_moduleinfo(), the same calls modedit.php makes.
 *
 * Fields are described for a language model (describe()): label and help
 * from the form's own strings, a normalised type, valid options, the current
 * value, whether it is required, which other field it depends on and the
 * form section it sits in.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class module_form {
    /** Element types that hold no value of their own and are never submitted. */
    private const NOVALUE = ['static', 'html', 'submit', 'button', 'cancel', 'header', 'warning', 'recaptcha', 'listing'];

    /** Element types that are one setting even though they are made of several inputs. */
    private const COMPOSITE = [
        'date_selector' => 'date',
        'date_time_selector' => 'datetime',
        'duration' => 'duration',
        'editor' => 'html',
        'modgrade' => 'grade',
        'filemanager' => 'files',
        'filepicker' => 'file',
        'filetypes' => 'text',
    ];

    /** Modules whose settings page redirects elsewhere once the activity exists. */
    private const EDITED_ELSEWHERE = ['subsection'];

    /** Most options listed per field; selectors of users or courses can have thousands. */
    private const MAX_OPTIONS = 200;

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

    /** @var array Extra request parameters the form reads while it is built (repeat counts). */
    private array $extrapost = [];

    /** @var \moodleform|null The form as the page shows it. */
    private $form = null;

    /** @var array<string,array> Settings fields by name. */
    private array $fields = [];

    /** @var array<string,string> Input or group name => the field it belongs to. */
    private array $owners = [];

    /** @var array<string,string[]> Generic group name => the fields inside it. */
    private array $groups = [];

    /** @var array<string,string> Form sections (header name => label), in order. */
    private array $sections = [];

    /** @var array<string,string> Elements that cannot be read or written here (name => element type). */
    private array $unsupported = [];

    /** @var array<string,mixed> What a browser would submit, input name => value. */
    private array $submission = [];

    /** @var array<string,array> Input name => what kind of input it is (for the dependency rules). */
    private array $inputs = [];

    /** @var array<int,array> The form's disabledIf/hideIf rules, with the inputs each one affects. */
    private array $rules = [];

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
     * Request parameters the form reads while it is being built, such as the
     * number of repeated blocks (quiz feedback bands: boundary_repeats).
     *
     * @param array $params
     */
    public function set_request_params(array $params): void {
        $this->extrapost = $params;
        $this->form = null;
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
     * Whether the form has a field.
     *
     * @param string $name
     * @return bool
     */
    public function has_field(string $name): bool {
        $this->load();
        return isset($this->fields[$name]);
    }

    /**
     * Current (or default) value of every field, normalised.
     *
     * @return array<string,mixed>
     */
    public function values(): array {
        $this->load();
        return $this->values_of($this->submission);
    }

    /**
     * Describes the settings fields, optionally only some form sections or fields.
     *
     * @param string[] $sections Header names to include (empty = all).
     * @param string[] $names Field names to include (empty = all).
     * @return array{sections: array, fields: array, unsupported: array}
     */
    public function describe(array $sections = [], array $names = []): array {
        $this->load();

        foreach ($sections as $section) {
            if (!isset($this->sections[$section])) {
                reject::because('error_formsectionunknown', (object) [
                    'name' => $section,
                    'valid' => implode(', ', array_keys($this->sections)),
                ]);
            }
        }
        $names = array_map(fn($name) => self::ALIASES[$name] ?? $name, $names);
        foreach ($names as $name) {
            if (!isset($this->fields[$name])) {
                reject::because('error_settingunknown', (object) ['name' => $name, 'modname' => $this->modname]);
            }
        }

        $values = $this->values_of($this->submission);
        $counts = array_fill_keys(array_keys($this->sections), 0);
        $fields = [];
        foreach ($this->fields as $name => $field) {
            $counts[$field['section']] = ($counts[$field['section']] ?? 0) + 1;
            if ($sections && !in_array($field['section'], $sections, true)) {
                continue;
            }
            if ($names && !in_array($name, $names, true)) {
                continue;
            }
            $fields[] = [
                'name' => $name,
                'label' => $field['label'],
                'help' => $field['help'],
                'type' => $field['kind'],
                'format' => $this->format_hint($field),
                'value' => json_encode($values[$name] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'required' => $field['required'],
                'advanced' => $field['advanced'],
                'locked' => $field['frozen'],
                'section' => $field['section'],
                'options' => $field['options'],
                'optionstruncated' => $field['optionstruncated'],
                'dependencies' => $field['dependencies'],
            ];
        }

        $sectionlist = [];
        foreach ($this->sections as $name => $label) {
            $sectionlist[] = ['name' => $name, 'label' => $label, 'fieldcount' => $counts[$name] ?? 0];
        }
        $unsupported = [];
        foreach ($this->unsupported as $name => $type) {
            $unsupported[] = ['name' => $name, 'type' => $type];
        }

        return ['sections' => $sectionlist, 'fields' => $fields, 'unsupported' => $unsupported];
    }

    /**
     * Applies settings as the form would receive them and, unless validating
     * only, saves the activity (creating it if this is a new one).
     *
     * @param array $settings Field name => normalised value.
     * @param bool $validateonly Validate with the module's form, save nothing.
     * @param array $inputs Inputs set exactly as submitted, for callers that
     *     need one the form keeps hidden (the quiz's maximum grade).
     * @return array{cmid: int, instanceid: int, changes: array, warnings: string[]}
     */
    public function apply(array $settings, bool $validateonly = false, array $inputs = []): array {
        global $CFG, $COURSE, $DB;
        require_once($CFG->dirroot . '/course/modlib.php');

        $settings = $this->take_page_params($settings);
        $this->load();
        $before = $this->values_of($this->submission);
        $submission = $this->submission;
        $warnings = [];
        $requested = [];
        $touched = [];
        $unlock = false;

        foreach ($settings as $key => $value) {
            $key = (string) $key;
            $name = $this->resolve($key);
            if ($name === null) {
                // An input inside a composite field, set as the form receives
                // it (e.g. grade[modgrade_rescalegrades]).
                if (!is_scalar($value) && $value !== null) {
                    reject::because('error_settingvalue', (object) [
                        'name' => $key,
                        'reason' => 'an input of a composite field takes a single text or number',
                    ]);
                }
                $submission[$key] = $value === null ? '' : (string) $value;
                if (isset($this->owners[$key])) {
                    $touched[$this->owners[$key]] = true;
                }
                continue;
            }
            $field = $this->fields[$name];
            $this->overlay($submission, $field, $value, $warnings);
            $requested[$name] = true;
            if ($field['frozen']) {
                if (str_starts_with($name, 'completion') && array_key_exists('completionunlocked', $submission)) {
                    $unlock = true;
                } else {
                    reject::because('error_settinglocked', (object) ['name' => $name, 'modname' => $this->modname]);
                }
            }
        }

        foreach ($inputs as $input => $value) {
            $submission[$input] = $value;
        }

        $wanted = $this->values_of($submission);
        if ($unlock) {
            // What the form's "Unlock completion options" button does. Only
            // when a locked completion setting really changes: unlocking makes
            // Moodle recalculate every learner's completion of the activity.
            $changes = array_filter(
                array_keys($requested),
                fn($name) => $this->fields[$name]['frozen'] && !self::same($before[$name] ?? null, $wanted[$name] ?? null)
            );
            if ($changes) {
                $submission['completionunlocked'] = 1;
                $warnings[] = get_string('warning_completionunlocked', 'local_mcpconnector');
            }
        }

        // Fields the form disables with these values: not sent, not saved;
        // a difference there is not a change.
        $inactive = [];
        foreach ($this->fields as $name => $field) {
            foreach ($field['dependencies'] as $dependency) {
                if ($dependency['condition'] !== 'hide' && $this->rule_applies($dependency, $submission)) {
                    $inactive[$name] = true;
                }
            }
        }

        foreach (array_keys($requested) as $name) {
            foreach ($this->fields[$name]['dependencies'] as $dependency) {
                if ($dependency['condition'] === 'hide' || $this->rule_applies($dependency, $submission)) {
                    $warnings[] = get_string('warning_settingnoeffect', 'local_mcpconnector', (object) [
                        'name' => $name,
                        'onlyif' => $dependency['onlyif'],
                    ]);
                }
            }
        }

        // The form and the module read the request while validating and
        // saving (file_get_submitted_draft_itemid…), so the submission stays
        // the request body until the activity is saved.
        $post = $this->extrapost + self::nest($this->without_disabled($submission)) + [
            '_qf__' . preg_replace('/[^a-z0-9_]/i', '_', $this->formclass()) => 1,
            'sesskey' => sesskey(),
        ];
        $intransaction = $DB->is_transaction_started();
        [$savedpost, $savedrequest, $savedfiles, $savedcourse] = [$_POST, $_REQUEST, $_FILES, $COURSE];
        [$_POST, $_REQUEST, $_FILES, $COURSE] = [$post, $post, [], $this->current_course()];
        try {
            $form = $this->build($post);
            $fromform = $form->get_data();
            if ($fromform === null) {
                $this->reject_invalid($form, $requested + $touched, $wanted);
            }
            if ($validateonly) {
                return [
                    'cmid' => $this->cm ? (int) $this->cm->id : 0,
                    'instanceid' => $this->cm ? (int) $this->cm->instance : 0,
                    'changes' => $this->changes($before, $wanted, $inactive),
                    'warnings' => array_values(array_unique($warnings)),
                ];
            }
            if ($this->cm) {
                update_moduleinfo($this->cm, $fromform, $this->course, $form);
                $cmid = (int) $this->cm->id;
            } else {
                $created = add_moduleinfo($fromform, $this->course, $form);
                $cmid = (int) $created->coursemodule;
            }
        } catch (\Throwable $e) {
            // A module that fails half way through saving leaves core's
            // transaction open: undo everything rather than keep half an
            // activity (only when the transaction is ours).
            if (!$intransaction && $DB->is_transaction_started()) {
                $DB->force_transaction_rollback();
            }
            throw $e;
        } finally {
            [$_POST, $_REQUEST, $_FILES, $COURSE] = [$savedpost, $savedrequest, $savedfiles, $savedcourse];
        }

        // Read back what was stored, through the same form.
        $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
        if (in_array($this->modname, self::EDITED_ELSEWHERE, true)) {
            return [
                'cmid' => $cmid,
                'instanceid' => (int) $cm->instance,
                'changes' => $this->changes($before, $wanted, $inactive),
                'warnings' => array_values(array_unique($warnings)),
            ];
        }
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        $saved = self::for_cm($cm, $course);
        $saved->set_request_params($this->extrapost);
        $after = $saved->values();
        foreach (array_keys($requested) as $name) {
            if (in_array($this->fields[$name]['kind'], ['file', 'files'], true) && $after[$name] === []) {
                // Packages (SCORM, IMS…) are unpacked on save and not shown again.
                continue;
            }
            if (array_key_exists($name, $after) && !self::same($wanted[$name] ?? null, $after[$name])) {
                $warnings[] = get_string('warning_settingadjusted', 'local_mcpconnector', (object) [
                    'name' => $name,
                    'wanted' => self::json($wanted[$name] ?? null),
                    'stored' => self::json($after[$name]),
                ]);
            }
        }

        return [
            'cmid' => $cmid,
            'instanceid' => (int) $cm->instance,
            'changes' => $this->changes($before, $after, $inactive),
            'warnings' => array_values(array_unique($warnings)),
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

    /**
     * Decodes the settings parameter: a JSON object as a string.
     *
     * @param string|null $json
     * @return array Field name => value ([] for null or an empty string).
     */
    public static function decode_settings(?string $json): array {
        if ($json === null || trim($json) === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || ($decoded !== [] && array_keys($decoded) === range(0, count($decoded) - 1))) {
            reject::because('error_settingsnotjson');
        }
        return $decoded;
    }

    /**
     * The form class of the module, loading its file.
     *
     * @return string
     */
    private function formclass(): string {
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
     * Builds the form as course/modedit.php does, with $post as the request body.
     *
     * The form reads its submission from $_POST (moodleform_mod cannot take
     * it any other way), so $_POST holds exactly $post while the form is
     * built and is restored afterwards.
     *
     * @param array $post
     * @return \moodleform
     */
    private function build(array $post): \moodleform {
        global $COURSE, $PAGE;

        $class = $this->formclass();
        if (!$PAGE->has_set_url()) {
            $PAGE->set_url(new \moodle_url('/course/modedit.php', $this->cm
                ? ['update' => $this->cm->id]
                : ['add' => $this->modname, 'course' => $this->course->id, 'section' => $this->sectionnum]));
        }
        if ((int) $PAGE->course->id !== (int) $this->course->id && $PAGE->get_where_theme_was_initialised() === null) {
            // The settings page runs in its course (require_login in
            // modedit.php); without it the page falls back to the site course
            // as soon as the form touches the output, and $COURSE with it.
            $PAGE->set_course($this->current_course());
        }

        [$savedpost, $savedrequest, $savedfiles, $savedcourse] = [$_POST, $_REQUEST, $_FILES, $COURSE];
        [$_POST, $_REQUEST, $_FILES, $COURSE] = [$post, $post, [], $this->current_course()];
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
        } finally {
            [$_POST, $_REQUEST, $_FILES, $COURSE] = [$savedpost, $savedrequest, $savedfiles, $savedcourse];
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
    private function current_course(): \stdClass {
        global $DB;
        return $DB->get_record('course', ['id' => $this->course->id], '*', MUST_EXIST);
    }

    /**
     * Builds the form as shown on the page and reads its fields and the
     * submission a browser would send.
     */
    private function load(): void {
        if ($this->form !== null) {
            return;
        }

        global $COURSE;
        $form = $this->build($this->extrapost);
        // What moodleform::display() does before rendering.
        $savedcourse = $COURSE;
        $COURSE = $this->current_course();
        try {
            $qf = \Closure::bind(function () {
                if (!$this->_definition_finalized) {
                    $this->_definition_finalized = true;
                    $this->definition_after_data();
                }
                return $this->_form;
            }, $form, \moodleform::class)();
        } finally {
            $COURSE = $savedcourse;
        }

        $this->fields = [];
        $this->owners = [];
        $this->groups = [];
        $this->sections = [];
        $this->unsupported = [];
        $this->submission = [];
        $this->inputs = [];

        $section = '';
        foreach ($qf->_elements as $element) {
            if ($element->getType() === 'header') {
                $section = (string) $element->getName();
                $this->sections[$section] = self::text($element->_text ?? '');
                continue;
            }
            $this->read_element($qf, $element, (string) $element->getName(), $section, null);
        }
        foreach ($qf->_elements as $element) {
            $this->collect($element, (string) $element->getName(), $this->submission);
        }
        $this->read_dependencies($qf);

        $this->form = $form;
    }

    /**
     * Registers the settings field(s) an element provides.
     *
     * @param \MoodleQuickForm $qf
     * @param \HTML_QuickForm_element $element
     * @param string $name Its submitted name.
     * @param string $section Header it sits under.
     * @param \HTML_QuickForm_group|null $group Group containing it, if any.
     */
    private function read_element(\MoodleQuickForm $qf, $element, string $name, string $section, $group): void {
        $type = $element->getType();
        if (in_array($type, self::NOVALUE, true) || $type === 'hidden' || $name === '') {
            return;
        }

        if (isset(self::COMPOSITE[$type])) {
            $this->add_field($qf, $element, $name, self::COMPOSITE[$type], $section, $group);
            if ($element instanceof \HTML_QuickForm_group) {
                foreach ($element->getElements() as $key => $child) {
                    $this->owners[self::child_name($element, $child, $key, $name)] = $name;
                }
            }
            return;
        }

        if ($element instanceof \HTML_QuickForm_group) {
            $this->groups[$name] = [];
            foreach ($element->getElements() as $key => $child) {
                $childname = self::child_name($element, $child, $key, $name);
                $before = array_keys($this->fields);
                $this->read_element($qf, $child, $childname, $section, $element);
                $this->groups[$name] = array_merge($this->groups[$name], array_diff(array_keys($this->fields), $before));
            }
            return;
        }

        if ($type === 'radio') {
            $option = ['value' => (string) $element->getValue(), 'label' => self::text($element->getText())];
            if (isset($this->fields[$name])) {
                $this->fields[$name]['options'][] = $option;
                $this->fields[$name]['alloptions'][] = $option;
                return;
            }
            $this->add_field($qf, $element, $name, 'select', $section, $group, [$option]);
            return;
        }

        if ($type === 'checkbox' || $type === 'advcheckbox') {
            $this->add_field($qf, $element, $name, 'boolean', $section, $group);
            return;
        }

        if ($element instanceof \HTML_QuickForm_select || $element instanceof \MoodleQuickForm_selectgroups) {
            $kind = 'select';
            if ($type === 'tags') {
                $kind = 'tags';
            } else if ($element->getMultiple()) {
                $kind = 'multiselect';
            }
            $this->add_field($qf, $element, $name, $kind, $section, $group, self::options($element));
            return;
        }

        if ($type === 'textarea') {
            $this->add_field($qf, $element, $name, 'textarea', $section, $group);
            return;
        }

        if (in_array($type, ['text', 'float', 'password', 'passwordunmask', 'url'], true)) {
            $paramtype = $qf->_types[$name] ?? null;
            $kind = 'text';
            if ($type === 'float' || in_array($paramtype, [PARAM_FLOAT, PARAM_LOCALISEDFLOAT], true)) {
                $kind = 'float';
            } else if ($paramtype === PARAM_INT) {
                $kind = 'int';
            }
            $this->add_field($qf, $element, $name, $kind, $section, $group);
            return;
        }

        $this->unsupported[$name] = $type;
    }

    /**
     * Adds one settings field.
     *
     * @param \MoodleQuickForm $qf
     * @param \HTML_QuickForm_element $element
     * @param string $name
     * @param string $kind
     * @param string $section
     * @param \HTML_QuickForm_group|null $group
     * @param array $options
     */
    private function add_field(
        \MoodleQuickForm $qf,
        $element,
        string $name,
        string $kind,
        string $section,
        $group,
        array $options = []
    ): void {
        $label = self::text((string) $element->getLabel());
        $grouplabel = $group ? self::text((string) $group->getLabel()) : '';
        if ($label === '') {
            $label = $grouplabel;
        } else if ($grouplabel !== '' && $grouplabel !== $label) {
            $label = $grouplabel . ': ' . $label;
        }
        if (in_array($element->getType(), ['checkbox', 'advcheckbox'], true)) {
            $text = self::text((string) $element->getText());
            if ($text !== '' && $text !== $label) {
                $label = $label === '' ? $text : $label . ': ' . $text;
            }
        }

        $help = self::help($element->_helpbutton ?? '');
        if ($help === '' && $group) {
            $help = self::help($group->_helpbutton ?? '');
        }

        $groupname = $group ? (string) $group->getName() : null;
        $truncated = count($options) > self::MAX_OPTIONS;

        $this->fields[$name] = [
            'name' => $name,
            'kind' => $kind,
            'type' => $element->getType(),
            'element' => $element,
            'label' => $label === '' ? $name : $label,
            'help' => $help,
            'section' => $section,
            'required' => in_array($name, $qf->_required, true)
                || ($groupname !== null && in_array($groupname, $qf->_required, true)),
            'advanced' => isset($qf->_advancedElements[$name])
                || ($groupname !== null && isset($qf->_advancedElements[$groupname])),
            'frozen' => $element->isFrozen() || ($group && $group->isFrozen()),
            'paramtype' => $qf->_types[$name] ?? null,
            'options' => array_slice($options, 0, self::MAX_OPTIONS),
            'alloptions' => $options,
            'optionstruncated' => $truncated,
            'dependencies' => [],
        ];
        $this->owners[$name] = $name;
    }

    /**
     * The submitted name of an element inside a group (how the group renders it).
     *
     * @param \HTML_QuickForm_group $group
     * @param \HTML_QuickForm_element $child
     * @param int|string $key
     * @param string $groupname
     * @return string
     */
    private static function child_name($group, $child, $key, string $groupname): string {
        $name = $child->getName();
        if (empty($group->_appendName)) {
            return (string) $name;
        }
        if ($name === null) {
            return $groupname;
        }
        if ($name === '') {
            return $groupname . '[' . $key . ']';
        }
        return $groupname . '[' . $name . ']';
    }

    /**
     * Adds to $submission what a browser submits for an element: every input
     * with its current value (unchecked boxes are not sent; a single select
     * with nothing selected sends its first option).
     *
     * Inputs locked by the form are included too: the form ignores them while
     * they stay locked, and keeps their values if they are unlocked.
     *
     * @param \HTML_QuickForm_element $element
     * @param string $name
     * @param array $submission
     */
    private function collect($element, string $name, array &$submission): void {
        $type = $element->getType();
        if (in_array($type, self::NOVALUE, true) || $name === '') {
            return;
        }
        if ($element instanceof \HTML_QuickForm_group) {
            foreach ($element->getElements() as $key => $child) {
                $this->collect($child, self::child_name($element, $child, $key, $name), $submission);
            }
            return;
        }

        $this->inputs[$name] = ['type' => 'other'];
        switch ($type) {
            case 'editor':
                // The page always sends text, format and a draft area.
                $value = (array) $element->getValue();
                $submission[$name] = [
                    'text' => (string) ($value['text'] ?? ''),
                    'format' => (int) ($value['format'] ?? FORMAT_HTML),
                    'itemid' => (int) ($value['itemid'] ?? 0) ?: file_get_unused_draft_itemid(),
                ];
                return;
            case 'checkbox':
                $this->inputs[$name] = ['type' => 'checkbox', 'on' => self::checked_value($element)];
                if ($element->getChecked()) {
                    $submission[$name] = self::checked_value($element);
                }
                return;
            case 'radio':
                $this->inputs[$name] = ['type' => 'radio'];
                if ($element->getChecked()) {
                    $submission[$name] = $element->getValue();
                }
                return;
            case 'advcheckbox':
                $values = self::prop($element, '_values') ?? ['', 1];
                $this->inputs[$name] = ['type' => 'advcheckbox', 'off' => $values[0], 'on' => $values[1]];
                $submission[$name] = $element->getValue();
                return;
        }

        if ($element instanceof \HTML_QuickForm_select || $element instanceof \MoodleQuickForm_selectgroups) {
            $multiple = $element->getMultiple();
            $this->inputs[$name] = ['type' => $multiple ? 'multiselect' : 'select'];
            $current = (array) $element->getValue();
            if ($element instanceof \MoodleQuickForm_autocomplete) {
                // Free-entry and AJAX lists: whatever is selected is sent.
                $selected = array_map('strval', array_values($current));
            } else {
                // The page marks an option selected when its value loosely
                // matches the current one ('80' for '80.00000'), and sends
                // that option's own value.
                $selected = [];
                foreach (self::raw_options($element) as $option) {
                    if (in_array((string) $option, $current)) {
                        $selected[] = (string) $option;
                    }
                }
            }
            if ($multiple) {
                if ($selected) {
                    $submission[$name] = $selected;
                }
            } else if ($selected) {
                $submission[$name] = end($selected);
            } else if ($options = self::raw_options($element)) {
                $submission[$name] = (string) reset($options);
            }
            return;
        }

        // An empty input is still sent, as an empty string.
        $submission[$name] = $element->getValue() ?? '';
    }

    /**
     * The value a checkbox submits when it is ticked.
     *
     * @param \HTML_QuickForm_checkbox $element
     * @return string|int
     */
    private static function checked_value($element) {
        $value = $element->getAttribute('value');
        return ($value === null || $value === '') ? 1 : $value;
    }

    /**
     * Reads disabledIf/hideIf rules into each field's dependencies.
     *
     * @param \MoodleQuickForm $qf
     */
    private function read_dependencies(\MoodleQuickForm $qf): void {
        [, $rules] = $qf->getLockOptionObject();
        $this->rules = [];
        foreach ($rules as $dependenton => $conditions) {
            $input = preg_replace('/\[\]$/', '', (string) $dependenton);
            $source = $this->owners[$input] ?? $input;
            foreach ($conditions as $condition => $values) {
                foreach ($values as $value => $effects) {
                    foreach ($effects as $effect => $dependents) {
                        $this->rules[] = [
                            'input' => $input,
                            'condition' => (string) $condition,
                            'value' => (string) $value,
                            'dependents' => array_map('strval', $dependents),
                        ];
                        foreach ($dependents as $dependent) {
                            $targets = $this->groups[$dependent] ?? [$this->owners[$dependent] ?? null];
                            foreach (array_filter($targets) as $target) {
                                if ($target === $source || !isset($this->fields[$target])) {
                                    continue;
                                }
                                $rule = [
                                    'effect' => $effect == \MoodleQuickForm::DEP_HIDE ? 'hidden' : 'disabled',
                                    'field' => $source,
                                    'input' => $input,
                                    'condition' => (string) $condition,
                                    'value' => (string) $value,
                                ];
                                $rule['onlyif'] = $this->only_if($rule);
                                $key = $rule['effect'] . '|' . $input . '|' . $condition . '|' . $value;
                                $this->fields[$target]['dependencies'][$key] = $rule;
                            }
                        }
                    }
                }
            }
        }
        foreach ($this->fields as $name => $field) {
            $this->fields[$name]['dependencies'] = array_values($field['dependencies']);
        }
    }

    /**
     * Human sentence for a dependency rule: when the field counts.
     *
     * @param array $rule
     * @return string
     */
    private function only_if(array $rule): string {
        $source = $rule['field'];
        $input = $rule['input'];
        $kind = $this->fields[$source]['kind'] ?? '';
        if ($input === $source . '[enabled]' && in_array($kind, ['date', 'datetime', 'duration'], true)) {
            $state = $rule['condition'] === 'checked' ? 'is null (off)' : 'is set (not null)';
            return "Only counts if {$source} {$state}";
        }

        $value = $rule['value'];
        if ($kind === 'boolean' && $input === $source) {
            $on = $rule['condition'] === 'notchecked'
                || ($rule['condition'] === 'eq' && $value === '0')
                || (in_array($rule['condition'], ['neq', 'ne'], true) && $value !== '0');
            if (in_array($rule['condition'], ['checked', 'notchecked', 'eq', 'neq', 'ne'], true)) {
                return "Only counts if {$source} is " . ($on ? '1 (on)' : '0 (off)');
            }
        }
        switch ($rule['condition']) {
            case 'notchecked':
                return "Only counts if {$input} is on";
            case 'checked':
                return "Only counts if {$input} is off";
            case 'eq':
                return "Only counts if {$input} is not '{$value}'";
            case 'in':
                return "Only counts if {$input} is not one of '" . str_replace('|', "', '", $value) . "'";
            case 'noitemselected':
                return "Only counts if {$input} has a value selected";
            case 'hide':
                return 'Never shown in the form (kept for compatibility)';
            default:
                // Neq, ne and any other condition: the form's script treats them as "not equal".
                return "Only counts if {$input} is '{$value}'";
        }
    }

    /**
     * Whether a disabledIf/hideIf rule applies to a submission, evaluated as
     * the form's JavaScript does in the browser (lib/form/form.js).
     *
     * @param array $rule input, condition and value of the rule.
     * @param array $submission
     * @return bool
     */
    private function rule_applies(array $rule, array $submission): bool {
        $input = $rule['input'];
        if (!isset($this->inputs[$input])) {
            // Not on the page (removed, or never added for this activity):
            // the script finds no element and the rule never applies.
            return false;
        }
        $expected = (string) $rule['value'];
        $type = $this->inputs[$input]['type'] ?? 'other';
        $current = $submission[$input] ?? null;
        $checked = null;
        $shown = null;
        if ($type === 'checkbox') {
            $checked = $current !== null;
            $shown = $checked ? (string) $this->inputs[$input]['on'] : null;
        } else if ($type === 'advcheckbox') {
            $checked = (string) $current === (string) $this->inputs[$input]['on'];
            $shown = (string) ($checked ? $this->inputs[$input]['on'] : $this->inputs[$input]['off']);
        } else if ($type !== 'multiselect') {
            $shown = $current === null ? ($type === 'radio' ? null : '') : (string) $current;
        }
        $selected = $type === 'multiselect' ? array_map('strval', (array) ($current ?? [])) : [];
        $values = explode('|', $expected);

        switch ($rule['condition']) {
            case 'notchecked':
                if ($type === 'radio') {
                    return $shown !== $expected;
                }
                return $checked === null ? true : !$checked;
            case 'checked':
                if ($type === 'radio') {
                    return $shown === $expected;
                }
                return (bool) $checked;
            case 'noitemselected':
                return $type === 'multiselect' && !$selected;
            case 'hide':
                return false;
            case 'eq':
                if ($type === 'multiselect') {
                    if ($values === ['']) {
                        return !$selected;
                    }
                    return count($selected) === count($values) && !array_diff($selected, $values);
                }
                return $shown !== null && $shown === $expected;
            case 'in':
                if ($type === 'multiselect') {
                    return !array_diff($selected ?: [''], $values);
                }
                return $shown !== null && in_array($shown, $values, true);
            default:
                if ($type === 'multiselect') {
                    if ($values === ['']) {
                        return (bool) $selected;
                    }
                    return count($selected) !== count($values) || (bool) array_diff($selected, $values);
                }
                return $shown !== null && $shown !== $expected;
        }
    }

    /**
     * Removes what the browser would not send: inputs disabled or hidden by
     * a disabledIf/hideIf rule. Module validation relies on that (a disabled
     * "grade to pass" or completion rule is not there to be checked).
     *
     * @param array $submission
     * @return array
     */
    private function without_disabled(array $submission): array {
        $disabled = [];
        foreach ($this->rules as $rule) {
            if ($this->rule_applies($rule, $submission)) {
                foreach ($rule['dependents'] as $dependent) {
                    $disabled[$dependent] = true;
                }
            }
        }
        foreach (array_keys($submission) as $name) {
            $base = preg_replace('/\[\]$/', '', (string) $name);
            foreach (array_keys($disabled) as $dependent) {
                if ($base === $dependent || str_starts_with($base, $dependent . '[')) {
                    unset($submission[$name]);
                    break;
                }
            }
        }
        return $submission;
    }

    /**
     * Resolves a settings key to a field name; null for a raw input inside a
     * composite field. Rejects unknown names.
     *
     * @param string $key
     * @return string|null
     */
    private function resolve(string $key): ?string {
        if (isset($this->fields[$key])) {
            return $key;
        }
        if (isset(self::ALIASES[$key], $this->fields[self::ALIASES[$key]])) {
            return self::ALIASES[$key];
        }
        $owner = $this->owners[$key] ?? null;
        if ($owner !== null && $owner !== $key && isset($this->fields[$owner])) {
            return null;
        }
        reject::because('error_settingunknown', (object) ['name' => $key, 'modname' => $this->modname]);
    }

    /**
     * Writes a normalised value into the submission, as the form's inputs expect it.
     *
     * @param array $submission
     * @param array $field
     * @param mixed $value
     * @param string[] $warnings
     */
    private function overlay(array &$submission, array $field, $value, array &$warnings): void {
        $name = $field['name'];
        $element = $field['element'];

        switch ($field['kind']) {
            case 'boolean':
                $on = self::boolean($name, $value);
                if ($field['type'] === 'advcheckbox') {
                    $values = self::prop($element, '_values') ?? ['', 1];
                    $submission[$name] = $values[$on ? 1 : 0];
                } else if ($on) {
                    $submission[$name] = self::checked_value($element);
                } else {
                    unset($submission[$name]);
                }
                return;

            case 'select':
                $submission[$name] = $this->option_value($field, $value);
                return;

            case 'multiselect':
                $list = $value === null ? [] : (is_array($value) ? array_values($value) : [$value]);
                $submission[$name] = array_map(fn($one) => $this->option_value($field, $one), $list);
                if ($submission[$name] === []) {
                    unset($submission[$name]);
                }
                return;

            case 'tags':
                if (is_string($value)) {
                    $value = array_filter(array_map('trim', explode(',', $value)), 'strlen');
                }
                if ($value !== null && !is_array($value)) {
                    self::bad($name, 'expected an array of tag names');
                }
                $submission[$name] = array_values(array_map('strval', (array) $value));
                return;

            case 'int':
                if ($value === null || $value === '') {
                    $submission[$name] = '';
                    return;
                }
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    self::bad($name, 'expected an integer');
                }
                $submission[$name] = (string) (int) $value;
                return;

            case 'float':
                if ($value === null || $value === '') {
                    $submission[$name] = '';
                    return;
                }
                if (!is_numeric($value)) {
                    self::bad($name, 'expected a number');
                }
                $submission[$name] = $field['paramtype'] === PARAM_LOCALISEDFLOAT
                    ? format_float((float) $value, -1)
                    : (string) (float) $value;
                return;

            case 'text':
            case 'textarea':
                if ($name === 'availabilityconditionsjson' && (is_array($value) || is_object($value))) {
                    $value = json_encode($value);
                }
                if ($value !== null && !is_scalar($value)) {
                    self::bad($name, 'expected a text');
                }
                $submission[$name] = $value === null ? '' : (string) $value;
                return;

            case 'html':
                $current = is_array($submission[$name] ?? null) ? $submission[$name] : [];
                $format = FORMAT_HTML;
                if (is_array($value)) {
                    $format = (int) ($value['format'] ?? FORMAT_HTML);
                    $value = $value['text'] ?? '';
                }
                if ($value !== null && !is_scalar($value)) {
                    self::bad($name, 'expected an HTML text');
                }
                $submission[$name] = [
                    'text' => (string) $value,
                    'format' => $format,
                    'itemid' => $current['itemid'] ?? file_get_unused_draft_itemid(),
                ];
                return;

            case 'date':
            case 'datetime':
                $this->overlay_date($submission, $field, $value, $warnings);
                return;

            case 'duration':
                $this->overlay_duration($submission, $field, $value);
                return;

            case 'grade':
                $this->overlay_grade($submission, $field, $value);
                return;

            case 'files':
            case 'file':
                $this->overlay_files($submission, $field, $value);
                return;
        }

        self::bad($name, 'this kind of field cannot be set');
    }

    /**
     * Date or date-time selector: a timestamp, or null to switch it off.
     *
     * @param array $submission
     * @param array $field
     * @param mixed $value
     * @param string[] $warnings
     */
    private function overlay_date(array &$submission, array $field, $value, array &$warnings): void {
        $name = $field['name'];
        $options = self::prop($field['element'], '_options') ?? [];
        $optional = !empty($options['optional']);

        if ($value === null || $value === 0 || $value === '0' || $value === false) {
            if (!$optional) {
                self::bad($name, 'this date is required: pass a unix timestamp');
            }
            unset($submission[$name . '[enabled]']);
            return;
        }
        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            self::bad($name, 'expected a unix timestamp in seconds, or null');
        }

        $calendar = \core_calendar\type_factory::get_calendar_instance();
        $date = $calendar->timestamp_to_date_array((int) $value, $options['timezone'] ?? 99);
        $start = (int) ($options['startyear'] ?? $calendar->get_min_year());
        $stop = (int) ($options['stopyear'] ?? $calendar->get_max_year());
        if ($date['year'] < $start || $date['year'] > $stop) {
            self::bad($name, "the year must be between {$start} and {$stop}");
        }
        $submission[$name . '[day]'] = $date['mday'];
        $submission[$name . '[month]'] = $date['mon'];
        $submission[$name . '[year]'] = $date['year'];
        if ($field['kind'] === 'datetime') {
            $step = max(1, (int) ($options['step'] ?? 1));
            if ($date['minutes'] % $step) {
                $warnings[] = get_string('warning_minutesrounded', 'local_mcpconnector', (object) [
                    'name' => $name,
                    'step' => $step,
                ]);
            }
            $submission[$name . '[hour]'] = $date['hours'];
            $submission[$name . '[minute]'] = $date['minutes'] - ($date['minutes'] % $step);
        }
        if ($optional) {
            $submission[$name . '[enabled]'] = 1;
        }
    }

    /**
     * Duration: seconds, or null to switch it off.
     *
     * @param array $submission
     * @param array $field
     * @param mixed $value
     */
    private function overlay_duration(array &$submission, array $field, $value): void {
        $name = $field['name'];
        $element = $field['element'];
        $optional = !empty((self::prop($element, '_options') ?? [])['optional']);

        if ($value === null || $value === false) {
            if ($optional) {
                unset($submission[$name . '[enabled]']);
                return;
            }
            $value = 0;
        }
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 0) {
            self::bad($name, 'expected a whole number of seconds (0 or more), or null');
        }
        [$number, $unit] = $element->seconds_to_unit((int) $value);
        $units = \Closure::bind(fn() => $this->get_units_used(), $element, get_class($element))();
        if (!isset($units[$unit])) {
            self::bad($name, 'it must be a whole number of ' . implode(', ', array_map('strval', $units)));
        }
        $submission[$name . '[number]'] = $number;
        $submission[$name . '[timeunit]'] = $unit;
        if ($optional) {
            $submission[$name . '[enabled]'] = 1;
        }
    }

    /**
     * Grade (modgrade): above 0 the maximum points, below 0 minus a scale id, 0 no grade.
     *
     * @param array $submission
     * @param array $field
     * @param mixed $value
     */
    private function overlay_grade(array &$submission, array $field, $value): void {
        $name = $field['name'];
        if (!is_numeric($value)) {
            self::bad($name, 'expected a number: above 0 maximum points, below 0 minus a scale id, 0 no grade');
        }
        $value = (float) $value;
        if ($value == 0) {
            $submission[$name . '[modgrade_type]'] = 'none';
        } else if ($value > 0) {
            $submission[$name . '[modgrade_type]'] = 'point';
            $submission[$name . '[modgrade_point]'] = format_float($value, -1);
        } else {
            $scaleid = (string) (int) -$value;
            $scales = array_map(fn($option) => (string) -((int) $option['value']), $field['alloptions']);
            if (!in_array($scaleid, $scales, true)) {
                self::bad($name, 'scale ' . $scaleid . ' is not available here (options lists the valid ones)');
            }
            $submission[$name . '[modgrade_type]'] = 'scale';
            $submission[$name . '[modgrade_scale]'] = $scaleid;
        }
    }

    /**
     * File manager or picker: the files are downloaded from HTTPS URLs into a
     * new draft area that replaces the current files. An empty list removes them.
     *
     * @param array $submission
     * @param array $field
     * @param mixed $value
     */
    private function overlay_files(array &$submission, array $field, $value): void {
        $name = $field['name'];
        if ($value === null) {
            $value = [];
        }
        if (is_string($value) || (is_array($value) && isset($value['url']))) {
            $value = [$value];
        }
        if (!is_array($value)) {
            self::bad($name, 'expected an HTTPS URL or a list of them ({"url": ..., "filename": ...} also works)');
        }
        $options = self::prop($field['element'], '_options') ?? [];
        $max = $field['kind'] === 'file' ? 1 : (int) ($options['maxfiles'] ?? -1);
        if ($max > 0 && count($value) > $max) {
            self::bad($name, "at most {$max} file(s)");
        }

        $draftitemid = file_get_unused_draft_itemid();
        $used = [];
        foreach (array_values($value) as $i => $file) {
            $url = is_array($file) ? (string) ($file['url'] ?? '') : (string) $file;
            $filename = is_array($file) && isset($file['filename']) ? (string) $file['filename'] : null;
            $filename = clean_param($filename ?? basename((string) parse_url($url, PHP_URL_PATH)), PARAM_FILE);
            if ($filename === '') {
                $filename = 'file' . ($i + 1) . '.bin';
            }
            // Two URLs with the same file name: number the second.
            $base = $filename;
            for ($n = 2; isset($used[$filename]); $n++) {
                $dot = strrpos($base, '.');
                $filename = $dot === false ? "{$base}-{$n}" : substr($base, 0, $dot) . "-{$n}" . substr($base, $dot);
            }
            $used[$filename] = true;
            url_file::fetch_to_draft($url, $filename, $filename, null, $draftitemid);
        }
        $submission[$name] = $draftitemid;
    }

    /**
     * The submitted value for a select, given its value or its exact label.
     *
     * @param array $field
     * @param mixed $value
     * @return string
     */
    private function option_value(array $field, $value): string {
        if (!is_scalar($value) && $value !== null) {
            self::bad($field['name'], 'expected one of the option values');
        }
        if (is_bool($value)) {
            $value = (int) $value;
        }
        $value = (string) $value;
        foreach ($field['alloptions'] as $option) {
            if ($option['value'] === $value) {
                return $value;
            }
        }
        foreach ($field['alloptions'] as $option) {
            if (\core_text::strtolower($option['label']) === \core_text::strtolower($value)) {
                return $option['value'];
            }
        }
        $element = $field['element'];
        if ($element instanceof \MoodleQuickForm_autocomplete) {
            // Free entry or options fetched by AJAX: the form validates it.
            return $value;
        }
        $valid = array_map(fn($option) => "'{$option['value']}' ({$option['label']})", array_slice($field['alloptions'], 0, 30));
        self::bad($field['name'], "'{$value}' is not a valid option; valid: " . implode(', ', $valid));
    }

    /**
     * Normalised value of every field for a submission.
     *
     * @param array $submission
     * @return array<string,mixed>
     */
    private function values_of(array $submission): array {
        $values = [];
        foreach ($this->fields as $name => $field) {
            $values[$name] = $this->value_of($field, $submission);
        }
        return $values;
    }

    /**
     * Normalised value of one field for a submission.
     *
     * @param array $field
     * @param array $submission
     * @return mixed
     */
    private function value_of(array $field, array $submission) {
        $name = $field['name'];
        $raw = $submission[$name] ?? null;
        $element = $field['element'];

        switch ($field['kind']) {
            case 'boolean':
                if ($field['type'] === 'advcheckbox') {
                    $values = self::prop($element, '_values') ?? ['', 1];
                    return (string) $raw === (string) $values[1] ? 1 : 0;
                }
                return $raw !== null && (string) $raw !== '' && (string) $raw !== '0' ? 1 : 0;

            case 'select':
                return self::typed($field, $raw);

            case 'multiselect':
                return array_map(fn($one) => self::typed($field, $one), array_values((array) ($raw ?? [])));

            case 'tags':
                return array_values(array_map('strval', (array) ($raw ?? [])));

            case 'int':
                return ($raw === null || $raw === '') ? null : (int) $raw;

            case 'float':
                return ($raw === null || $raw === '') ? null : (float) unformat_float($raw);

            case 'text':
            case 'textarea':
                return (string) ($raw ?? '');

            case 'html':
                $text = is_array($raw) ? (string) ($raw['text'] ?? '') : (string) ($raw ?? '');
                // Embedded files point at the user's draft area while editing;
                // compare them as they are stored.
                return preg_replace('~https?://[^"\'\s]*?/draftfile\.php/\d+/user/draft/\d+/~', '@@PLUGINFILE@@/', $text);

            case 'date':
            case 'datetime':
                $options = self::prop($element, '_options') ?? [];
                if (!empty($options['optional']) && empty($submission[$name . '[enabled]'])) {
                    return null;
                }
                if (!isset($submission[$name . '[year]'])) {
                    return null;
                }
                $calendar = \core_calendar\type_factory::get_calendar_instance();
                $hour = $field['kind'] === 'datetime' ? (int) ($submission[$name . '[hour]'] ?? 0) : 0;
                $minute = $field['kind'] === 'datetime' ? (int) ($submission[$name . '[minute]'] ?? 0) : 0;
                $date = $calendar->convert_to_gregorian(
                    (int) $submission[$name . '[year]'],
                    (int) $submission[$name . '[month]'],
                    (int) $submission[$name . '[day]'],
                    $hour,
                    $minute
                );
                return (int) make_timestamp(
                    $date['year'],
                    $date['month'],
                    $date['day'],
                    $date['hour'],
                    $date['minute'],
                    0,
                    $options['timezone'] ?? 99,
                    true
                );

            case 'duration':
                $options = self::prop($element, '_options') ?? [];
                if (!empty($options['optional']) && empty($submission[$name . '[enabled]'])) {
                    return null;
                }
                $number = (float) unformat_float($submission[$name . '[number]'] ?? 0);
                $unit = (int) ($submission[$name . '[timeunit]'] ?? ($options['defaultunit'] ?? 60));
                return (int) round($number * $unit);

            case 'grade':
                $type = $submission[$name . '[modgrade_type]'] ?? 'none';
                if ($type === 'point') {
                    return (float) unformat_float($submission[$name . '[modgrade_point]'] ?? 0);
                }
                if ($type === 'scale') {
                    return -1 * (int) ($submission[$name . '[modgrade_scale]'] ?? 0);
                }
                return 0;

            case 'files':
            case 'file':
                return self::draft_files((int) $raw);
        }

        return $raw;
    }

    /**
     * Converts a select value to int when the select holds integers.
     *
     * @param array $field
     * @param mixed $raw
     * @return int|string|null
     */
    private static function typed(array $field, $raw) {
        if ($raw === null) {
            return null;
        }
        $raw = (string) $raw;
        $numeric = $field['paramtype'] === PARAM_INT || ($field['alloptions'] && array_reduce(
            $field['alloptions'],
            fn($carry, $option) => $carry && preg_match('/^-?\d+$/', $option['value']),
            true
        ));
        return $numeric && preg_match('/^-?\d+$/', $raw) ? (int) $raw : $raw;
    }

    /**
     * File names in a draft area of the current user.
     *
     * @param int $draftitemid
     * @return string[]
     */
    private static function draft_files(int $draftitemid): array {
        global $USER;
        if ($draftitemid <= 0) {
            return [];
        }
        $files = get_file_storage()->get_area_files(
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $draftitemid,
            'filepath, filename',
            false
        );
        return array_values(array_map(fn($file) => ltrim($file->get_filepath() . $file->get_filename(), '/'), $files));
    }

    /**
     * The before/after list of what differs.
     *
     * @param array $before
     * @param array $after
     * @param array $inactive Field names the form disables (skipped).
     * @return array<int,array{name: string, label: string, before: string, after: string}>
     */
    private function changes(array $before, array $after, array $inactive = []): array {
        $changes = [];
        foreach ($after as $name => $value) {
            if (!array_key_exists($name, $before) && !isset($this->fields[$name])) {
                continue;
            }
            if (isset($inactive[$name])) {
                continue;
            }
            $old = $before[$name] ?? null;
            if (!self::same($old, $value)) {
                $changes[] = [
                    'name' => $name,
                    'label' => $this->fields[$name]['label'] ?? $name,
                    'before' => self::json($old),
                    'after' => self::json($value),
                ];
            }
        }
        return $changes;
    }

    /**
     * Rejects with every validation error the form reported, per field;
     * the fields the call did not touch are reported as stored values, with
     * the settings that would fix them.
     *
     * @param \moodleform $form
     * @param array $touched Field names the call set (name => true).
     * @param array $values Normalised values that were submitted.
     */
    private function reject_invalid(\moodleform $form, array $touched, array $values): void {
        $qf = \Closure::bind(fn() => $this->_form, $form, \moodleform::class)();
        $errors = [];
        foreach ($qf->_errors as $element => $message) {
            if (isset($this->owners[$element])) {
                $names = [$this->owners[$element]];
            } else if (isset($this->groups[$element])) {
                $names = $this->groups[$element];
            } else {
                $names = [(string) $element];
            }
            $message = self::text((string) $message);
            $name = implode('/', $names);
            $known = array_values(array_filter($names, fn($n) => isset($this->fields[$n])));
            if ($known && !array_intersect_key(array_flip($known), $touched)) {
                // A value saved earlier (often restored from an older site)
                // that the form refuses now: say so, and how to fix it in the
                // same call, or the caller blames the field it did change.
                $errors[] = get_string('error_settingstored', 'local_mcpconnector', (object) [
                    'name' => $name,
                    'message' => $message,
                    'fix' => implode(
                        ' ' . get_string('fixhint_or', 'local_mcpconnector') . ' ',
                        array_map(fn($n) => $this->fix_hint($n, $values[$n] ?? null), $known)
                    ),
                ]);
                continue;
            }
            $errors[] = $name . ': ' . $message;
        }
        if (!$errors) {
            $errors[] = 'the form did not accept the submission';
        }
        reject::because('error_settingsinvalid', (object) [
            'modname' => $this->modname,
            'errors' => implode('; ', array_unique($errors)),
        ]);
    }

    /**
     * An option value as JSON would carry it (numbers as numbers).
     *
     * @param array $field
     * @param string $value
     * @return int|string
     */
    private static function typed_option(array $field, $value) {
        return is_numeric($value) && (string) (int) $value === (string) $value ? (int) $value : (string) $value;
    }

    /**
     * A settings snippet that changes a field away from its current value.
     *
     * @param string $name
     * @param mixed $current Normalised current value.
     * @return string
     */
    private function fix_hint(string $name, $current): string {
        $field = $this->fields[$name];
        switch ($field['kind']) {
            case 'boolean':
                $value = empty($current) ? '1' : '0';
                break;
            case 'select':
                $others = array_values(array_filter(
                    array_column($field['alloptions'], 'value'),
                    fn($v) => (string) $v !== (string) $current
                ));
                $value = count($others) === 1
                    ? json_encode(self::typed_option($field, $others[0]))
                    : '<one of ' . implode(', ', array_slice($others, 0, 10)) . '>';
                break;
            case 'int':
                $value = '<integer>';
                break;
            case 'float':
                $value = '<number>';
                break;
            case 'date':
            case 'datetime':
                $value = '<timestamp or null>';
                break;
            case 'duration':
                $value = '<seconds or null>';
                break;
            default:
                $value = '<' . $this->format_hint($field) . '>';
        }
        return '{"' . $name . '": ' . $value . '}';
    }

    /**
     * How a field's value is written, for a model reading describe().
     *
     * @param array $field
     * @return string
     */
    private function format_hint(array $field): string {
        $options = self::prop($field['element'], '_options') ?? [];
        $optional = !empty($options['optional']);
        switch ($field['kind']) {
            case 'boolean':
                return '1 (on) or 0 (off)';
            case 'select':
                return 'one of options[].value (the exact label also works)';
            case 'multiselect':
                return 'array of options[].value';
            case 'tags':
                return 'array of tag names';
            case 'int':
                return 'integer';
            case 'float':
                return 'number (use a dot for decimals)';
            case 'textarea':
                return $field['name'] === 'availabilityconditionsjson'
                    ? 'availability JSON tree as a string ("" = no restrictions)'
                    : 'plain text (several lines allowed)';
            case 'html':
                return 'HTML text';
            case 'date':
                return 'unix timestamp in seconds (the day is kept, time is midnight in the user timezone)'
                    . ($optional ? ', or null to switch it off' : '');
            case 'datetime':
                return 'unix timestamp in seconds' . ($optional ? ', or null to switch it off' : '');
            case 'duration':
                return 'seconds' . ($optional ? ', or null to switch it off' : '');
            case 'grade':
                return 'number: above 0 = maximum points, below 0 = minus the id of a scale (see options), 0 = no grade';
            case 'files':
                return 'list of HTTPS URLs the server downloads (or {"url","filename"} objects); replaces the current files, '
                    . '[] removes them' . (!empty($options['maxfiles']) && $options['maxfiles'] > 0
                        ? '; at most ' . $options['maxfiles'] : '')
                    . '. The value lists the current file names';
            case 'file':
                return 'one HTTPS URL the server downloads; the value lists the current file name';
            default:
                return 'text';
        }
    }

    /**
     * The option values of a select, in order.
     *
     * @param \HTML_QuickForm_element $element
     * @return array
     */
    private static function raw_options($element): array {
        $values = [];
        if ($element instanceof \MoodleQuickForm_selectgroups) {
            foreach ($element->_optGroups as $group) {
                foreach ($group['options'] as $option) {
                    $values[] = $option['attr']['value'];
                }
            }
            return $values;
        }
        foreach ($element->_options ?? [] as $option) {
            $values[] = $option['attr']['value'];
        }
        return $values;
    }

    /**
     * The options of a select, as value/label pairs (scales as negative ids for grades).
     *
     * @param \HTML_QuickForm_select $element
     * @return array<int,array{value: string, label: string}>
     */
    private static function options($element): array {
        $options = [];
        if ($element instanceof \MoodleQuickForm_selectgroups) {
            foreach ($element->_optGroups as $group) {
                foreach ($group['options'] as $option) {
                    $options[] = [
                        'value' => (string) $option['attr']['value'],
                        'label' => self::text($group['text'] . ' / ' . $option['text']),
                    ];
                }
            }
            return $options;
        }
        foreach ($element->_options ?? [] as $option) {
            $options[] = ['value' => (string) $option['attr']['value'], 'label' => self::text((string) $option['text'])];
        }
        return $options;
    }

    /**
     * Rejects a value that does not fit its field.
     *
     * @param string $name
     * @param string $reason
     */
    private static function bad(string $name, string $reason): void {
        reject::because('error_settingvalue', (object) ['name' => $name, 'reason' => $reason]);
    }

    /**
     * Reads a boolean the way a model may write it.
     *
     * @param string $name
     * @param mixed $value
     * @return bool
     */
    private static function boolean(string $name, $value): bool {
        if (is_bool($value) || $value === null) {
            return (bool) $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value != 0;
        }
        $value = strtolower(trim((string) $value));
        if (in_array($value, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($value, ['0', 'false', 'no', 'off', ''], true)) {
            return false;
        }
        self::bad($name, 'expected 1 or 0');
    }

    /**
     * Turns input names (a[b][c]) into the nested array a request carries.
     *
     * @param array $flat
     * @return array
     */
    private static function nest(array $flat): array {
        $nested = [];
        foreach ($flat as $name => $value) {
            $keys = explode('[', str_replace(']', '', (string) $name));
            $target = &$nested;
            foreach ($keys as $key) {
                if (!isset($target[$key]) || !is_array($target[$key])) {
                    $target[$key] = [];
                }
                $target = &$target[$key];
            }
            $target = is_array($value) && is_array($target) && $target ? array_replace($target, $value) : $value;
            unset($target);
        }
        return $nested;
    }

    /**
     * Reads a non-public property of a form element.
     *
     * @param object $object
     * @param string $property
     * @return mixed
     */
    private static function prop($object, string $property) {
        $read = function () use ($property) {
            return $this->$property ?? null;
        };
        return \Closure::bind($read, $object, get_class($object))();
    }

    /**
     * Plain text from a form label or message.
     *
     * @param string $html
     * @return string
     */
    private static function text(string $html): string {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br />', '</p>'], ' ', $html)), ENT_QUOTES, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * The help text inside a rendered help icon.
     *
     * @param string $html
     * @return string
     */
    private static function help(string $html): string {
        if ($html === '' || !preg_match('/data-(?:bs-)?content="([^"]*)"/', $html, $match)) {
            return '';
        }
        $help = self::text(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'));
        // The popover ends with a "More help" link to the documentation.
        return trim(preg_replace('/\s*' . preg_quote(get_string('morehelp'), '/') . '\s*$/u', '', $help));
    }

    /**
     * Whether two normalised values are equal.
     *
     * @param mixed $a
     * @param mixed $b
     * @return bool
     */
    private static function same($a, $b): bool {
        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a == (float) $b;
        }
        return self::json($a) === self::json($b);
    }

    /**
     * JSON for a normalised value.
     *
     * @param mixed $value
     * @return string
     */
    private static function json($value): string {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
