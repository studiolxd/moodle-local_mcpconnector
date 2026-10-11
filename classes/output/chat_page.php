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

use local_mcpconnector\local\chat;
use local_mcpconnector\local\panel;

/**
 * The Chat tab: the chat identity's state, end to end, and the button that
 * creates or regenerates it.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class chat_page implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param array $status What chat::status() found.
     * @param array<string,string> $roleoptions Role shortname => name.
     * @param bool $licenseok Whether the license is validated.
     * @param int $checkedat When "Check now" last ran (0 = never).
     * @param bool $canprovision Whether the viewer may create or regenerate it (moodle/site:config).
     */
    public function __construct(
        /** @var array What chat::status() found. */
        private array $status,
        /** @var array<string,string> Role shortname => name. */
        private array $roleoptions,
        /** @var bool Whether the license is validated. */
        private bool $licenseok,
        /** @var int When "Check now" last ran. */
        private int $checkedat,
        /** @var bool Whether the viewer may create or regenerate it. */
        private bool $canprovision
    ) {
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $status = $this->status;
        $exists = chat::userid() > 0;

        $selected = $status['role'] !== '' && isset($this->roleoptions[$status['role']])
            ? $status['role']
            : (isset($this->roleoptions['manager']) ? 'manager' : array_key_first($this->roleoptions));
        $roles = [];
        foreach ($this->roleoptions as $shortname => $name) {
            $roles[] = ['value' => $shortname, 'name' => $name, 'selected' => $shortname === $selected];
        }

        return [
            'licenseok' => $this->licenseok,
            'none' => !$exists && !$status['registered'],
            'ready' => $status['ready'],
            'lines' => $this->lines(),
            'panelerror' => !empty($status['panelerror']) ? panel::error_message((string) $status['panelerror']) : '',
            'registeredat' => $status['registeredat'] > 0 ? userdate($status['registeredat']) : '',
            'checkedat' => $this->checkedat > 0 ? userdate($this->checkedat) : '',
            'hasroles' => !empty($roles),
            'roles' => $roles,
            'buttonlabel' => get_string($exists ? 'chat_regenerate' : 'chat_create', 'local_mcpconnector'),
            'canprovision' => $this->licenseok && $this->canprovision,
            'actionurl' => (new \moodle_url('/local/mcpconnector/chat.php'))->out(false),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * The status checklist, one line per piece of the identity (HTML from
     * language strings; every value inserted is escaped).
     *
     * @return string[]
     */
    private function lines(): array {
        $status = $this->status;
        $lines = [];

        if ($status['user']) {
            $lines[] = get_string('chat_user_ok', 'local_mcpconnector', (object) [
                'name' => s(fullname($status['user'])),
                'username' => s($status['user']->username),
                'email' => s($status['user']->email),
            ]);
            // 1.3.0 left this account on `nologin`, which Moodle reads as "disabled":
            // say so plainly instead of showing the account as correct.
            $lines[] = get_string(
                $status['authok'] ? 'chat_auth_ok' : 'chat_auth_broken',
                'local_mcpconnector',
                s($status['user']->auth)
            );
        } else {
            $lines[] = get_string('chat_user_missing', 'local_mcpconnector');
        }

        if ($status['role'] === '') {
            $lines[] = get_string('chat_role_none', 'local_mcpconnector');
        } else {
            $rolename = s($this->roleoptions[$status['role']] ?? $status['role']);
            $lines[] = get_string($status['roleok'] ? 'chat_role_ok' : 'chat_role_missing', 'local_mcpconnector', $rolename);
        }

        $lines[] = get_string($status['authorized'] ? 'chat_service_ok' : 'chat_service_missing', 'local_mcpconnector');
        $lines[] = get_string($status['tokenok'] ? 'chat_token_ok' : 'chat_token_missing', 'local_mcpconnector');

        // Having a token is not having a working token: the call itself is the check.
        if ($status['tokenok']) {
            if ($status['tokenworks'] === true) {
                $lines[] = get_string('chat_token_works', 'local_mcpconnector');
            } else if ($status['tokenworks'] === false) {
                $lines[] = get_string('chat_token_broken', 'local_mcpconnector', s((string) ($status['tokenerror'] ?? '')));
            } else {
                $lines[] = get_string('chat_token_untested', 'local_mcpconnector');
            }
        }

        $last4 = s($status['keylast4']);
        if (!$status['registered']) {
            $lines[] = get_string('chat_panel_missing', 'local_mcpconnector');
        } else if ($status['foreign']) {
            $lines[] = get_string('chat_panel_foreign', 'local_mcpconnector');
        } else if ($status['panelknown'] === false) {
            $lines[] = get_string('chat_panel_gone', 'local_mcpconnector');
        } else if ($status['panelknown'] === true) {
            $lines[] = get_string('chat_panel_ok', 'local_mcpconnector', $last4);
        } else {
            $lines[] = get_string('chat_panel_unknown', 'local_mcpconnector', $last4);
        }

        return $lines;
    }
}
