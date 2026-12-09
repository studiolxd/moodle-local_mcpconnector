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
use local_mcpconnector\local\badge_criteria_form;
use local_mcpconnector\local\badge_form;

/**
 * The criteria of a badge, as its "Criteria" page: how they combine, each
 * criterion with its parameters, the types it can still take, and whether
 * they can be changed.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_badge_criteria extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'badgeid' => new external_value(PARAM_INT, 'Badge id'),
        ]);
    }

    /**
     * The badge and its context, after the criteria page's check.
     *
     * @param int $badgeid
     * @return \core_badges\badge
     */
    public static function badge(int $badgeid): \core_badges\badge {
        $badge = badge_form::badge($badgeid);
        $context = $badge->get_context();
        self::validate_context($context);
        require_capability('moodle/badges:configurecriteria', $context);
        return $badge;
    }

    /**
     * Read the criteria.
     *
     * @param int $badgeid
     * @return array
     */
    public static function execute(int $badgeid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['badgeid' => $badgeid]);
        $badge = self::badge($params['badgeid']);
        $names = badges_list_criteria(false);
        $criteria = [];
        $overall = '';
        foreach ($badge->criteria as $type => $criterion) {
            $method = (int) $criterion->method === BADGE_CRITERIA_AGGREGATION_ANY ? 'any' : 'all';
            if ($type == BADGE_CRITERIA_TYPE_OVERALL) {
                $overall = $method;
                continue;
            }
            $items = [];
            foreach ($criterion->params as $param) {
                foreach ($param as $name => $value) {
                    $items[] = ['name' => (string) $name, 'value' => (string) $value];
                }
            }
            $criteria[] = [
                'id' => (int) $criterion->id,
                'type' => $names[$type] ?? (string) $type,
                'title' => trim(html_to_text($criterion->get_title(), 0, false)),
                'aggregation' => $method,
                'details' => trim(html_to_text($criterion->get_details(), 0, false)),
                'description' => (string) $criterion->description,
                'params' => $items,
            ];
        }
        $types = array_keys(badge_criteria_form::types($badge));
        return [
            'badgeid' => (int) $badge->id,
            'status' => $badge->is_active() ? 'active' : 'inactive',
            'locked' => (bool) $badge->is_locked(),
            'canedit' => !$badge->is_active() && !$badge->is_locked(),
            'aggregation' => $overall,
            'criteria' => $criteria,
            'types' => $types,
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'badgeid' => new external_value(PARAM_INT, 'Badge id'),
            'status' => new external_value(PARAM_ALPHA, 'active (available to be earned) or inactive'),
            'locked' => new external_value(PARAM_BOOL, 'Already issued: its criteria can no longer change'),
            'canedit' => new external_value(PARAM_BOOL, 'Criteria can be changed now (inactive and not issued)'),
            'aggregation' => new external_value(
                PARAM_ALPHA,
                'How the criteria combine: all, any; empty while it has none'
            ),
            'criteria' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Criterion id'),
                'type' => new external_value(
                    PARAM_ALPHA,
                    'activity, manual, course, courseset, profile, badge, cohort, competency'
                ),
                'title' => new external_value(PARAM_TEXT, 'Title'),
                'aggregation' => new external_value(PARAM_ALPHA, 'Within the criterion: all or any of its items'),
                'details' => new external_value(PARAM_TEXT, 'What it requires, as the page says it'),
                'description' => new external_value(PARAM_RAW, 'Description'),
                'params' => new external_multiple_structure(new external_single_structure([
                    'name' => new external_value(PARAM_RAW, 'Parameter, e.g. module_123, bydate_123, role_5, course_7, grade_7'),
                    'value' => new external_value(PARAM_RAW, 'Value'),
                ])),
            ])),
            'types' => new external_multiple_structure(
                new external_value(PARAM_ALPHA, 'Type'),
                'Criterion types this badge accepts (set_badge_criteria)'
            ),
        ]);
    }
}
