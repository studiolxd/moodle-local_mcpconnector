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
use local_mcpconnector\local\block_form;
use local_mcpconnector\local\module_form;

/**
 * Add a block to a course page, as "Add a block": at the end of the default
 * region (or of the region given), configured through its own form when
 * settings are given or the block asks for its form when added.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class add_block extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'blockname' => new external_value(
                PARAM_PLUGIN,
                'Block type without block_ (html, rss_client…): one of core_block_fetch_addable_blocks'
            ),
            'region' => new external_value(
                PARAM_ALPHANUMEXT,
                'Block region of the theme (side-pre…); empty = the page\'s default region',
                VALUE_DEFAULT,
                ''
            ),
            'settings' => self::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the block\'s own configuration form'),
        ]);
    }

    /**
     * The settings parameter of the block functions.
     *
     * @return external_value
     */
    public static function settings_parameter(): external_value {
        return new external_value(
            PARAM_RAW,
            'Fields of the block\'s configuration form, as a JSON object in a string: {"field": value, ...}. '
            . 'Names, types, options and current values come from local_mcpconnector_get_block_form; the block\'s '
            . 'own fields are config_X (X alone also works), where it appears bui_X. Values as in '
            . 'get_module_form (HTML for editors, 1/0 for checkboxes, option values for selects, HTTPS URLs for files). '
            . 'Validated by the block\'s own form; nothing is saved if a value is not valid.',
            VALUE_DEFAULT,
            null
        );
    }

    /**
     * Add the block.
     *
     * @param int $courseid
     * @param string $blockname
     * @param string $region
     * @param string|null $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(
        int $courseid,
        string $blockname,
        string $region = '',
        ?string $settings = null,
        bool $validateonly = false
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'blockname' => $blockname,
            'region' => $region,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ]);
        $values = module_form::decode_settings($params['settings']);
        $form = get_block_form::form(0, (int) $params['courseid'], (string) $params['blockname'], (string) $params['region']);
        if (!$values && !$form->form_when_adding() && !$params['validate_only']) {
            // What "Add a block" does for a block without a form when added.
            return ['blockinstanceid' => $form->add_without_form(), 'changes' => [], 'warnings' => []];
        }
        return $form->apply($values, (bool) $params['validate_only']);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'blockinstanceid' => new external_value(PARAM_INT, 'The new block (0 with validate_only)'),
        ] + module_form::result_returns());
    }
}
