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
 * Role permission overrides in a context, as the "Permissions" page of a
 * course, activity, category or block (admin/roles/permissions.php): the
 * same checks (role:review to read; role:override, or role:safeoverride for
 * capabilities without risks, to change; only roles overridable there; only
 * capabilities that apply there) and the same writer, role_change_permission.
 *
 * The system context is not a place for overrides: role definitions are
 * changed in Site administration > Define roles, not here.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class permissions {
    /** Context levels by name. */
    private const LEVELS = [
        'coursecat' => CONTEXT_COURSECAT,
        'course' => CONTEXT_COURSE,
        'module' => CONTEXT_MODULE,
        'block' => CONTEXT_BLOCK,
        'user' => CONTEXT_USER,
    ];

    /** Permission names and values. */
    public const PERMISSIONS = [
        'inherit' => CAP_INHERIT,
        'allow' => CAP_ALLOW,
        'prevent' => CAP_PREVENT,
        'prohibit' => CAP_PROHIBIT,
    ];

    /**
     * The context named by id, or by level and instance id.
     *
     * @param int $contextid
     * @param string $level coursecat, course, module, block or user.
     * @param int $instanceid
     * @return \context
     */
    public static function context(int $contextid, string $level, int $instanceid): \context {
        if ($contextid > 0) {
            $context = \context::instance_by_id($contextid, IGNORE_MISSING);
        } else if (isset(self::LEVELS[$level]) && $instanceid > 0) {
            $context = \context_helper::get_class_for_level(self::LEVELS[$level])::instance($instanceid, IGNORE_MISSING);
        } else {
            $context = false;
            reject::because('error_permcontext', implode(', ', array_keys(self::LEVELS)));
        }
        if (!$context) {
            reject::because('error_permnocontext', $contextid ?: $level . ' ' . $instanceid);
        }
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            reject::because('error_permsystem');
        }
        return $context;
    }

    /**
     * The name of a permission value.
     *
     * @param int|null $value
     * @return string
     */
    public static function name(?int $value): string {
        return (string) (array_search((int) $value, self::PERMISSIONS, true) ?: 'inherit');
    }

    /**
     * The capabilities that apply in a context, by name.
     *
     * @param \context $context
     * @return array<string,\stdClass>
     */
    public static function capabilities(\context $context): array {
        $result = [];
        foreach ($context->get_capabilities() as $capability) {
            $result[$capability->name] = $capability;
        }
        return $result;
    }

    /**
     * The roles that can be overridden in a context by the current user.
     *
     * @param \context $context
     * @return array<int,string> Names by id.
     */
    public static function roles(\context $context): array {
        return get_overridable_roles($context, ROLENAME_BOTH);
    }

    /**
     * A role's permission for a capability: set in the context itself, and
     * what results there from the context and its parents (the role
     * definition included), as role_context_capabilities.
     *
     * @param int $roleid
     * @param \context $context
     * @param string $capability
     * @return array{here: string, effective: string, lockedby: int}
     */
    public static function state(int $roleid, \context $context, string $capability): array {
        global $DB;
        $here = $DB->get_field('role_capabilities', 'permission', [
            'roleid' => $roleid,
            'contextid' => $context->id,
            'capability' => $capability,
        ]);
        $effective = role_context_capabilities($roleid, $context, $capability)[$capability] ?? CAP_INHERIT;
        // A prohibit in a parent context cannot be overridden here.
        $lockedby = 0;
        $parents = $context->get_parent_context_ids();
        if ($parents) {
            [$insql, $params] = $DB->get_in_or_equal($parents);
            $params[] = $roleid;
            $params[] = $capability;
            $params[] = CAP_PROHIBIT;
            $lockedby = (int) $DB->get_field_select(
                'role_capabilities',
                'MAX(contextid)',
                "contextid $insql AND roleid = ? AND capability = ? AND permission = ?",
                $params
            );
        }
        return [
            'here' => self::name($here === false ? CAP_INHERIT : (int) $here),
            'effective' => self::name((int) $effective),
            'lockedby' => $lockedby,
        ];
    }

    /**
     * Set a role's permission for a capability in a context.
     *
     * @param \context $context
     * @param int $roleid
     * @param string $capability
     * @param string $permission inherit, allow, prevent or prohibit.
     * @return array{before: array, after: array}
     */
    public static function set(\context $context, int $roleid, string $capability, string $permission): array {
        if (!isset(self::PERMISSIONS[$permission])) {
            reject::because('error_permvalue', implode(', ', array_keys(self::PERMISSIONS)));
        }
        $roles = self::roles($context);
        if (!isset($roles[$roleid])) {
            reject::because('error_permrole', $roleid);
        }
        $capabilities = self::capabilities($context);
        if (!isset($capabilities[$capability])) {
            reject::because('error_permcapability', $capability);
        }
        // As admin/roles/permissions.php.
        if (!has_capability('moodle/role:override', $context)) {
            require_capability('moodle/role:safeoverride', $context);
            if (!is_safe_capability($capabilities[$capability])) {
                reject::because('error_permunsafe', $capability);
            }
        }
        $before = self::state($roleid, $context, $capability);
        if ($before['lockedby'] && $permission !== 'inherit') {
            reject::because('error_permlocked', (object) [
                'capability' => $capability,
                'context' => \context::instance_by_id($before['lockedby'])->get_context_name(),
            ]);
        }
        // A prohibit here is removed first, as the page's "unprohibit":
        // role_change_permission() leaves anything prohibited unchanged.
        if ($before['here'] === 'prohibit' && $permission !== 'prohibit') {
            role_change_permission($roleid, $context, $capability, CAP_INHERIT);
        }
        // As the page, role_change_permission() keeps overrides to a
        // minimum: an allow or prevent that the parents already give is not
        // written again here ('here' stays inherit, 'effective' is the same).
        role_change_permission($roleid, $context, $capability, self::PERMISSIONS[$permission]);
        $context->mark_dirty();
        return ['before' => $before, 'after' => self::state($roleid, $context, $capability)];
    }
}
