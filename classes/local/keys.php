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
 * Users' MCP keys: local metadata, reconciliation with the panel, regeneration and cleanup.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class keys {
    /**
     * How many users a bulk key regeneration may process inside the request.
     * Above this the work goes to an ad-hoc task: every user costs two panel round
     * trips plus an email, so a large site would otherwise time the page out.
     */
    public const REGENERATE_SYNC_MAX = 10;

    /**
     * How many users one bulk-regeneration task handles before it queues the next
     * batch: a task that dies half way must not re-mint (and re-email) everyone.
     */
    public const REGENERATE_BATCH = 50;

    /**
     * How long a revoked key row is kept as an audit trail before it is purged.
     */
    public const REVOKED_RETENTION = 365 * DAYSECS;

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
    public static function record(
        int $userid,
        string $panelkeyid,
        string $keylast4,
        array $roles,
        ?int $expiresat = null
    ): void {
        global $DB;

        $now = time();
        $record = new \stdClass();
        $record->userid = $userid;
        $record->panelkeyid = $panelkeyid;
        $record->keylast4 = $keylast4;
        $record->roles = implode(',', $roles);
        $record->status = 'active';
        // Stamp the panel that minted it: the key dies if the site is ever
        // re-paired with a different panel, and that has to be detectable.
        $record->panelfingerprint = license::fingerprint();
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
    public static function expiry(): ?int {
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
    public static function set_status(string $panelkeyid, string $status): void {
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
    public static function mark_sent(string $panelkeyid): void {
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
    public static function revoke_for_user(int $userid): array {
        global $DB;

        $rows = $DB->get_records_select(
            'local_mcpconnector_keys',
            "userid = :userid AND status <> 'revoked'",
            ['userid' => $userid]
        );

        $ok = true;
        $error = null;
        foreach ($rows as $row) {
            $result = panel::revoke_key((string) $row->panelkeyid);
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
    public static function suspend_for_user(int $userid): array {
        global $DB;

        $rows = $DB->get_records('local_mcpconnector_keys', ['userid' => $userid, 'status' => 'active']);

        $ok = true;
        $error = null;
        foreach ($rows as $row) {
            $result = panel::suspend_key((string) $row->panelkeyid, true);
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
    public static function delete_for_user(int $userid): array {
        // The chat identity's key is not in the local key table (it belongs to the
        // site, not to a person), so deleting that account has to revoke it here or
        // the panel would keep a live key pointing at a token that no longer exists.
        if (chat::is_chat_user($userid)) {
            $chat = chat::revoke_key();
            tokens::revoke_all($userid);
            return ['ok' => $chat['ok'], 'error' => $chat['error']];
        }

        $result = self::revoke_for_user($userid);
        // Moodle tokens are local rows; remove them regardless so no stale token lingers.
        tokens::revoke_all($userid);
        return $result;
    }

    /**
     * Logs an administrator's action on a key row.
     *
     * @param string $event Event class name in \local_mcpconnector\event.
     * @param \stdClass $row The local_mcpconnector_keys row acted on.
     * @return void
     */
    public static function log_event(string $event, \stdClass $row): void {
        $class = '\\local_mcpconnector\\event\\' . $event;
        $data = [
            'context' => \context_system::instance(),
            'relateduserid' => (int) $row->userid,
        ];
        if ($event !== 'key_regenerated') {
            $data['objectid'] = (int) $row->id;
        }
        $class::create($data)->trigger();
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
    public static function recalculate(int $userid): array {
        global $DB;

        // The chat service account is not a person and is provisioned only from the
        // Chat tab. It holds a system role, so the role-driven reconciliation below
        // would mint it a second, personal key and churn it on every run.
        if (chat::is_chat_user($userid)) {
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
            $idmap = services::id_map();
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
                $del = self::delete_for_user($userid);
                if (!$del['ok']) {
                    return ['ok' => false, 'data' => null, 'error' => $del['error'] ?? 'revoke_failed'];
                }
                // Return OK since deletion was successful/intended.
                return ['ok' => true, 'data' => null, 'error' => 'key_deleted'];
            }

            // 3. Determine the best remaining role
            $assignedserviceids = array_column($assignments, 'externalserviceid');
            $definitions = services::definitions();

            $userroles = [];
            foreach ($definitions as $def) {
                $sid = $idmap[$def['shortname']] ?? null;
                if ($sid && in_array($sid, $assignedserviceids)) {
                    $userroles[] = services::role_of($def['shortname']);
                }
            }

            $primaryrole = roles::primary($userroles);
            $targetservice = services::for_role($primaryrole);
            $targetserviceid = $idmap[$targetservice] ?? null;

            if (!$targetserviceid) {
                return ['ok' => false, 'data' => null, 'error' => 'no_target_service'];
            }

            // 4. Ensure token points to this target service.
            tokens::revoke_others($userid, $targetserviceid);

            $tokenrotated = false;
            $token = tokens::get($userid, $targetserviceid);
            if (!$token) {
                $token = tokens::rotate($userid, $targetserviceid, 0);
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
                        $react = panel::suspend_key((string) $existing->panelkeyid, false);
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
                $revoke = panel::revoke_key((string) $row->panelkeyid);
                if (!$revoke['ok'] && ($revoke['error'] ?? '') !== 'not_found') {
                    return ['ok' => false, 'data' => $revoke['data'] ?? null, 'error' => $revoke['error'] ?? 'revoke_failed'];
                }
            }

            return panel::create_key($userid, $token, $userroles, null);
        } finally {
            $lock->release();
        }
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
    public static function regenerate(int $userid): array {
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
            $revoke = panel::revoke_key((string) $row->panelkeyid);
            if (!$revoke['ok'] && ($revoke['error'] ?? '') !== 'not_found') {
                return ['ok' => false, 'error' => (string) ($revoke['error'] ?? 'revoke_failed'), 'queued' => false];
            }
        }

        // With no live local key left, the reconciliation cannot take its
        // keep-as-is branch and has to mint a fresh key.
        $result = self::recalculate($userid);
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

        $delivery = key_email::deliver(
            $user,
            $mcpkey,
            panel::mcp_url(),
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
    public static function regenerate_many(array $userids): array {
        $done = 0;
        $failed = 0;
        $errors = [];

        foreach ($userids as $userid) {
            try {
                $result = self::regenerate((int) $userid);
            } catch (\Exception $e) {
                $result = ['ok' => false, 'error' => $e->getMessage()];
            }
            if (!empty($result['ok'])) {
                $done++;
            } else {
                $failed++;
                $errors[] = (string) ($result['error'] ?? '');
            }
        }

        if (license::count_foreign_keys() === 0) {
            // Migration complete: the warning has nothing left to warn about.
            unset_config('panel_changed_at', 'local_mcpconnector');
        }

        return ['done' => $done, 'failed' => $failed, 'errors' => array_values(array_unique($errors))];
    }

    /**
     * Deletes revoked key rows older than self::REVOKED_RETENTION.
     *
     * @return int Rows deleted.
     */
    public static function purge_revoked(): int {
        global $DB;

        $select = "status = 'revoked' AND timemodified < :cutoff";
        $params = ['cutoff' => time() - self::REVOKED_RETENTION];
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
    public static function revoke_deleted_users(): int {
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
            $revoke = panel::revoke_key((string) $row->panelkeyid);
            // Only count (and drop the Moodle token) once the panel confirms the
            // revoke — otherwise mtrace over-reports and the next run retries.
            if ($revoke['ok'] || ($revoke['error'] ?? '') === 'not_found') {
                tokens::revoke_all((int) $row->userid);
                $revoked++;
            } else {
                mtrace('MCP Connector: failed to revoke key ' . $row->panelkeyid
                    . ' for deleted user ' . $row->userid . ': ' . ($revoke['error'] ?? 'unknown'));
            }
        }
        $rs->close();

        return $revoked;
    }
}
