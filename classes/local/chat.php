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
 * The chat identity: the service account the chat assistant acts as.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class chat {
    /**
     * Username of the Moodle account that carries the chat identity.
     *
     * Stable on purpose: the account is looked up by the stored id, but a site that
     * lost the config (or an admin reading the user list) must still recognise it.
     */
    public const USERNAME = 'mcpconnector_chat';

    /**
     * Mailbox of the chat service account. The `.invalid` TLD is reserved by
     * RFC 2606 precisely so it can never resolve: the address is unique, obviously
     * non-human, and cannot collide with a real person's email.
     */
    public const EMAIL = 'mcpconnector_chat@mcpconnector.invalid';

    /**
     * Authentication method of the chat service account.
     *
     * Deliberately NOT `nologin`: in Moodle that is the marker for a *disabled*
     * account, and the web-service layer refuses it outright — webservice/lib.php
     * throws `wsaccessusernologin` before running anything — so the token of a
     * `nologin` account never works. `manual` is core's internal method, always
     * enabled; paired with the AUTH_PASSWORD_NOT_CACHED sentinel the account still
     * has no usable password, so nobody can log into it or reset a password into
     * it. It simply stops being flagged as disabled.
     */
    public const AUTH = 'manual';

    /**
     * Whether an authentication method leaves an account usable for web services.
     *
     * `is_enabled_auth()` alone is not enough: core keeps `nologin` in its always-on
     * list, so it answers true for the one method web services refuse.
     *
     * @param string $auth Authentication method shortname.
     * @return bool
     */
    public static function auth_is_usable(string $auth): bool {
        return $auth !== '' && $auth !== 'nologin' && is_enabled_auth($auth);
    }

    /**
     * The roles the chat identity may be given, in the plugin's own priority order.
     *
     * Only roles that EXIST on this site are offered: the plugin deliberately does
     * not define a role of its own. 'admin' is listed for completeness — no stock
     * Moodle site has a role with that shortname, so it simply never appears (site
     * administrators are a config list, not a role).
     *
     * @return array<string,string> role shortname => localised role name.
     */
    public static function role_options(): array {
        global $DB;

        $systemcontext = \context_system::instance();
        $options = [];
        foreach (['admin', 'manager', 'editingteacher', 'teacher', 'student', 'user'] as $shortname) {
            $role = $DB->get_record('role', ['shortname' => $shortname], 'id, name, shortname', IGNORE_MISSING);
            if (!$role) {
                continue;
            }
            $options[$shortname] = role_get_name($role, $systemcontext);
        }

        return $options;
    }

    /**
     * The Moodle user id recorded as the chat identity, 0 when there is none.
     *
     * @return int
     */
    public static function userid(): int {
        return (int) get_config('local_mcpconnector', 'chat_userid');
    }

    /**
     * Whether a user id is the chat service account.
     *
     * Every automatic provisioning path checks this: the service account has a
     * system role, so the ordinary role-driven sync would happily mint it a second,
     * personal key and then churn it on every run.
     *
     * @param int $userid
     * @return bool
     */
    public static function is_chat_user(int $userid): bool {
        $chatuserid = self::userid();
        return $chatuserid > 0 && $chatuserid === $userid;
    }

    /**
     * Returns the chat service account, or null when it is gone.
     *
     * @return \stdClass|null
     */
    public static function get_user(): ?\stdClass {
        global $DB;

        $userid = self::userid();
        if ($userid <= 0) {
            return null;
        }

        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', IGNORE_MISSING);
        return $user ?: null;
    }

    /**
     * Creates the chat service account, or returns the existing one, repaired.
     *
     * The account has no interactive access: an uncacheable password, so it can
     * never be logged into or have a password reset into it — it exists only to own
     * a web-service token. Its authentication method is an ENABLED one on purpose;
     * see self::AUTH.
     *
     * @return stdClass The user record.
     * @throws moodle_exception When the authentication method is disabled on this
     *                          site, or Moodle refuses to create the account.
     */
    public static function ensure_user(): \stdClass {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/user/lib.php');

        // Better no account than an account that cannot work: a disabled method
        // would land us back where 1.3.0 was, with a token refused by every call.
        if (!is_enabled_auth(self::AUTH)) {
            throw new \moodle_exception('chat_error_auth_disabled', 'local_mcpconnector');
        }

        $existing = self::get_user();
        if ($existing) {
            return self::repair_user($existing);
        }

        // The stored id is gone (deleted account, restored database): adopt the
        // account holding our username if it is still around. A deleted Moodle user
        // has its username mangled by delete_user(), so this never resurrects one.
        $byusername = $DB->get_record('user', [
            'username' => self::USERNAME,
            'mnethostid' => $CFG->mnet_localhost_id,
            'deleted' => 0,
        ], '*', IGNORE_MISSING);
        if ($byusername) {
            // Only an account this plugin created may be adopted: it carries the
            // reserved .invalid mailbox and the no-password sentinel. Anything else
            // holding the username (self-registration, an import) belongs to a
            // person, and adopting it would hand that person the system role the
            // chat identity is given.
            if (
                (string) $byusername->email !== self::EMAIL
                || (string) $byusername->password !== AUTH_PASSWORD_NOT_CACHED
            ) {
                throw new \moodle_exception('chat_error_username_taken', 'local_mcpconnector');
            }

            // Nothing issued to the account before it was (re)adopted survives:
            // its sessions and every web-service token, not only the plugin's.
            if (method_exists(\core\session\manager::class, 'destroy_user_sessions')) {
                \core\session\manager::destroy_user_sessions((int) $byusername->id);
            } else {
                // Before Moodle 4.5.
                \core\session\manager::kill_user_sessions((int) $byusername->id);
            }
            $DB->delete_records('external_tokens', ['userid' => (int) $byusername->id]);

            return self::repair_user($byusername);
        }

        $record = new \stdClass();
        $record->auth = self::AUTH;
        $record->username = self::USERNAME;
        // Not a hash of anything: the sentinel core uses for "there is no usable
        // password here", which every authentication path refuses.
        $record->password = AUTH_PASSWORD_NOT_CACHED;
        $record->firstname = 'Studio LXD';
        $record->lastname = 'Chat';
        $record->email = self::EMAIL;
        $record->confirmed = 1;
        $record->policyagreed = 1;
        $record->mnethostid = $CFG->mnet_localhost_id;
        $record->lang = $CFG->lang ?? 'en';
        $record->maildisplay = 0;
        // Nothing should ever be mailed to a mailbox that cannot exist.
        $record->emailstop = 1;
        $record->description = 'Service account for the Studio LXD chat assistant. '
            . 'Created by local_mcpconnector; it cannot log in.';

        // Passing $updatepassword = false: the password column is the not-cached sentinel and
        // must be stored verbatim, not hashed. \core\user::create_user() replaces the
        // global function from Moodle 5.3, which deprecates it (MDL-82650).
        if (method_exists(\core\user::class, 'create_user')) {
            $userid = \core\user::create_user($record, false, true);
        } else {
            $userid = user_create_user($record, false, true);
        }

        return $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
    }

    /**
     * Puts an existing service account back on a usable authentication method.
     *
     * 1.3.0 created it as `nologin`, which Moodle treats as a disabled account: its
     * token was refused by every web-service call, so the chat could not talk to
     * Moodle at all. Repairing the account in place — rather than creating a second
     * one — is what lets the Chat tab's one button fix an install that already has
     * the broken account.
     *
     * @param \stdClass $user The service account as it stands.
     * @return stdClass The user record, reloaded when it had to be changed.
     */
    public static function repair_user(\stdClass $user): \stdClass {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/user/lib.php');

        if (
            self::auth_is_usable((string) $user->auth)
            && (string) $user->password === AUTH_PASSWORD_NOT_CACHED
        ) {
            return $user;
        }

        $update = new \stdClass();
        $update->id = $user->id;
        $update->auth = self::AUTH;
        // The account gains web-service access, not a way in: the password stays
        // the sentinel every authentication path refuses.
        $update->password = AUTH_PASSWORD_NOT_CACHED;

        // Passing $updatepassword = false: the sentinel must be stored verbatim,
        // not hashed and not checked against the site's password policy.
        if (method_exists(\core\user::class, 'update_user')) {
            \core\user::update_user($update, false, true);
        } else {
            user_update_user($update, false, true);
        }

        return $DB->get_record('user', ['id' => $user->id], '*', MUST_EXIST);
    }

    /**
     * Gives the chat account a role at SYSTEM level, replacing the previous one.
     *
     * The assignment is deliberately not component-owned: an administrator must be
     * able to see and remove it like any other, and the Chat tab is built to notice
     * when that happens.
     *
     * @param int $userid
     * @param string $role Role shortname.
     * @param string $previousrole Role shortname to unassign first, '' for none.
     * @return bool False when the site has no such role.
     */
    public static function assign_role(int $userid, string $role, string $previousrole = ''): bool {
        global $DB;

        $systemcontext = \context_system::instance();

        if ($previousrole !== '' && $previousrole !== $role) {
            $previousid = $DB->get_field('role', 'id', ['shortname' => $previousrole], IGNORE_MISSING);
            if ($previousid) {
                role_unassign((int) $previousid, $userid, $systemcontext->id);
            }
        }

        $roleid = $DB->get_field('role', 'id', ['shortname' => $role], IGNORE_MISSING);
        if (!$roleid) {
            return false;
        }

        role_assign((int) $roleid, $userid, $systemcontext->id);
        return true;
    }

    /**
     * Registers the chat identity's token in the panel as a SERVICE key.
     *
     * Same endpoint and authentication as a user key; `kind: service` is what tells
     * the panel this is the chat's identity — it designates it automatically when
     * the connection has no designated key, and revokes the previous service key of
     * the connection, which is what keeps "regenerate" from leaving dead
     * credentials behind.
     *
     * The returned key value is used by nobody on this side: it is never stored,
     * emailed or displayed — only its last characters are kept, for the status.
     *
     * @param int $userid
     * @param string $moodletoken
     * @param string $role Role shortname baked into the key.
     * @return array{ok:bool,data:array|null,error:string|null}
     */
    public static function register_key(int $userid, string $moodletoken, string $role): array {
        $license = license::key();
        if ($license === '' || !license::is_valid()) {
            return ['ok' => false, 'data' => null, 'error' => 'invalid_license'];
        }

        $result = panel::call('/api/moodle/keys', [
            'licenseKey' => $license,
            'kind' => 'service',
            // A fixed, non-personal label: this key belongs to the site, not a person.
            'name' => \core_text::substr('Studio LXD chat (' . $role . ')', 0, 120),
            'moodleToken' => $moodletoken,
            'moodleRoles' => [$role],
            // The chat identity must not lapse on its own: an expired chat is a
            // silently broken assistant nobody is watching.
            'expiresAt' => null,
        ]);

        if ($result['ok'] && !empty($result['data']['id'])) {
            set_config('chat_userid', $userid, 'local_mcpconnector');
            set_config('chat_role', $role, 'local_mcpconnector');
            set_config('chat_panelkeyid', (string) $result['data']['id'], 'local_mcpconnector');
            set_config('chat_keylast4', (string) ($result['data']['keyLast4'] ?? ''), 'local_mcpconnector');
            set_config('chat_panelfingerprint', license::fingerprint(), 'local_mcpconnector');
            set_config('chat_registered_at', time(), 'local_mcpconnector');
        }

        return $result;
    }

    /**
     * Forgets the chat identity's panel key, revoking it first when possible.
     *
     * @return array{ok:bool,error:string|null}
     */
    public static function revoke_key(): array {
        $keyid = (string) get_config('local_mcpconnector', 'chat_panelkeyid');
        if ($keyid === '') {
            return ['ok' => true, 'error' => null];
        }

        $result = panel::revoke_key($keyid);

        unset_config('chat_panelkeyid', 'local_mcpconnector');
        unset_config('chat_keylast4', 'local_mcpconnector');
        unset_config('chat_panelfingerprint', 'local_mcpconnector');
        unset_config('chat_registered_at', 'local_mcpconnector');

        $ok = $result['ok'] || ($result['error'] ?? '') === 'not_found';
        return ['ok' => $ok, 'error' => $ok ? null : ($result['error'] ?? 'revoke_failed')];
    }

    /**
     * Calls this site's own web service with a token, to see whether it really works.
     *
     * Existing is not functioning — the lesson this plugin keeps relearning. The
     * 1.3.0 identity had an account, a role, an authorization and a token, and every
     * call made with that token failed. The only honest check is the call itself, so
     * this is a real web-service request over HTTP against this site's own endpoint,
     * using `core_webservice_get_site_info`: the cheapest function, exposed by every
     * one of the plugin's services, and the same one the panel's health check makes.
     *
     * @param string $token A Moodle web-service token.
     * @return array{ok:bool,error:string|null} 'error' is the Moodle error code when
     *                                          the call was answered and refused.
     */
    public static function probe_token(string $token): array {
        global $CFG;

        require_once($CFG->libdir . '/filelib.php');

        if ($token === '') {
            return ['ok' => false, 'error' => 'notoken'];
        }

        // Security checks are skipped on purpose: the URL is this site's own
        // wwwroot, never anything a user supplied, and the blocked-hosts list
        // legitimately covers the local addresses a development or intranet Moodle
        // is served from.
        $curl = new \curl(['timeout' => 15, 'ignoresecurity' => true]);
        $response = $curl->post($CFG->wwwroot . '/webservice/rest/server.php', [
            'wstoken' => $token,
            'wsfunction' => 'core_webservice_get_site_info',
            'moodlewsrestformat' => 'json',
        ]);

        if (!empty($curl->error)) {
            return ['ok' => false, 'error' => 'unreachable'];
        }

        $data = json_decode((string) $response, true);
        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'unreadable'];
        }
        if (isset($data['exception']) || isset($data['errorcode'])) {
            return ['ok' => false, 'error' => (string) ($data['errorcode'] ?? 'wserror')];
        }
        if (!isset($data['sitename'])) {
            return ['ok' => false, 'error' => 'unreadable'];
        }

        return ['ok' => true, 'error' => null];
    }

    /**
     * The state of the chat identity, end to end.
     *
     * Everything is READ from the live site, never from a cached verdict: the point
     * of this tab is to catch an administrator having deleted the account, dropped
     * the role or revoked the token behind the plugin's back.
     *
     * @param bool $verifypanel Also ask the panel whether it still knows the key.
     * @param bool $verifytoken Also make a real web-service call with the token.
     * @return array Status flags; 'panelknown' is null when the panel was not asked
     *               or could not answer, and 'tokenworks' is null when the token was
     *               not tried.
     */
    public static function status(bool $verifypanel = false, bool $verifytoken = false): array {
        global $DB;

        $role = (string) get_config('local_mcpconnector', 'chat_role');
        $panelkeyid = (string) get_config('local_mcpconnector', 'chat_panelkeyid');
        $storedfingerprint = (string) get_config('local_mcpconnector', 'chat_panelfingerprint');
        $currentfingerprint = license::fingerprint();

        $status = [
            'userid' => self::userid(),
            'user' => null,
            'role' => $role,
            'roleok' => false,
            'authok' => false,
            'authorized' => false,
            'tokenok' => false,
            'tokenworks' => null,
            'tokenerror' => null,
            'panelkeyid' => $panelkeyid,
            'keylast4' => (string) get_config('local_mcpconnector', 'chat_keylast4'),
            'registered' => $panelkeyid !== '',
            'registeredat' => (int) get_config('local_mcpconnector', 'chat_registered_at'),
            'foreign' => $panelkeyid !== '' && $currentfingerprint !== '' && $storedfingerprint !== $currentfingerprint,
            'panelknown' => null,
            'panelerror' => null,
            'ready' => false,
        ];

        $user = self::get_user();
        if ($user) {
            $status['user'] = $user;
            $status['roleok'] = $role !== '' && roles::has_system_role((int) $user->id, [$role]);
            // A `nologin` account (what 1.3.0 created) is a disabled account: the
            // rest of this list can be green and nothing will work.
            $status['authok'] = self::auth_is_usable((string) $user->auth);

            $serviceid = $role !== ''
                ? services::id(services::for_role($role))
                : null;
            if ($serviceid) {
                $status['authorized'] = $DB->record_exists('external_services_users', [
                    'externalserviceid' => $serviceid,
                    'userid' => $user->id,
                ]);
                $token = tokens::get((int) $user->id, $serviceid);
                $status['tokenok'] = $token !== null;

                if ($verifytoken && $token !== null) {
                    $probe = self::probe_token($token);
                    $status['tokenworks'] = (bool) $probe['ok'];
                    $status['tokenerror'] = $probe['error'];
                }
            }
        }

        if ($verifypanel && $status['registered']) {
            // Ask for all keys, not the default 'moodle' ones: the panel stores this
            // key as a service key and filters by that, so the default listing never
            // has it and every freshly created identity was reported as gone.
            $list = panel::list_keys('all');
            if (empty($list['ok']) || !isset($list['data']['keys']) || !is_array($list['data']['keys'])) {
                $status['panelerror'] = (string) ($list['error'] ?? 'panel_unreachable');
            } else {
                $found = null;
                foreach ($list['data']['keys'] as $key) {
                    if ((string) ($key['id'] ?? '') === $panelkeyid) {
                        $found = $key;
                        break;
                    }
                }
                if ($found !== null) {
                    $status['panelknown'] = (string) ($found['status'] ?? 'active') !== 'revoked';
                } else if (empty($list['data']['truncated'])) {
                    // The panel listed everything and ours was not in it: it is gone.
                    $status['panelknown'] = false;
                }
            }
        }

        $status['ready'] = $status['user'] !== null
            && $status['roleok']
            && $status['authok']
            && $status['authorized']
            && $status['tokenok']
            && $status['tokenworks'] !== false
            && $status['registered']
            && !$status['foreign']
            && $status['panelknown'] !== false;

        return $status;
    }

    /**
     * Creates or regenerates the chat identity: account, role, token and panel key.
     *
     * Written so that "regenerate" is the same code path as "create": whatever is
     * missing is recreated, whatever survives is reused, and the token is always
     * fresh. That is what makes the tab's one button able to repair an identity
     * whose account was deleted, whose role was taken away, whose key was removed in
     * the panel, or — the 1.3.0 breakage — whose account was left on the `nologin`
     * method and therefore had a token no web-service call would accept.
     *
     * @param string $role Role shortname chosen by the administrator.
     * @return array{ok:bool,error:string|null,userid:int}
     */
    public static function provision(string $role): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/webservice/lib.php');

        if (!license::is_valid()) {
            return ['ok' => false, 'error' => 'invalid_license', 'userid' => 0];
        }

        // Checked before anything is created: an account on a disabled method is an
        // account whose token every web-service call refuses.
        if (!is_enabled_auth(self::AUTH)) {
            return ['ok' => false, 'error' => 'auth_disabled', 'userid' => 0];
        }

        if (!array_key_exists($role, self::role_options())) {
            return ['ok' => false, 'error' => 'role_not_available', 'userid' => 0];
        }

        services::ensure();
        $serviceid = services::id(services::for_role($role));
        if (!$serviceid) {
            return ['ok' => false, 'error' => 'missing_service', 'userid' => 0];
        }

        try {
            $user = self::ensure_user();
        } catch (\moodle_exception $e) {
            if ($e->errorcode === 'chat_error_username_taken') {
                return ['ok' => false, 'error' => 'username_taken', 'userid' => 0];
            }
            debugging('local_mcpconnector: could not create the chat service account: '
                . $e->getMessage(), DEBUG_DEVELOPER);
            return ['ok' => false, 'error' => 'user_create_failed', 'userid' => 0];
        } catch (\Exception $e) {
            debugging('local_mcpconnector: could not create the chat service account: '
                . $e->getMessage(), DEBUG_DEVELOPER);
            return ['ok' => false, 'error' => 'user_create_failed', 'userid' => 0];
        }

        $userid = (int) $user->id;
        // Remember the account before anything else can fail: a half-finished run
        // must not leave a second service account behind on the next attempt.
        set_config('chat_userid', $userid, 'local_mcpconnector');

        $previousrole = (string) get_config('local_mcpconnector', 'chat_role');
        if (!self::assign_role($userid, $role, $previousrole)) {
            return ['ok' => false, 'error' => 'role_not_available', 'userid' => $userid];
        }
        set_config('chat_role', $role, 'local_mcpconnector');

        // One identity, one service: drop every other authorization this account may
        // carry from a previous role so its token can only reach the chosen one.
        foreach (services::ids() as $otherid) {
            if ((int) $otherid !== (int) $serviceid) {
                $DB->delete_records('external_services_users', [
                    'externalserviceid' => $otherid,
                    'userid' => $userid,
                ]);
            }
        }
        services::authorize_user($userid, $serviceid);

        // Always a fresh token: the old one may have been revoked by hand, and the
        // panel's copy of it is unreachable from here either way.
        tokens::revoke_all($userid);
        try {
            $token = tokens::rotate($userid, $serviceid, 0);
        } catch (\Exception $e) {
            debugging('local_mcpconnector: could not mint the chat token: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return ['ok' => false, 'error' => 'token_failed', 'userid' => $userid];
        }

        // The panel revokes the connection's previous service key as it registers
        // this one, so no explicit revoke is needed (nor wanted: a failed revoke
        // would abort a repair that is otherwise fine).
        $result = self::register_key($userid, $token, $role);
        if (!$result['ok']) {
            return ['ok' => false, 'error' => (string) ($result['error'] ?? 'panel_error'), 'userid' => $userid];
        }

        return ['ok' => true, 'error' => null, 'userid' => $userid];
    }

    /**
     * Translates a chat provisioning error code into a user-facing message.
     *
     * @param string $code
     * @return string
     */
    public static function error_message(string $code): string {
        $stringkey = 'chat_error_' . $code;
        if (get_string_manager()->string_exists($stringkey, 'local_mcpconnector')) {
            return get_string($stringkey, 'local_mcpconnector');
        }

        return panel::error_message($code);
    }
}
