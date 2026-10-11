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
 * Library functions for Studio LXD.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Panel API timeout (seconds) for calls made from an interactive admin page.
 * Short on purpose: an admin waiting on a redirect must not stare at a blank
 * page for a quarter of a minute when the panel is slow.
 */
define('LOCAL_MCPCONNECTOR_PANEL_TIMEOUT_WEB', 8);

/**
 * Panel API timeout (seconds) for calls made from CLI/cron (tasks). Nobody is
 * waiting there, so a slow panel gets the time it needs.
 */
define('LOCAL_MCPCONNECTOR_PANEL_TIMEOUT_CLI', 15);

/**
 * How many users a bulk key regeneration may process inside the request.
 * Above this the work goes to an ad-hoc task: every user costs two panel round
 * trips plus an email, so a large site would otherwise time the page out.
 */
define('LOCAL_MCPCONNECTOR_REGENERATE_SYNC_MAX', 10);

/**
 * How many users an add/remove on the Users tab may process inside the request;
 * above this the work goes to an ad-hoc task, for the same reason as above.
 */
define('LOCAL_MCPCONNECTOR_BULK_SYNC_MAX', 10);

/**
 * How many users one bulk-regeneration task handles before it queues the next
 * batch: a task that dies half way must not re-mint (and re-email) everyone.
 */
define('LOCAL_MCPCONNECTOR_REGENERATE_BATCH', 50);

/**
 * Returns the base URL for the Studio LXD panel API.
 *
 * @return string
 */
function local_mcpconnector_api_base_url(): string {
    $configured = trim((string) get_config('local_mcpconnector', 'panel_url'));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    return 'https://lmsmcp.slxd.app';
}

/**
 * Returns the configured panel secret used to sign API requests.
 *
 * @return string
 */
function local_mcpconnector_get_panel_secret(): string {
    return trim((string) get_config('local_mcpconnector', 'panel_secret'));
}

/**
 * Returns the configured MCP endpoint URL (the URL AI assistants connect to).
 *
 * This is NOT the panel URL: the panel manages licenses and keys, the MCP
 * endpoint serves the actual MCP protocol. Used in key emails. There is no
 * admin field for it any more: it arrives from the panel's own
 * `/api/moodle/verify` response at license validation time (see
 * local_mcpconnector_validate_license()).
 *
 * @return string
 */
function local_mcpconnector_get_mcp_url(): string {
    return rtrim(trim((string) get_config('local_mcpconnector', 'mcp_url')), '/');
}

/**
 * Whether a string is a well-formed https:// URL.
 *
 * Used to sanity-check the `mcpUrl` the panel returns from
 * `/api/moodle/verify` before it is trusted and stored.
 *
 * @param string $url
 * @return bool
 */
function local_mcpconnector_is_https_url(string $url): bool {
    return $url !== '' && stripos($url, 'https://') === 0 && clean_param($url, PARAM_URL) === $url;
}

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
function local_mcpconnector_verify_oauth_state(string $state, string $panelsecret): bool {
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
 * Deliver a freshly minted webservice token to the panel for the OAuth flow,
 * over the existing signed server-to-server channel (never the browser).
 *
 * @param string $state The signed state echoed back so the panel matches the handshake.
 * @param int $userid The Moodle user id.
 * @param string $token The webservice token.
 * @param array $roles The user's effective roles.
 * @param int $expiresat Token expiry (unix seconds; 0 = permanent).
 * @return array The panel API result: ['ok' => bool, 'data' => ['callbackUrl' => ...], 'error' => ...].
 */
function local_mcpconnector_oauth_deliver_token(
    string $state,
    int $userid,
    string $token,
    array $roles,
    int $expiresat = 0
): array {
    return local_mcpconnector_call_panel_api('/api/moodle/oauth/deliver', [
        'state' => $state,
        'moodleUserId' => $userid,
        'moodleToken' => $token,
        'moodleRoles' => array_values($roles),
        'expiresAt' => $expiresat,
    ]);
}

/**
 * Returns the MCP role services and their function whitelists.
 *
 * @return array<int,array{shortname:string,name:string,functions:string[]}>
 */
function local_mcpconnector_get_service_definitions(): array {
    return \local_mcpconnector\local\service_definitions::get();
}

/**
 * Ensures the SLXD services exist (creates missing ones only).
 *
 * @return int Number of services created.
 */
function local_mcpconnector_ensure_services(): int {
    global $DB;

    $created = 0;
    $now = time();

    // One query for all of them: several entry points call this on every load.
    $definitions = local_mcpconnector_get_service_definitions();
    [$insql, $params] = $DB->get_in_or_equal(array_column($definitions, 'shortname'));
    $existing = array_flip($DB->get_fieldset_select('external_services', 'shortname', "shortname {$insql}", $params));

    foreach ($definitions as $service) {
        if (isset($existing[$service['shortname']])) {
            continue;
        }

        $record = new stdClass();
        $record->name = $service['name'];
        $record->shortname = $service['shortname'];
        $record->enabled = 1;
        $record->restrictedusers = 1;
        $record->requiredcapability = '';
        // Deliberately NOT component-owned: Moodle's post-upgrade sync deletes
        // component services missing from db/services.php — WITH their tokens
        // (lib/upgradelib.php, external_update_descriptions). These services
        // are managed dynamically by the plugin, so they must be "custom"
        // (component null) for the sync to ignore them.
        $record->component = null;
        $record->timecreated = $now;
        $record->timemodified = $now;

        $serviceid = $DB->insert_record('external_services', $record);
        local_mcpconnector_set_service_functions($serviceid, $service['functions']);
        $created++;
    }

    return $created;
}

/**
 * Tears down every Moodle-side resource the plugin has provisioned: external
 * services, their function/user/role assignments, tokens, and the panel's MCP
 * keys. Shared by the uninstall hook and the manual "Deprovision" action, so
 * both stay in sync.
 *
 * Deliberately leaves plugin config (license, panel URL/secret) untouched —
 * unlike uninstall, this can run while the plugin stays installed, and the
 * connection must survive so the admin can re-provision without re-entering
 * credentials.
 *
 * @param string $reason Sent to the panel revoke-all call for its audit log.
 * @return array{servicesremoved:int,panel:array{ok:bool,error:string|null}}
 */
function local_mcpconnector_deprovision_resources(string $reason): array {
    global $DB;

    // Revoke every live MCP key on the panel BEFORE wiping the local service/token
    // rows below (the license + panel secret authenticate this call). The result is
    // returned rather than swallowed — callers decide whether to surface it.
    try {
        $panel = local_mcpconnector_call_panel_api('/api/moodle/keys/revoke-all', ['reason' => $reason]);
    } catch (\Throwable $e) {
        debugging('local_mcpconnector deprovision: panel revoke-all failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        $panel = ['ok' => false, 'data' => null, 'error' => $e->getMessage()];
    }

    $serviceids = [];
    $bycomponent = $DB->get_records('external_services', ['component' => 'local_mcpconnector'], '', 'id');
    foreach ($bycomponent as $service) {
        $serviceids[] = (int) $service->id;
    }
    // Since 2.3.1 the plugin's services are custom (component NULL — the
    // token-nuke lesson), so they must be collected by shortname too.
    foreach (local_mcpconnector_get_service_definitions() as $definition) {
        $service = $DB->get_record('external_services', ['shortname' => $definition['shortname']], 'id');
        if ($service) {
            $serviceids[] = (int) $service->id;
        }
    }

    $serviceids = array_values(array_unique($serviceids));

    foreach ($serviceids as $serviceid) {
        $DB->delete_records('external_services_functions', ['externalserviceid' => $serviceid]);
        $DB->delete_records('external_services_users', ['externalserviceid' => $serviceid]);
        $DB->delete_records('external_tokens', ['externalserviceid' => $serviceid]);
        if ($DB->get_manager()->table_exists('external_services_roles')) {
            $DB->delete_records('external_services_roles', ['externalserviceid' => $serviceid]);
        }
        $DB->delete_records('external_services', ['id' => $serviceid]);
    }

    // Mark local key metadata as revoked (never delete — it's the audit trail,
    // same convention as the per-user revoke path in local_mcpconnector_recalculate_user_key()).
    $DB->set_field_select(
        'local_mcpconnector_keys',
        'status',
        'revoked',
        "status <> 'revoked'"
    );

    // The revoke-all above took the chat identity's key with everything else, and its
    // service, authorization and token were just deleted above: forget the key
    // so the Chat tab reports the truth instead of a key that no longer exists.
    // The account and the chosen role are left alone — re-provisioning reuses them.
    unset_config('chat_panelkeyid', 'local_mcpconnector');
    unset_config('chat_keylast4', 'local_mcpconnector');
    unset_config('chat_panelfingerprint', 'local_mcpconnector');
    unset_config('chat_registered_at', 'local_mcpconnector');

    return [
        'servicesremoved' => count($serviceids),
        'panel' => ['ok' => (bool) $panel['ok'], 'error' => $panel['error'] ?? null],
    ];
}

/**
 * Restores a service's function list to the baseline definitions.
 *
 * @param string $shortname
 * @return bool
 */
function local_mcpconnector_restore_service_baseline(string $shortname): bool {
    global $DB;

    $definition = null;
    foreach (local_mcpconnector_get_service_definitions() as $service) {
        if ($service['shortname'] === $shortname) {
            $definition = $service;
            break;
        }
    }
    if ($definition === null) {
        return false;
    }

    $record = $DB->get_record('external_services', ['shortname' => $shortname], 'id', IGNORE_MISSING);
    if (!$record) {
        return false;
    }

    local_mcpconnector_set_service_functions((int) $record->id, $definition['functions']);
    return true;
}

/**
 * Updates the function whitelist for a service.
 *
 * @param int $serviceid
 * @param string[] $functions
 * @return void
 */
function local_mcpconnector_set_service_functions(int $serviceid, array $functions): void {
    global $DB;

    // Only add functions that exist in this Moodle installation: one query for
    // the whole catalogue instead of one per function (the lists run to
    // thousands of entries, and install/upgrade rewrite all of them).
    $known = array_flip($DB->get_fieldset_select('external_functions', 'name', ''));
    $records = [];
    foreach (array_unique($functions) as $functionname) {
        if (isset($known[$functionname])) {
            $records[] = (object) ['externalserviceid' => $serviceid, 'functionname' => $functionname];
        }
    }

    $transaction = $DB->start_delegated_transaction();
    $DB->delete_records('external_services_functions', ['externalserviceid' => $serviceid]);
    $DB->insert_records('external_services_functions', $records);
    $transaction->allow_commit();
}

/**
 * Syncs functions for ALL services based on their definitions.
 * Called during install and upgrade.
 *
 * @return void
 */
function local_mcpconnector_sync_all_service_functions(): void {
    foreach (local_mcpconnector_get_service_definitions() as $service) {
        local_mcpconnector_restore_service_baseline($service['shortname']);
    }
}

/**
 * Adds to every plugin service the plugin's own functions (local_mcpconnector_*)
 * its definition lists but the service lacks. Additive only: nothing is ever
 * removed, so functions the administrator added or removed by hand stay as
 * they are — except a missing plugin function, which comes back.
 *
 * Repairs the services of installs made before 1.3.4, whose install hook ran
 * before Moodle had registered this plugin's functions (see db/install.php).
 * Deliberately NOT called from local_mcpconnector_ensure_services(): that runs
 * on every admin page, and would undo an administrator who unticks one of
 * these functions on the service edit page.
 *
 * @return int Number of service functions added.
 */
function local_mcpconnector_add_missing_plugin_functions(): int {
    global $DB;

    $added = 0;
    $known = array_flip($DB->get_fieldset_select('external_functions', 'name', ''));
    foreach (local_mcpconnector_get_service_definitions() as $definition) {
        $serviceid = $DB->get_field('external_services', 'id', ['shortname' => $definition['shortname']]);
        if (!$serviceid) {
            continue;
        }
        $current = $DB->get_records_menu(
            'external_services_functions',
            ['externalserviceid' => $serviceid],
            '',
            'functionname,id'
        );
        foreach ($definition['functions'] as $functionname) {
            if (strpos($functionname, 'local_mcpconnector_') !== 0 || isset($current[$functionname])) {
                continue;
            }
            // Only functions this Moodle knows, as in local_mcpconnector_set_service_functions().
            if (!isset($known[$functionname])) {
                continue;
            }
            $DB->insert_record('external_services_functions', (object) [
                'externalserviceid' => (int) $serviceid,
                'functionname' => $functionname,
            ]);
            $current[$functionname] = true;
            $added++;
        }
    }

    return $added;
}

/**
 * Returns a list of available external functions for form selection.
 *
 * @return array<string,string>
 */
function local_mcpconnector_get_external_function_choices(): array {
    global $DB;

    $records = $DB->get_records('external_functions', null, 'name ASC', 'name,component');
    $choices = [];
    foreach ($records as $record) {
        $component = $record->component !== '' ? $record->component : 'core';
        $choices[$record->name] = $record->name . ' (' . $component . ')';
    }

    return $choices;
}

/**
 * Determines whether a user has any of the given role shortnames at system context.
 *
 * @param int $userid
 * @param string[] $shortnames
 * @return bool
 */
function local_mcpconnector_user_has_system_role(int $userid, array $shortnames): bool {
    global $DB;

    if (empty($shortnames)) {
        return false;
    }

    $systemcontext = context_system::instance();
    [$insql, $params] = $DB->get_in_or_equal($shortnames, SQL_PARAMS_NAMED);
    $params['userid'] = $userid;
    $params['contextid'] = $systemcontext->id;

    $sql = "SELECT 1
              FROM {role_assignments} ra
              JOIN {role} r ON r.id = ra.roleid
             WHERE ra.userid = :userid
               AND ra.contextid = :contextid
               AND r.shortname {$insql}";

    return $DB->record_exists_sql($sql, $params);
}

/**
 * Determines whether a user has any of the given role shortnames in any course context.
 *
 * @param int $userid
 * @param string[] $shortnames
 * @return bool
 */
function local_mcpconnector_user_has_course_role(int $userid, array $shortnames): bool {
    global $DB;

    if (empty($shortnames)) {
        return false;
    }

    [$insql, $params] = $DB->get_in_or_equal($shortnames, SQL_PARAMS_NAMED);
    $params['userid'] = $userid;
    $params['contextlevel'] = CONTEXT_COURSE;

    $sql = "SELECT 1
              FROM {role_assignments} ra
              JOIN {role} r ON r.id = ra.roleid
              JOIN {context} c ON c.id = ra.contextid
             WHERE ra.userid = :userid
               AND r.shortname {$insql}
               AND c.contextlevel = :contextlevel";

    return $DB->record_exists_sql($sql, $params);
}

/**
 * Calculates the effective role array for a Moodle user.
 *
 * @param int $userid
 * @return string[]
 */
function local_mcpconnector_get_effective_roles(int $userid): array {
    return local_mcpconnector_get_effective_roles_bulk([$userid])[$userid];
}

/**
 * Calculates the effective role arrays of several users in one query.
 *
 * Same rules as one user at a time: 'admin' for site administrators,
 * 'manager' for a manager role at system or course level, 'editingteacher',
 * 'teacher' (teacher or noneditingteacher) and 'student' for those roles at
 * course level, and 'user' for anyone without a course role.
 *
 * @param int[] $userids
 * @return array<int,string[]> userid => roles, in priority order; every id is present.
 */
function local_mcpconnector_get_effective_roles_bulk(array $userids): array {
    global $CFG, $DB;

    $userids = array_values(array_unique(array_map('intval', $userids)));
    if (empty($userids)) {
        return [];
    }

    $found = array_fill_keys($userids, []);
    $sql = "SELECT DISTINCT ra.userid, r.shortname, c.contextlevel
              FROM {role_assignments} ra
              JOIN {role} r ON r.id = ra.roleid
              JOIN {context} c ON c.id = ra.contextid
             WHERE ra.userid %s
               AND r.shortname %s
               AND c.contextlevel %s";
    [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
    [$rolesql, $roleparams] = $DB->get_in_or_equal(
        ['manager', 'editingteacher', 'teacher', 'noneditingteacher', 'student'],
        SQL_PARAMS_NAMED,
        'r'
    );
    [$levelsql, $levelparams] = $DB->get_in_or_equal([CONTEXT_SYSTEM, CONTEXT_COURSE], SQL_PARAMS_NAMED, 'l');
    $rs = $DB->get_recordset_sql(
        sprintf($sql, $usersql, $rolesql, $levelsql),
        $userparams + $roleparams + $levelparams
    );
    foreach ($rs as $row) {
        $level = (int) $row->contextlevel;
        $role = null;
        if ($row->shortname === 'manager') {
            $role = 'manager';
        } else if ($level === CONTEXT_COURSE) {
            $role = $row->shortname === 'noneditingteacher' ? 'teacher' : $row->shortname;
        }
        if ($role !== null) {
            $found[(int) $row->userid][$role] = true;
        }
    }
    $rs->close();

    $admins = array_map('intval', explode(',', (string) ($CFG->siteadmins ?? '')));
    $result = [];
    foreach ($userids as $userid) {
        $roles = [];
        if (in_array($userid, $admins, true)) {
            $roles[] = 'admin';
        }
        foreach (['manager', 'editingteacher', 'teacher', 'student'] as $role) {
            if (isset($found[$userid][$role])) {
                $roles[] = $role;
            }
        }
        $hascourserole = isset($found[$userid]['editingteacher'])
            || isset($found[$userid]['teacher'])
            || isset($found[$userid]['student']);
        if (!$hascourserole) {
            $roles[] = 'user';
        }
        $result[$userid] = $roles;
    }

    return $result;
}

/**
 * Returns the role name from a SLXD service shortname.
 *
 * @param string $shortname
 * @return string
 */
function local_mcpconnector_role_from_service(string $shortname): string {
    $prefix = 'mcpconnector_';
    if (strpos($shortname, $prefix) === 0) {
        return substr($shortname, strlen($prefix));
    }

    return $shortname;
}

/**
 * Checks if auto-sync is enabled for a specific service.
 *
 * @param string $service Service shortname (e.g., 'mcpconnector_admin', 'mcpconnector_teacher')
 * @return bool
 */
function local_mcpconnector_is_auto_sync_enabled_for_service(string $service): bool {
    $role = local_mcpconnector_role_from_service($service);
    $configkey = 'auto_sync_' . $role;
    return (int) get_config('local_mcpconnector', $configkey) === 1;
}

/**
 * Checks if auto-sync is enabled for any SLXD service.
 *
 * @return bool
 */
function local_mcpconnector_has_any_auto_sync_enabled(): bool {
    foreach (local_mcpconnector_get_service_definitions() as $service) {
        if (local_mcpconnector_is_auto_sync_enabled_for_service($service['shortname'])) {
            return true;
        }
    }

    // Backward compatibility for legacy global flag.
    return (int) get_config('local_mcpconnector', 'auto_sync') === 1;
}

/**
 * Returns the shortnames of every service whose auto-sync flag is enabled.
 *
 * Automatic provisioning paths (scheduled/adhoc/observer) must restrict work to
 * this set so a user is never auto-provisioned to a service whose flag is off.
 *
 * @return string[]
 */
function local_mcpconnector_get_auto_sync_enabled_services(): array {
    $enabled = [];
    foreach (local_mcpconnector_get_service_definitions() as $service) {
        if (local_mcpconnector_is_auto_sync_enabled_for_service($service['shortname'])) {
            $enabled[] = $service['shortname'];
        }
    }

    return $enabled;
}

/**
 * Gets the human-readable name for a service.
 *
 * @param string $service Service shortname (e.g., 'mcpconnector_admin')
 * @return string
 */
function local_mcpconnector_get_service_display_name(string $service): string {
    $role = local_mcpconnector_role_from_service($service);
    $stringkey = 'service_name_' . $role;

    if (get_string_manager()->string_exists($stringkey, 'local_mcpconnector')) {
        return get_string($stringkey, 'local_mcpconnector');
    }

    // Fallback to service shortname.
    return $service;
}


/**
 * Determines whether a user is eligible for a SLXD service.
 *
 * @param int $userid
 * @param string $shortname
 * @return bool
 */
function local_mcpconnector_user_is_eligible_for_service(int $userid, string $shortname): bool {
    // The guest account is shared by every anonymous visitor: never eligible.
    if (isguestuser($userid)) {
        return false;
    }

    $role = local_mcpconnector_role_from_service($shortname);

    switch ($role) {
        case 'admin':
            return is_siteadmin($userid);
        case 'manager':
            return local_mcpconnector_user_has_system_role($userid, ['manager']) ||
                local_mcpconnector_user_has_course_role($userid, ['manager']);
        case 'editingteacher':
            return local_mcpconnector_user_has_course_role($userid, ['editingteacher']);
        case 'teacher':
            // Checks for non-editing teacher role (legacy names: teacher, noneditingteacher).
            return local_mcpconnector_user_has_course_role($userid, ['teacher', 'noneditingteacher']);
        case 'student':
            return local_mcpconnector_user_has_course_role($userid, ['student']);
        case 'user':
            return true;
        default:
            return false;
    }
}

/**
 * The plugin services a user is assigned to, in definition order.
 *
 * @param int $userid
 * @return string[] Service shortnames.
 */
function local_mcpconnector_get_assigned_services(int $userid): array {
    global $DB;

    $idmap = local_mcpconnector_get_service_id_map();
    if (empty($idmap)) {
        return [];
    }
    [$insql, $params] = $DB->get_in_or_equal(array_values($idmap), SQL_PARAMS_NAMED);
    $params['userid'] = $userid;
    $ids = array_map('intval', $DB->get_fieldset_select(
        'external_services_users',
        'externalserviceid',
        "userid = :userid AND externalserviceid {$insql}",
        $params
    ));

    $assigned = [];
    foreach ($idmap as $shortname => $id) {
        if (in_array((int) $id, $ids, true)) {
            $assigned[] = $shortname;
        }
    }
    return $assigned;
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
function local_mcpconnector_oauth_service_for_user(int $userid, bool $apply = true): array {
    global $DB;

    if (isguestuser($userid) || local_mcpconnector_is_chat_user($userid)) {
        throw new moodle_exception('authorize_error_not_eligible', 'local_mcpconnector');
    }

    $assigned = local_mcpconnector_get_assigned_services($userid);
    if (empty($assigned) && local_mcpconnector_license_is_valid()) {
        $enabled = local_mcpconnector_get_auto_sync_enabled_services();
        if (!empty($enabled) && $apply) {
            local_mcpconnector_sync_user_auto(
                $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST),
                null,
                false,
                $enabled
            );
            $assigned = local_mcpconnector_get_assigned_services($userid);
        } else if (!empty($enabled)) {
            $idmap = local_mcpconnector_get_service_id_map();
            [$toadd] = local_mcpconnector_plan_service_changes(
                local_mcpconnector_get_effective_roles($userid),
                [],
                $idmap,
                null,
                false,
                $enabled,
                local_mcpconnector_get_user_optouts($userid)
            );
            foreach ($idmap as $shortname => $id) {
                if (in_array((int) $id, $toadd, true)) {
                    $assigned[] = $shortname;
                }
            }
        }
    }
    if (empty($assigned)) {
        throw new moodle_exception('authorize_error_not_assigned', 'local_mcpconnector');
    }

    // The token goes to the user's main service, as for their emailed key.
    $roles = array_map('local_mcpconnector_role_from_service', $assigned);
    return [local_mcpconnector_service_for_role(local_mcpconnector_primary_role_for_roles($roles)), $roles];
}

/**
 * Maps a role name to the corresponding SLXD service shortname.
 *
 * @param string $role
 * @return string
 */
function local_mcpconnector_service_for_role(string $role): string {
    return 'mcpconnector_' . $role;
}

/**
 * Picks the primary role name for a user based on role priority.
 *
 * @param string[] $roles
 * @return string
 */
function local_mcpconnector_primary_role_for_roles(array $roles): string {
    $priority = ['admin', 'manager', 'editingteacher', 'teacher', 'student', 'user'];
    foreach ($priority as $role) {
        if (in_array($role, $roles, true)) {
            return $role;
        }
    }

    return 'user';
}

/**
 * Ensures a user is authorized for a service.
 *
 * @param int $userid
 * @param int $serviceid
 * @return void
 */
function local_mcpconnector_authorize_user_for_service(int $userid, int $serviceid): void {
    global $DB;

    if (
        $DB->record_exists('external_services_users', [
            'externalserviceid' => $serviceid,
            'userid' => $userid,
        ])
    ) {
        return;
    }

    $record = new stdClass();
    $record->externalserviceid = $serviceid;
    $record->userid = $userid;
    $DB->insert_record('external_services_users', $record);
}

/**
 * Revokes tokens for a user and service.
 *
 * @param int $userid
 * @param int $serviceid
 * @return void
 */
function local_mcpconnector_revoke_user_tokens(int $userid, int $serviceid): void {
    global $DB;

    $DB->delete_records('external_tokens', [
        'userid' => $userid,
        'externalserviceid' => $serviceid,
    ]);
}

/**
 * Revokes all SLXD tokens for a user except the given service id.
 *
 * @param int $userid
 * @param int $serviceid
 * @return void
 */
function local_mcpconnector_revoke_other_service_tokens(int $userid, int $serviceid): void {
    global $DB;

    $serviceids = local_mcpconnector_get_service_ids();
    if (empty($serviceids)) {
        return;
    }

    $serviceids = array_values(array_diff($serviceids, [$serviceid]));
    if (empty($serviceids)) {
        return;
    }

    [$insql, $params] = $DB->get_in_or_equal($serviceids, SQL_PARAMS_NAMED);
    $params['userid'] = $userid;
    $DB->delete_records_select('external_tokens', "userid = :userid AND externalserviceid {$insql}", $params);
}

/**
 * Revokes all SLXD tokens for a user across all SLXD services.
 *
 * @param int $userid
 * @return void
 */
function local_mcpconnector_revoke_service_tokens(int $userid): void {
    global $DB;

    $serviceids = local_mcpconnector_get_service_ids();
    if (empty($serviceids)) {
        return;
    }

    [$insql, $params] = $DB->get_in_or_equal($serviceids, SQL_PARAMS_NAMED);
    $params['userid'] = $userid;
    $DB->delete_records_select('external_tokens', "userid = :userid AND externalserviceid {$insql}", $params);
}

/**
 * Generates a permanent web service token, compatible with Moodle 4.2+ and older releases.
 *
 * Moodle 4.2 (MDL-76583) moved token generation to \core_external\util::generate_token()
 * with signature (int $tokentype, stdClass $service, int $userid, context $context,
 * int $validuntil = 0, string $iprestriction = '') — it requires the service RECORD,
 * unlike the legacy global external_generate_token() which accepted a service id.
 * The EXTERNAL_TOKEN_PERMANENT constant remains a global define in lib/moodlelib.php
 * on all supported branches; the guards below cover a hypothetical move to a class constant.
 *
 * @param int $serviceid
 * @param int $userid
 * @param context $context
 * @param int $validuntil
 * @return string
 */
function local_mcpconnector_generate_permanent_token(int $serviceid, int $userid, context $context, int $validuntil = 0): string {
    global $CFG, $DB;

    if (defined('EXTERNAL_TOKEN_PERMANENT')) {
        $tokentype = EXTERNAL_TOKEN_PERMANENT;
    } else if (class_exists('core_external\util') && defined('core_external\util::TOKEN_PERMANENT')) {
        $tokentype = constant('core_external\util::TOKEN_PERMANENT');
    } else {
        // Permanent tokens have always been type 0.
        $tokentype = 0;
    }

    if (class_exists('core_external\util') && method_exists('core_external\util', 'generate_token')) {
        $service = $DB->get_record('external_services', ['id' => $serviceid], '*', MUST_EXIST);
        return \core_external\util::generate_token($tokentype, $service, $userid, $context, $validuntil, '');
    }

    require_once($CFG->libdir . '/externallib.php');
    return external_generate_token($tokentype, $serviceid, $userid, $context, $validuntil, '');
}

/**
 * Creates a new Moodle web service token for a user/service, rotating any previous one.
 *
 * @param int $userid
 * @param int $serviceid
 * @param int $validuntil
 * @return string
 */
function local_mcpconnector_rotate_user_token(int $userid, int $serviceid, int $validuntil = 0): string {
    global $CFG;

    require_once($CFG->dirroot . '/webservice/lib.php');

    $systemcontext = context_system::instance();

    local_mcpconnector_revoke_user_tokens($userid, $serviceid);

    return local_mcpconnector_generate_permanent_token($serviceid, $userid, $systemcontext, $validuntil);
}

/**
 * Returns an existing token for a user/service pair.
 *
 * @param int $userid
 * @param int $serviceid
 * @return string|null
 */
function local_mcpconnector_get_user_service_token(int $userid, int $serviceid): ?string {
    global $DB;

    $record = $DB->get_record('external_tokens', [
        'userid' => $userid,
        'externalserviceid' => $serviceid,
    ], 'token', IGNORE_MISSING);

    return $record ? (string) $record->token : null;
}

/**
 * Returns the external service id for a SLXD service shortname.
 *
 * @param string $shortname
 * @return int|null
 */
function local_mcpconnector_get_service_id(string $shortname): ?int {
    global $DB;

    $record = $DB->get_record('external_services', ['shortname' => $shortname], 'id', IGNORE_MISSING);
    return $record ? (int) $record->id : null;
}

/**
 * Returns all SLXD service ids that exist.
 *
 * @return int[]
 */
function local_mcpconnector_get_service_ids(): array {
    global $DB;

    $shortnames = array_column(local_mcpconnector_get_service_definitions(), 'shortname');
    if (empty($shortnames)) {
        return [];
    }

    [$insql, $params] = $DB->get_in_or_equal($shortnames, SQL_PARAMS_NAMED);
    $records = $DB->get_records_select('external_services', "shortname {$insql}", $params, '', 'id');

    $ids = [];
    foreach ($records as $record) {
        $ids[] = (int) $record->id;
    }

    return $ids;
}

/**
 * Returns a shortname => service id map for all SLXD services in one query.
 *
 * Memoized per request to avoid the N+1 get_service_id() lookups a bulk sync would
 * otherwise incur. The cache is only populated once every expected service exists,
 * so a call made before ensure_services() has created them cannot poison the run.
 *
 * @return array<string,int>
 */
function local_mcpconnector_get_service_id_map(): array {
    global $DB;

    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $shortnames = array_column(local_mcpconnector_get_service_definitions(), 'shortname');
    if (empty($shortnames)) {
        return [];
    }

    [$insql, $params] = $DB->get_in_or_equal($shortnames, SQL_PARAMS_NAMED);
    $records = $DB->get_records_select('external_services', "shortname {$insql}", $params, '', 'id,shortname');

    $map = [];
    foreach ($records as $record) {
        $map[$record->shortname] = (int) $record->id;
    }

    if (count($map) === count($shortnames)) {
        $cache = $map;
    }

    return $map;
}

/**
 * Records a key minted on the panel in the local metadata table.
 *
 * Only metadata is stored — the mcpKey VALUE exists exclusively in the create
 * response and must never be persisted.
 *
 * @param int $userid
 * @param string $panelkeyid Panel-side key id (uuid).
 * @param string $keylast4
 * @param string[] $roles
 * @param int|null $expiresat Unix timestamp the key lapses at, null for no expiry.
 * @return void
 */
function local_mcpconnector_record_local_key(
    int $userid,
    string $panelkeyid,
    string $keylast4,
    array $roles,
    ?int $expiresat = null
): void {
    global $DB;

    $now = time();
    $record = new stdClass();
    $record->userid = $userid;
    $record->panelkeyid = $panelkeyid;
    $record->keylast4 = $keylast4;
    $record->roles = implode(',', $roles);
    $record->status = 'active';
    // Stamp the panel that minted it: the key dies if the site is ever
    // re-paired with a different panel, and that has to be detectable.
    $record->panelfingerprint = local_mcpconnector_panel_fingerprint();
    $record->sentat = null;
    $record->expiresat = $expiresat;
    $record->timecreated = $now;
    $record->timemodified = $now;
    $DB->insert_record('local_mcpconnector_keys', $record);
}

/**
 * The configured key lifetime as a unix expiry, or null when keys never expire.
 *
 * @return int|null Absolute expiry timestamp, or null for no expiry.
 */
function local_mcpconnector_key_expiry(): ?int {
    $days = (int) get_config('local_mcpconnector', 'key_lifetime_days');
    if ($days <= 0) {
        return null;
    }
    return time() + ($days * DAYSECS);
}

/**
 * Updates the local status of a key.
 *
 * @param string $panelkeyid
 * @param string $status active|suspended|revoked
 * @return void
 */
function local_mcpconnector_set_local_key_status(string $panelkeyid, string $status): void {
    global $DB;

    $record = $DB->get_record('local_mcpconnector_keys', ['panelkeyid' => $panelkeyid], 'id', IGNORE_MISSING);
    if (!$record) {
        return;
    }

    $DB->set_field('local_mcpconnector_keys', 'status', $status, ['id' => $record->id]);
    $DB->set_field('local_mcpconnector_keys', 'timemodified', time(), ['id' => $record->id]);
}

/**
 * Marks a key as emailed to its user (sent tracking is local since panel API v2).
 *
 * @param string $panelkeyid
 * @return void
 */
function local_mcpconnector_mark_local_key_sent(string $panelkeyid): void {
    global $DB;

    $record = $DB->get_record('local_mcpconnector_keys', ['panelkeyid' => $panelkeyid], 'id', IGNORE_MISSING);
    if (!$record) {
        return;
    }

    $now = time();
    $DB->set_field('local_mcpconnector_keys', 'sentat', $now, ['id' => $record->id]);
    $DB->set_field('local_mcpconnector_keys', 'timemodified', $now, ['id' => $record->id]);
}

/**
 * Revokes every live panel key tracked locally for a user.
 *
 * @param int $userid
 * @return array{ok:bool,error:string|null}
 */
function local_mcpconnector_revoke_user_panel_keys(int $userid): array {
    global $DB;

    $rows = $DB->get_records_select(
        'local_mcpconnector_keys',
        "userid = :userid AND status <> 'revoked'",
        ['userid' => $userid]
    );

    $ok = true;
    $error = null;
    foreach ($rows as $row) {
        $result = local_mcpconnector_panel_revoke_key((string) $row->panelkeyid);
        // A not_found means the key is already gone panel-side — the local row is dead either way.
        if (!$result['ok'] && ($result['error'] ?? '') !== 'not_found') {
            $ok = false;
            if ($error === null) {
                $error = $result['error'] ?? 'revoke_failed';
            }
        }
    }

    return ['ok' => $ok, 'error' => $error];
}

/**
 * Suspends a user's currently-active panel keys.
 *
 * Called when the Moodle account is suspended: Moodle already rejects the
 * account's web-service token, but suspending the panel key too gives a clean
 * key-level cutoff and stops the key counting against the license. Only touches
 * rows that are locally 'active', so a settled state costs no panel calls.
 * Reactivation happens through the normal reconciliation once the account is
 * reinstated.
 *
 * @param int $userid
 * @return array{ok:bool,error:?string}
 */
function local_mcpconnector_suspend_user_panel_keys(int $userid): array {
    global $DB;

    $rows = $DB->get_records('local_mcpconnector_keys', ['userid' => $userid, 'status' => 'active']);

    $ok = true;
    $error = null;
    foreach ($rows as $row) {
        $result = local_mcpconnector_panel_suspend_key((string) $row->panelkeyid, true);
        if (!$result['ok']) {
            $ok = false;
            if ($error === null) {
                $error = $result['error'] ?? 'suspend_failed';
            }
        }
    }

    return ['ok' => $ok, 'error' => $error];
}

/**
 * Revokes MCP keys for a user in the panel and removes their Moodle tokens.
 *
 * Revocation is terminal in panel API v2 (there is no delete endpoint), so this
 * covers both the legacy "delete" and "revoke" cleanup semantics.
 *
 * @param int $userid
 * @return array{ok:bool,error:string|null}
 */
function local_mcpconnector_delete_user_keys(int $userid): array {
    // The chat identity's key is not in the local key table (it belongs to the
    // site, not to a person), so deleting that account has to revoke it here or
    // the panel would keep a live key pointing at a token that no longer exists.
    if (local_mcpconnector_is_chat_user($userid)) {
        $chat = local_mcpconnector_chat_revoke_key();
        local_mcpconnector_revoke_service_tokens($userid);
        return ['ok' => $chat['ok'], 'error' => $chat['error']];
    }

    $result = local_mcpconnector_revoke_user_panel_keys($userid);
    // Moodle tokens are local rows; remove them regardless so no stale token lingers.
    local_mcpconnector_revoke_service_tokens($userid);
    return $result;
}

/**
 * Logs an administrator's action on a key row.
 *
 * @param string $event Event class name in \local_mcpconnector\event.
 * @param stdClass $row The local_mcpconnector_keys row acted on.
 * @return void
 */
function local_mcpconnector_trigger_key_event(string $event, stdClass $row): void {
    $class = '\\local_mcpconnector\\event\\' . $event;
    $data = [
        'context' => context_system::instance(),
        'relateduserid' => (int) $row->userid,
    ];
    if ($event !== 'key_regenerated') {
        $data['objectid'] = (int) $row->id;
    }
    $class::create($data)->trigger();
}

/**
 * Name of the user preference that keeps an administrator's revoke in force.
 */
define('LOCAL_MCPCONNECTOR_OPTOUT_PREF', 'local_mcpconnector_optout');

/**
 * Marks (or clears) a user as removed from MCP services by an administrator.
 *
 * Automatic provisioning (scheduled sync, role observers) never re-adds a user
 * to a service carrying this mark; an explicit assignment from the Users tab
 * clears it. Stored as a user preference: a comma-separated list of service
 * shortnames, or '*' for every service (a revoked key).
 *
 * @param int $userid
 * @param string|null $service Service shortname, or null for every service.
 * @param bool $optout True to mark, false to clear.
 * @return void
 */
function local_mcpconnector_set_user_optout(int $userid, ?string $service, bool $optout): void {
    $current = local_mcpconnector_get_user_optouts($userid);

    if ($service === null) {
        $updated = $optout ? ['*'] : [];
    } else if ($optout) {
        $updated = in_array('*', $current, true) ? ['*'] : array_values(array_unique(array_merge($current, [$service])));
    } else {
        $updated = in_array('*', $current, true)
            // Assigning one service lifts the blanket mark for that one only.
            ? array_values(array_diff(
                array_column(local_mcpconnector_get_service_definitions(), 'shortname'),
                [$service]
            ))
            : array_values(array_diff($current, [$service]));
    }

    if ($updated === $current) {
        return;
    }
    if (empty($updated)) {
        unset_user_preference(LOCAL_MCPCONNECTOR_OPTOUT_PREF, $userid);
    } else {
        set_user_preference(LOCAL_MCPCONNECTOR_OPTOUT_PREF, implode(',', $updated), $userid);
    }
}

/**
 * The services an administrator removed this user from (see local_mcpconnector_set_user_optout()).
 *
 * @param int $userid
 * @return string[] Service shortnames, or ['*'] for every service.
 */
function local_mcpconnector_get_user_optouts(int $userid): array {
    $value = (string) get_user_preferences(LOCAL_MCPCONNECTOR_OPTOUT_PREF, '', $userid);
    return $value === '' ? [] : explode(',', $value);
}

/**
 * Recalculates and updates the user's MCP key based on their remaining service assignments.
 *
 * Use this after removing a user from a service to ensure their key downgrades to
 * the next available role or is revoked if no services remain.
 *
 * @param int $userid
 * @return array{ok:bool,data:array|null,error:string|null}
 */
function local_mcpconnector_recalculate_user_key(int $userid): array {
    global $DB;

    // The chat service account is not a person and is provisioned only from the
    // Chat tab. It holds a system role, so the role-driven reconciliation below
    // would mint it a second, personal key and churn it on every run.
    if (local_mcpconnector_is_chat_user($userid)) {
        return ['ok' => true, 'data' => null, 'error' => null];
    }

    // Serialise reconciliation per user: two concurrent workers (e.g. an adhoc
    // task and the scheduled sync) would otherwise both revoke and re-mint,
    // producing duplicate keys. If another worker holds the lock, skip — it will
    // do the work.
    $lockfactory = \core\lock\lock_config::get_lock_factory('local_mcpconnector');
    $lock = $lockfactory->get_lock("user_{$userid}", 10);
    if (!$lock) {
        return ['ok' => true, 'data' => null, 'error' => 'locked'];
    }

    try {
        // 1. Get all SLXD services (cached shortname => id map, one query per run).
        $idmap = local_mcpconnector_get_service_id_map();
        $serviceids = array_values($idmap);
        if (empty($serviceids)) {
            return ['ok' => false, 'data' => null, 'error' => 'no_services_defined'];
        }

        // 2. Find which of these the user is assigned to
        [$insql, $params] = $DB->get_in_or_equal($serviceids, SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        $assignments = $DB->get_records_select(
            'external_services_users',
            "userid = :userid AND externalserviceid {$insql}",
            $params
        );

        if (empty($assignments)) {
            // User has no remaining SLXD services. DELETE everything (cleanup).
            $del = local_mcpconnector_delete_user_keys($userid);
            if (!$del['ok']) {
                return ['ok' => false, 'data' => null, 'error' => $del['error'] ?? 'revoke_failed'];
            }
            // Return OK since deletion was successful/intended.
            return ['ok' => true, 'data' => null, 'error' => 'key_deleted'];
        }

        // 3. Determine the best remaining role
        $assignedserviceids = array_column($assignments, 'externalserviceid');
        $definitions = local_mcpconnector_get_service_definitions();

        $userroles = [];
        foreach ($definitions as $def) {
            $sid = $idmap[$def['shortname']] ?? null;
            if ($sid && in_array($sid, $assignedserviceids)) {
                $userroles[] = local_mcpconnector_role_from_service($def['shortname']);
            }
        }

        $primaryrole = local_mcpconnector_primary_role_for_roles($userroles);
        $targetservice = local_mcpconnector_service_for_role($primaryrole);
        $targetserviceid = $idmap[$targetservice] ?? null;

        if (!$targetserviceid) {
            return ['ok' => false, 'data' => null, 'error' => 'no_target_service'];
        }

        // 4. Ensure token points to this target service.
        local_mcpconnector_revoke_other_service_tokens($userid, $targetserviceid);

        $tokenrotated = false;
        $token = local_mcpconnector_get_user_service_token($userid, $targetserviceid);
        if (!$token) {
            $token = local_mcpconnector_rotate_user_token($userid, $targetserviceid, 0);
            $tokenrotated = true;
        }

        // 5. Reconcile with the local key table. Panel API v2 always mints a NEW key
        // on create (no upsert by token), and the key value can never be re-read, so
        // an existing live key with the same roles and an unchanged token is kept as-is.
        $localkeys = $DB->get_records_select(
            'local_mcpconnector_keys',
            "userid = :userid AND status <> 'revoked'",
            ['userid' => $userid],
            'timecreated DESC'
        );

        if (!$tokenrotated && count($localkeys) === 1) {
            $existing = reset($localkeys);
            $rolesmatch = (string) $existing->roles === implode(',', $userroles);
            // Renew before the key lapses so a user is never cut off (the sync
            // runs every 30 min; renew within a day of expiry).
            $expiringsoon = !empty($existing->expiresat)
                && (int) $existing->expiresat <= time() + DAYSECS;

            if ($rolesmatch && !$expiringsoon) {
                if ($existing->status === 'active') {
                    // Nothing changed — keep the key (its value can't be re-read).
                    return ['ok' => true, 'data' => null, 'error' => null];
                }
                if ($existing->status === 'suspended') {
                    // The Moodle account was reinstated: reactivate the existing
                    // key on the panel, preserving its value (no re-email).
                    $react = local_mcpconnector_panel_suspend_key((string) $existing->panelkeyid, false);
                    return $react['ok']
                        ? ['ok' => true, 'data' => null, 'error' => null]
                        : $react;
                }
            }
        }

        // The key must be rotated: revoke every live key the user still has on the
        // panel (revocation is terminal), then mint a fresh one. A failed revoke
        // would leave a second live local row, so the next sync would see count != 1
        // and churn a new key every run — abort instead of leaving partial state.
        foreach ($localkeys as $row) {
            $revoke = local_mcpconnector_panel_revoke_key((string) $row->panelkeyid);
            if (!$revoke['ok'] && ($revoke['error'] ?? '') !== 'not_found') {
                return ['ok' => false, 'data' => $revoke['data'] ?? null, 'error' => $revoke['error'] ?? 'revoke_failed'];
            }
        }

        return local_mcpconnector_panel_create_key($userid, $token, $userroles, null);
    } finally {
        $lock->release();
    }
}

/**
 * Sends the MCP key email to a user.
 *
 * @param stdClass $user
 * @param string $mcpkey
 * @param string $mcpurl
 * @return bool
 */
function local_mcpconnector_send_key_email(stdClass $user, string $mcpkey, string $mcpurl): bool {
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
    $docsurl = local_mcpconnector_api_base_url() . '/docs/mcp-connection';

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

    return email_to_user($user, core_user::get_noreply_user(), $subject, $body);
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
 * @param stdClass $user
 * @param string $mcpkey
 * @param string $mcpurl
 * @param string $panelkeyid Panel key id, so the delivery can be recorded.
 * @return array{delivered:bool,queued:bool} delivered is false only on a failed inline send.
 */
function local_mcpconnector_deliver_key_email(
    stdClass $user,
    string $mcpkey,
    string $mcpurl,
    string $panelkeyid
): array {
    if (!defined('CLI_SCRIPT') || !CLI_SCRIPT) {
        if (local_mcpconnector_queue_key_email($user, $mcpkey, $mcpurl, $panelkeyid)) {
            // The task marks the key as sent once the mail is actually away.
            return ['delivered' => true, 'queued' => true];
        }
    }

    if (!local_mcpconnector_send_key_email($user, $mcpkey, $mcpurl)) {
        return ['delivered' => false, 'queued' => false];
    }
    local_mcpconnector_mark_local_key_sent($panelkeyid);

    return ['delivered' => true, 'queued' => false];
}

/**
 * Queues the key email as an ad-hoc task, with the key value encrypted.
 *
 * @param stdClass $user
 * @param string $mcpkey
 * @param string $mcpurl
 * @param string $panelkeyid
 * @return bool False when the value could not be encrypted — the caller must then send inline.
 */
function local_mcpconnector_queue_key_email(
    stdClass $user,
    string $mcpkey,
    string $mcpurl,
    string $panelkeyid
): bool {
    if (!class_exists('\core\encryption')) {
        return false;
    }

    try {
        $encrypted = \core\encryption::encrypt($mcpkey);
    } catch (Throwable $e) {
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

/**
 * Calls a SLXD panel API endpoint (v2 signed contract).
 *
 * Every request is an HMAC-signed JSON POST: the x-panel-signature header covers
 * the timestamp and the EXACT raw body string sent (t=<unix>,v1=<hex hmac_sha256>,
 * ±300s replay window on the panel side).
 *
 * @param string $path
 * @param array $payload licenseKey is injected when absent.
 * @param int|null $timeout Seconds; defaults to the web/CLI timeout for the context.
 * @return array{ok:bool,data:array|null,error:string|null}
 */
function local_mcpconnector_call_panel_api(string $path, array $payload, ?int $timeout = null): array {
    global $CFG;

    require_once($CFG->libdir . '/filelib.php');

    if (empty($payload['licenseKey'])) {
        $payload['licenseKey'] = local_mcpconnector_get_license_key();
    }

    $panelsecret = local_mcpconnector_get_panel_secret();
    if ($panelsecret === '') {
        debugging('local_mcpconnector: panel secret is not configured, cannot sign API call to ' . $path, DEBUG_DEVELOPER);
        return ['ok' => false, 'data' => null, 'error' => 'missing_panel_secret'];
    }

    // Encode ONCE: the signature must cover the exact raw body string that is sent.
    $body = json_encode($payload);
    if ($body === false) {
        return ['ok' => false, 'data' => null, 'error' => 'payload_encoding_failed'];
    }
    $timestamp = time();
    $signature = 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, $panelsecret);

    if ($timeout === null) {
        // An admin waiting on a page gets the short timeout; cron, where
        // nobody is waiting, gets the patient one.
        $timeout = (defined('CLI_SCRIPT') && CLI_SCRIPT)
            ? LOCAL_MCPCONNECTOR_PANEL_TIMEOUT_CLI
            : LOCAL_MCPCONNECTOR_PANEL_TIMEOUT_WEB;
    }

    $curl = new curl(['timeout' => $timeout]);
    $curl->setHeader('Accept: application/json');
    $curl->setHeader('Content-Type: application/json');
    $curl->setHeader('x-panel-signature: ' . $signature);
    $curl->setHeader('x-panel-version: 2');

    $response = $curl->post(local_mcpconnector_api_base_url() . $path, $body);
    $info = $curl->get_info();

    if (!empty($curl->error)) {
        $errormsg = $curl->error . ' (Status: ' . ($info['http_code'] ?? 'N/A') . ')';
        debugging('local_mcpconnector: API call to ' . $path . ' failed: ' . $errormsg, DEBUG_DEVELOPER);
        return ['ok' => false, 'data' => null, 'error' => $errormsg];
    }

    $decoded = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        // Never log the raw body: a key-create response carries a live mcpKey.
        $httpcode = $info['http_code'] ?? 'N/A';
        debugging('local_mcpconnector: API call to ' . $path . ' returned invalid JSON (HTTP ' . $httpcode . ')', DEBUG_DEVELOPER);
        return ['ok' => false, 'data' => null, 'error' => 'invalid_json'];
    }

    // An HTTP error status is a failure even when the JSON body carries no
    // 'error' key (a 4xx with an unexpected shape used to pass as ok).
    $httpcode = (int) ($info['http_code'] ?? 0);
    if ($httpcode >= 400 && !isset($decoded['error'])) {
        debugging('local_mcpconnector: API call to ' . $path . ' returned HTTP ' . $httpcode, DEBUG_DEVELOPER);
        return ['ok' => false, 'data' => $decoded, 'error' => 'http_' . $httpcode];
    }
    if (isset($decoded['error'])) {
        $message = is_string($decoded['error']) ? $decoded['error'] : 'api_error';
        if (isset($decoded['message']) && is_string($decoded['message'])) {
            $message = $decoded['message'];
        }
        debugging('local_mcpconnector: API call to ' . $path . ' returned error: ' . $message, DEBUG_DEVELOPER);
        return ['ok' => false, 'data' => $decoded, 'error' => $message];
    }

    if (array_key_exists('success', $decoded) && empty($decoded['success'])) {
        debugging('local_mcpconnector: API call to ' . $path . ' returned success=false', DEBUG_DEVELOPER);
        return ['ok' => false, 'data' => $decoded, 'error' => 'api_error'];
    }

    return ['ok' => true, 'data' => $decoded, 'error' => null];
}

/**
 * Returns the configured license key.
 *
 * @return string
 */
function local_mcpconnector_get_license_key(): string {
    return (string) get_config('local_mcpconnector', 'license_key');
}

/**
 * Returns whether the license is validated.
 *
 * @return bool
 */
function local_mcpconnector_license_is_valid(): bool {
    return get_config('local_mcpconnector', 'license_status') === 'ok';
}

/**
 * Legacy page callback for Moodle 4.2/4.3: the "no working license" warning.
 *
 * Moodle 4.4+ uses the hook registered in db/hooks.php instead and skips this
 * function because that hook is present (no deprecation notice).
 *
 * @return string HTML, or '' when there is nothing to say.
 */
function local_mcpconnector_before_standard_top_of_body_html(): string {
    return \local_mcpconnector\hook_callbacks::license_notice();
}

/**
 * Fingerprint identifying the panel installation a key belongs to.
 *
 * A key is only ever valid on the panel that minted it: move the site to
 * another panel (or re-pair it with a different license) and every existing
 * key becomes an orphan the new panel has never heard of. The pair
 * (panel URL, license key) identifies that installation; it is hashed so the
 * license key is not copied around the keys table.
 *
 * The URL is the one the plugin actually talks to — local_mcpconnector_api_base_url(),
 * which falls back to the default panel when no panel_url is configured (the
 * normal case since 1.3.5, when the field left the UI). Reading the raw setting
 * instead left the fingerprint empty on every such site, which silently turned
 * off panel-change detection.
 *
 * @param string|null $panelurl Defaults to the panel URL in use.
 * @param string|null $license Defaults to the configured license key.
 * @return string 64-char hex digest, or '' when there is no license.
 */
function local_mcpconnector_panel_fingerprint(?string $panelurl = null, ?string $license = null): string {
    $panelurl = rtrim(trim($panelurl ?? local_mcpconnector_api_base_url()), '/');
    $license = trim($license ?? local_mcpconnector_get_license_key());

    if ($panelurl === '' || $license === '') {
        return '';
    }

    return hash('sha256', $panelurl . "\n" . $license);
}

/**
 * Records the panel the site is now paired with, detecting a panel change.
 *
 * Called after every SUCCESSFUL validation: when the fingerprint differs from
 * the stored one the site has been re-pointed at another panel (or another
 * license), so the moment is remembered for the "your keys were issued for a
 * different panel" notice.
 *
 * @return bool True when the panel changed (and keys were already issued).
 */
function local_mcpconnector_note_panel_fingerprint(): bool {
    global $DB;

    $fingerprint = local_mcpconnector_panel_fingerprint();
    if ($fingerprint === '') {
        return false;
    }

    $previous = (string) get_config('local_mcpconnector', 'panel_fingerprint');
    $changed = $previous !== '' && $previous !== $fingerprint;

    if ($previous !== $fingerprint) {
        set_config('panel_fingerprint', $fingerprint, 'local_mcpconnector');
    }

    if (!$changed) {
        return false;
    }

    // Only worth flagging when there is something to migrate: keys minted for
    // the previous panel are dead weight until they are regenerated.
    $orphans = $DB->count_records_select(
        'local_mcpconnector_keys',
        "status <> 'revoked' AND (panelfingerprint IS NULL OR panelfingerprint <> :fingerprint)",
        ['fingerprint' => $fingerprint]
    );
    if ($orphans === 0) {
        return false;
    }

    set_config('panel_changed_at', time(), 'local_mcpconnector');
    return true;
}

/**
 * SQL fragment selecting the keys that belong to a PREVIOUS panel.
 *
 * Revoked keys are excluded: they are dead on any panel and regenerating them
 * would resurrect access an administrator deliberately cut off.
 *
 * @return array{0:string,1:array} [where, params]; an impossible where when the panel is unknown.
 */
function local_mcpconnector_foreign_keys_select(): array {
    $fingerprint = local_mcpconnector_panel_fingerprint();
    if ($fingerprint === '') {
        return ['1 = 2', []];
    }

    return [
        "status <> 'revoked' AND (panelfingerprint IS NULL OR panelfingerprint <> :fingerprint)",
        ['fingerprint' => $fingerprint],
    ];
}

/**
 * Whether a local key row was issued for a panel other than the current one.
 *
 * @param stdClass $row A local_mcpconnector_keys record.
 * @return bool
 */
function local_mcpconnector_key_is_foreign(stdClass $row): bool {
    $fingerprint = local_mcpconnector_panel_fingerprint();
    if ($fingerprint === '') {
        return false;
    }

    return (string) ($row->panelfingerprint ?? '') !== $fingerprint;
}

/**
 * Counts the live keys that were issued for a previous panel.
 *
 * @return int
 */
function local_mcpconnector_count_foreign_keys(): int {
    global $DB;

    [$where, $params] = local_mcpconnector_foreign_keys_select();
    return $DB->count_records_select('local_mcpconnector_keys', $where, $params);
}

/**
 * The users holding at least one key issued for a previous panel.
 *
 * @return int[] Moodle user ids.
 */
function local_mcpconnector_get_foreign_key_userids(): array {
    global $DB;

    [$where, $params] = local_mcpconnector_foreign_keys_select();
    $rows = $DB->get_records_select('local_mcpconnector_keys', $where, $params, 'userid ASC', 'DISTINCT userid');

    return array_map('intval', array_keys($rows));
}

/**
 * Renders the "your keys belong to another panel" warning, with the bulk
 * regeneration button, when there is something to warn about.
 *
 * Printed on both the License and the Keys tab: the admin who re-paired the
 * site sees it where they did it, and again where the keys live.
 *
 * @return string HTML, or '' when every live key matches the current panel.
 */
function local_mcpconnector_render_panel_changed_notice(): string {
    global $OUTPUT;

    $count = local_mcpconnector_count_foreign_keys();
    if ($count === 0) {
        return '';
    }

    $message = html_writer::div(get_string('panel_changed_warning', 'local_mcpconnector', $count));

    $button = html_writer::start_tag('form', [
        'method' => 'post',
        'action' => (new moodle_url('/local/mcpconnector/keys.php'))->out(false),
        'class' => 'mt-2',
    ]);
    $button .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'regenerateall']);
    $button .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $button .= html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'btn btn-primary',
        'value' => get_string('keys_regenerate_all', 'local_mcpconnector'),
    ]);
    $button .= html_writer::end_tag('form');

    return $OUTPUT->notification($message . $button, 'warning', false);
}

/**
 * Regenerates a user's MCP key and emails them the new value.
 *
 * Shared by the per-key "Regenerate & email" action, the bulk regeneration
 * after a panel change and its ad-hoc task, so all three behave identically:
 * every live key of the user is revoked first (a key value can never be
 * re-read, so "resend" can only ever mean "replace"), then a fresh one is
 * minted and delivered.
 *
 * @param int $userid
 * @return array{ok:bool,error:string|null,queued:bool} error is a panel code or a local one;
 *         queued is true when the email was handed to an ad-hoc task.
 */
function local_mcpconnector_regenerate_user_key(int $userid): array {
    global $DB;

    $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', IGNORE_MISSING);
    if (!$user) {
        return ['ok' => false, 'error' => 'invalid_user', 'queued' => false];
    }

    // Revoke first. A key the current panel never minted answers not_found —
    // expected after a panel change, and harmless: the local row is dead
    // either way, which is exactly what forces the mint below.
    $rows = $DB->get_records_select(
        'local_mcpconnector_keys',
        "userid = :userid AND status <> 'revoked'",
        ['userid' => $userid]
    );
    foreach ($rows as $row) {
        $revoke = local_mcpconnector_panel_revoke_key((string) $row->panelkeyid);
        if (!$revoke['ok'] && ($revoke['error'] ?? '') !== 'not_found') {
            return ['ok' => false, 'error' => (string) ($revoke['error'] ?? 'revoke_failed'), 'queued' => false];
        }
    }

    // With no live local key left, the reconciliation cannot take its
    // keep-as-is branch and has to mint a fresh key.
    $result = local_mcpconnector_recalculate_user_key($userid);
    if (empty($result['ok'])) {
        return ['ok' => false, 'error' => (string) ($result['error'] ?? 'regenerate_failed'), 'queued' => false];
    }
    if (empty($result['data']['mcpKey'])) {
        // Success with no key means the user has no MCP service left (their
        // row was cleaned up): there is nothing to deliver.
        return ['ok' => false, 'error' => 'no_service', 'queued' => false];
    }

    $mcpkey = (string) $result['data']['mcpKey'];
    $panelkeyid = (string) ($result['data']['id'] ?? '');

    $delivery = local_mcpconnector_deliver_key_email(
        $user,
        $mcpkey,
        local_mcpconnector_get_mcp_url(),
        $panelkeyid
    );
    if (!$delivery['delivered']) {
        // The value is unrecoverable from here: say so instead of reporting
        // success for a key the user will never see.
        return ['ok' => false, 'error' => 'email_failed', 'queued' => false];
    }

    return ['ok' => true, 'error' => null, 'queued' => $delivery['queued']];
}

/**
 * Regenerates the keys of several users, tolerating per-user failures.
 *
 * @param int[] $userids
 * @return array{done:int,failed:int,errors:string[]} errors are unique codes.
 */
function local_mcpconnector_regenerate_keys_for_users(array $userids): array {
    $done = 0;
    $failed = 0;
    $errors = [];

    foreach ($userids as $userid) {
        try {
            $result = local_mcpconnector_regenerate_user_key((int) $userid);
        } catch (Exception $e) {
            $result = ['ok' => false, 'error' => $e->getMessage()];
        }
        if (!empty($result['ok'])) {
            $done++;
        } else {
            $failed++;
            $errors[] = (string) ($result['error'] ?? '');
        }
    }

    if (local_mcpconnector_count_foreign_keys() === 0) {
        // Migration complete: the warning has nothing left to warn about.
        unset_config('panel_changed_at', 'local_mcpconnector');
    }

    return ['done' => $done, 'failed' => $failed, 'errors' => array_values(array_unique($errors))];
}

/**
 * Translates a panel API error code into a user-facing message.
 *
 * @param string $code
 * @return string
 */
function local_mcpconnector_panel_error_message(string $code): string {
    if ($code === '') {
        return get_string('panel_error_unknown', 'local_mcpconnector');
    }

    $stringkey = 'panel_error_' . $code;
    if (get_string_manager()->string_exists($stringkey, 'local_mcpconnector')) {
        return get_string($stringkey, 'local_mcpconnector');
    }

    // An unknown code comes verbatim from the panel (or curl) and ends up in
    // notifications rendered as HTML: escape it.
    return s($code);
}

/**
 * Creates a new MCP key on the panel and records its metadata locally.
 *
 * The mcpKey value appears ONLY in this response and can never be retrieved
 * again — callers must use it immediately (email) and never persist it.
 *
 * @param int $userid
 * @param string $moodletoken
 * @param string|array $moodleroles Single role string or array of role strings.
 * @param string|null $expiresat ISO-8601 UTC datetime, or null for no expiry.
 * @return array{ok:bool,data:array|null,error:string|null}
 */
function local_mcpconnector_panel_create_key(int $userid, string $moodletoken, $moodleroles, ?string $expiresat = null): array {
    global $DB;

    $license = local_mcpconnector_get_license_key();
    if ($license === '' || !local_mcpconnector_license_is_valid()) {
        return ['ok' => false, 'data' => null, 'error' => 'invalid_license'];
    }

    $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', IGNORE_MISSING);
    if (!$user) {
        return ['ok' => false, 'data' => null, 'error' => 'invalid_user'];
    }

    // Ensure we send an array.
    $roles = is_array($moodleroles) ? array_values($moodleroles) : [$moodleroles];
    $primaryrole = local_mcpconnector_primary_role_for_roles($roles);

    // Expiry: an explicit ISO-8601 argument wins; otherwise apply the
    // configured key_lifetime_days (null = never). Track it locally so the
    // sync can renew a key before it lapses.
    $expiryts = $expiresat ? strtotime($expiresat) : local_mcpconnector_key_expiry();
    $expiryts = $expiryts ?: null;

    $payload = [
        'licenseKey' => $license,
        // Panel API v2 has no moodleUsername field: the user identity is folded
        // into the key name, e.g. "Ana García (teacher)". Panel max length: 120.
        'name' => core_text::substr(fullname($user) . ' (' . $primaryrole . ')', 0, 120),
        'moodleToken' => $moodletoken,
        'moodleRoles' => $roles,
        'expiresAt' => $expiryts ? gmdate('Y-m-d\TH:i:s\Z', $expiryts) : null,
    ];

    $result = local_mcpconnector_call_panel_api('/api/moodle/keys', $payload);

    if ($result['ok'] && !empty($result['data']['id'])) {
        local_mcpconnector_record_local_key(
            $userid,
            (string) $result['data']['id'],
            (string) ($result['data']['keyLast4'] ?? ''),
            $roles,
            $expiryts
        );
    }

    return $result;
}

/**
 * Fetches metadata for this license's plugin-created keys from the panel.
 *
 * Metadata only — panel API v2 never returns key values or Moodle tokens.
 *
 * @param string $createdby Which keys the panel lists: 'moodle' (the users'
 *               keys, what the user sync reconciles), 'manual' or 'all'. The
 *               chat identity's key is a service key (createdBy 'service' on
 *               the panel) and only shows up under 'all'.
 * @return array{ok:bool,data:array|null,error:string|null}
 */
function local_mcpconnector_panel_list_keys(string $createdby = 'moodle'): array {
    $license = local_mcpconnector_get_license_key();
    if ($license === '' || !local_mcpconnector_license_is_valid()) {
        return ['ok' => false, 'data' => null, 'error' => 'invalid_license'];
    }

    return local_mcpconnector_call_panel_api('/api/moodle/keys/list', [
        'licenseKey' => $license,
        'createdBy' => $createdby,
    ]);
}

/**
 * Revokes a key in the panel by its panel key id (terminal, idempotent).
 *
 * @param string $keyid Panel key id (uuid).
 * @return array{ok:bool,data:array|null,error:string|null}
 */
function local_mcpconnector_panel_revoke_key(string $keyid): array {
    $license = local_mcpconnector_get_license_key();
    if ($license === '' || $keyid === '' || !local_mcpconnector_license_is_valid()) {
        return ['ok' => false, 'data' => null, 'error' => 'invalid_license'];
    }

    $result = local_mcpconnector_call_panel_api('/api/moodle/keys/revoke', [
        'licenseKey' => $license,
        'keyId' => $keyid,
    ]);

    // A not_found means the key no longer exists panel-side; the local row is dead either way.
    if ($result['ok'] || ($result['error'] ?? '') === 'not_found') {
        local_mcpconnector_set_local_key_status($keyid, 'revoked');
    }

    return $result;
}

/**
 * Suspends or reactivates a key in the panel by its panel key id.
 *
 * @param string $keyid Panel key id (uuid).
 * @param bool $suspend
 * @return array{ok:bool,data:array|null,error:string|null}
 */
function local_mcpconnector_panel_suspend_key(string $keyid, bool $suspend): array {
    $license = local_mcpconnector_get_license_key();
    if ($license === '' || $keyid === '' || !local_mcpconnector_license_is_valid()) {
        return ['ok' => false, 'data' => null, 'error' => 'invalid_license'];
    }

    $result = local_mcpconnector_call_panel_api('/api/moodle/keys/suspend', [
        'licenseKey' => $license,
        'keyId' => $keyid,
        'suspend' => $suspend,
    ]);

    if ($result['ok']) {
        $status = (string) ($result['data']['status'] ?? ($suspend ? 'suspended' : 'active'));
        local_mcpconnector_set_local_key_status($keyid, $status);
    }

    return $result;
}

/**
 * Assigns a user to a SLXD service and creates/updates their MCP key.
 *
 * @param int $userid
 * @param string $serviceshortname
 * @return array{ok:bool,error:string|null,mcpkey:string|null,mcpurl:string|null,queued:bool}
 *         queued is true when the key email was handed to an ad-hoc task.
 */
function local_mcpconnector_assign_user_to_service(int $userid, string $serviceshortname): array {
    global $DB;

    if (!local_mcpconnector_license_is_valid()) {
        return ['ok' => false, 'error' => 'invalid_license', 'mcpkey' => null, 'mcpurl' => null, 'queued' => false];
    }

    if (local_mcpconnector_is_chat_user($userid)) {
        return ['ok' => false, 'error' => 'chat_user', 'mcpkey' => null, 'mcpurl' => null, 'queued' => false];
    }

    if (!local_mcpconnector_user_is_eligible_for_service($userid, $serviceshortname)) {
        return ['ok' => false, 'error' => 'not_eligible', 'mcpkey' => null, 'mcpurl' => null, 'queued' => false];
    }

    local_mcpconnector_ensure_services();
    $serviceid = local_mcpconnector_get_service_id($serviceshortname);
    if (!$serviceid) {
        return ['ok' => false, 'error' => 'missing_service', 'mcpkey' => null, 'mcpurl' => null, 'queued' => false];
    }

    $queued = false;

    try {
        // An explicit assignment overrides an earlier manual removal.
        local_mcpconnector_set_user_optout($userid, $serviceshortname, false);
        local_mcpconnector_authorize_user_for_service($userid, $serviceid);

        // We do NOT remove from other services anymore to support multi-role keys.
        // Instead, we recalculate the key which handles token rotation if primary role changes.
        $result = local_mcpconnector_recalculate_user_key($userid);

        $mcpkey = '';
        $mcpurl = local_mcpconnector_get_mcp_url();

        if (empty($result['ok'])) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'recalculate_failed'),
                'mcpkey' => null,
                'mcpurl' => null,
                'queued' => false,
            ];
        }

        // If key deleted or unchanged (ok=true, data=null), mcpkey remains empty.
        if (isset($result['data']['mcpKey'])) {
            $mcpkey = (string) $result['data']['mcpKey'];
            $panelkeyid = (string) ($result['data']['id'] ?? '');

            // A freshly minted key has never been emailed: its value exists
            // only in this response, so this is the single send opportunity.
            $autoemail = (int) get_config('local_mcpconnector', 'auto_email') === 1;
            $sent = false;
            if ($autoemail) {
                $user = $DB->get_record('user', ['id' => $userid], '*', IGNORE_MISSING);
                if ($user) {
                    // Out of the request when it can be: an admin adding
                    // users must not wait on the SMTP server.
                    $delivery = local_mcpconnector_deliver_key_email($user, $mcpkey, $mcpurl, $panelkeyid);
                    $sent = $delivery['delivered'];
                    $queued = $delivery['queued'];
                }
            }
            if (!$sent) {
                // The key value is unrecoverable once this response is discarded.
                // Surface the state (sentat stays null) so an admin can regenerate
                // and resend from the Keys tab rather than losing it silently.
                $reason = $autoemail ? 'email delivery failed' : 'auto-email disabled';
                debugging('local_mcpconnector: minted key for user ' . $userid
                    . ' was not sent (' . $reason . '); sentat left null.', DEBUG_NORMAL);
            }
        }

        return ['ok' => true, 'error' => null, 'mcpkey' => $mcpkey, 'mcpurl' => $mcpurl, 'queued' => $queued];
    } catch (Exception $e) {
        return ['ok' => false, 'error' => $e->getMessage(), 'mcpkey' => null, 'mcpurl' => null, 'queued' => false];
    }
}

/**
 * Works out which plugin services a user should gain and lose.
 *
 * Pure: everything it needs is passed in, so the single-user sync and the bulk
 * sync (which prefetches the data for a whole batch of users) share one set of
 * rules.
 *
 * @param string[] $roles The user's effective roles.
 * @param int[] $currentserviceids Plugin services the user is assigned to now.
 * @param array<string,int> $idmap Service shortname => id.
 * @param string|null $limittoservice Only reconcile this service.
 * @param bool $removeonly Never add, only remove.
 * @param string[]|null $enabledservices Automatic paths: only touch these services.
 * @param string[] $optouts Services an administrator removed the user from ('*' = all).
 * @return array{0:int[],1:int[]} [service ids to add, service ids to remove]
 */
function local_mcpconnector_plan_service_changes(
    array $roles,
    array $currentserviceids,
    array $idmap,
    ?string $limittoservice,
    bool $removeonly,
    ?array $enabledservices,
    array $optouts = []
): array {
    $currentserviceids = array_map('intval', $currentserviceids);

    // Target services from the current Moodle roles.
    $targetserviceids = [];
    foreach ($roles as $role) {
        $shortname = local_mcpconnector_service_for_role($role);
        if ($limittoservice !== null && $shortname !== $limittoservice) {
            continue;
        }
        // Automatic paths must never provision a service whose auto-sync flag is off.
        if ($enabledservices !== null && !in_array($shortname, $enabledservices, true)) {
            continue;
        }
        if (isset($idmap[$shortname])) {
            $targetserviceids[] = (int) $idmap[$shortname];
        }
    }

    if ($limittoservice !== null) {
        $limitsid = isset($idmap[$limittoservice]) ? (int) $idmap[$limittoservice] : null;
        if ($limitsid === null) {
            return [[], []];
        }
        $iseligible = in_array($limitsid, $targetserviceids, true);
        $isassigned = in_array($limitsid, $currentserviceids, true);
        $toadd = ($iseligible && !$isassigned && !$removeonly) ? [$limitsid] : [];
        $toremove = (!$iseligible && $isassigned) ? [$limitsid] : [];
    } else {
        $toadd = $removeonly ? [] : array_values(array_diff($targetserviceids, $currentserviceids));
        $toremove = array_values(array_diff($currentserviceids, $targetserviceids));

        // On automatic paths, only touch services whose auto-sync flag is enabled:
        // a manual assignment to a flag-off service must not be auto-removed.
        if ($enabledservices !== null) {
            $enabledserviceids = [];
            foreach ($enabledservices as $shortname) {
                if (isset($idmap[$shortname])) {
                    $enabledserviceids[] = (int) $idmap[$shortname];
                }
            }
            $toremove = array_values(array_intersect($toremove, $enabledserviceids));
        }
    }

    // An administrator removed this user by hand: automatic paths may still
    // take services away, never give those back.
    if (!empty($toadd) && !empty($optouts)) {
        if (in_array('*', $optouts, true)) {
            $toadd = [];
        } else {
            $toadd = array_values(array_filter($toadd, static function (int $sid) use ($idmap, $optouts): bool {
                return !in_array(array_search($sid, $idmap, true), $optouts, true);
            }));
        }
    }

    return [$toadd, $toremove];
}

/**
 * Syncs a user to their primary SLXD role and key.
 *
 * @param stdClass $user
 * @param string|null $limittoservice If set, only reconcile this specific service (add/remove). Leave others as is.
 * @param bool $removeonly If true, only remove services, don't add new ones (used when a role is unassigned)
 * @param string[]|null $enabledservices If set (automatic paths), only add/remove services in this set — never
 *                                        provision or de-provision a service whose auto-sync flag is off.
 * @return array{ok:bool,added:int,removed:int,result:array|null,error:string|null,data:array|null}
 */
function local_mcpconnector_sync_user_auto(
    stdClass $user,
    ?string $limittoservice = null,
    bool $removeonly = false,
    ?array $enabledservices = null
): array {
    global $DB;

    if (!local_mcpconnector_license_is_valid()) {
        return ['ok' => false, 'added' => 0, 'removed' => 0, 'result' => null, 'error' => 'invalid_license', 'data' => null];
    }

    // The chat identity is provisioned only from the Chat tab: automatic
    // role-driven syncing must never add, remove or re-key it.
    if (local_mcpconnector_is_chat_user((int) $user->id)) {
        return ['ok' => true, 'added' => 0, 'removed' => 0, 'result' => null, 'error' => null, 'data' => null];
    }

    // Services are ensured once by the bulk/entry callers (sync_all_users, the adhoc
    // task, assign_user_to_service) — not per user, to avoid O(N) existence checks.
    $idmap = local_mcpconnector_get_service_id_map();
    $mcpserviceids = array_values($idmap);
    if (empty($mcpserviceids)) {
        return ['ok' => false, 'added' => 0, 'removed' => 0, 'result' => null, 'error' => 'no_services_defined', 'data' => null];
    }

    [$insql, $params] = $DB->get_in_or_equal($mcpserviceids, SQL_PARAMS_NAMED);
    $params['userid'] = $user->id;
    $currentserviceids = $DB->get_fieldset_select(
        'external_services_users',
        'externalserviceid',
        "userid = :userid AND externalserviceid {$insql}",
        $params
    );

    [$toadd, $toremove] = local_mcpconnector_plan_service_changes(
        local_mcpconnector_get_effective_roles((int) $user->id),
        $currentserviceids,
        $idmap,
        $limittoservice,
        $removeonly,
        $enabledservices,
        local_mcpconnector_get_user_optouts((int) $user->id)
    );

    $addedcount = 0;
    $removedcount = 0;

    foreach ($toremove as $sid) {
        $DB->delete_records('external_services_users', ['externalserviceid' => $sid, 'userid' => $user->id]);
        $removedcount++;
    }
    foreach ($toadd as $sid) {
        local_mcpconnector_authorize_user_for_service((int) $user->id, (int) $sid);
        $addedcount++;
    }

    // 3. Recalculate Key (handles token rotation, key creation/deletion on panel)
    $result = local_mcpconnector_recalculate_user_key($user->id);

    // 4. Handle Email Notification
    // A create response always carries a brand-new key that was never emailed;
    // this response is the only moment its value exists.

    $mcpkey = '';
    $panelkeyid = '';

    if ($result && isset($result['ok']) && $result['ok'] === true) {
        if (isset($result['data']['mcpKey'])) {
            $mcpkey = (string) $result['data']['mcpKey'];
            $panelkeyid = (string) ($result['data']['id'] ?? '');
        }
    }

    if ($mcpkey !== '') {
        $autoemail = (int) get_config('local_mcpconnector', 'auto_email') === 1;
        $sent = false;
        if ($autoemail) {
            // Same delivery path as a manual assignment: inline from cron,
            // through the ad-hoc task when this runs inside a web request.
            $delivery = local_mcpconnector_deliver_key_email(
                $user,
                $mcpkey,
                local_mcpconnector_get_mcp_url(),
                $panelkeyid
            );
            $sent = $delivery['delivered'];
        }
        if (!$sent) {
            // The minted key value is unrecoverable once this response is discarded.
            // Don't swallow it: leave sentat null (a "created but never sent" marker on
            // the Keys tab) and log so the admin can regenerate + resend.
            $reason = $autoemail ? 'email delivery failed' : 'auto-email disabled';
            mtrace('MCP Connector: minted key for user ' . (int) $user->id
                . ' was not sent (' . $reason . '); sentat left null.');
            debugging('local_mcpconnector: minted key for user ' . (int) $user->id
                . ' was not sent (' . $reason . ')', DEBUG_NORMAL);
        }
    }

    // Propagate the recalc outcome so bulk callers can detect and surface failures
    // (a failed recalc otherwise looked like a successful no-op).
    $recalcok = ($result && isset($result['ok'])) ? (bool) $result['ok'] : false;

    return [
        'ok' => $recalcok,
        'added' => $addedcount,
        'removed' => $removedcount,
        'result' => $result,
        'error' => $recalcok ? null : ($result['error'] ?? 'recalculate_failed'),
        'data' => $result['data'] ?? null,
    ];
}

/**
 * Whether the bulk sync can leave a user alone, judged from prefetched data.
 *
 * Mirrors local_mcpconnector_recalculate_user_key(): a user is settled when the
 * assignments would not change and the reconciliation would take its
 * keep-as-is branch (or has nothing to clean up). Anything else — including a
 * key that is about to expire — goes through the full per-user sync.
 *
 * @param int[] $serviceids Plugin services the user is assigned to (unchanged).
 * @param array<string,int> $idmap Service shortname => id.
 * @param int[] $tokenserviceids Plugin services the user holds a token for.
 * @param stdClass[] $livekeys The user's non-revoked local key rows.
 * @return bool
 */
function local_mcpconnector_user_sync_is_settled(
    array $serviceids,
    array $idmap,
    array $tokenserviceids,
    array $livekeys
): bool {
    $serviceids = array_map('intval', $serviceids);
    $tokenserviceids = array_values(array_unique(array_map('intval', $tokenserviceids)));

    if (empty($serviceids)) {
        // Nothing assigned: settled once nothing is left to clean up.
        return empty($livekeys) && empty($tokenserviceids);
    }

    $userroles = [];
    foreach (local_mcpconnector_get_service_definitions() as $definition) {
        $sid = $idmap[$definition['shortname']] ?? null;
        if ($sid !== null && in_array((int) $sid, $serviceids, true)) {
            $userroles[] = local_mcpconnector_role_from_service($definition['shortname']);
        }
    }
    $target = $idmap[local_mcpconnector_service_for_role(local_mcpconnector_primary_role_for_roles($userroles))] ?? null;
    if ($target === null || $tokenserviceids !== [(int) $target] || count($livekeys) !== 1) {
        return false;
    }

    $key = reset($livekeys);
    return (string) $key->status === 'active'
        && (string) $key->roles === implode(',', $userroles)
        && (empty($key->expiresat) || (int) $key->expiresat > time() + DAYSECS);
}

/**
 * How long a revoked key row is kept as an audit trail before it is purged.
 */
define('LOCAL_MCPCONNECTOR_REVOKED_RETENTION', 365 * DAYSECS);

/**
 * Deletes revoked key rows older than LOCAL_MCPCONNECTOR_REVOKED_RETENTION.
 *
 * @return int Rows deleted.
 */
function local_mcpconnector_purge_old_revoked_keys(): int {
    global $DB;

    $select = "status = 'revoked' AND timemodified < :cutoff";
    $params = ['cutoff' => time() - LOCAL_MCPCONNECTOR_REVOKED_RETENTION];
    $count = $DB->count_records_select('local_mcpconnector_keys', $select, $params);
    if ($count > 0) {
        $DB->delete_records_select('local_mcpconnector_keys', $select, $params);
    }
    return $count;
}

/**
 * Revokes the live keys of users who no longer exist (deleted accounts).
 *
 * The user_deleted observer covers the normal case; this is the safety net.
 *
 * @return int Keys revoked.
 */
function local_mcpconnector_revoke_keys_of_deleted_users(): int {
    global $DB;

    $revoked = 0;
    $rs = $DB->get_recordset_sql(
        "SELECT k.id, k.userid, k.panelkeyid
           FROM {local_mcpconnector_keys} k
      LEFT JOIN {user} u ON u.id = k.userid AND u.deleted = 0
          WHERE k.status <> 'revoked'
            AND u.id IS NULL"
    );
    foreach ($rs as $row) {
        $revoke = local_mcpconnector_panel_revoke_key((string) $row->panelkeyid);
        // Only count (and drop the Moodle token) once the panel confirms the
        // revoke — otherwise mtrace over-reports and the next run retries.
        if ($revoke['ok'] || ($revoke['error'] ?? '') === 'not_found') {
            local_mcpconnector_revoke_service_tokens((int) $row->userid);
            $revoked++;
        } else {
            mtrace('MCP Connector: failed to revoke key ' . $row->panelkeyid
                . ' for deleted user ' . $row->userid . ': ' . ($revoke['error'] ?? 'unknown'));
        }
    }
    $rs->close();

    return $revoked;
}

/**
 * SQL restricting the users table to the ones a sync could possibly change.
 *
 * Without the 'user' service in play, a user who holds no relevant role, no
 * plugin service and no live key has nothing to gain or lose: on a large site
 * that is most accounts, and skipping them in SQL is what keeps the scheduled
 * sync cheap.
 *
 * @param string[] $services Service shortnames the run may provision.
 * @param int[] $scopeserviceids Plugin service ids whose assignments are reconciled.
 * @param bool $withkeys Also include every user holding a live key.
 * @return array{0:string,1:array} [where fragment on alias u, named params]; '' when every user qualifies.
 */
function local_mcpconnector_sync_candidates_sql(array $services, array $scopeserviceids, bool $withkeys): array {
    global $CFG, $DB;

    $roles = array_map('local_mcpconnector_role_from_service', $services);
    if (in_array('user', $roles, true)) {
        return ['', []];
    }

    $conditions = [];
    $params = [];

    if (!empty($scopeserviceids)) {
        [$insql, $inparams] = $DB->get_in_or_equal($scopeserviceids, SQL_PARAMS_NAMED, 'cs');
        $conditions[] = "EXISTS (SELECT 1 FROM {external_services_users} esu
                                 WHERE esu.userid = u.id AND esu.externalserviceid {$insql})";
        $params += $inparams;
    }
    if ($withkeys) {
        $conditions[] = "EXISTS (SELECT 1 FROM {local_mcpconnector_keys} k
                                 WHERE k.userid = u.id AND k.status <> 'revoked')";
    }

    $courseroles = [];
    foreach ($roles as $role) {
        if ($role === 'teacher') {
            $courseroles[] = 'teacher';
            $courseroles[] = 'noneditingteacher';
        } else if (in_array($role, ['editingteacher', 'student'], true)) {
            $courseroles[] = $role;
        }
    }
    if (!empty($courseroles)) {
        [$insql, $inparams] = $DB->get_in_or_equal($courseroles, SQL_PARAMS_NAMED, 'cr');
        $conditions[] = "EXISTS (SELECT 1 FROM {role_assignments} ra
                                   JOIN {role} r ON r.id = ra.roleid
                                   JOIN {context} c ON c.id = ra.contextid
                                 WHERE ra.userid = u.id AND r.shortname {$insql} AND c.contextlevel = :crlevel)";
        $params += $inparams + ['crlevel' => CONTEXT_COURSE];
    }
    if (in_array('manager', $roles, true)) {
        $conditions[] = "EXISTS (SELECT 1 FROM {role_assignments} ra
                                   JOIN {role} r ON r.id = ra.roleid
                                   JOIN {context} c ON c.id = ra.contextid
                                 WHERE ra.userid = u.id AND r.shortname = 'manager'
                                   AND c.contextlevel IN (:mgrsys, :mgrcourse))";
        $params += ['mgrsys' => CONTEXT_SYSTEM, 'mgrcourse' => CONTEXT_COURSE];
    }
    if (in_array('admin', $roles, true)) {
        $admins = array_filter(array_map('intval', explode(',', (string) ($CFG->siteadmins ?? ''))));
        if (!empty($admins)) {
            [$insql, $inparams] = $DB->get_in_or_equal($admins, SQL_PARAMS_NAMED, 'adm');
            $conditions[] = "u.id {$insql}";
            $params += $inparams;
        }
    }

    if (empty($conditions)) {
        return ['1 = 2', []];
    }
    return ['(' . implode(' OR ', $conditions) . ')', $params];
}

/**
 * Syncs users and revokes keys for deleted accounts.
 *
 * Works through the users in batches. For each batch the roles, assignments,
 * tokens, keys and opt-outs are read in a handful of queries, and only users
 * whose services or key actually need to change go through the full per-user
 * sync (lock, panel calls, email); everyone else costs nothing more.
 *
 * The scheduled run passes a time budget: it stops when the budget is spent and
 * remembers where (config 'sync_cursor'), so the next run carries on from there
 * instead of starting from the first user again.
 *
 * @param string|null $servicefilter Shortname of the service to filter sync by (optional).
 * @param string[]|null $enabledservices If set (scheduled/auto path), restrict provisioning to these services only.
 * @param int $timebudget Seconds this run may spend before yielding (0 = no limit, no cursor).
 * @return array{ok:bool,synced:int,added:int,removed:int,revoked:int,checked:int,complete:bool}
 */
function local_mcpconnector_sync_all_users(
    ?string $servicefilter = null,
    ?array $enabledservices = null,
    int $timebudget = 0
): array {
    global $CFG, $DB;

    if (!local_mcpconnector_license_is_valid()) {
        return ['ok' => false, 'synced' => 0, 'added' => 0, 'removed' => 0, 'revoked' => 0, 'checked' => 0,
            'complete' => false];
    }

    local_mcpconnector_ensure_services();
    $idmap = local_mcpconnector_get_service_id_map();
    $allserviceids = array_values($idmap);

    // Revocation of deleted users' keys only happens on a full sync: a filtered
    // run must not touch unrelated users.
    $revoked = $servicefilter === null ? local_mcpconnector_revoke_keys_of_deleted_users() : 0;

    if ($servicefilter !== null) {
        $services = [$servicefilter];
        $scopeserviceids = isset($idmap[$servicefilter]) ? [$idmap[$servicefilter]] : [];
    } else {
        $services = $enabledservices ?? array_keys($idmap);
        $scopeserviceids = $allserviceids;
    }
    [$candidatesql, $params] = local_mcpconnector_sync_candidates_sql($services, $scopeserviceids, $servicefilter === null);

    $usecursor = $timebudget > 0;
    $lastid = $usecursor ? (int) get_config('local_mcpconnector', 'sync_cursor') : 0;
    $deadline = $usecursor ? time() + $timebudget : 0;
    $guestid = isset($CFG->siteguest) ? (int) $CFG->siteguest : 0;
    $batchsize = 500;

    $synced = 0;
    $checked = 0;
    $totaladded = 0;
    $totalremoved = 0;
    $firsterror = null;
    $complete = false;
    $stopped = false;

    while (!$stopped) {
        $where = 'u.deleted = 0 AND u.id <> :guestid AND u.id > :lastid'
            . ($candidatesql !== '' ? ' AND ' . $candidatesql : '');
        $users = $DB->get_records_sql(
            "SELECT u.id, u.suspended
               FROM {user} u
              WHERE {$where}
           ORDER BY u.id ASC",
            $params + ['guestid' => $guestid, 'lastid' => $lastid],
            0,
            $batchsize
        );
        if (empty($users)) {
            $complete = true;
            break;
        }

        $userids = array_keys($users);
        $roles = local_mcpconnector_get_effective_roles_bulk($userids);
        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'bu');

        $assigned = [];
        $tokens = [];
        if (!empty($allserviceids)) {
            [$svcsql, $svcparams] = $DB->get_in_or_equal($allserviceids, SQL_PARAMS_NAMED, 'bs');
            $rs = $DB->get_recordset_select(
                'external_services_users',
                "userid {$usersql} AND externalserviceid {$svcsql}",
                $userparams + $svcparams,
                '',
                'id, userid, externalserviceid'
            );
            foreach ($rs as $row) {
                $assigned[(int) $row->userid][] = (int) $row->externalserviceid;
            }
            $rs->close();
            $rs = $DB->get_recordset_select(
                'external_tokens',
                "userid {$usersql} AND externalserviceid {$svcsql}",
                $userparams + $svcparams,
                '',
                'id, userid, externalserviceid'
            );
            foreach ($rs as $row) {
                $tokens[(int) $row->userid][] = (int) $row->externalserviceid;
            }
            $rs->close();
        }

        $keys = [];
        $rs = $DB->get_recordset_select(
            'local_mcpconnector_keys',
            "userid {$usersql} AND status <> 'revoked'",
            $userparams,
            '',
            'id, userid, status, roles, expiresat'
        );
        foreach ($rs as $row) {
            $keys[(int) $row->userid][] = $row;
        }
        $rs->close();

        $optouts = $DB->get_records_select_menu(
            'user_preferences',
            "userid {$usersql} AND name = :prefname",
            $userparams + ['prefname' => LOCAL_MCPCONNECTOR_OPTOUT_PREF],
            '',
            'userid, value'
        );

        foreach ($users as $userid => $user) {
            $lastid = (int) $userid;
            $checked++;

            if (local_mcpconnector_is_chat_user((int) $userid)) {
                continue;
            }

            $userkeys = $keys[$userid] ?? [];
            if (!empty($user->suspended)) {
                // Suspended Moodle account: suspend its panel keys too (only the
                // still-active ones, so this is a no-op once settled).
                foreach ($userkeys as $key) {
                    if ($key->status === 'active') {
                        local_mcpconnector_suspend_user_panel_keys((int) $userid);
                        break;
                    }
                }
                continue;
            }

            $current = $assigned[$userid] ?? [];
            [$toadd, $toremove] = local_mcpconnector_plan_service_changes(
                $roles[$userid],
                $current,
                $idmap,
                $servicefilter,
                false,
                $enabledservices,
                isset($optouts[$userid]) && $optouts[$userid] !== '' ? explode(',', $optouts[$userid]) : []
            );
            if (
                empty($toadd) && empty($toremove)
                && local_mcpconnector_user_sync_is_settled($current, $idmap, $tokens[$userid] ?? [], $userkeys)
            ) {
                continue;
            }

            // The full record: a freshly minted key is emailed from here.
            $fulluser = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', IGNORE_MISSING);
            if (!$fulluser) {
                continue;
            }
            $res = local_mcpconnector_sync_user_auto($fulluser, $servicefilter, false, $enabledservices);
            $synced++;
            if (!empty($res['ok'])) {
                $totaladded += $res['added'];
                $totalremoved += $res['removed'];
            } else {
                if ($firsterror === null) {
                    $firsterror = (string) ($res['error'] ?? 'unknown_error');
                }
                // Back off instead of hammering: the scheduled task resumes next run.
                if (($res['error'] ?? '') === 'rate_limited') {
                    mtrace('MCP Connector: panel rate limit hit; stopping bulk sync early, will resume next run.');
                    $lastid = (int) $userid - 1;
                    $stopped = true;
                    break;
                }
            }

            if ($deadline && time() >= $deadline) {
                $stopped = true;
                break;
            }
        }

        if ($deadline && time() >= $deadline) {
            $stopped = true;
        }
    }

    if ($usecursor) {
        if ($complete) {
            unset_config('sync_cursor', 'local_mcpconnector');
        } else {
            set_config('sync_cursor', $lastid, 'local_mcpconnector');
        }
    }

    $return = [
        'ok' => true,
        'synced' => $synced,
        'added' => $totaladded,
        'removed' => $totalremoved,
        'revoked' => $revoked,
        'checked' => $checked,
        'complete' => $complete,
    ];
    if ($firsterror !== null) {
        $return['first_error'] = $firsterror;
    }
    return $return;
}

/**
 * Validates the license key + panel secret pair against the panel (signed).
 *
 * @param string $license
 * @return array{status:string,message:string,panelchanged:bool} panelchanged is
 *         true when this validation paired the site with a DIFFERENT panel and
 *         keys minted for the previous one are still live.
 */
function local_mcpconnector_validate_license(string $license): array {
    global $CFG;

    $license = trim($license);
    if ($license === '') {
        return [
            'status' => 'error',
            'message' => get_string('license_empty', 'local_mcpconnector'),
            'panelchanged' => false,
        ];
    }

    if (local_mcpconnector_get_panel_secret() === '') {
        return [
            'status' => 'error',
            'message' => get_string('panel_secret_missing', 'local_mcpconnector'),
            'panelchanged' => false,
        ];
    }

    // The licenseKey is passed explicitly: at validation time the submitted value
    // may not be stored in config yet.
    $result = local_mcpconnector_call_panel_api('/api/moodle/verify', array_merge([
        'licenseKey' => $license,
        'moodleUrl' => rtrim($CFG->wwwroot, '/'),
    ], local_mcpconnector_plugin_version_fields()));

    if ($result['ok'] && !empty($result['data']['valid'])) {
        // The panel is also the only source of the MCP endpoint URL now (no
        // admin field for it): store it when this response carries one, and
        // keep whatever was stored before when it doesn't (an older panel
        // that predates this contract, or a transient omission).
        $mcpurl = $result['data']['mcpUrl'] ?? null;
        if (is_string($mcpurl) && local_mcpconnector_is_https_url($mcpurl)) {
            set_config('mcp_url', rtrim($mcpurl, '/'), 'local_mcpconnector');
        }

        // Validation is the only moment the site learns which panel it is
        // paired with — record it (and notice a change of panel) here, so
        // every caller benefits without repeating the bookkeeping.
        return [
            'status' => 'ok',
            'message' => '',
            'panelchanged' => local_mcpconnector_note_panel_fingerprint(),
        ];
    }

    $code = (string) ($result['error'] ?? '');
    if (!empty($result['data']['error']) && is_string($result['data']['error'])) {
        $code = (string) $result['data']['error'];
    }

    return [
        'status' => 'error',
        'message' => local_mcpconnector_panel_error_message($code),
        'panelchanged' => false,
    ];
}
/**
 * Prints the module navigation tabs.
 *
 * @param string $current The current tab ID.
 * @return void
 */
function local_mcpconnector_print_tabs(string $current): void {
    $tabs = [
        new tabobject(
            'license',
            new moodle_url('/local/mcpconnector/index.php'),
            get_string('tab_license', 'local_mcpconnector')
        ),
        new tabobject(
            'services',
            new moodle_url('/local/mcpconnector/services.php'),
            get_string('tab_services', 'local_mcpconnector')
        ),
        new tabobject(
            'users',
            new moodle_url('/local/mcpconnector/users.php'),
            get_string('tab_users', 'local_mcpconnector')
        ),
        new tabobject(
            'keys',
            new moodle_url('/local/mcpconnector/keys.php'),
            get_string('tab_keys', 'local_mcpconnector')
        ),
        new tabobject(
            'chat',
            new moodle_url('/local/mcpconnector/chat.php'),
            get_string('tab_chat', 'local_mcpconnector')
        ),
        new tabobject(
            'health',
            new moodle_url('/local/mcpconnector/health.php'),
            get_string('tab_health', 'local_mcpconnector')
        ),
        new tabobject(
            'settings',
            new moodle_url('/admin/settings.php', ['section' => 'local_mcpconnector_settings']),
            get_string('tab_settings', 'local_mcpconnector')
        ),
    ];
    print_tabs([$tabs], $current);
}

/**
 * Plugin release + version, in the shape the panel expects on both
 * `/api/moodle/verify` and `/api/moodle/telemetry` (`pluginRelease` /
 * `pluginVersion`, matching the panel's `plugin_release` / `plugin_version`
 * connection fields).
 *
 * @return array{pluginRelease:string,pluginVersion:int}
 */
function local_mcpconnector_plugin_version_fields(): array {
    $info = \core_plugin_manager::instance()->get_plugin_info('local_mcpconnector');
    return [
        'pluginRelease' => (string) ($info->release ?? ''),
        'pluginVersion' => (int) ($info->versiondb ?? 0),
    ];
}

/**
 * Sends the opt-in telemetry snapshot to the panel (support gold: versions
 * and key COUNTS only — never personal data). Throttled to ~daily unless
 * forced from the health page. No-op while the setting is off.
 *
 * @param bool $force Skip the daily throttle (health page "send now").
 * @return array {ok, error?, skipped?}
 */
function local_mcpconnector_send_telemetry(bool $force = false): array {
    global $CFG, $DB;

    if (!(int) get_config('local_mcpconnector', 'telemetry_enabled')) {
        return ['ok' => false, 'error' => 'disabled'];
    }
    $sentat = (int) get_config('local_mcpconnector', 'telemetry_sent_at');
    if (!$force && $sentat && (time() - $sentat) < 20 * HOURSECS) {
        return ['ok' => true, 'error' => null, 'skipped' => true];
    }

    $keys = ['active' => 0, 'suspended' => 0, 'revoked' => 0];
    $counts = $DB->get_records_sql(
        "SELECT status, COUNT(*) AS c FROM {local_mcpconnector_keys} GROUP BY status"
    );
    foreach ($counts as $row) {
        $keys[$row->status] = (int) $row->c;
    }
    $keys['expired'] = (int) $DB->count_records_select(
        'local_mcpconnector_keys',
        "status = 'active' AND expiresat > 0 AND expiresat < ?",
        [time()]
    );

    $autosync = false;
    foreach (['admin', 'manager', 'editingteacher', 'teacher', 'student', 'user'] as $service) {
        if ((int) get_config('local_mcpconnector', 'auto_sync_' . $service)) {
            $autosync = true;
            break;
        }
    }
    $task = $DB->get_record('task_scheduled', [
        'component' => 'local_mcpconnector',
        'classname' => '\local_mcpconnector\task\sync_users',
    ]);

    $result = local_mcpconnector_call_panel_api('/api/moodle/telemetry', array_merge(
        local_mcpconnector_plugin_version_fields(),
        [
            'moodleRelease' => (string) $CFG->release,
            'phpVersion' => PHP_VERSION,
            'keys' => $keys,
            'autoSync' => $autosync,
            'lastSyncAt' => (int) ($task->lastruntime ?? 0),
        ]
    ));
    if ($result['ok']) {
        set_config('telemetry_sent_at', time(), 'local_mcpconnector');
    }
    return $result;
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
function local_mcpconnector_render_key_action(string $action, string $label, string $keyid, string $username = ''): string {
    $form = html_writer::start_tag('form', [
        'method' => 'post',
        'action' => (new moodle_url('/local/mcpconnector/keys.php'))->out(false),
    ]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $action]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'keyid', 'value' => $keyid]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $form .= html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'btn btn-secondary',
        'value' => $label,
        'aria-label' => $username !== ''
            ? get_string('key_action_for', 'local_mcpconnector', (object) ['action' => $label, 'user' => $username])
            : null,
    ]);
    $form .= html_writer::end_tag('form');
    return $form;
}

/**
 * Username of the Moodle account that carries the chat identity.
 *
 * Stable on purpose: the account is looked up by the stored id, but a site that
 * lost the config (or an admin reading the user list) must still recognise it.
 */
define('LOCAL_MCPCONNECTOR_CHAT_USERNAME', 'mcpconnector_chat');

/**
 * Mailbox of the chat service account. The `.invalid` TLD is reserved by
 * RFC 2606 precisely so it can never resolve: the address is unique, obviously
 * non-human, and cannot collide with a real person's email.
 */
define('LOCAL_MCPCONNECTOR_CHAT_EMAIL', 'mcpconnector_chat@mcpconnector.invalid');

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
define('LOCAL_MCPCONNECTOR_CHAT_AUTH', 'manual');

/**
 * Whether an authentication method leaves an account usable for web services.
 *
 * `is_enabled_auth()` alone is not enough: core keeps `nologin` in its always-on
 * list, so it answers true for the one method web services refuse.
 *
 * @param string $auth Authentication method shortname.
 * @return bool
 */
function local_mcpconnector_chat_auth_is_usable(string $auth): bool {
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
function local_mcpconnector_chat_role_options(): array {
    global $DB;

    $systemcontext = context_system::instance();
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
function local_mcpconnector_chat_userid(): int {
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
function local_mcpconnector_is_chat_user(int $userid): bool {
    $chatuserid = local_mcpconnector_chat_userid();
    return $chatuserid > 0 && $chatuserid === $userid;
}

/**
 * Returns the chat service account, or null when it is gone.
 *
 * @return stdClass|null
 */
function local_mcpconnector_chat_get_user(): ?stdClass {
    global $DB;

    $userid = local_mcpconnector_chat_userid();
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
 * see LOCAL_MCPCONNECTOR_CHAT_AUTH.
 *
 * @return stdClass The user record.
 * @throws moodle_exception When the authentication method is disabled on this
 *                          site, or Moodle refuses to create the account.
 */
function local_mcpconnector_chat_ensure_user(): stdClass {
    global $CFG, $DB;

    require_once($CFG->dirroot . '/user/lib.php');

    // Better no account than an account that cannot work: a disabled method
    // would land us back where 1.3.0 was, with a token refused by every call.
    if (!is_enabled_auth(LOCAL_MCPCONNECTOR_CHAT_AUTH)) {
        throw new moodle_exception('chat_error_auth_disabled', 'local_mcpconnector');
    }

    $existing = local_mcpconnector_chat_get_user();
    if ($existing) {
        return local_mcpconnector_chat_repair_user($existing);
    }

    // The stored id is gone (deleted account, restored database): adopt the
    // account holding our username if it is still around. A deleted Moodle user
    // has its username mangled by delete_user(), so this never resurrects one.
    $byusername = $DB->get_record('user', [
        'username' => LOCAL_MCPCONNECTOR_CHAT_USERNAME,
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
            (string) $byusername->email !== LOCAL_MCPCONNECTOR_CHAT_EMAIL
            || (string) $byusername->password !== AUTH_PASSWORD_NOT_CACHED
        ) {
            throw new moodle_exception('chat_error_username_taken', 'local_mcpconnector');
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

        return local_mcpconnector_chat_repair_user($byusername);
    }

    $record = new stdClass();
    $record->auth = LOCAL_MCPCONNECTOR_CHAT_AUTH;
    $record->username = LOCAL_MCPCONNECTOR_CHAT_USERNAME;
    // Not a hash of anything: the sentinel core uses for "there is no usable
    // password here", which every authentication path refuses.
    $record->password = AUTH_PASSWORD_NOT_CACHED;
    $record->firstname = 'Studio LXD';
    $record->lastname = 'Chat';
    $record->email = LOCAL_MCPCONNECTOR_CHAT_EMAIL;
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
 * @param stdClass $user The service account as it stands.
 * @return stdClass The user record, reloaded when it had to be changed.
 */
function local_mcpconnector_chat_repair_user(stdClass $user): stdClass {
    global $CFG, $DB;

    require_once($CFG->dirroot . '/user/lib.php');

    if (
        local_mcpconnector_chat_auth_is_usable((string) $user->auth)
        && (string) $user->password === AUTH_PASSWORD_NOT_CACHED
    ) {
        return $user;
    }

    $update = new stdClass();
    $update->id = $user->id;
    $update->auth = LOCAL_MCPCONNECTOR_CHAT_AUTH;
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
function local_mcpconnector_chat_assign_role(int $userid, string $role, string $previousrole = ''): bool {
    global $DB;

    $systemcontext = context_system::instance();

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
function local_mcpconnector_chat_register_key(int $userid, string $moodletoken, string $role): array {
    $license = local_mcpconnector_get_license_key();
    if ($license === '' || !local_mcpconnector_license_is_valid()) {
        return ['ok' => false, 'data' => null, 'error' => 'invalid_license'];
    }

    $result = local_mcpconnector_call_panel_api('/api/moodle/keys', [
        'licenseKey' => $license,
        'kind' => 'service',
        // A fixed, non-personal label: this key belongs to the site, not a person.
        'name' => core_text::substr('Studio LXD chat (' . $role . ')', 0, 120),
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
        set_config('chat_panelfingerprint', local_mcpconnector_panel_fingerprint(), 'local_mcpconnector');
        set_config('chat_registered_at', time(), 'local_mcpconnector');
    }

    return $result;
}

/**
 * Forgets the chat identity's panel key, revoking it first when possible.
 *
 * @return array{ok:bool,error:string|null}
 */
function local_mcpconnector_chat_revoke_key(): array {
    $keyid = (string) get_config('local_mcpconnector', 'chat_panelkeyid');
    if ($keyid === '') {
        return ['ok' => true, 'error' => null];
    }

    $result = local_mcpconnector_panel_revoke_key($keyid);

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
function local_mcpconnector_chat_probe_token(string $token): array {
    global $CFG;

    require_once($CFG->libdir . '/filelib.php');

    if ($token === '') {
        return ['ok' => false, 'error' => 'notoken'];
    }

    // Security checks are skipped on purpose: the URL is this site's own
    // wwwroot, never anything a user supplied, and the blocked-hosts list
    // legitimately covers the local addresses a development or intranet Moodle
    // is served from.
    $curl = new curl(['timeout' => 15, 'ignoresecurity' => true]);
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
function local_mcpconnector_chat_status(bool $verifypanel = false, bool $verifytoken = false): array {
    global $DB;

    $role = (string) get_config('local_mcpconnector', 'chat_role');
    $panelkeyid = (string) get_config('local_mcpconnector', 'chat_panelkeyid');
    $storedfingerprint = (string) get_config('local_mcpconnector', 'chat_panelfingerprint');
    $currentfingerprint = local_mcpconnector_panel_fingerprint();

    $status = [
        'userid' => local_mcpconnector_chat_userid(),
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

    $user = local_mcpconnector_chat_get_user();
    if ($user) {
        $status['user'] = $user;
        $status['roleok'] = $role !== '' && local_mcpconnector_user_has_system_role((int) $user->id, [$role]);
        // A `nologin` account (what 1.3.0 created) is a disabled account: the
        // rest of this list can be green and nothing will work.
        $status['authok'] = local_mcpconnector_chat_auth_is_usable((string) $user->auth);

        $serviceid = $role !== ''
            ? local_mcpconnector_get_service_id(local_mcpconnector_service_for_role($role))
            : null;
        if ($serviceid) {
            $status['authorized'] = $DB->record_exists('external_services_users', [
                'externalserviceid' => $serviceid,
                'userid' => $user->id,
            ]);
            $token = local_mcpconnector_get_user_service_token((int) $user->id, $serviceid);
            $status['tokenok'] = $token !== null;

            if ($verifytoken && $token !== null) {
                $probe = local_mcpconnector_chat_probe_token($token);
                $status['tokenworks'] = (bool) $probe['ok'];
                $status['tokenerror'] = $probe['error'];
            }
        }
    }

    if ($verifypanel && $status['registered']) {
        // Ask for all keys, not the default 'moodle' ones: the panel stores this
        // key as a service key and filters by that, so the default listing never
        // has it and every freshly created identity was reported as gone.
        $list = local_mcpconnector_panel_list_keys('all');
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
function local_mcpconnector_chat_provision(string $role): array {
    global $CFG, $DB;

    require_once($CFG->dirroot . '/webservice/lib.php');

    if (!local_mcpconnector_license_is_valid()) {
        return ['ok' => false, 'error' => 'invalid_license', 'userid' => 0];
    }

    // Checked before anything is created: an account on a disabled method is an
    // account whose token every web-service call refuses.
    if (!is_enabled_auth(LOCAL_MCPCONNECTOR_CHAT_AUTH)) {
        return ['ok' => false, 'error' => 'auth_disabled', 'userid' => 0];
    }

    if (!array_key_exists($role, local_mcpconnector_chat_role_options())) {
        return ['ok' => false, 'error' => 'role_not_available', 'userid' => 0];
    }

    local_mcpconnector_ensure_services();
    $serviceid = local_mcpconnector_get_service_id(local_mcpconnector_service_for_role($role));
    if (!$serviceid) {
        return ['ok' => false, 'error' => 'missing_service', 'userid' => 0];
    }

    try {
        $user = local_mcpconnector_chat_ensure_user();
    } catch (moodle_exception $e) {
        if ($e->errorcode === 'chat_error_username_taken') {
            return ['ok' => false, 'error' => 'username_taken', 'userid' => 0];
        }
        debugging('local_mcpconnector: could not create the chat service account: '
            . $e->getMessage(), DEBUG_DEVELOPER);
        return ['ok' => false, 'error' => 'user_create_failed', 'userid' => 0];
    } catch (Exception $e) {
        debugging('local_mcpconnector: could not create the chat service account: '
            . $e->getMessage(), DEBUG_DEVELOPER);
        return ['ok' => false, 'error' => 'user_create_failed', 'userid' => 0];
    }

    $userid = (int) $user->id;
    // Remember the account before anything else can fail: a half-finished run
    // must not leave a second service account behind on the next attempt.
    set_config('chat_userid', $userid, 'local_mcpconnector');

    $previousrole = (string) get_config('local_mcpconnector', 'chat_role');
    if (!local_mcpconnector_chat_assign_role($userid, $role, $previousrole)) {
        return ['ok' => false, 'error' => 'role_not_available', 'userid' => $userid];
    }
    set_config('chat_role', $role, 'local_mcpconnector');

    // One identity, one service: drop every other authorization this account may
    // carry from a previous role so its token can only reach the chosen one.
    foreach (local_mcpconnector_get_service_ids() as $otherid) {
        if ((int) $otherid !== (int) $serviceid) {
            $DB->delete_records('external_services_users', [
                'externalserviceid' => $otherid,
                'userid' => $userid,
            ]);
        }
    }
    local_mcpconnector_authorize_user_for_service($userid, $serviceid);

    // Always a fresh token: the old one may have been revoked by hand, and the
    // panel's copy of it is unreachable from here either way.
    local_mcpconnector_revoke_service_tokens($userid);
    try {
        $token = local_mcpconnector_rotate_user_token($userid, $serviceid, 0);
    } catch (Exception $e) {
        debugging('local_mcpconnector: could not mint the chat token: ' . $e->getMessage(), DEBUG_DEVELOPER);
        return ['ok' => false, 'error' => 'token_failed', 'userid' => $userid];
    }

    // The panel revokes the connection's previous service key as it registers
    // this one, so no explicit revoke is needed (nor wanted: a failed revoke
    // would abort a repair that is otherwise fine).
    $result = local_mcpconnector_chat_register_key($userid, $token, $role);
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
function local_mcpconnector_chat_error_message(string $code): string {
    $stringkey = 'chat_error_' . $code;
    if (get_string_manager()->string_exists($stringkey, 'local_mcpconnector')) {
        return get_string($stringkey, 'local_mcpconnector');
    }

    return local_mcpconnector_panel_error_message($code);
}
