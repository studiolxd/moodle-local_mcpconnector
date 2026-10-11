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
 * The web-service tokens behind the users' MCP keys.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tokens {
    /**
     * Revokes tokens for a user and service.
     *
     * @param int $userid
     * @param int $serviceid
     * @return void
     */
    public static function revoke(int $userid, int $serviceid): void {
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
    public static function revoke_others(int $userid, int $serviceid): void {
        global $DB;

        $serviceids = services::ids();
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
    public static function revoke_all(int $userid): void {
        global $DB;

        $serviceids = services::ids();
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
     * with signature (int $tokentype, \stdClass $service, int $userid, \context $context,
     * int $validuntil = 0, string $iprestriction = '') — it requires the service RECORD,
     * unlike the legacy global external_generate_token() which accepted a service id.
     * The EXTERNAL_TOKEN_PERMANENT constant remains a global define in lib/moodlelib.php
     * on all supported branches; the guards below cover a hypothetical move to a class constant.
     *
     * @param int $serviceid
     * @param int $userid
     * @param \context $context
     * @param int $validuntil
     * @return string
     */
    public static function generate(int $serviceid, int $userid, \context $context, int $validuntil = 0): string {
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
    public static function rotate(int $userid, int $serviceid, int $validuntil = 0): string {
        global $CFG;

        require_once($CFG->dirroot . '/webservice/lib.php');

        $systemcontext = \context_system::instance();

        self::revoke($userid, $serviceid);

        return self::generate($serviceid, $userid, $systemcontext, $validuntil);
    }

    /**
     * Returns an existing token for a user/service pair.
     *
     * @param int $userid
     * @param int $serviceid
     * @return string|null
     */
    public static function get(int $userid, int $serviceid): ?string {
        global $DB;

        $record = $DB->get_record('external_tokens', [
            'userid' => $userid,
            'externalserviceid' => $serviceid,
        ], 'token', IGNORE_MISSING);

        return $record ? (string) $record->token : null;
    }
}
