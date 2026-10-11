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
 * Ad-hoc task that regenerates MCP keys in bulk after a panel change.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_mcpconnector\task;

use core\task\adhoc_task;

/**
 * Regenerates (and re-emails) the keys still minted for a previous panel.
 *
 * Used when a site is re-paired with another panel and more users than
 * LOCAL_MCPCONNECTOR_REGENERATE_SYNC_MAX hold keys the new panel never minted:
 * two panel round trips plus an email per user is far too much for a request.
 *
 * Works in batches of LOCAL_MCPCONNECTOR_REGENERATE_BATCH users and queues the
 * next batch while foreign keys remain. Each batch reads the CURRENT set of
 * foreign keys, so the work is idempotent: a regenerated user no longer holds a
 * foreign key and is never picked again, even if a worker dies mid-batch.
 *
 * Per-user failures are logged, never thrown: a retry would re-mint and
 * re-email a key for everyone who already succeeded. A user who keeps failing
 * is skipped by the following batches of the same run.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class regenerate_keys_adhoc extends adhoc_task {
    /**
     * Execute the task.
     *
     * @return void
     */
    public function execute(): void {
        global $CFG;

        require_once($CFG->dirroot . '/local/mcpconnector/lib.php');

        if (!local_mcpconnector_license_is_valid()) {
            // Nothing a retry can fix: the license only changes when an
            // administrator validates it again, and then they can re-run this.
            mtrace('local_mcpconnector: license not validated, key regeneration skipped.');
            return;
        }

        $data = $this->get_custom_data();
        $failedbefore = isset($data->failed) && is_array($data->failed) ? array_map('intval', $data->failed) : [];

        $pending = array_values(array_diff(local_mcpconnector_get_foreign_key_userids(), $failedbefore));
        $batch = array_slice($pending, 0, LOCAL_MCPCONNECTOR_REGENERATE_BATCH);
        if (empty($batch)) {
            return;
        }

        $summary = local_mcpconnector_regenerate_keys_for_users($batch);

        mtrace('local_mcpconnector: regenerated ' . $summary['done'] . ' key(s), '
            . $summary['failed'] . ' failed'
            . (!empty($summary['errors']) ? ' (' . implode(', ', $summary['errors']) . ')' : ''));

        // Users whose regeneration failed still hold a foreign key: remember
        // them so the next batch moves on instead of retrying them forever.
        $stillforeign = array_intersect($batch, local_mcpconnector_get_foreign_key_userids());
        $failed = array_values(array_unique(array_merge($failedbefore, $stillforeign)));

        if (count($pending) > count($batch)) {
            $next = new self();
            $next->set_custom_data(['failed' => $failed]);
            $next->set_component('local_mcpconnector');
            \core\task\manager::queue_adhoc_task($next);
        }
    }
}
