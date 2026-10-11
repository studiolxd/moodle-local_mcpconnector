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
 * Reconciling users' services and keys with their roles: per user, in bulk, and the administrator's opt-outs.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sync {
    /**
     * How many users an add/remove on the Users tab may process inside the request;
     * above this the work goes to an ad-hoc task, for the same reason as above.
     */
    public const BULK_MAX = 10;

    /**
     * Name of the user preference that keeps an administrator's revoke in force.
     */
    public const OPTOUT_PREF = 'local_mcpconnector_optout';

    /**
     * Checks if auto-sync is enabled for a specific service.
     *
     * @param string $service Service shortname (e.g., 'mcpconnector_admin', 'mcpconnector_teacher')
     * @return bool
     */
    public static function auto_sync_enabled_for(string $service): bool {
        $role = services::role_of($service);
        $configkey = 'auto_sync_' . $role;
        return (int) get_config('local_mcpconnector', $configkey) === 1;
    }

    /**
     * Checks if auto-sync is enabled for any SLXD service.
     *
     * @return bool
     */
    public static function any_auto_sync(): bool {
        foreach (services::definitions() as $service) {
            if (self::auto_sync_enabled_for($service['shortname'])) {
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
    public static function auto_sync_services(): array {
        $enabled = [];
        foreach (services::definitions() as $service) {
            if (self::auto_sync_enabled_for($service['shortname'])) {
                $enabled[] = $service['shortname'];
            }
        }

        return $enabled;
    }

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
    public static function set_optout(int $userid, ?string $service, bool $optout): void {
        $current = self::optouts($userid);

        if ($service === null) {
            $updated = $optout ? ['*'] : [];
        } else if ($optout) {
            $updated = in_array('*', $current, true) ? ['*'] : array_values(array_unique(array_merge($current, [$service])));
        } else {
            $updated = in_array('*', $current, true)
                // Assigning one service lifts the blanket mark for that one only.
                ? array_values(array_diff(
                    array_column(services::definitions(), 'shortname'),
                    [$service]
                ))
                : array_values(array_diff($current, [$service]));
        }

        if ($updated === $current) {
            return;
        }
        if (empty($updated)) {
            unset_user_preference(self::OPTOUT_PREF, $userid);
        } else {
            set_user_preference(self::OPTOUT_PREF, implode(',', $updated), $userid);
        }
    }

    /**
     * The services an administrator removed this user from (see self::set_optout()).
     *
     * @param int $userid
     * @return string[] Service shortnames, or ['*'] for every service.
     */
    public static function optouts(int $userid): array {
        $value = (string) get_user_preferences(self::OPTOUT_PREF, '', $userid);
        return $value === '' ? [] : explode(',', $value);
    }

    /**
     * Assigns a user to a SLXD service and creates/updates their MCP key.
     *
     * @param int $userid
     * @param string $serviceshortname
     * @return array{ok:bool,error:string|null,mcpkey:string|null,mcpurl:string|null,queued:bool}
     *         queued is true when the key email was handed to an ad-hoc task.
     */
    public static function assign_user(int $userid, string $serviceshortname): array {
        global $DB;

        if (!license::is_valid()) {
            return ['ok' => false, 'error' => 'invalid_license', 'mcpkey' => null, 'mcpurl' => null, 'queued' => false];
        }

        if (chat::is_chat_user($userid)) {
            return ['ok' => false, 'error' => 'chat_user', 'mcpkey' => null, 'mcpurl' => null, 'queued' => false];
        }

        if (!roles::is_eligible($userid, $serviceshortname)) {
            return ['ok' => false, 'error' => 'not_eligible', 'mcpkey' => null, 'mcpurl' => null, 'queued' => false];
        }

        services::ensure();
        $serviceid = services::id($serviceshortname);
        if (!$serviceid) {
            return ['ok' => false, 'error' => 'missing_service', 'mcpkey' => null, 'mcpurl' => null, 'queued' => false];
        }

        $queued = false;

        try {
            // An explicit assignment overrides an earlier manual removal.
            self::set_optout($userid, $serviceshortname, false);
            services::authorize_user($userid, $serviceid);

            // We do NOT remove from other services anymore to support multi-role keys.
            // Instead, we recalculate the key which handles token rotation if primary role changes.
            $result = keys::recalculate($userid);

            $mcpkey = '';
            $mcpurl = panel::mcp_url();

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
                        $delivery = key_email::deliver($user, $mcpkey, $mcpurl, $panelkeyid);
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
        } catch (\Exception $e) {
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
    public static function plan(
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
            $shortname = services::for_role($role);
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
     * @param \stdClass $user
     * @param string|null $limittoservice If set, only reconcile this specific service (add/remove). Leave others as is.
     * @param bool $removeonly If true, only remove services, don't add new ones (used when a role is unassigned)
     * @param string[]|null $enabledservices If set (automatic paths), only add/remove services in this set — never
     *                                        provision or de-provision a service whose auto-sync flag is off.
     * @return array{ok:bool,added:int,removed:int,result:array|null,error:string|null,data:array|null}
     */
    public static function sync_user(
        \stdClass $user,
        ?string $limittoservice = null,
        bool $removeonly = false,
        ?array $enabledservices = null
    ): array {
        global $DB;

        if (!license::is_valid()) {
            return ['ok' => false, 'added' => 0, 'removed' => 0, 'result' => null, 'error' => 'invalid_license', 'data' => null];
        }

        // The chat identity is provisioned only from the Chat tab: automatic
        // role-driven syncing must never add, remove or re-key it.
        if (chat::is_chat_user((int) $user->id)) {
            return ['ok' => true, 'added' => 0, 'removed' => 0, 'result' => null, 'error' => null, 'data' => null];
        }

        // Services are ensured once by the bulk/entry callers (sync_all_users, the adhoc
        // task, assign_user_to_service) — not per user, to avoid O(N) existence checks.
        $idmap = services::id_map();
        $mcpserviceids = array_values($idmap);
        if (empty($mcpserviceids)) {
            return [
                'ok' => false,
                'added' => 0,
                'removed' => 0,
                'result' => null,
                'error' => 'no_services_defined',
                'data' => null,
            ];
        }

        [$insql, $params] = $DB->get_in_or_equal($mcpserviceids, SQL_PARAMS_NAMED);
        $params['userid'] = $user->id;
        $currentserviceids = $DB->get_fieldset_select(
            'external_services_users',
            'externalserviceid',
            "userid = :userid AND externalserviceid {$insql}",
            $params
        );

        [$toadd, $toremove] = self::plan(
            roles::effective((int) $user->id),
            $currentserviceids,
            $idmap,
            $limittoservice,
            $removeonly,
            $enabledservices,
            self::optouts((int) $user->id)
        );

        $addedcount = 0;
        $removedcount = 0;

        foreach ($toremove as $sid) {
            $DB->delete_records('external_services_users', ['externalserviceid' => $sid, 'userid' => $user->id]);
            $removedcount++;
        }
        foreach ($toadd as $sid) {
            services::authorize_user((int) $user->id, (int) $sid);
            $addedcount++;
        }

        // 3. Recalculate Key (handles token rotation, key creation/deletion on panel)
        $result = keys::recalculate($user->id);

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
                $delivery = key_email::deliver(
                    $user,
                    $mcpkey,
                    panel::mcp_url(),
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
     * Mirrors keys::recalculate(): a user is settled when the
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
    public static function is_settled(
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
        foreach (services::definitions() as $definition) {
            $sid = $idmap[$definition['shortname']] ?? null;
            if ($sid !== null && in_array((int) $sid, $serviceids, true)) {
                $userroles[] = services::role_of($definition['shortname']);
            }
        }
        $target = $idmap[services::for_role(roles::primary($userroles))] ?? null;
        if ($target === null || $tokenserviceids !== [(int) $target] || count($livekeys) !== 1) {
            return false;
        }

        $key = reset($livekeys);
        return (string) $key->status === 'active'
            && (string) $key->roles === implode(',', $userroles)
            && (empty($key->expiresat) || (int) $key->expiresat > time() + DAYSECS);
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
    public static function candidates_sql(array $services, array $scopeserviceids, bool $withkeys): array {
        global $CFG, $DB;

        $roles = array_map([services::class, 'role_of'], $services);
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
    public static function sync_all(
        ?string $servicefilter = null,
        ?array $enabledservices = null,
        int $timebudget = 0
    ): array {
        global $CFG, $DB;

        if (!license::is_valid()) {
            return ['ok' => false, 'synced' => 0, 'added' => 0, 'removed' => 0, 'revoked' => 0, 'checked' => 0,
                'complete' => false];
        }

        services::ensure();
        $idmap = services::id_map();
        $allserviceids = array_values($idmap);

        // Revocation of deleted users' keys only happens on a full sync: a filtered
        // run must not touch unrelated users.
        $revoked = $servicefilter === null ? keys::revoke_deleted_users() : 0;

        if ($servicefilter !== null) {
            $services = [$servicefilter];
            $scopeserviceids = isset($idmap[$servicefilter]) ? [$idmap[$servicefilter]] : [];
        } else {
            $services = $enabledservices ?? array_keys($idmap);
            $scopeserviceids = $allserviceids;
        }
        [$candidatesql, $params] = self::candidates_sql($services, $scopeserviceids, $servicefilter === null);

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
            $roles = roles::effective_bulk($userids);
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
                $userparams + ['prefname' => self::OPTOUT_PREF],
                '',
                'userid, value'
            );

            foreach ($users as $userid => $user) {
                $lastid = (int) $userid;
                $checked++;

                if (chat::is_chat_user((int) $userid)) {
                    continue;
                }

                $userkeys = $keys[$userid] ?? [];
                if (!empty($user->suspended)) {
                    // Suspended Moodle account: suspend its panel keys too (only the
                    // still-active ones, so this is a no-op once settled).
                    foreach ($userkeys as $key) {
                        if ($key->status === 'active') {
                            keys::suspend_for_user((int) $userid);
                            break;
                        }
                    }
                    continue;
                }

                $current = $assigned[$userid] ?? [];
                [$toadd, $toremove] = self::plan(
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
                    && self::is_settled($current, $idmap, $tokens[$userid] ?? [], $userkeys)
                ) {
                    continue;
                }

                // The full record: a freshly minted key is emailed from here.
                $fulluser = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', IGNORE_MISSING);
                if (!$fulluser) {
                    continue;
                }
                $res = self::sync_user($fulluser, $servicefilter, false, $enabledservices);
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
}
