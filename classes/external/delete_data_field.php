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

/**
 * Delete a field of a Database activity — with the content of every entry in
 * that field — and take it out of the templates, as the Fields page does.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class delete_data_field extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the database'),
            'fieldid' => new external_value(PARAM_INT, 'Field id (mod_data_get_fields lists them)'),
        ]);
    }

    /**
     * Delete the field.
     *
     * @param int $cmid
     * @param int $fieldid
     * @return array
     */
    public static function execute(int $cmid, int $fieldid): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'fieldid' => $fieldid]);
        [, $data] = add_data_fields::database((int) $params['cmid']);
        if (!$DB->record_exists('data_fields', ['id' => $params['fieldid'], 'dataid' => $data->id])) {
            reject::because('error_datafieldunknown', $params['fieldid']);
        }
        $transaction = $DB->start_delegated_transaction();
        $field = data_get_field_from_id($params['fieldid'], $data);
        $field->delete_field();
        data_replace_field_in_templates($data, $field->field->name, '');
        $transaction->allow_commit();
        return ['success' => true];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the field was deleted'),
        ]);
    }
}
