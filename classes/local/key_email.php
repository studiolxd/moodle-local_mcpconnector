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
 * Delivering a freshly minted key to its user by email.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class key_email {
    /**
     * Sends the MCP key email to a user.
     *
     * @param \stdClass $user
     * @param string $mcpkey
     * @param string $mcpurl
     * @return bool
     */
    public static function send(\stdClass $user, string $mcpkey, string $mcpurl): bool {
        $subjecttemplate = (string) get_config('local_mcpconnector', 'email_subject');
        $bodytemplate = (string) get_config('local_mcpconnector', 'email_body');
        // Defaults until an administrator has saved the settings page.
        if (trim($subjecttemplate) === '') {
            $subjecttemplate = get_string('email_subject_default', 'local_mcpconnector');
        }
        if (trim($bodytemplate) === '') {
            $bodytemplate = get_string('email_body_default', 'local_mcpconnector');
        }

        // Docs link derived from the panel URL in use — the configured one, or the
        // default panel when none is configured.
        $docsurl = panel::base_url() . '/docs/mcp-connection';

        $replacements = [
            '{$a->firstname}' => $user->firstname ?? '',
            '{$a->lastname}' => $user->lastname ?? '',
            '{$a->username}' => $user->username ?? '',
            '{$a->email}' => $user->email ?? '',
            '{$a->mcpkey}' => $mcpkey,
            '{$a->mcpurl}' => $mcpurl,
            '{$a->docsurl}' => $docsurl,
        ];

        $subject = strtr($subjecttemplate, $replacements);
        $body = strtr($bodytemplate, $replacements);

        return email_to_user($user, \core_user::get_noreply_user(), $subject, $body);
    }

    /**
     * Delivers a freshly minted key to its user, out of the request when possible.
     *
     * The key VALUE exists only in the panel's create response, so this is the one
     * chance to deliver it — but sending it inline makes the admin wait for the
     * SMTP server, which on a slow relay looks like a hung page. From a web
     * request the send is therefore handed to an ad-hoc task, with the value
     * encrypted (core\encryption, the site's own Sodium key) for the few minutes
     * it sits in the task queue. From CLI/cron there is nobody to keep waiting,
     * and if encryption is unavailable for any reason the send stays inline rather
     * than putting a live key in the clear in the database.
     *
     * @param \stdClass $user
     * @param string $mcpkey
     * @param string $mcpurl
     * @param string $panelkeyid Panel key id, so the delivery can be recorded.
     * @return array{delivered:bool,queued:bool} delivered is false only on a failed inline send.
     */
    public static function deliver(
        \stdClass $user,
        string $mcpkey,
        string $mcpurl,
        string $panelkeyid
    ): array {
        if (!defined('CLI_SCRIPT') || !CLI_SCRIPT) {
            if (self::queue($user, $mcpkey, $mcpurl, $panelkeyid)) {
                // The task marks the key as sent once the mail is actually away.
                return ['delivered' => true, 'queued' => true];
            }
        }

        if (!self::send($user, $mcpkey, $mcpurl)) {
            return ['delivered' => false, 'queued' => false];
        }
        keys::mark_sent($panelkeyid);

        return ['delivered' => true, 'queued' => false];
    }

    /**
     * Queues the key email as an ad-hoc task, with the key value encrypted.
     *
     * @param \stdClass $user
     * @param string $mcpkey
     * @param string $mcpurl
     * @param string $panelkeyid
     * @return bool False when the value could not be encrypted — the caller must then send inline.
     */
    public static function queue(
        \stdClass $user,
        string $mcpkey,
        string $mcpurl,
        string $panelkeyid
    ): bool {
        if (!class_exists('\core\encryption')) {
            return false;
        }

        try {
            $encrypted = \core\encryption::encrypt($mcpkey);
        } catch (\Throwable $e) {
            // No Sodium, no key file, key generation disabled… whatever the
            // reason, a plaintext key must never reach the task queue.
            debugging(
                'local_mcpconnector: could not encrypt the key for background delivery, sending inline: '
                . $e->getMessage(),
                DEBUG_DEVELOPER
            );
            return false;
        }

        $task = new \local_mcpconnector\task\send_key_email();
        $task->set_custom_data([
            'userid' => (int) $user->id,
            'panelkeyid' => $panelkeyid,
            'mcpurl' => $mcpurl,
            'mcpkeyenc' => $encrypted,
        ]);
        $task->set_component('local_mcpconnector');
        \core\task\manager::queue_adhoc_task($task);

        return true;
    }
}
