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
use local_mcpconnector\local\badge_criteria_form;
use local_mcpconnector\local\module_form;
use local_mcpconnector\local\reject;

/**
 * Set a criterion of a badge through the criteria page's form (adding it if
 * the badge has none of that type), and/or how the badge's criteria combine.
 * Only for badges not enabled and not issued yet.
 *
 * A set of courses (courseset) takes two steps, as the page: first the
 * courses ({"courses": [ids]}, which adds them), then, if wanted, their
 * minimum grades and dates on the criterion's form.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class set_badge_criteria extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'badgeid' => new external_value(PARAM_INT, 'Badge id'),
            'type' => new external_value(
                PARAM_ALPHA,
                'Criterion type: activity, manual, course, courseset, profile, badge, cohort, competency (the ones the '
                . 'badge accepts: get_badge_criteria). Empty = only aggregation',
                VALUE_DEFAULT,
                ''
            ),
            'settings' => new external_value(
                PARAM_RAW,
                'Fields of the criterion form, as a JSON object in a string. Names from '
                . 'local_mcpconnector_get_badge_criteria_form: e.g. {"module_123": 1, "bydate_123": 1767225600, "agg": 2} '
                . '(activity), {"role_3": 1} (manual by role), {"grade_7": 5} (course), {"courses": [7, 8]} (courseset, '
                . 'adds courses), plus "description". agg: 1 all of the items, 2 any of them.',
                VALUE_DEFAULT,
                null
            ),
            'aggregation' => new external_value(
                PARAM_ALPHA,
                'How the badge\'s criteria combine: all or any (empty = unchanged)',
                VALUE_DEFAULT,
                ''
            ),
            'validate_only' => module_form::validate_only_parameter('the criterion\'s own form (badge criteria page)'),
        ]);
    }

    /**
     * Set the criterion.
     *
     * @param int $badgeid
     * @param string $type
     * @param string|null $settings
     * @param string $aggregation
     * @param bool $validateonly
     * @return array
     */
    public static function execute(
        int $badgeid,
        string $type = '',
        ?string $settings = null,
        string $aggregation = '',
        bool $validateonly = false
    ): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'badgeid' => $badgeid,
            'type' => $type,
            'settings' => $settings,
            'aggregation' => $aggregation,
            'validate_only' => $validateonly,
        ]);
        $badge = get_badge_criteria::badge($params['badgeid']);
        badge_criteria_form::require_editable($badge);
        $methods = ['all' => BADGE_CRITERIA_AGGREGATION_ALL, 'any' => BADGE_CRITERIA_AGGREGATION_ANY];
        if ($params['aggregation'] !== '' && !isset($methods[$params['aggregation']])) {
            reject::because('error_badgeaggregation');
        }
        if ($params['type'] === '' && $params['aggregation'] === '') {
            reject::because('error_badgecriterianothing');
        }

        $result = ['badgeid' => (int) $badge->id, 'criteriaid' => 0, 'changes' => [], 'warnings' => []];
        if ($params['type'] !== '') {
            $decoded = module_form::decode_settings($params['settings']);
            $form = badge_criteria_form::for_type($badge, $params['type'], array_key_exists('courses', $decoded));
            $result = $form->apply($decoded, (bool) $params['validate_only']);
        }
        if ($params['aggregation'] !== '' && !$params['validate_only']) {
            // As badges/criteria.php ("update"): the overall criterion's method.
            $overall = $DB->get_record('badge_criteria', [
                'badgeid' => $badge->id,
                'criteriatype' => BADGE_CRITERIA_TYPE_OVERALL,
            ]);
            if (!$overall) {
                reject::because('error_badgenocriteria');
            }
            $method = $methods[$params['aggregation']];
            if ((int) $overall->method !== $method) {
                $DB->set_field('badge_criteria', 'method', $method, ['id' => $overall->id]);
                $result['changes'][] = [
                    'name' => 'aggregation',
                    'label' => get_string('aggregationmethod', 'badges'),
                    'before' => json_encode(array_search((int) $overall->method, $methods, true) ?: 'all'),
                    'after' => json_encode($params['aggregation']),
                ];
            }
        }
        return $result;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'badgeid' => new external_value(PARAM_INT, 'The badge'),
            'criteriaid' => new external_value(PARAM_INT, 'The criterion set (0 when only aggregation, or with validate_only)'),
        ] + module_form::result_returns());
    }
}
