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
use local_mcpconnector\local\url_file;
use mod_data\local\importer\preset_existing_importer;
use mod_data\local\importer\preset_upload_importer;

/**
 * Apply a preset to a Database activity — its fields, templates and, if
 * asked, its settings — from the presets the site offers or from a preset
 * .zip at an HTTPS URL, as the Presets page's "Use this preset" / "Import".
 *
 * When the database already has fields, Moodle keeps those whose name and
 * type match the preset, creates the missing ones and deletes the rest. A
 * database whose entries would lose fields that way is refused.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class import_data_preset extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the database'),
            'preset' => new external_value(PARAM_RAW, 'A preset from list_data_presets', VALUE_DEFAULT, ''),
            'fileurl' => new external_value(
                PARAM_RAW,
                'Or an HTTPS URL of a preset .zip (exported from Moodle)',
                VALUE_DEFAULT,
                ''
            ),
            'overwritesettings' => new external_value(
                PARAM_INT,
                '1 = also take the preset\'s settings (e.g. entries required, approval); default 0',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Apply the preset.
     *
     * @param int $cmid
     * @param string $preset
     * @param string $fileurl
     * @param int $overwritesettings
     * @return array
     */
    public static function execute(int $cmid, string $preset = '', string $fileurl = '', int $overwritesettings = 0): array {
        global $CFG, $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'preset' => $preset,
            'fileurl' => $fileurl,
            'overwritesettings' => $overwritesettings,
        ]);
        [$cm, $data] = add_data_fields::database((int) $params['cmid']);
        if (($params['preset'] === '') === ($params['fileurl'] === '')) {
            reject::because('error_datapresetsource');
        }
        $manager = \mod_data\manager::create_from_coursemodule($cm);

        $zip = null;
        if ($params['preset'] !== '') {
            $names = array_map(fn($p) => $p->get_fullname(), $manager->get_available_presets());
            if (!in_array($params['preset'], $names, true)) {
                reject::because('error_datapresetunknown', (object) [
                    'preset' => $params['preset'],
                    'valid' => implode(', ', $names),
                ]);
            }
            $importer = new preset_existing_importer($manager, $params['preset']);
        } else {
            $zip = url_file::fetch_to_temp($params['fileurl']);
            // The importer extracts next to the file and deletes the zip.
            $dir = make_request_directory() . '/preset';
            rename($zip, $dir);
            $importer = new preset_upload_importer($manager, $dir);
            if (!is_file($importer->get_directory() . '/preset.xml')) {
                reject::because('error_datapresetinvalid');
            }
        }

        $removed = array_values(array_map(fn($f) => $f->name, self::fields_to_remove($importer)));
        if ($removed && $manager->has_records()) {
            reject::because('error_datapresetremoves', implode(', ', $removed));
        }

        $transaction = $DB->start_delegated_transaction();
        if (!$importer->import((bool) $params['overwritesettings'])) {
            reject::because('error_datapresetfailed');
        }
        $transaction->allow_commit();
        $importer->cleanup();
        return [
            'success' => true,
            'removedfields' => $removed,
            'fields' => array_values(array_map(
                fn($f) => (string) $f->name,
                $DB->get_records('data_fields', ['dataid' => $data->id], 'id', 'id, name')
            )),
        ];
    }

    /**
     * The current fields the preset would delete.
     *
     * @param \mod_data\local\importer\preset_importer $importer
     * @return \stdClass[]
     */
    private static function fields_to_remove($importer): array {
        return \Closure::bind(function () {
            return $this->fieldstoremove ?? [];
        }, $importer, \mod_data\local\importer\preset_importer::class)();
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the preset was applied'),
            'removedfields' => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Field name'),
                'Fields of the database that the preset deleted (only when it had no entries)'
            ),
            'fields' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Field name'), 'Fields now'),
        ]);
    }
}
