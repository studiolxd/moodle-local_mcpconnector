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
use local_mcpconnector\local\site_config;

/**
 * Read site settings as Site administration shows them: by name, by
 * settings page, or by a text in their name, label or description. Only
 * settings of the administration tree; passwords are never shown. Site
 * administrators only.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_site_config extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'names' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Setting: "name" for core settings, "plugin/name" for a plugin\'s'),
                'These settings',
                VALUE_DEFAULT,
                []
            ),
            'section' => new external_value(
                PARAM_RAW,
                'Every setting of this settings page (its name, as in admin/settings.php?section=…)',
                VALUE_DEFAULT,
                ''
            ),
            'search' => new external_value(PARAM_RAW, 'Settings whose name, label or description contain this', VALUE_DEFAULT, ''),
            'limit' => new external_value(PARAM_INT, 'Most settings returned (section and search)', VALUE_DEFAULT, 50),
        ]);
    }

    /**
     * Read the settings.
     *
     * @param array $names
     * @param string $section
     * @param string $search
     * @param int $limit
     * @return array
     */
    public static function execute(array $names = [], string $section = '', string $search = '', int $limit = 50): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'names' => $names,
            'section' => $section,
            'search' => $search,
            'limit' => $limit,
        ]);
        self::validate_context(\context_system::instance());
        site_config::require_access();
        if (!$params['names'] && trim($params['section']) === '' && trim($params['search']) === '') {
            reject::because('error_configquery');
        }
        $index = site_config::index();
        $found = [];
        foreach ($params['names'] as $name) {
            if (!isset($index[$name])) {
                reject::because('error_configunknown', $name);
            }
            $found[$name] = $index[$name];
        }
        $more = [];
        if (trim($params['section']) !== '') {
            $more = array_filter($index, fn($entry) => $entry['page']->name === trim($params['section']));
            if (!$more) {
                reject::because('error_configsection', $params['section']);
            }
        }
        if (trim($params['search']) !== '') {
            $hits = site_config::search($index, $params['search']);
            $more = $more ? array_intersect_key($more, $hits) : $hits;
        }
        $limit = max(1, $params['limit']);
        $total = count($more);
        $found += array_slice($more, 0, $limit, true);

        $settings = [];
        foreach ($found as $entry) {
            $settings[] = site_config::describe($entry['setting'], $entry['page']);
        }
        return ['settings' => $settings, 'truncated' => $total > $limit, 'total' => $total];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'settings' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Setting: name, or plugin/name'),
                'label' => new external_value(PARAM_TEXT, 'Label on the page'),
                'description' => new external_value(PARAM_RAW, 'Description on the page'),
                'type' => new external_value(PARAM_RAW, 'Kind: configtext, configcheckbox, configselect, configduration…'),
                'value' => new external_value(PARAM_RAW, 'Current value, as JSON (passwords: "********" when set)'),
                'default' => new external_value(PARAM_RAW, 'Default value, as JSON'),
                'forced' => new external_value(PARAM_BOOL, 'Set in config.php: cannot be changed here'),
                'password' => new external_value(PARAM_BOOL, 'A password or secret (never shown)'),
                'section' => new external_value(PARAM_RAW, 'Settings page'),
                'sectionname' => new external_value(PARAM_TEXT, 'Its title'),
                'choices' => new external_multiple_structure(new external_single_structure([
                    'value' => new external_value(PARAM_RAW, 'Value'),
                    'label' => new external_value(PARAM_TEXT, 'Label'),
                ]), 'For selects and multiple choices: the values allowed'),
                'morechoices' => new external_value(PARAM_INT, 'Choices not listed (over 200)'),
            ])),
            'truncated' => new external_value(PARAM_BOOL, 'More settings matched the section or search than limit'),
            'total' => new external_value(PARAM_INT, 'Settings that matched the section or search'),
        ]);
    }
}
