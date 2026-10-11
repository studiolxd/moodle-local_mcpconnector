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
 * Ad-hoc task to delete a user's keys in the panel.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_mcpconnector\task;

use core\task\adhoc_task;
use local_mcpconnector\local\keys;
use local_mcpconnector\local\license;
use local_mcpconnector\local\tokens;

/**
 * Ad-hoc task that revokes a user's MCP keys on the panel and clears local tokens.
 */
final class delete_user_keys_adhoc extends adhoc_task {
    /**
     * Execute the task.
     *
     * @return void
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $userid = isset($data->userid) ? (int) $data->userid : 0;
        if (!$userid) {
            return;
        }

        if (!license::is_valid()) {
            // The panel cannot be reached without a validated license, and no
            // retry changes that. Drop the local tokens now; the scheduled sync
            // revokes the keys of deleted users once the license is back.
            tokens::revoke_all($userid);
            mtrace('local_mcpconnector: license not validated, panel keys of user ' . $userid
                . ' will be revoked by the next sync.');
            return;
        }

        $res = keys::delete_for_user($userid);
        if (!$res['ok']) {
            // Throw so Moodle retries with backoff; panel revoke is terminal/idempotent.
            throw new \moodle_exception('taskfailed', 'local_mcpconnector', '', (string) ($res['error'] ?? 'unknown'));
        }
    }
}
