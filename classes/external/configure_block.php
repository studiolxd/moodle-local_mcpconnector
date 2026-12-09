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

/**
 * Configure a block of a course through its own configuration form, as its
 * "Configure" menu: only the fields given change, the block's form
 * validates, and the block saves its configuration its own way
 * (instance_config_save: files of an HTML block, and so on).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class configure_block extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'blockinstanceid' => new external_value(PARAM_INT, 'Block instance id (core_block_get_course_blocks)'),
            'settings' => add_block::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the block\'s own configuration form'),
        ]);
    }

    /**
     * Configure the block.
     *
     * @param int $blockinstanceid
     * @param string|null $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(int $blockinstanceid, ?string $settings = null, bool $validateonly = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'blockinstanceid' => $blockinstanceid,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ]);
        $form = get_block_form::form((int) $params['blockinstanceid'], 0, '');
        return $form->apply(module_form::decode_settings($params['settings']), (bool) $params['validate_only']);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'blockinstanceid' => new external_value(PARAM_INT, 'The block'),
        ] + module_form::result_returns());
    }
}
