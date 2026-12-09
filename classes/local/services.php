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
 * The plugin's role-scoped external services: definitions, provisioning and function lists.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class services {
    /**
     * Returns the MCP role services and their function whitelists.
     *
     * @return array<int,array{shortname:string,name:string,functions:string[]}>
     */
    public static function definitions(): array {
        return \local_mcpconnector\local\service_definitions::get();
    }

    /**
     * Ensures the SLXD services exist (creates missing ones only).
     *
     * @return int Number of services created.
     */
    public static function ensure(): int {
        global $DB;

        $created = 0;
        $now = time();

        // One query for all of them: several entry points call this on every load.
        $definitions = self::definitions();
        [$insql, $params] = $DB->get_in_or_equal(array_column($definitions, 'shortname'));
        $existing = array_flip($DB->get_fieldset_select('external_services', 'shortname', "shortname {$insql}", $params));

        foreach ($definitions as $service) {
            if (isset($existing[$service['shortname']])) {
                continue;
            }

            $record = new \stdClass();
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
            self::set_functions($serviceid, $service['functions']);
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
    public static function deprovision(string $reason): array {
        global $DB;

        // Revoke every live MCP key on the panel BEFORE wiping the local service/token
        // rows below (the license + panel secret authenticate this call). The result is
        // returned rather than swallowed — callers decide whether to surface it.
        try {
            $panel = panel::call('/api/moodle/keys/revoke-all', ['reason' => $reason]);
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
        foreach (self::definitions() as $definition) {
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
        // same convention as the per-user revoke path in keys::recalculate()).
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
    public static function restore_baseline(string $shortname): bool {
        global $DB;

        $definition = null;
        foreach (self::definitions() as $service) {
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

        self::set_functions((int) $record->id, $definition['functions']);
        return true;
    }

    /**
     * Updates the function whitelist for a service.
     *
     * @param int $serviceid
     * @param string[] $functions
     * @return void
     */
    public static function set_functions(int $serviceid, array $functions): void {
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
    public static function sync_all_functions(): void {
        foreach (self::definitions() as $service) {
            self::restore_baseline($service['shortname']);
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
     * Deliberately NOT called from self::ensure(): that runs
     * on every admin page, and would undo an administrator who unticks one of
     * these functions on the service edit page.
     *
     * @return int Number of service functions added.
     */
    public static function add_missing_plugin_functions(): int {
        return self::add_missing(
            fn(string $functionname): bool => strpos($functionname, 'local_mcpconnector_') === 0
        );
    }

    /**
     * Adds to every plugin service the given functions, of any component, where
     * its definition lists them and the service lacks them. For the upgrade
     * step of a release whose definitions gained functions of core or of other
     * plugins: same rules as self::add_missing_plugin_functions() — additive
     * only, and only functions this Moodle knows, so a function of a later
     * Moodle or of a plugin that is not installed is skipped, not an error.
     *
     * @param string[] $functionnames
     * @return int Number of service functions added.
     */
    public static function add_missing_functions(array $functionnames): int {
        $wanted = array_flip($functionnames);
        return self::add_missing(fn(string $functionname): bool => isset($wanted[$functionname]));
    }

    /**
     * Adds to every plugin service the functions of its definition that pass
     * $filter, that the service lacks and that this Moodle knows.
     *
     * @param callable $filter fn(string $functionname): bool
     * @return int Number of service functions added.
     */
    private static function add_missing(callable $filter): int {
        global $DB;

        $added = 0;
        $known = array_flip($DB->get_fieldset_select('external_functions', 'name', ''));
        foreach (self::definitions() as $definition) {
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
                if (isset($current[$functionname]) || !$filter($functionname)) {
                    continue;
                }
                // Only functions this Moodle knows, as in self::set_functions().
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
    public static function function_choices(): array {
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
     * Returns the role name from a SLXD service shortname.
     *
     * @param string $shortname
     * @return string
     */
    public static function role_of(string $shortname): string {
        $prefix = 'mcpconnector_';
        if (strpos($shortname, $prefix) === 0) {
            return substr($shortname, strlen($prefix));
        }

        return $shortname;
    }

    /**
     * Gets the human-readable name for a service.
     *
     * @param string $service Service shortname (e.g., 'mcpconnector_admin')
     * @return string
     */
    public static function display_name(string $service): string {
        $role = self::role_of($service);
        $stringkey = 'service_name_' . $role;

        if (get_string_manager()->string_exists($stringkey, 'local_mcpconnector')) {
            return get_string($stringkey, 'local_mcpconnector');
        }

        // Fallback to service shortname.
        return $service;
    }

    /**
     * The plugin services a user is assigned to, in definition order.
     *
     * @param int $userid
     * @return string[] Service shortnames.
     */
    public static function assigned(int $userid): array {
        global $DB;

        $idmap = self::id_map();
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
     * Maps a role name to the corresponding SLXD service shortname.
     *
     * @param string $role
     * @return string
     */
    public static function for_role(string $role): string {
        return 'mcpconnector_' . $role;
    }

    /**
     * Ensures a user is authorized for a service.
     *
     * @param int $userid
     * @param int $serviceid
     * @return void
     */
    public static function authorize_user(int $userid, int $serviceid): void {
        global $DB;

        if (
            $DB->record_exists('external_services_users', [
                'externalserviceid' => $serviceid,
                'userid' => $userid,
            ])
        ) {
            return;
        }

        $record = new \stdClass();
        $record->externalserviceid = $serviceid;
        $record->userid = $userid;
        $DB->insert_record('external_services_users', $record);
    }

    /**
     * Returns the external service id for a SLXD service shortname.
     *
     * @param string $shortname
     * @return int|null
     */
    public static function id(string $shortname): ?int {
        global $DB;

        $record = $DB->get_record('external_services', ['shortname' => $shortname], 'id', IGNORE_MISSING);
        return $record ? (int) $record->id : null;
    }

    /**
     * Returns all SLXD service ids that exist.
     *
     * @return int[]
     */
    public static function ids(): array {
        global $DB;

        $shortnames = array_column(self::definitions(), 'shortname');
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
    public static function id_map(): array {
        global $DB;

        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $shortnames = array_column(self::definitions(), 'shortname');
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
}
