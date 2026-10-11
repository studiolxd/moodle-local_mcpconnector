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

namespace local_mcpconnector\output;

use local_mcpconnector\local\license;
use local_mcpconnector\local\services;

/**
 * The Keys tab: one page of the local key table, with each key's actions.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class keys_page implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \stdClass[] $rows Key rows of this page, each with the owner's name fields prefixed 'user_'
     *                          and user_id (null when the account is gone).
     * @param int $total Keys in the table.
     * @param int $page Current page (0-based).
     * @param int $perpage Keys per page.
     */
    public function __construct(
        /** @var \stdClass[] Key rows of this page. */
        private array $rows,
        /** @var int Keys in the table. */
        private int $total,
        /** @var int Current page. */
        private int $page,
        /** @var int Keys per page. */
        private int $perpage
    ) {
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $dateformat = get_string('strftimedatefullshort', 'langconfig');
        $actionurl = (new \moodle_url('/local/mcpconnector/keys.php'))->out(false);

        $rows = [];
        foreach ($this->rows as $row) {
            $user = $row->user_id ? username_load_fields_from_object(new \stdClass(), $row, 'user_') : null;
            $name = $user ? fullname($user) : '-';

            $roles = (string) $row->roles !== '' ? explode(',', (string) $row->roles) : [];
            $rolenames = array_map(static fn($role) => services::display_name(trim($role)), $roles);

            $status = (string) $row->status;
            $statuskey = 'key_status_' . $status;
            $statuslabel = get_string_manager()->string_exists($statuskey, 'local_mcpconnector')
                ? get_string($statuskey, 'local_mcpconnector')
                : $status;

            // Revoked is terminal: no actions remain (re-issue keys from the Users tab).
            $actions = [];
            if ($status !== 'revoked') {
                $actions[] = $status === 'suspended'
                    ? ['action' => 'activate', 'label' => get_string('key_activate', 'local_mcpconnector')]
                    : ['action' => 'suspend', 'label' => get_string('key_suspend', 'local_mcpconnector')];
                $actions[] = ['action' => 'revoke', 'label' => get_string('key_revoke', 'local_mcpconnector')];
                if ($user) {
                    $actions[] = ['action' => 'regenerate', 'label' => get_string('key_regenerate_email', 'local_mcpconnector')];
                }
            }
            foreach ($actions as &$action) {
                // Every row has the same buttons: name whose key each one acts on.
                $action['arialabel'] = get_string(
                    'key_action_for',
                    'local_mcpconnector',
                    (object) ['action' => $action['label'], 'user' => $name]
                );
            }
            unset($action);

            $rows[] = [
                'keyid' => (string) $row->panelkeyid,
                'name' => $name,
                'key' => (string) $row->keylast4 !== '' ? '…' . $row->keylast4 : '-',
                'roles' => implode(', ', $rolenames),
                'status' => $statuslabel,
                // Issued for another panel: the status may say active, but the
                // key works nowhere until it is regenerated.
                'foreign' => $status !== 'revoked' && license::key_is_foreign($row),
                'sent' => !empty($row->sentat) ? userdate((int) $row->sentat, $dateformat) : '-',
                'created' => userdate((int) $row->timecreated, $dateformat),
                'actions' => $actions,
                'hasactions' => !empty($actions),
            ];
        }

        return [
            'actionurl' => $actionurl,
            'sesskey' => sesskey(),
            'rows' => $rows,
            'pagingbar' => $output->paging_bar(
                $this->total,
                $this->page,
                $this->perpage,
                new \moodle_url('/local/mcpconnector/keys.php')
            ),
        ];
    }
}
