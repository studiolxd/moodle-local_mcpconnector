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

/**
 * Change the settings of a course certificate (mod_coursecertificate).
 *
 * The update counterpart of create_coursecertificate: template (only while
 * no certificate has been issued, as in the settings form), automatic
 * sending, expiry, access restrictions and completion, plus any field of
 * the settings form in settings. Only what is given changes.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_coursecertificate extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the course certificate', VALUE_REQUIRED),
            'name' => new external_value(PARAM_TEXT, 'New name (omit to keep)', VALUE_DEFAULT, null),
            'intro' => new external_value(PARAM_RAW, 'New description, HTML (omit to keep)', VALUE_DEFAULT, null),
            'visible' => new external_value(PARAM_INT, 'Visibility: 1 visible, 0 hidden (omit to keep)', VALUE_DEFAULT, null),
        ] + create_coursecertificate::certificate_parameters() + [
            'settings' => module_form::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter(),
        ]);
    }

    /**
     * Update the course certificate.
     *
     * @param int $cmid
     * @param string|null $name
     * @param string|null $intro
     * @param int|null $visible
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
        int $cmid,
        ?string $name = null,
        ?string $intro = null,
        ?int $visible = null,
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
            'cmid' => $cmid,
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

        $cm = activity_settings::cm($params['cmid'], 'coursecertificate');
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        $current = $DB->get_record('coursecertificate', ['id' => $cm->instance], '*', MUST_EXIST);

        $named = [
            'name' => $params['name'],
            'intro' => $params['intro'],
            'visible' => $params['visible'],
        ] + create_coursecertificate::certificate_settings($params, \context_course::instance($course->id), $current);
        $automatic = $params['automaticsend'];
        $result = activity_settings::update(
            $cm,
            $course,
            $named,
            $params['settings'],
            $params['validate_only'],
            fn(int $cmid, int $instanceid) => create_coursecertificate::save_automaticsend($instanceid, $automatic)
        );
        if ($params['validate_only'] && $automatic !== null && (bool) $current->automaticsend !== $automatic) {
            $result['changes'][] = [
                'name' => 'automaticsend',
                'label' => get_string('field_automaticsend', 'local_mcpconnector'),
                'before' => json_encode((bool) $current->automaticsend),
                'after' => json_encode($automatic),
            ];
        }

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
            'success' => new external_value(PARAM_BOOL, 'Saved (with validate_only: would be saved)'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ] + module_form::result_returns());
    }
}
