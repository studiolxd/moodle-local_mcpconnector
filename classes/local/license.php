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
 * The license and the panel connection the site is paired with (fingerprint, keys from a previous panel).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class license {
    /**
     * Returns the configured license key.
     *
     * @return string
     */
    public static function key(): string {
        return (string) get_config('local_mcpconnector', 'license_key');
    }

    /**
     * Returns whether the license is validated.
     *
     * @return bool
     */
    public static function is_valid(): bool {
        return get_config('local_mcpconnector', 'license_status') === 'ok';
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
     * The URL is the one the plugin actually talks to — panel::base_url(),
     * which falls back to the default panel when no panel_url is configured (the
     * normal case since 1.3.5, when the field left the UI). Reading the raw setting
     * instead left the fingerprint empty on every such site, which silently turned
     * off panel-change detection.
     *
     * @param string|null $panelurl Defaults to the panel URL in use.
     * @param string|null $license Defaults to the configured license key.
     * @return string 64-char hex digest, or '' when there is no license.
     */
    public static function fingerprint(?string $panelurl = null, ?string $license = null): string {
        $panelurl = rtrim(trim($panelurl ?? panel::base_url()), '/');
        $license = trim($license ?? self::key());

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
    public static function note_fingerprint(): bool {
        global $DB;

        $fingerprint = self::fingerprint();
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
    public static function foreign_keys_select(): array {
        $fingerprint = self::fingerprint();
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
     * @param \stdClass $row A local_mcpconnector_keys record.
     * @return bool
     */
    public static function key_is_foreign(\stdClass $row): bool {
        $fingerprint = self::fingerprint();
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
    public static function count_foreign_keys(): int {
        global $DB;

        [$where, $params] = self::foreign_keys_select();
        return $DB->count_records_select('local_mcpconnector_keys', $where, $params);
    }

    /**
     * The users holding at least one key issued for a previous panel.
     *
     * @return int[] Moodle user ids.
     */
    public static function foreign_key_userids(): array {
        global $DB;

        [$where, $params] = self::foreign_keys_select();
        $rows = $DB->get_records_select('local_mcpconnector_keys', $where, $params, 'userid ASC', 'DISTINCT userid');

        return array_map('intval', array_keys($rows));
    }

    /**
     * Validates the license key + panel secret pair against the panel (signed).
     *
     * @param string $license
     * @return array{status:string,message:string,panelchanged:bool} panelchanged is
     *         true when this validation paired the site with a DIFFERENT panel and
     *         keys minted for the previous one are still live.
     */
    public static function validate(string $license): array {
        global $CFG;

        $license = trim($license);
        if ($license === '') {
            return [
                'status' => 'error',
                'message' => get_string('license_empty', 'local_mcpconnector'),
                'panelchanged' => false,
            ];
        }

        if (panel::secret() === '') {
            return [
                'status' => 'error',
                'message' => get_string('panel_secret_missing', 'local_mcpconnector'),
                'panelchanged' => false,
            ];
        }

        // The licenseKey is passed explicitly: at validation time the submitted value
        // may not be stored in config yet.
        $result = panel::call('/api/moodle/verify', array_merge([
            'licenseKey' => $license,
            'moodleUrl' => rtrim($CFG->wwwroot, '/'),
        ], panel::version_fields()));

        if ($result['ok'] && !empty($result['data']['valid'])) {
            // The panel is also the only source of the MCP endpoint URL now (no
            // admin field for it): store it when this response carries one, and
            // keep whatever was stored before when it doesn't (an older panel
            // that predates this contract, or a transient omission).
            $mcpurl = $result['data']['mcpUrl'] ?? null;
            if (is_string($mcpurl) && panel::is_https_url($mcpurl)) {
                set_config('mcp_url', rtrim($mcpurl, '/'), 'local_mcpconnector');
            }

            // Validation is the only moment the site learns which panel it is
            // paired with — record it (and notice a change of panel) here, so
            // every caller benefits without repeating the bookkeeping.
            return [
                'status' => 'ok',
                'message' => '',
                'panelchanged' => self::note_fingerprint(),
            ];
        }

        $code = (string) ($result['error'] ?? '');
        if (!empty($result['data']['error']) && is_string($result['data']['error'])) {
            $code = (string) $result['data']['error'];
        }

        return [
            'status' => 'error',
            'message' => panel::error_message($code),
            'panelchanged' => false,
        ];
    }
}
