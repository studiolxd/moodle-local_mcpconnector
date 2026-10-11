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
 * Privacy API provider for Studio LXD.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_mcpconnector\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use context;
use context_system;

/**
 * Privacy provider for local_mcpconnector.
 *
 * The plugin stores MCP key METADATA locally (local_mcpconnector_keys: panel key
 * id, last4, roles, status — never key values or tokens) and sends user data
 * to the external MCP panel service. Moodle core tables it drives
 * (external_tokens, external_services_users) are handled by the core_external
 * privacy provider.
 *
 * The chat identity adds nothing to declare: it is a service account, not a
 * person, and what the plugin keeps about it (its user id, role and panel key
 * id) is site configuration rather than user data.
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Returns metadata about user data managed by this plugin.
     *
     * @param collection $collection The initialised collection to add items to.
     * @return collection A listing of user data stored through this system.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_mcpconnector_keys', [
            'userid' => 'privacy:metadata:localkeys:userid',
            'panelkeyid' => 'privacy:metadata:localkeys:panelkeyid',
            'keylast4' => 'privacy:metadata:localkeys:keylast4',
            'roles' => 'privacy:metadata:localkeys:roles',
            'status' => 'privacy:metadata:localkeys:status',
            'panelfingerprint' => 'privacy:metadata:localkeys:panelfingerprint',
            'sentat' => 'privacy:metadata:localkeys:sentat',
            'expiresat' => 'privacy:metadata:localkeys:expiresat',
            'timecreated' => 'privacy:metadata:localkeys:timecreated',
            'timemodified' => 'privacy:metadata:localkeys:timemodified',
        ], 'privacy:metadata:localkeys');

        // Exactly what the panel receives (key creation and the OAuth delivery):
        // the key VALUE is emailed by Moodle itself and never leaves the site
        // otherwise, and the email address is not sent at all.
        $collection->add_external_location_link('slxd.app', [
            'userid' => 'privacy:metadata:moodlemcp:userid',
            'fullname' => 'privacy:metadata:moodlemcp:fullname',
            'token' => 'privacy:metadata:moodlemcp:token',
            'roles' => 'privacy:metadata:moodlemcp:roles',
            'expiresat' => 'privacy:metadata:moodlemcp:expiresat',
        ], 'privacy:metadata:moodlemcp');

        $collection->add_database_table('local_mcpconnector_jobs', [
            'userid' => 'privacy:metadata:jobs:userid',
            'type' => 'privacy:metadata:jobs:type',
            'status' => 'privacy:metadata:jobs:status',
            'params' => 'privacy:metadata:jobs:params',
            'result' => 'privacy:metadata:jobs:result',
            'error' => 'privacy:metadata:jobs:error',
            'timecreated' => 'privacy:metadata:jobs:timecreated',
            'timemodified' => 'privacy:metadata:jobs:timemodified',
        ], 'privacy:metadata:jobs');

        $collection->add_user_preference(
            'local_mcpconnector_optout',
            'privacy:metadata:preference:optout'
        );

        return $collection;
    }

    /**
     * Exports the user's plugin preferences.
     *
     * @param int $userid The user whose preferences are exported.
     */
    public static function export_user_preferences(int $userid): void {
        $value = get_user_preferences('local_mcpconnector_optout', null, $userid);
        if ($value !== null) {
            writer::export_user_preference(
                'local_mcpconnector',
                'local_mcpconnector_optout',
                $value,
                get_string('privacy:metadata:preference:optout', 'local_mcpconnector')
            );
        }
    }

    /**
     * Key rows live at system context — return it when the user has any.
     *
     * @param int $userid The user to search.
     * @return contextlist The contexts containing the user's data.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        if (
            $DB->record_exists('local_mcpconnector_keys', ['userid' => $userid])
            || $DB->record_exists('local_mcpconnector_jobs', ['userid' => $userid])
        ) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Adds every user with key metadata when the system context is queried.
     *
     * @param userlist $userlist The userlist to add users to.
     */
    public static function get_users_in_context(userlist $userlist): void {
        if (!$userlist->get_context() instanceof context_system) {
            return;
        }
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {local_mcpconnector_keys}',
            []
        );
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {local_mcpconnector_jobs}',
            []
        );
    }

    /**
     * Exports the user's key metadata under the plugin path.
     *
     * @param approved_contextlist $contextlist The approved contexts to export.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_system) {
                continue;
            }
            $userid = (int) $contextlist->get_user()->id;
            $rows = $DB->get_records('local_mcpconnector_keys', ['userid' => $userid]);
            $jobs = $DB->get_records('local_mcpconnector_jobs', ['userid' => $userid]);
            if (!$rows && !$jobs) {
                continue;
            }
            $jobdata = array_values(array_map(static function ($job) {
                return (object) [
                    'type' => $job->type,
                    'status' => $job->status,
                    'params' => $job->params,
                    'result' => $job->result,
                    'error' => $job->error,
                    'timecreated' => userdate($job->timecreated),
                    'timemodified' => userdate($job->timemodified),
                ];
            }, $jobs));
            $data = array_values(array_map(static function ($row) {
                return (object) [
                    'panelkeyid' => $row->panelkeyid,
                    'keylast4' => $row->keylast4,
                    'roles' => $row->roles,
                    'status' => $row->status,
                    'sentat' => $row->sentat ? userdate($row->sentat) : null,
                    'expiresat' => $row->expiresat ? userdate($row->expiresat) : null,
                    'timecreated' => userdate($row->timecreated),
                    'timemodified' => userdate($row->timemodified),
                ];
            }, $rows));
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_mcpconnector')],
                (object) ['keys' => $data, 'jobs' => $jobdata]
            );
        }
    }

    /**
     * Deletes every key row when the system context is wiped.
     *
     * @param context $context The context to delete for.
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        if ($context instanceof context_system) {
            // Same as the per-user paths: a row is never dropped while its key
            // still works on the panel, out of reach of this site.
            $userids = $DB->get_fieldset_sql(
                "SELECT DISTINCT userid FROM {local_mcpconnector_keys} WHERE status <> 'revoked'"
            );
            foreach ($userids as $userid) {
                self::revoke_external_keys((int) $userid);
            }
            $DB->delete_records('local_mcpconnector_keys');
            $DB->delete_records('local_mcpconnector_jobs');
        }
    }

    /**
     * Deletes the user's key rows.
     *
     * @param approved_contextlist $contextlist The approved contexts to delete.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_system) {
                $userid = (int) $contextlist->get_user()->id;
                self::revoke_external_keys($userid);
                $DB->delete_records('local_mcpconnector_keys', ['userid' => $userid]);
                $DB->delete_records('local_mcpconnector_jobs', ['userid' => $userid]);
            }
        }
    }

    /**
     * Best-effort revocation of the user's keys on the external MCP panel.
     *
     * A privacy request must not fail if the panel is unreachable, so the panel
     * error is swallowed here — the local rows are removed either way.
     *
     * @param int $userid
     */
    private static function revoke_external_keys(int $userid): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/mcpconnector/lib.php');
        try {
            local_mcpconnector_delete_user_keys($userid);
        } catch (\Throwable $e) {
            debugging('local_mcpconnector: privacy deletion could not revoke panel keys for user '
                . $userid . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Deletes key rows for the approved users.
     *
     * @param approved_userlist $userlist The approved users to delete.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        if (!$userlist->get_context() instanceof context_system) {
            return;
        }
        $userids = $userlist->get_userids();
        if ($userids) {
            foreach ($userids as $userid) {
                self::revoke_external_keys((int) $userid);
            }
            [$insql, $params] = $DB->get_in_or_equal($userids);
            $DB->delete_records_select('local_mcpconnector_keys', "userid $insql", $params);
            $DB->delete_records_select('local_mcpconnector_jobs', "userid $insql", $params);
        }
    }
}
