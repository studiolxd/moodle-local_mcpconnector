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
 * The OAuth flow's Moodle side: the signed state, who may connect, and the token delivery.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class oauth {
    /**
     * Verify a signed OAuth `state` produced by the panel (signOAuthState in
     * src/lib/moodle/oauth-state.ts). Format: `<base64url(json)>.<hex hmac>`, HMAC
     * over the base64url payload with the per-install panel secret. Proves the
     * authorize request came from the panel and hasn't expired. Constant-time compare.
     *
     * @param string $state The full state string from the query.
     * @param string $panelsecret The install's panel secret.
     * @return bool True when the signature is valid and the payload not expired.
     */
    public static function verify_state(string $state, string $panelsecret): bool {
        $dot = strrpos($state, '.');
        if ($dot === false || $dot === 0) {
            return false;
        }
        $body = substr($state, 0, $dot);
        $sig = substr($state, $dot + 1);

        $expected = hash_hmac('sha256', $body, $panelsecret);
        if (!hash_equals($expected, $sig)) {
            return false;
        }

        // Base64url decode (PHP base64_decode tolerates missing padding).
        $json = base64_decode(strtr($body, '-_', '+/'), true);
        if ($json === false) {
            return false;
        }
        $payload = json_decode($json, true);
        if (!is_array($payload) || empty($payload['exp']) || (int) $payload['exp'] <= time()) {
            return false;
        }
        return true;
    }

    /**
     * Tells the panel the OAuth request ends without a token, so the MCP client
     * gets an immediate error instead of waiting for the handshake to expire.
     *
     * Only for a state that verified: an invalid or expired one has nothing on
     * the panel's side to end. The panel accepts either deliver or deny for a
     * state, whichever arrives first.
     *
     * @param string $state The signed state, as received.
     * @param string $reason cancelled (the user said no), no_access (no MCP access) or guest.
     * @return string|null The one-time browser callback, or null when the panel
     *                     refused or could not be reached (the caller shows its own message).
     */
    public static function deny(string $state, string $reason): ?string {
        $result = panel::call('/api/moodle/oauth/deny', [
            'state' => $state,
            'reason' => $reason,
        ]);
        $url = $result['data']['callbackUrl'] ?? null;
        return !empty($result['ok']) && is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * Deliver a freshly minted webservice token to the panel for the OAuth flow,
     * over the existing signed server-to-server channel (never the browser).
     *
     * @param string $state The signed state echoed back so the panel matches the handshake.
     * @param int $userid The Moodle user id.
     * @param string $token The webservice token.
     * @param array $roles The roles of the user's assigned services.
     * @param int $expiresat Token expiry (unix seconds; 0 = permanent).
     * @return array The panel API result: ['ok' => bool, 'data' => ['callbackUrl' => ...], 'error' => ...].
     */
    public static function deliver_token(
        string $state,
        int $userid,
        string $token,
        array $roles,
        int $expiresat = 0
    ): array {
        return panel::call('/api/moodle/oauth/deliver', [
            'state' => $state,
            'moodleUserId' => $userid,
            'moodleToken' => $token,
            'moodleRoles' => array_values($roles),
            'expiresAt' => $expiresat,
        ]);
    }

    /**
     * The service an OAuth connection gets its token for, or an exception.
     *
     * OAuth is not a way to grant oneself access: only a user the administrator
     * assigned to a plugin service (Users tab) or whose role is covered by the
     * automatic sync may connect. A user covered by auto-sync whose turn in the
     * scheduled sync has not come yet is synced now — exactly what the sync would
     * do, nothing more (opt-outs and flag-off services still apply).
     *
     * @param int $userid
     * @param bool $apply False to only work out the answer (the consent page,
     *             a GET): the auto-sync then happens once the user confirms.
     * @return array{0:string,1:string[]} [service shortname, roles of the assigned services]
     * @throws moodle_exception authorize_error_not_assigned / authorize_error_not_eligible
     */
    public static function service_for_user(int $userid, bool $apply = true): array {
        global $DB;

        if (isguestuser($userid) || chat::is_chat_user($userid)) {
            throw new \moodle_exception('authorize_error_not_eligible', 'local_mcpconnector');
        }

        $assigned = services::assigned($userid);
        if (empty($assigned) && license::is_valid()) {
            $enabled = sync::auto_sync_services();
            if (!empty($enabled) && $apply) {
                sync::sync_user(
                    $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST),
                    null,
                    false,
                    $enabled
                );
                $assigned = services::assigned($userid);
            } else if (!empty($enabled)) {
                $idmap = services::id_map();
                [$toadd] = sync::plan(
                    roles::effective($userid),
                    [],
                    $idmap,
                    null,
                    false,
                    $enabled,
                    sync::optouts($userid)
                );
                foreach ($idmap as $shortname => $id) {
                    if (in_array((int) $id, $toadd, true)) {
                        $assigned[] = $shortname;
                    }
                }
            }
        }
        if (empty($assigned)) {
            throw new \moodle_exception('authorize_error_not_assigned', 'local_mcpconnector');
        }

        // The token goes to the user's main service, as for their emailed key.
        $roles = array_map([services::class, 'role_of'], $assigned);
        return [services::for_role(roles::primary($roles)), $roles];
    }
}
