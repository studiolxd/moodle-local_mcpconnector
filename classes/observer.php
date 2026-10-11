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

namespace local_mcpconnector;

/**
 * Event observer for the MCP Connector.
 *
 * Role and enrolment events fire in bulk (a cohort sync can enrol thousands of
 * users in one run) and inside other components' transactions, so every
 * handler only does cheap checks — config reads and at most one primary-key
 * lookup — and leaves the real work to an ad-hoc task.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /** Role shortnames that can change which MCP service a user gets. */
    private const RELEVANT_ROLES = ['manager', 'editingteacher', 'teacher', 'noneditingteacher', 'student'];

    /**
     * Whether any MCP service has auto-sync on (config reads only).
     *
     * @return bool
     */
    private static function any_auto_sync(): bool {
        foreach (['admin', 'manager', 'editingteacher', 'teacher', 'student', 'user'] as $role) {
            if ((int) get_config('local_mcpconnector', 'auto_sync_' . $role) === 1) {
                return true;
            }
        }
        // Backward compatibility for the legacy global flag.
        return (int) get_config('local_mcpconnector', 'auto_sync') === 1;
    }

    /**
     * Whether a role assignment change can affect the MCP services.
     *
     * @param int $roleid
     * @return bool
     */
    private static function role_is_relevant(int $roleid): bool {
        global $DB;
        $shortname = $DB->get_field('role', 'shortname', ['id' => $roleid]);
        return $shortname !== false && in_array($shortname, self::RELEVANT_ROLES, true);
    }

    /**
     * Queues the per-user reconciliation.
     *
     * @param int $userid
     * @param array $extra Extra custom data (remove_only, servicefilter).
     */
    private static function queue_sync(int $userid, array $extra = []): void {
        $task = new \local_mcpconnector\task\sync_user_adhoc();
        $task->set_custom_data(['userid' => $userid] + $extra);
        $task->set_component('local_mcpconnector');
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Triggered when a role is assigned to a user.
     *
     * @param \core\event\role_assigned $event
     */
    public static function role_assigned(\core\event\role_assigned $event): void {
        if (!self::any_auto_sync() || !self::role_is_relevant((int) $event->objectid)) {
            return;
        }
        // The task checks the account (deleted, suspended) and only touches
        // services whose auto-sync flag is on.
        self::queue_sync((int) $event->relateduserid);
    }

    /**
     * Triggered when a role is unassigned from a user.
     *
     * @param \core\event\role_unassigned $event
     */
    public static function role_unassigned(\core\event\role_unassigned $event): void {
        if (!self::any_auto_sync() || !self::role_is_relevant((int) $event->objectid)) {
            return;
        }
        // Removal only: losing a role never grants a service here. (The
        // scheduled sync adds the 'user' service if that is what is left.)
        self::queue_sync((int) $event->relateduserid, ['remove_only' => true]);
    }

    /**
     * Triggered when a new user is created.
     *
     * @param \core\event\user_created $event
     */
    public static function user_created(\core\event\user_created $event): void {
        if ((int) get_config('local_mcpconnector', 'auto_sync_user') !== 1) {
            return;
        }
        // Assign the user to the 'user' service asynchronously.
        self::queue_sync((int) $event->objectid, ['servicefilter' => 'mcpconnector_user']);
    }

    /**
     * Triggered when a user is deleted.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;

        $userid = (int) $event->objectid;

        // A bulk deletion of thousands of accounts must not queue a task for
        // each one: only users holding something of ours need the cleanup.
        $haskeys = $DB->record_exists_select(
            'local_mcpconnector_keys',
            "userid = :userid AND status <> 'revoked'",
            ['userid' => $userid]
        );
        $ischat = (int) get_config('local_mcpconnector', 'chat_userid') === $userid;
        if (!$haskeys && !$ischat && !$DB->record_exists('external_tokens', ['userid' => $userid])) {
            return;
        }

        $task = new \local_mcpconnector\task\delete_user_keys_adhoc();
        $task->set_custom_data(['userid' => $userid]);
        $task->set_component('local_mcpconnector');
        \core\task\manager::queue_adhoc_task($task, true);
    }
}
