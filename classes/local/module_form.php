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

    /**
     * Settings of a module that its settings form does not hold, but that
     * settings takes and describe() lists like the form's own fields: the
     * module saves them with its own API. modname => names.
     * mod_coursecertificate's automatic sending is a switch on the activity
     * page (mod_coursecertificate_update_automaticsend), not a form field.
     */
    private const OUTSIDE_FORM = ['coursecertificate' => ['automaticsend']];

    /** The form section the settings of OUTSIDE_FORM are listed in. */
    private const OUTSIDE_FORM_SECTION = 'general';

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
     * The settings of this module that its form does not hold (OUTSIDE_FORM).
     *
     * @return string[]
     */
    private function outside_form(): array {
        if ($this->modname === 'coursecertificate' && !class_exists('\\mod_coursecertificate\\external')) {
            return [];
        }
        return self::OUTSIDE_FORM[$this->modname] ?? [];
    }

    /**
     * The current value of a setting kept outside the form (its default for
     * a new activity).
     *
     * @param string $name
     * @return int
     */
    private function outside_value(string $name): int {
        global $DB;
        if (!$this->cm) {
            return 0;
        }
        return (int) (bool) $DB->get_field($this->modname, $name, ['id' => $this->cm->instance], MUST_EXIST);
    }

    /**
     * Describes the fields, the settings kept outside the form included.
     *
     * @param string[] $sections
     * @param string[] $names
     * @return array{sections: array, fields: array, unsupported: array}
     */
    public function describe(array $sections = [], array $names = []): array {
        $outside = $this->outside_form();
        $asked = $names ? array_values(array_intersect($names, $outside)) : $outside;
        $inform = array_values(array_diff($names, $outside));
        $described = parent::describe($sections, $inform);
        if ($names && !$inform) {
            // Only settings kept outside the form were asked for.
            $described['fields'] = [];
        }
        if ($sections && !in_array(self::OUTSIDE_FORM_SECTION, $sections, true)) {
            $asked = [];
        }
        foreach ($outside as $name) {
            foreach ($described['sections'] as &$section) {
                if ($section['name'] === self::OUTSIDE_FORM_SECTION) {
                    $section['fieldcount']++;
                }
            }
            unset($section);
            if (!in_array($name, $asked, true)) {
                continue;
            }
            $described['fields'][] = [
                'name' => $name,
                'label' => get_string('field_' . $name, 'local_mcpconnector'),
                'help' => get_string('field_' . $name . '_help', 'local_mcpconnector'),
                'type' => 'boolean',
                'format' => '1 (on) or 0 (off)',
                'value' => json_encode($this->outside_value($name)),
                'required' => false,
                'advanced' => false,
                'locked' => false,
                'section' => self::OUTSIDE_FORM_SECTION,
                'options' => [],
                'optionstruncated' => false,
                'dependencies' => [],
            ];
        }
        return $described;
    }

    /**
     * Applies the settings, saving those kept outside the form with the
     * module's own API once the form has saved, in the same transaction.
     *
     * @param array $settings
     * @param bool $validateonly
     * @param array $inputs
     * @return array
     */
    public function apply(array $settings, bool $validateonly = false, array $inputs = []): array {
        global $DB;

        $outside = [];
        foreach ($this->outside_form() as $name) {
            if (array_key_exists($name, $settings)) {
                $outside[$name] = (int) self::boolean($name, $settings[$name]);
                unset($settings[$name]);
            }
        }
        if (!$outside) {
            return parent::apply($settings, $validateonly, $inputs);
        }

        if ($validateonly) {
            $result = parent::apply($settings, true, $inputs);
            foreach ($outside as $name => $value) {
                $before = $this->outside_value($name);
                if ($before !== $value) {
                    $result['changes'][] = [
                        'name' => $name,
                        'label' => get_string('field_' . $name, 'local_mcpconnector'),
                        'before' => json_encode($before),
                        'after' => json_encode($value),
                    ];
                }
            }
            return $result;
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            $result = parent::apply($settings, false, $inputs);
            foreach ($outside as $name => $value) {
                $saved = $this->save_outside($name, (int) $result['instanceid'], $value);
                $result['changes'] = array_merge($result['changes'], $saved);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        return $result;
    }

    /**
     * Saves a setting kept outside the form with the module's own API.
     *
     * @param string $name
     * @param int $instanceid
     * @param int $value
     * @return array Changes.
     */
    private function save_outside(string $name, int $instanceid, int $value): array {
        if ($this->modname === 'coursecertificate' && $name === 'automaticsend') {
            return \local_mcpconnector\external\create_coursecertificate::save_automaticsend($instanceid, (bool) $value);
        }
        throw new \coding_exception("No way to save {$this->modname} {$name}");
    }

    /**
     * Why the activity's settings form lacks a field that moodleform_mod
     * leaves out under known conditions of the course, the site or the user.
     *
     * @param string $name
     * @return string|null
     */
    protected function missing_reason(string $name): ?string {
        global $CFG;

        $reason = null;
        if (strpos($name, 'completion') === 0) {
            // The whole "Completion conditions" section (completion,
            // completionview, completionsubmit, completionusegrade…) is only
            // there while completion tracking is on, on the site and in the course.
            if (empty($CFG->enablecompletion)) {
                $reason = 'settingmissing_completionsite';
            } else if (empty($this->course_record()->enablecompletion)) {
                $reason = 'settingmissing_completioncourse';
            }
        } else if ($name === 'availability' || $name === 'availabilityconditionsjson') {
            if (empty($CFG->enableavailability)) {
                $reason = 'settingmissing_availability';
            }
        } else if ($name === 'tags') {
            if (!\core_tag_tag::is_enabled('core', 'course_modules')) {
                $reason = 'settingmissing_tags';
            }
        } else if (preg_match('/^outcome_\d+$/', $name)) {
            if (empty($CFG->enableoutcomes)) {
                $reason = 'settingmissing_outcomes';
            }
        } else if ($name === 'downloadcontent') {
            if (empty($CFG->downloadcoursecontentallowed)) {
                $reason = 'settingmissing_downloadcontent';
            }
        } else if ($name === 'lang') {
            if (!has_capability('moodle/course:setforcedlanguage', \context_course::instance($this->course->id))) {
                $reason = 'settingmissing_lang';
            }
        } else if (in_array($name, ['competencies', 'competency_rule', 'override_grade'], true)) {
            if (!get_config('core_competency', 'enabled')) {
                $reason = 'settingmissing_competencies';
            }
        }

        return $reason === null ? null : get_string($reason, 'local_mcpconnector', (object) [
            'courseid' => (int) $this->course->id,
        ]);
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
        $this->set_up_page(new \moodle_url('/course/modedit.php', $this->cm
            ? ['update' => $this->cm->id]
            : ['add' => $this->modname, 'course' => $this->course->id, 'section' => $this->sectionnum]));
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
     * The validate_only parameter, naming the form that checks the values.
     *
     * Shared by every function with settings, so each names its own form: an
     * activity's settings form, a block's configuration form, the course
     * reset form…
     *
     * @param string $form The form that checks the values, e.g. "the block's own configuration form".
     * @return \core_external\external_value
     */
    public static function validate_only_parameter(string $form): \core_external\external_value {
        return new \core_external\external_value(
            PARAM_BOOL,
            'true = check the values with ' . $form . ' and report in changes what would be saved, '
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
