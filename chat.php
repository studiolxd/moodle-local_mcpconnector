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
 * Chat identity page for Studio LXD: the service account the assistant uses.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_mcpconnector\local\chat;
use local_mcpconnector\local\license;
use local_mcpconnector\local\panel;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_mcpconnector_chat');

$action = optional_param('action', '', PARAM_ALPHANUMEXT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
// A check calls out to the panel and to this site, and records what it found:
// not something a cross-site link should be able to trigger.
$check = optional_param('check', 0, PARAM_BOOL) && confirm_sesskey();

$roleoptions = chat::role_options();
$licenseok = license::is_valid();

if ($action === 'provision' && confirm_sesskey()) {
    // A site-wide identity with a system role: site configuration rights only.
    require_capability('moodle/site:config', context_system::instance());

    $role = required_param('role', PARAM_ALPHANUMEXT);

    if (!$licenseok) {
        redirect(
            $PAGE->url,
            get_string('chat_missing_license', 'local_mcpconnector'),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
    if (!isset($roleoptions[$role])) {
        redirect(
            $PAGE->url,
            get_string('chat_error_role_not_available', 'local_mcpconnector'),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }

    // Both creating and regenerating hand a site-wide identity to everyone in
    // the organisation, and regenerating cuts the previous one off: say so once
    // more, with the chosen role spelled out, before anything happens.
    if (!$confirm) {
        $existing = chat::userid() > 0;
        $continueurl = new moodle_url('/local/mcpconnector/chat.php', [
            'action' => 'provision',
            'role' => $role,
            'confirm' => 1,
            'sesskey' => sesskey(),
        ]);
        echo $OUTPUT->header();
        echo $PAGE->get_renderer('local_mcpconnector')->tabs('chat');
        echo $OUTPUT->confirm(
            get_string(
                $existing ? 'chat_regenerate_confirm' : 'chat_create_confirm',
                'local_mcpconnector',
                $roleoptions[$role]
            ),
            $continueurl,
            $PAGE->url
        );
        echo $OUTPUT->footer();
        die();
    }

    $result = chat::provision($role);
    if ($result['ok']) {
        \local_mcpconnector\event\chat_identity_provisioned::create([
            'context' => context_system::instance(),
            'relateduserid' => (int) $result['userid'],
            'other' => ['role' => $role],
        ])->trigger();
        // A fresh identity has never been verified: the next page load asks the
        // panel itself rather than claiming success on our own word.
        redirect(
            new moodle_url('/local/mcpconnector/chat.php', ['check' => 1, 'sesskey' => sesskey()]),
            get_string('chat_provision_success', 'local_mcpconnector'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    redirect(
        $PAGE->url,
        get_string(
            'chat_provision_failed',
            'local_mcpconnector',
            chat::error_message((string) $result['error'])
        ),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

// Neither the panel nor the token is tried on every load: this page is not
// worth two HTTP round trips per refresh (the License tab learnt that the hard
// way). "Check now" is what asks for the real thing. The token probe does not
// need the license — it is a call to this very site.
$status = chat::status((bool) $check && $licenseok, (bool) $check);
if ($check) {
    set_config('chat_checked_at', time(), 'local_mcpconnector');
    set_config(
        'chat_token_seen',
        $status['tokenworks'] === null ? -1 : (int) $status['tokenworks'],
        'local_mcpconnector'
    );
    set_config('chat_token_error', (string) ($status['tokenerror'] ?? ''), 'local_mcpconnector');
    if ($licenseok) {
        set_config(
            'chat_panel_seen',
            $status['panelknown'] === null ? -1 : (int) $status['panelknown'],
            'local_mcpconnector'
        );
    }
} else {
    // Show what the last real check found, rather than nothing at all.
    if ($status['registered']) {
        $seen = get_config('local_mcpconnector', 'chat_panel_seen');
        if ($seen !== false && (int) $seen !== -1) {
            $status['panelknown'] = (bool) (int) $seen;
        }
    }
    if ($status['tokenok']) {
        $tokenseen = get_config('local_mcpconnector', 'chat_token_seen');
        if ($tokenseen !== false && (int) $tokenseen !== -1) {
            $status['tokenworks'] = (bool) (int) $tokenseen;
            $status['tokenerror'] = (string) get_config('local_mcpconnector', 'chat_token_error') ?: null;
        }
    }
}
$checkedat = (int) get_config('local_mcpconnector', 'chat_checked_at');

$renderer = $PAGE->get_renderer('local_mcpconnector');

echo $OUTPUT->header();
echo $renderer->tabs('chat');
echo $renderer->panel_changed_notice();
echo $renderer->render(new \local_mcpconnector\output\chat_page(
    $status,
    $roleoptions,
    $licenseok,
    $checkedat,
    has_capability('moodle/site:config', context_system::instance())
));
echo $OUTPUT->footer();
