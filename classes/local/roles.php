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

namespace local_mcpconnector\local;

/**
 * Moodle roles as the plugin reads them: effective roles and service eligibility.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class roles {
    /**
     * Determines whether a user has any of the given role shortnames at system context.
     *
     * @param int $userid
     * @param string[] $shortnames
     * @return bool
     */
    public static function has_system_role(int $userid, array $shortnames): bool {
        global $DB;

        if (empty($shortnames)) {
            return false;
        }

        $systemcontext = \context_system::instance();
        [$insql, $params] = $DB->get_in_or_equal($shortnames, SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        $params['contextid'] = $systemcontext->id;

        $sql = "SELECT 1
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid
                 WHERE ra.userid = :userid
                   AND ra.contextid = :contextid
                   AND r.shortname {$insql}";

        return $DB->record_exists_sql($sql, $params);
    }

    /**
     * Determines whether a user has any of the given role shortnames in any course context.
     *
     * @param int $userid
     * @param string[] $shortnames
     * @return bool
     */
    public static function has_course_role(int $userid, array $shortnames): bool {
        global $DB;

        if (empty($shortnames)) {
            return false;
        }

        [$insql, $params] = $DB->get_in_or_equal($shortnames, SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        $params['contextlevel'] = CONTEXT_COURSE;

        $sql = "SELECT 1
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid
                  JOIN {context} c ON c.id = ra.contextid
                 WHERE ra.userid = :userid
                   AND r.shortname {$insql}
                   AND c.contextlevel = :contextlevel";

        return $DB->record_exists_sql($sql, $params);
    }

    /**
     * Calculates the effective role array for a Moodle user.
     *
     * @param int $userid
     * @return string[]
     */
    public static function effective(int $userid): array {
        return self::effective_bulk([$userid])[$userid];
    }

    /**
     * Calculates the effective role arrays of several users in one query.
     *
     * Same rules as one user at a time: 'admin' for site administrators,
     * 'manager' for a manager role at system or course level, 'editingteacher',
     * 'teacher' (teacher or noneditingteacher) and 'student' for those roles at
     * course level, and 'user' for anyone without a course role.
     *
     * @param int[] $userids
     * @return array<int,string[]> userid => roles, in priority order; every id is present.
     */
    public static function effective_bulk(array $userids): array {
        global $CFG, $DB;

        $userids = array_values(array_unique(array_map('intval', $userids)));
        if (empty($userids)) {
            return [];
        }

        $found = array_fill_keys($userids, []);
        $sql = "SELECT DISTINCT ra.userid, r.shortname, c.contextlevel
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid
                  JOIN {context} c ON c.id = ra.contextid
                 WHERE ra.userid %s
                   AND r.shortname %s
                   AND c.contextlevel %s";
        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        [$rolesql, $roleparams] = $DB->get_in_or_equal(
            ['manager', 'editingteacher', 'teacher', 'noneditingteacher', 'student'],
            SQL_PARAMS_NAMED,
            'r'
        );
        [$levelsql, $levelparams] = $DB->get_in_or_equal([CONTEXT_SYSTEM, CONTEXT_COURSE], SQL_PARAMS_NAMED, 'l');
        $rs = $DB->get_recordset_sql(
            sprintf($sql, $usersql, $rolesql, $levelsql),
            $userparams + $roleparams + $levelparams
        );
        foreach ($rs as $row) {
            $level = (int) $row->contextlevel;
            $role = null;
            if ($row->shortname === 'manager') {
                $role = 'manager';
            } else if ($level === CONTEXT_COURSE) {
                $role = $row->shortname === 'noneditingteacher' ? 'teacher' : $row->shortname;
            }
            if ($role !== null) {
                $found[(int) $row->userid][$role] = true;
            }
        }
        $rs->close();

        $admins = array_map('intval', explode(',', (string) ($CFG->siteadmins ?? '')));
        $result = [];
        foreach ($userids as $userid) {
            $roles = [];
            if (in_array($userid, $admins, true)) {
                $roles[] = 'admin';
            }
            foreach (['manager', 'editingteacher', 'teacher', 'student'] as $role) {
                if (isset($found[$userid][$role])) {
                    $roles[] = $role;
                }
            }
            $hascourserole = isset($found[$userid]['editingteacher'])
                || isset($found[$userid]['teacher'])
                || isset($found[$userid]['student']);
            if (!$hascourserole) {
                $roles[] = 'user';
            }
            $result[$userid] = $roles;
        }

        return $result;
    }

    /**
     * Determines whether a user is eligible for a SLXD service.
     *
     * @param int $userid
     * @param string $shortname
     * @return bool
     */
    public static function is_eligible(int $userid, string $shortname): bool {
        // The guest account is shared by every anonymous visitor: never eligible.
        if (isguestuser($userid)) {
            return false;
        }

        $role = services::role_of($shortname);

        switch ($role) {
            case 'admin':
                return is_siteadmin($userid);
            case 'manager':
                return self::has_system_role($userid, ['manager']) ||
                    self::has_course_role($userid, ['manager']);
            case 'editingteacher':
                return self::has_course_role($userid, ['editingteacher']);
            case 'teacher':
                // Checks for non-editing teacher role (legacy names: teacher, noneditingteacher).
                return self::has_course_role($userid, ['teacher', 'noneditingteacher']);
            case 'student':
                return self::has_course_role($userid, ['student']);
            case 'user':
                return true;
            default:
                return false;
        }
    }

    /**
     * Picks the primary role name for a user based on role priority.
     *
     * @param string[] $roles
     * @return string
     */
    public static function primary(array $roles): string {
        $priority = ['admin', 'manager', 'editingteacher', 'teacher', 'student', 'user'];
        foreach ($priority as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        return 'user';
    }
}
