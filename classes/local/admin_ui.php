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
 * Shared bits of the plugin's admin pages.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class admin_ui {
    /**
     * Renders the "your keys belong to another panel" warning, with the bulk
     * regeneration button, when there is something to warn about.
     *
     * Printed on both the License and the Keys tab: the admin who re-paired the
     * site sees it where they did it, and again where the keys live.
     *
     * @return string HTML, or '' when every live key matches the current panel.
     */
    public static function panel_changed_notice(): string {
        global $OUTPUT;

        $count = license::count_foreign_keys();
        if ($count === 0) {
            return '';
        }

        $message = \html_writer::div(get_string('panel_changed_warning', 'local_mcpconnector', $count));

        $button = \html_writer::start_tag('form', [
            'method' => 'post',
            'action' => (new \moodle_url('/local/mcpconnector/keys.php'))->out(false),
            'class' => 'mt-2',
        ]);
        $button .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'regenerateall']);
        $button .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        $button .= \html_writer::empty_tag('input', [
            'type' => 'submit',
            'class' => 'btn btn-primary',
            'value' => get_string('keys_regenerate_all', 'local_mcpconnector'),
        ]);
        $button .= \html_writer::end_tag('form');

        return $OUTPUT->notification($message . $button, 'warning', false);
    }

    /**
     * Prints the module navigation tabs.
     *
     * @param string $current The current tab ID.
     * @return void
     */
    public static function print_tabs(string $current): void {
        $tabs = [
            new \tabobject(
                'license',
                new \moodle_url('/local/mcpconnector/index.php'),
                get_string('tab_license', 'local_mcpconnector')
            ),
            new \tabobject(
                'services',
                new \moodle_url('/local/mcpconnector/services.php'),
                get_string('tab_services', 'local_mcpconnector')
            ),
            new \tabobject(
                'users',
                new \moodle_url('/local/mcpconnector/users.php'),
                get_string('tab_users', 'local_mcpconnector')
            ),
            new \tabobject(
                'keys',
                new \moodle_url('/local/mcpconnector/keys.php'),
                get_string('tab_keys', 'local_mcpconnector')
            ),
            new \tabobject(
                'chat',
                new \moodle_url('/local/mcpconnector/chat.php'),
                get_string('tab_chat', 'local_mcpconnector')
            ),
            new \tabobject(
                'health',
                new \moodle_url('/local/mcpconnector/health.php'),
                get_string('tab_health', 'local_mcpconnector')
            ),
            new \tabobject(
                'settings',
                new \moodle_url('/admin/settings.php', ['section' => 'local_mcpconnector_settings']),
                get_string('tab_settings', 'local_mcpconnector')
            ),
        ];
        print_tabs([$tabs], $current);
    }

    /**
     * Renders a single POST action button for a key row.
     *
     * @param string $action
     * @param string $label
     * @param string $keyid Panel key id (uuid).
     * @param string $username Whose key it is, for the accessible name: every row
     *               has the same buttons, so "Revoke" alone does not say which.
     * @return string
     */
    public static function key_action(string $action, string $label, string $keyid, string $username = ''): string {
        $form = \html_writer::start_tag('form', [
            'method' => 'post',
            'action' => (new \moodle_url('/local/mcpconnector/keys.php'))->out(false),
        ]);
        $form .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $action]);
        $form .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'keyid', 'value' => $keyid]);
        $form .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        $form .= \html_writer::empty_tag('input', [
            'type' => 'submit',
            'class' => 'btn btn-secondary',
            'value' => $label,
            'aria-label' => $username !== ''
                ? get_string('key_action_for', 'local_mcpconnector', (object) ['action' => $label, 'user' => $username])
                : null,
        ]);
        $form .= \html_writer::end_tag('form');
        return $form;
    }
}
