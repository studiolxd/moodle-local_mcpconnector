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
 * The panel API client: signed requests, key operations on the panel, telemetry.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class panel {
    /**
     * Panel API timeout (seconds) for calls made from an interactive admin page.
     * Short on purpose: an admin waiting on a redirect must not stare at a blank
     * page for a quarter of a minute when the panel is slow.
     */
    public const TIMEOUT_WEB = 8;

    /**
     * Panel API timeout (seconds) for calls made from CLI/cron (tasks). Nobody is
     * waiting there, so a slow panel gets the time it needs.
     */
    public const TIMEOUT_CLI = 15;

    /**
     * Returns the base URL for the Studio LXD panel API.
     *
     * @return string
     */
    public static function base_url(): string {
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
    public static function secret(): string {
        return trim((string) get_config('local_mcpconnector', 'panel_secret'));
    }

    /**
     * Returns the configured MCP endpoint URL (the URL AI assistants connect to).
     *
     * This is NOT the panel URL: the panel manages licenses and keys, the MCP
     * endpoint serves the actual MCP protocol. Used in key emails. There is no
     * admin field for it any more: it arrives from the panel's own
     * `/api/moodle/verify` response at license validation time (see
     * license::validate()).
     *
     * @return string
     */
    public static function mcp_url(): string {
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
    public static function is_https_url(string $url): bool {
        return $url !== '' && stripos($url, 'https://') === 0 && clean_param($url, PARAM_URL) === $url;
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
    public static function call(string $path, array $payload, ?int $timeout = null): array {
        global $CFG;

        require_once($CFG->libdir . '/filelib.php');

        if (empty($payload['licenseKey'])) {
            $payload['licenseKey'] = license::key();
        }

        $panelsecret = self::secret();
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
                ? self::TIMEOUT_CLI
                : self::TIMEOUT_WEB;
        }

        $curl = new \curl(['timeout' => $timeout]);
        $curl->setHeader('Accept: application/json');
        $curl->setHeader('Content-Type: application/json');
        $curl->setHeader('x-panel-signature: ' . $signature);
        $curl->setHeader('x-panel-version: 2');

        $response = $curl->post(self::base_url() . $path, $body);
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
            debugging(
                'local_mcpconnector: API call to ' . $path . ' returned invalid JSON (HTTP ' . $httpcode . ')',
                DEBUG_DEVELOPER
            );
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
     * Translates a panel API error code into a user-facing message.
     *
     * @param string $code
     * @return string
     */
    public static function error_message(string $code): string {
        if ($code === '') {
            return get_string('panel_error_unknown', 'local_mcpconnector');
        }

        $stringkey = 'panel_error_' . $code;
        if (get_string_manager()->string_exists($stringkey, 'local_mcpconnector')) {
            return get_string($stringkey, 'local_mcpconnector');
        }

        // An unknown code comes verbatim from the panel (or \curl) and ends up in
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
    public static function create_key(int $userid, string $moodletoken, $moodleroles, ?string $expiresat = null): array {
        global $DB;

        $license = license::key();
        if ($license === '' || !license::is_valid()) {
            return ['ok' => false, 'data' => null, 'error' => 'invalid_license'];
        }

        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', IGNORE_MISSING);
        if (!$user) {
            return ['ok' => false, 'data' => null, 'error' => 'invalid_user'];
        }

        // Ensure we send an array.
        $roles = is_array($moodleroles) ? array_values($moodleroles) : [$moodleroles];
        $primaryrole = roles::primary($roles);

        // Expiry: an explicit ISO-8601 argument wins; otherwise apply the
        // configured key_lifetime_days (null = never). Track it locally so the
        // sync can renew a key before it lapses.
        $expiryts = $expiresat ? strtotime($expiresat) : keys::expiry();
        $expiryts = $expiryts ?: null;

        $payload = [
            'licenseKey' => $license,
            // Panel API v2 has no moodleUsername field: the user identity is folded
            // into the key name, e.g. "Ana García (teacher)". Panel max length: 120.
            'name' => \core_text::substr(fullname($user) . ' (' . $primaryrole . ')', 0, 120),
            'moodleToken' => $moodletoken,
            'moodleRoles' => $roles,
            'expiresAt' => $expiryts ? gmdate('Y-m-d\TH:i:s\Z', $expiryts) : null,
        ];

        $result = self::call('/api/moodle/keys', $payload);

        if ($result['ok'] && !empty($result['data']['id'])) {
            keys::record(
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
    public static function list_keys(string $createdby = 'moodle'): array {
        $license = license::key();
        if ($license === '' || !license::is_valid()) {
            return ['ok' => false, 'data' => null, 'error' => 'invalid_license'];
        }

        return self::call('/api/moodle/keys/list', [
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
    public static function revoke_key(string $keyid): array {
        $license = license::key();
        if ($license === '' || $keyid === '' || !license::is_valid()) {
            return ['ok' => false, 'data' => null, 'error' => 'invalid_license'];
        }

        $result = self::call('/api/moodle/keys/revoke', [
            'licenseKey' => $license,
            'keyId' => $keyid,
        ]);

        // A not_found means the key no longer exists panel-side; the local row is dead either way.
        if ($result['ok'] || ($result['error'] ?? '') === 'not_found') {
            keys::set_status($keyid, 'revoked');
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
    public static function suspend_key(string $keyid, bool $suspend): array {
        $license = license::key();
        if ($license === '' || $keyid === '' || !license::is_valid()) {
            return ['ok' => false, 'data' => null, 'error' => 'invalid_license'];
        }

        $result = self::call('/api/moodle/keys/suspend', [
            'licenseKey' => $license,
            'keyId' => $keyid,
            'suspend' => $suspend,
        ]);

        if ($result['ok']) {
            $status = (string) ($result['data']['status'] ?? ($suspend ? 'suspended' : 'active'));
            keys::set_status($keyid, $status);
        }

        return $result;
    }

    /**
     * Plugin release + version, in the shape the panel expects on both
     * `/api/moodle/verify` and `/api/moodle/telemetry` (`pluginRelease` /
     * `pluginVersion`, matching the panel's `plugin_release` / `plugin_version`
     * connection fields).
     *
     * @return array{pluginRelease:string,pluginVersion:int}
     */
    public static function version_fields(): array {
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
    public static function send_telemetry(bool $force = false): array {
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

        $result = self::call('/api/moodle/telemetry', array_merge(
            self::version_fields(),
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
}
