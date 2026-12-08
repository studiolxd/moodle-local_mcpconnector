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

/**
 * Add fields to a Database activity, as its Fields page does: each field
 * type's own validation, then the field appended to the templates that have
 * not been customised. All or nothing.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class add_data_fields extends external_api {
    /** Readable settings => the field's param, per type. */
    private const PARAMS = [
        'text' => ['autolink' => 'param1'],
        'url' => ['autolink' => 'param1', 'linkname' => 'param2', 'newwindow' => 'param3'],
        'textarea' => ['width' => 'param2', 'height' => 'param3', 'maxbytes' => 'param5'],
        'picture' => ['width' => 'param1', 'height' => 'param2', 'maxbytes' => 'param3', 'listwidth' => 'param4',
            'listheight' => 'param5'],
        'file' => ['maxbytes' => 'param3'],
        'latlong' => ['kmllabel' => 'param2'],
    ];

    /** Types whose options are their param1, one per line. */
    private const CHOICES = ['menu', 'multimenu', 'radiobutton', 'checkbox'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        $setting = fn(string $desc) => new external_value(PARAM_RAW, $desc, VALUE_OPTIONAL);
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the database'),
            'fields' => new external_multiple_structure(new external_single_structure([
                'type' => new external_value(PARAM_ALPHA, 'checkbox, date, file, latlong, menu, multimenu, number, '
                    . 'picture, radiobutton, text, textarea or url'),
                'name' => new external_value(PARAM_TEXT, 'Field name (unique in the database)'),
                'description' => new external_value(PARAM_TEXT, 'Description', VALUE_DEFAULT, ''),
                'required' => new external_value(PARAM_INT, '1 = required', VALUE_DEFAULT, 0),
                'options' => new external_multiple_structure(
                    new external_value(PARAM_TEXT, 'Option'),
                    'menu, multimenu, radiobutton, checkbox: the options',
                    VALUE_DEFAULT,
                    []
                ),
                'autolink' => $setting('text, url: 1 = link it automatically'),
                'linkname' => $setting('url: fixed link text'),
                'newwindow' => $setting('url: 1 = open in a new window'),
                'width' => $setting('textarea: columns (default 60); picture: width in single view'),
                'height' => $setting('textarea: rows (default 35); picture: height in single view'),
                'listwidth' => $setting('picture: width in list view'),
                'listheight' => $setting('picture: height in list view'),
                'maxbytes' => $setting('textarea, file, picture: maximum size in bytes (0 = course limit)'),
                'kmllabel' => $setting('latlong: field used to label the KML placemarks'),
            ]), 'Fields to add, in order'),
        ]);
    }

    /**
     * Add the fields.
     *
     * @param int $cmid
     * @param array $fields
     * @return array
     */
    public static function execute(int $cmid, array $fields): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'fields' => $fields]);
        [, $data] = self::database((int) $params['cmid']);
        $types = array_keys(\core_component::get_plugin_list('datafield'));

        $transaction = $DB->start_delegated_transaction();
        $added = [];
        foreach ($params['fields'] as $i => $spec) {
            $fail = fn(string $reason) => reject::because('error_datafield', (object) ['index' => $i + 1, 'reason' => $reason]);
            if (!in_array($spec['type'], $types, true)) {
                $fail('type must be one of ' . implode(', ', $types));
            }
            $name = trim($spec['name']);
            if ($name === '' || data_fieldname_exists($name, $data->id)) {
                $fail(get_string('invalidfieldname', 'data') . ' (' . $name . ')');
            }
            $input = (object) [
                'name' => $name,
                'description' => trim($spec['description']),
                'required' => (int) !empty($spec['required']),
                'type' => $spec['type'],
            ];
            if (in_array($spec['type'], self::CHOICES, true)) {
                $options = array_values(array_filter(array_map('trim', $spec['options']), fn($o) => $o !== ''));
                if (!$options) {
                    $fail('options must list the choices');
                }
                $input->param1 = implode("\n", $options);
            }
            if ($spec['type'] === 'textarea') {
                $input->param2 = 60;
                $input->param3 = 35;
                $input->param4 = 1;
            }
            foreach (self::PARAMS[$spec['type']] ?? [] as $setting => $param) {
                if (isset($spec[$setting])) {
                    $input->$param = (string) $spec[$setting];
                }
            }
            $settings = ['autolink', 'linkname', 'newwindow', 'width', 'height', 'listwidth', 'listheight', 'maxbytes', 'kmllabel'];
            foreach ($settings as $setting) {
                if (isset($spec[$setting]) && !isset(self::PARAMS[$spec['type']][$setting])) {
                    $fail($setting . ' does not apply to a ' . $spec['type'] . ' field');
                }
            }
            if ($spec['options'] && !in_array($spec['type'], self::CHOICES, true)) {
                $fail('options only apply to ' . implode(', ', self::CHOICES));
            }
            $field = data_get_field_new($spec['type'], $data);
            if ($errors = $field->validate($input)) {
                $fail(implode('; ', array_map(fn($e) => trim(html_to_text((string) $e, 0, false)), $errors)));
            }
            $field->define_field($input);
            $field->insert_field();
            data_append_new_field_to_templates($data, $name);
            $added[] = ['id' => (int) $field->field->id, 'name' => $name, 'type' => $spec['type']];
        }
        $transaction->allow_commit();
        return ['fields' => $added];
    }

    /**
     * The database, after the checks shared by its field and preset
     * functions (mod/data:managetemplates, as the Fields and Presets pages).
     *
     * @param int $cmid
     * @return array{0: \cm_info, 1: \stdClass}
     */
    public static function database(int $cmid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/data/lib.php');
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'data');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/data:managetemplates', $context);
        return [$cm, $DB->get_record('data', ['id' => $cm->instance], '*', MUST_EXIST)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'fields' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Field id'),
                'name' => new external_value(PARAM_TEXT, 'Name'),
                'type' => new external_value(PARAM_ALPHA, 'Type'),
            ])),
        ]);
    }
}
