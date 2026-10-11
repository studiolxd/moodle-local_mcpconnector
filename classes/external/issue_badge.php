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

/**
 * Award a badge to a user. Fills a real core gap: badges have webservices to
 * READ (core_badges_get_user_badges) but none to AWARD — manual awarding is
 * form-only. Mirrors the rules of that form (badges/award.php): course badges
 * must be allowed site-wide, the badge needs a "manual award" criterion, the
 * issuer must hold one of the roles that criterion accepts (site admins may
 * use any of them) and the recipient of a course badge must be enrolled.
 * The award itself goes through the same core path (manual award record +
 * criteria review), so events, criteria aggregation and privacy all apply.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class issue_badge extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'badgeid' => new external_value(PARAM_INT, 'Badge id (from the badges list)', VALUE_REQUIRED),
            'userid' => new external_value(PARAM_INT, 'User to award the badge to', VALUE_REQUIRED),
        ]);
    }

    /**
     * Issue the badge.
     *
     * @param int $badgeid
     * @param int $userid
     * @return array
     */
    public static function execute(int $badgeid, int $userid): array {
        global $CFG, $DB, $USER;

        require_once($CFG->libdir . '/badgeslib.php');

        [
            'badgeid' => $badgeid,
            'userid' => $userid,
        ] = self::validate_parameters(self::execute_parameters(), [
            'badgeid' => $badgeid,
            'userid' => $userid,
        ]);

        if (empty($CFG->enablebadges)) {
            \local_mcpconnector\local\reject::because('error_badgesdisabled');
        }

        $badge = new \core_badges\badge($badgeid);
        $context = $badge->get_context();

        if ($badge->type == BADGE_TYPE_COURSE && empty($CFG->badges_allowcoursebadges)) {
            \local_mcpconnector\local\reject::because('error_coursebadgesdisabled');
        }

        self::validate_context($context);
        require_capability('moodle/badges:awardbadge', $context);

        if (!$badge->is_active()) {
            \local_mcpconnector\local\reject::because('error_badgenotactive', $badgeid);
        }

        // Only badges with a "manual award by role" criterion can be awarded
        // by hand; anything else is earned by meeting its criteria.
        if (empty($badge->criteria[BADGE_CRITERIA_TYPE_MANUAL])) {
            \local_mcpconnector\local\reject::because('error_badgenotmanual', $badgeid);
        }
        $issuerroleid = self::issuer_role($badge, $context);

        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'id', IGNORE_MISSING);
        if (!$user) {
            \local_mcpconnector\local\reject::because('error_usernotfound', $userid);
        }
        if ($badge->type == BADGE_TYPE_COURSE && !is_enrolled($context, $userid)) {
            \local_mcpconnector\local\reject::because(
                'error_badgerecipientnotenrolled',
                (object) ['userid' => $userid, 'courseid' => $badge->courseid]
            );
        }

        if ($badge->is_issued($userid)) {
            // Idempotent: awarding twice is a no-op, not an error.
            return ['success' => true, 'badgeid' => $badgeid, 'userid' => $userid, 'alreadyissued' => true];
        }

        // Same two steps as badges/award.php: record the manual award, then
        // let the criteria decide whether the badge is now earned (it may need
        // further roles or other criteria, depending on the aggregation).
        if (class_exists('\\core_badges\\award_manager')) {
            $awarded = \core_badges\award_manager::process_manual_award($userid, (int) $USER->id, $issuerroleid, $badgeid);
        } else {
            // Moodle < 5.2: the same function lives in badges/lib/awardlib.php.
            require_once($CFG->dirroot . '/badges/lib/awardlib.php');
            $awarded = process_manual_award($userid, $USER->id, $issuerroleid, $badgeid);
        }
        if ($awarded) {
            if (!function_exists('badges_award_handle_manual_criteria_review')) {
                require_once($CFG->dirroot . '/badges/lib/awardlib.php');
            }
            badges_award_handle_manual_criteria_review((object) [
                'crit' => $badge->criteria[BADGE_CRITERIA_TYPE_MANUAL],
                'userid' => $userid,
            ]);
        }

        return [
            'success' => (bool) $badge->is_issued($userid),
            'badgeid' => $badgeid,
            'userid' => $userid,
            'alreadyissued' => false,
        ];
    }

    /**
     * The role the current user awards the badge as, picked like
     * badges/award.php: a site admin may use any accepted role, anyone else
     * must hold one of them in the badge context.
     *
     * @param \core_badges\badge $badge
     * @param \context $context Badge context.
     * @return int Role id.
     */
    private static function issuer_role(\core_badges\badge $badge, \context $context): int {
        global $USER;

        $acceptedroles = array_keys($badge->criteria[BADGE_CRITERIA_TYPE_MANUAL]->params);
        if (!$acceptedroles) {
            \local_mcpconnector\local\reject::because('error_badgenotmanual', $badge->id);
        }
        if (is_siteadmin($USER)) {
            return (int) reset($acceptedroles);
        }

        $held = array_map(fn($ra) => (int) $ra->roleid, get_user_roles($context, $USER->id));
        $usable = array_values(array_intersect(array_map('intval', $acceptedroles), $held));
        if (!$usable) {
            \local_mcpconnector\local\reject::because('error_badgeissuerrole', $badge->id);
        }
        return $usable[0];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the badge is now issued'),
            'badgeid' => new external_value(PARAM_INT, 'Badge id'),
            'userid' => new external_value(PARAM_INT, 'User id'),
            'alreadyissued' => new external_value(PARAM_BOOL, 'True when the user already had the badge'),
        ]);
    }
}
