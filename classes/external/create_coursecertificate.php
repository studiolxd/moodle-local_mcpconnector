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
use local_mcpconnector\local\activity_settings;
use local_mcpconnector\local\module_form;
use local_mcpconnector\local\reject;

/**
 * Create a course certificate (mod_coursecertificate, with tool_certificate).
 *
 * Builds the activity through its own settings form, with readable
 * parameters: the template (checked to exist and be usable in the course),
 * automatic sending, the expiry date, access restrictions and completion.
 * Automatic sending is not part of the form: it is saved with the
 * module's own API right after the form, in the same transaction.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class create_coursecertificate extends external_api {
    /** expiry.type => tool_certificate\certificate::DATE_EXPIRATION_*. */
    private const EXPIRY_TYPES = ['never' => 0, 'date' => 1, 'after' => 2];

    /**
     * The certificate parameters shared with update_coursecertificate.
     *
     * @return array<string,\core_external\external_description>
     */
    public static function certificate_parameters(): array {
        return [
            'template' => new external_value(
                PARAM_INT,
                'Certificate template id, from local_mcpconnector_list_certificate_templates. Cannot change once '
                . 'certificates have been issued from this activity',
                VALUE_DEFAULT,
                null
            ),
            'automaticsend' => new external_value(
                PARAM_BOOL,
                'true = issue and email the certificate automatically to every student who can access the activity '
                . '(its access restrictions decide when); false = students get it when they open the activity',
                VALUE_DEFAULT,
                null
            ),
            'expiry' => new external_single_structure([
                'type' => new external_value(
                    PARAM_ALPHA,
                    "Required: 'never', 'date' (expires on a fixed date) or 'after' (expires some time after being issued)",
                    VALUE_OPTIONAL
                ),
                'date' => new external_value(PARAM_INT, "type 'date': the expiry date, unix timestamp", VALUE_OPTIONAL),
                'seconds' => new external_value(
                    PARAM_INT,
                    "type 'after': time after issue, in seconds; whole days or weeks (86400 = 1 day)",
                    VALUE_OPTIONAL
                ),
            ], 'When issued certificates expire (omit to keep)', VALUE_DEFAULT, []),
            'availability' => new external_value(
                PARAM_RAW,
                'Access restrictions (who gets the certificate and when): Moodle availability JSON tree as a '
                . 'STRING, e.g. {"op":"&","c":[{"type":"completion","cm":123,"e":1}],"showc":[true]}. '
                . 'Empty string removes them',
                VALUE_DEFAULT,
                null
            ),
            'completion' => new external_value(
                PARAM_INT,
                'Activity completion: 0 none, 1 students mark it manually, 2 automatic (see completionview)',
                VALUE_DEFAULT,
                null
            ),
            'completionview' => new external_value(
                PARAM_BOOL,
                'With automatic completion: completed when the student views the activity',
                VALUE_DEFAULT,
                null
            ),
        ];
    }

    /**
     * The certificate parameters as form settings; checks the template and the expiry.
     *
     * @param array $params Validated parameters.
     * @param \context $context Course or module context (where the template must be usable).
     * @param \stdClass|null $current The coursecertificate record, on update.
     * @return array
     */
    public static function certificate_settings(array $params, \context $context, ?\stdClass $current = null): array {
        if (!class_exists('\tool_certificate\permission')) {
            reject::because('error_certificatetoolmissing');
        }
        $settings = [];
        if ($params['template'] !== null && (!$current || (int) $current->template !== $params['template'])) {
            $visible = \tool_certificate\permission::get_visible_templates($context);
            if (!isset($visible[$params['template']])) {
                reject::because('error_certtemplatenotavailable', (object) [
                    'id' => $params['template'],
                    'valid' => implode(', ', array_map(fn($t) => $t->id . ' (' . format_string($t->name) . ')', $visible))
                        ?: '-',
                ]);
            }
            if ($current && self::issues($current) > 0) {
                reject::because('error_certtemplatehasissues', self::issues($current));
            }
            $settings['template'] = $params['template'];
        }

        $expiry = $params['expiry'] ?? [];
        if ($expiry) {
            $type = $expiry['type'] ?? '';
            if (!isset(self::EXPIRY_TYPES[$type])) {
                reject::because('error_settingvalue', (object) [
                    'name' => 'expiry.type',
                    'reason' => "must be 'never', 'date' or 'after'",
                ]);
            }
            $settings['expirydatetype'] = self::EXPIRY_TYPES[$type];
            if ($type === 'date') {
                if (empty($expiry['date'])) {
                    reject::because('error_settingvalue', (object) [
                        'name' => 'expiry.date',
                        'reason' => "required with type 'date'",
                    ]);
                }
                $settings['expirydateabsolute'] = $expiry['date'];
            } else if ($type === 'after') {
                if (empty($expiry['seconds']) || $expiry['seconds'] <= 0) {
                    reject::because('error_settingvalue', (object) [
                        'name' => 'expiry.seconds',
                        'reason' => "required with type 'after', more than 0",
                    ]);
                }
                $settings['expirydaterelative'] = $expiry['seconds'];
            }
        }

        if ($params['availability'] !== null) {
            $availability = trim($params['availability']);
            $settings['availabilityconditionsjson'] = $availability === 'null' ? '' : $availability;
        }
        $settings['completion'] = $params['completion'];
        $settings['completionview'] = $params['completionview'] === null ? null : (int) $params['completionview'];
        return $settings;
    }

    /**
     * Saves automaticsend through mod_coursecertificate's own API (it is not
     * in the form). module_form calls it when settings, or the automaticsend
     * parameter, give it.
     *
     * @param int $instanceid
     * @param bool|null $automaticsend
     * @return array Changes.
     */
    public static function save_automaticsend(int $instanceid, ?bool $automaticsend): array {
        global $DB;
        if ($automaticsend === null) {
            return [];
        }
        $before = (bool) $DB->get_field('coursecertificate', 'automaticsend', ['id' => $instanceid], MUST_EXIST);
        if ($before === $automaticsend) {
            return [];
        }
        $cm = get_coursemodule_from_instance('coursecertificate', $instanceid, 0, false, MUST_EXIST);
        if (!\mod_coursecertificate\permission::can_manage(\context_module::instance($cm->id))) {
            throw new \required_capability_exception(
                \context_module::instance($cm->id),
                'mod/coursecertificate:addinstance',
                'nopermissions',
                ''
            );
        }
        \mod_coursecertificate\external::update_automaticsend($instanceid, $automaticsend);
        return [[
            'name' => 'automaticsend',
            'label' => get_string('field_automaticsend', 'local_mcpconnector'),
            'before' => json_encode((int) $before),
            'after' => json_encode((int) $automaticsend),
        ]];
    }

    /**
     * Certificates issued from this activity's template in its course (as the settings form counts them).
     *
     * @param \stdClass $certificate
     * @return int
     */
    private static function issues(\stdClass $certificate): int {
        return \tool_certificate\certificate::count_issues_for_course(
            (int) $certificate->template,
            (int) $certificate->course,
            'mod_coursecertificate',
            null,
            null
        );
    }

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
            'intro' => new external_value(PARAM_RAW, 'Description (HTML)', VALUE_DEFAULT, ''),
            'visible' => new external_value(PARAM_INT, 'Visibility: 1 visible, 0 hidden', VALUE_DEFAULT, 1),
        ] + self::certificate_parameters() + [
            'settings' => module_form::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the course certificate\'s own settings form'),
        ]);
    }

    /**
     * Create the course certificate.
     *
     * @param int $courseid
     * @param int $sectionnum
     * @param string $name
     * @param string $intro
     * @param int $visible
     * @param int|null $template
     * @param bool|null $automaticsend
     * @param array $expiry
     * @param string|null $availability
     * @param int|null $completion
     * @param bool|null $completionview
     * @param string|null $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(
        int $courseid,
        int $sectionnum,
        string $name,
        string $intro = '',
        int $visible = 1,
        ?int $template = null,
        ?bool $automaticsend = null,
        array $expiry = [],
        ?string $availability = null,
        ?int $completion = null,
        ?bool $completionview = null,
        ?string $settings = null,
        bool $validateonly = false
    ): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'sectionnum' => $sectionnum,
            'name' => $name,
            'intro' => $intro,
            'visible' => $visible,
            'template' => $template,
            'automaticsend' => $automaticsend,
            'expiry' => $expiry,
            'availability' => $availability,
            'completion' => $completion,
            'completionview' => $completionview,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ]);

        $course = $DB->get_record('course', ['id' => $params['courseid']], '*', MUST_EXIST);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        create_module::require_can_add($course, 'coursecertificate', $params['sectionnum']);

        $named = [
            'name' => $params['name'],
            'intro' => $params['intro'] === '' ? null : $params['intro'],
            'visible' => $params['visible'],
            // Not a form field: module_form saves it with mod_coursecertificate's API.
            'automaticsend' => $params['automaticsend'],
        ] + self::certificate_settings($params, $context);
        return activity_settings::create(
            $course,
            'coursecertificate',
            $params['sectionnum'],
            $named,
            $params['settings'],
            $params['validate_only']
        );
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'New course module id (0 with validate_only)'),
            'instanceid' => new external_value(PARAM_INT, 'New coursecertificate instance id (0 with validate_only)'),
        ] + module_form::result_returns());
    }
}
