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

namespace local_mcpconnector\task;

use core\task\adhoc_task;

/**
 * Applies a bulk change from the Users tab outside the request.
 *
 * Adding or removing users costs one or two panel round trips each (plus an
 * email on add): past a handful of users that no longer fits in a request, so
 * the Users tab queues it here instead.
 *
 * Operations:
 *  - 'add': assign every user to the service and mint/email their key.
 *  - 'recalculate': the assignments were already removed in the request (a
 *    local, instant change); reconcile each user's key with what is left.
 *
 * Per-user failures are logged, never thrown: a retry would re-mint and
 * re-email a key for everyone who already succeeded.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class users_bulk_adhoc extends adhoc_task {
    /**
     * Execute the task.
     *
     * @return void
     */
    public function execute(): void {
        global $CFG;

        require_once($CFG->dirroot . '/local/mcpconnector/lib.php');

        $data = $this->get_custom_data();
        $operation = (string) ($data->operation ?? '');
        $service = (string) ($data->service ?? '');
        $userids = isset($data->userids) && is_array($data->userids) ? array_map('intval', $data->userids) : [];

        if (empty($userids) || !in_array($operation, ['add', 'recalculate'], true)) {
            return;
        }
        if ($operation === 'add') {
            $valid = array_column(local_mcpconnector_get_service_definitions(), 'shortname');
            if (!in_array($service, $valid, true)) {
                return;
            }
        }

        $done = 0;
        $failed = 0;
        foreach ($userids as $userid) {
            try {
                $result = $operation === 'add'
                    ? local_mcpconnector_assign_user_to_service($userid, $service)
                    : local_mcpconnector_recalculate_user_key($userid);
            } catch (\Throwable $e) {
                $result = ['ok' => false, 'error' => $e->getMessage()];
            }
            if (!empty($result['ok'])) {
                $done++;
            } else {
                $failed++;
                mtrace('local_mcpconnector: ' . $operation . ' failed for user ' . $userid . ': '
                    . (string) ($result['error'] ?? 'unknown'));
            }
        }

        mtrace('local_mcpconnector: bulk ' . $operation . ' done for ' . $done . ' user(s), ' . $failed . ' failed.');
    }
}
