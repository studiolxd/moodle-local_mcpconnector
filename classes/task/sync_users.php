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

/**
 * Scheduled task to sync Studio LXD users and keys.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_mcpconnector\task;

use core\task\scheduled_task;
use local_mcpconnector\local\jobs;
use local_mcpconnector\local\keys;
use local_mcpconnector\local\panel;
use local_mcpconnector\local\sync;

/**
 * Scheduled task to sync users and keys with the panel.
 */
final class sync_users extends scheduled_task {
    /**
     * Returns the task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_sync_users', 'local_mcpconnector');
    }

    /**
     * Executes the task.
     *
     * @return void
     */
    public function execute(): void {
        // Telemetry rides this task (opt-in, self-throttled to ~daily) and is
        // independent of auto-sync — send it before the auto-sync early-return.
        try {
            $telemetry = panel::send_telemetry();
            if ($telemetry['ok'] && empty($telemetry['skipped'])) {
                mtrace('MCP Connector: telemetry sent.');
            }
        } catch (\Throwable $e) {
            mtrace('MCP Connector: telemetry failed: ' . $e->getMessage());
        }

        // Revoked rows are kept as an audit trail, but every rotation and
        // renewal adds one: without a limit the table only ever grows.
        $purged = keys::purge_revoked();
        if ($purged > 0) {
            mtrace('MCP Connector: purged ' . $purged . ' revoked key record(s) older than a year.');
        }
        $purged = jobs::purge_old();
        if ($purged > 0) {
            mtrace('MCP Connector: purged ' . $purged . ' finished background job(s).');
        }

        // Only provision to services whose per-service auto-sync flag is on. Passing the
        // enabled set down prevents mass-provisioning users to flag-off services.
        $enabledservices = sync::auto_sync_services();
        if (empty($enabledservices)) {
            return;
        }

        // A third of the 30-minute interval at most: a large site is covered
        // over several runs (the position is remembered) instead of one run
        // that overlaps the next.
        $result = sync::sync_all(null, $enabledservices, 10 * MINSECS);
        if (!$result['ok']) {
            mtrace('MCP Connector: sync skipped (invalid license).');
            return;
        }
        mtrace('MCP Connector: checked ' . $result['checked'] . ' user(s), synced ' . $result['synced']
            . ', revoked keys: ' . $result['revoked']
            . ($result['complete'] ? '' : ' (time budget reached; the next run continues from here)')
            . (!empty($result['first_error']) ? '; first error: ' . $result['first_error'] : '') . '.');
    }
}
