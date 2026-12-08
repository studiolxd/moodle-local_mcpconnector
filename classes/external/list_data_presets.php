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

/**
 * List the presets a Database activity can use: Moodle's own (image gallery,
 * journal, proposals, resources…) and the ones saved on the site, as its
 * Presets page.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class list_data_presets extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the database'),
        ]);
    }

    /**
     * List the presets.
     *
     * @param int $cmid
     * @return array
     */
    public static function execute(int $cmid): array {
        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        [$cm, $data] = add_data_fields::database($cmid);
        $manager = \mod_data\manager::create_from_coursemodule($cm);
        $presets = [];
        foreach ($manager->get_available_presets() as $preset) {
            $presets[] = [
                'preset' => $preset->get_fullname(),
                'name' => (string) $preset->name,
                'description' => (string) ($preset->description ?? ''),
                'plugin' => (bool) $preset->isplugin,
            ];
        }
        return ['presets' => $presets];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'presets' => new external_multiple_structure(new external_single_structure([
                'preset' => new external_value(PARAM_RAW, 'What import_data_preset takes'),
                'name' => new external_value(PARAM_TEXT, 'Name'),
                'description' => new external_value(PARAM_RAW, 'Description'),
                'plugin' => new external_value(PARAM_BOOL, 'true = Moodle\'s own preset, false = saved on the site'),
            ])),
        ]);
    }
}
