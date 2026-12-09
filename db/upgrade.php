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
 * Upgrade steps for Studio LXD
 *
 * Documentation: {@link https://moodledev.io/docs/guides/upgrade}
 *
 * @package    local_mcpconnector
 * @category   upgrade
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_mcpconnector\local\license;
use local_mcpconnector\local\panel;
use local_mcpconnector\local\services;

/**
 * Execute the plugin upgrade steps from the given old version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_mcpconnector_upgrade($oldversion) {
    global $CFG, $DB;

    if ($oldversion < 2026012001) {
        services::ensure();

        if (get_config('local_mcpconnector', 'license_status') === false) {
            set_config('license_status', 'missing', 'local_mcpconnector');
        }

        if (get_config('local_mcpconnector', 'auto_sync') === false) {
            set_config('auto_sync', 0, 'local_mcpconnector');
        }
        if (get_config('local_mcpconnector', 'auto_email') === false) {
            set_config('auto_email', 0, 'local_mcpconnector');
        }
        if (get_config('local_mcpconnector', 'email_subject') === false) {
            set_config('email_subject', get_string('email_subject_default', 'local_mcpconnector'), 'local_mcpconnector');
        }
        if (get_config('local_mcpconnector', 'email_body') === false) {
            set_config('email_body', get_string('email_body_default', 'local_mcpconnector'), 'local_mcpconnector');
        }

        upgrade_plugin_savepoint(true, 2026012001, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026012002) {
        upgrade_plugin_savepoint(true, 2026012002, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026012003) {
        upgrade_plugin_savepoint(true, 2026012003, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026020500) {
        // Sync all service functions from generated definitions.
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026020500, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026071000) {
        // Panel API v2: local key metadata table (the panel no longer returns
        // key values or tokens, so the plugin tracks its own keys).
        $dbman = $DB->get_manager();

        $table = new xmldb_table('local_mcpconnector_keys');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('panelkeyid', XMLDB_TYPE_CHAR, '36', null, XMLDB_NOTNULL, null, null);
        $table->add_field('keylast4', XMLDB_TYPE_CHAR, '8', null, null, null, null);
        $table->add_field('roles', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'active');
        $table->add_field('sentat', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('panelkeyid', XMLDB_INDEX_UNIQUE, ['panelkeyid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // The v2 API authenticates with a license key + panel secret pair:
        // force re-verification with the new credentials.
        set_config('license_status', 'missing', 'local_mcpconnector');

        upgrade_plugin_savepoint(true, 2026071000, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026071005) {
        // Optional key expiry (key_lifetime_days setting).
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_mcpconnector_keys');
        $field = new xmldb_field('expiresat', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'sentat');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026071005, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026071400) {
        // New plugin webservice functions (update_module, create_module,
        // create_scorm): re-sync the role services so their function
        // whitelists pick them up.
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026071400, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026071401) {
        // 2.3 REGRESSION FIX. Adding db/services.php made Moodle's
        // post-upgrade sync treat our component-owned services as
        // file-managed: services absent from the file are DELETED together
        // with every token (lib/upgradelib.php, external_update_descriptions)
        // — which globally invalidated all MCP keys after installing 2.3.
        //
        // 1. Detach any surviving services from the component so the sync
        // never touches them again (custom services are ignored).
        $DB->set_field(
            'external_services',
            'component',
            null,
            ['component' => 'local_mcpconnector']
        );

        // 2. Recreate the services the 2.3 upgrade deleted (now detached).
        services::ensure();

        // 3. Register this plugin's external functions NOW (upgrade.php runs
        // BEFORE Moodle's own external_update_descriptions, so on the 2.3
        // upgrade the new functions were skipped by the whitelist sync).
        // Safe to call here: with no component-owned services left, its
        // deletion branch is a no-op.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');

        // 4. Whitelists complete, including the three 2.3 functions.
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026071401, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026071600) {
        // 2.5: new create_resource function. Register it now (upgrade.php runs
        // BEFORE Moodle's own external_update_descriptions — the 2.3 lesson)
        // and re-sync the role-service whitelists. Our services are custom
        // (component null), so the registration's deletion branch never
        // touches them.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026071600, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026071700) {
        // 2.6: create_quiz + import_questions. Same pattern as 2.5: register
        // the new functions inside the upgrade, then re-sync the whitelists.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026071700, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026071800) {
        // 2.7: add_random_questions + list_question_banks. Same pattern:
        // register the new functions inside the upgrade, then re-sync.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026071800, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026071900) {
        // 2.8: create_scale, update_assign, update_grade_item,
        // set_course_completion. Same pattern: register inside the upgrade,
        // then re-sync the whitelists.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026071900, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026072000) {
        // 2.9: purge_questions. Same pattern: register inside the upgrade,
        // then re-sync the whitelists.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026072000, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026072200) {
        // 2.11: update_grade_category + delete_grade_category. Same pattern:
        // register inside the upgrade, then re-sync the whitelists.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026072200, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026072300) {
        // 2.12: get_grade_categories. Same pattern: register inside the
        // upgrade, then re-sync the whitelists.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026072300, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026072500) {
        // 2.14: core calendar write functions (create/delete_calendar_events)
        // added to the role whitelists. Core functions are already registered;
        // only the service whitelists need a re-sync.
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026072500, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026073100) {
        // 2.20: issue_badge. Same pattern: register the new function inside
        // the upgrade, then re-sync the whitelists.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026073100, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026073200) {
        // 2.21: backup_course + restore_course. Same pattern: register the
        // new functions inside the upgrade, then re-sync the whitelists.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026073200, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026073300) {
        // 2.22: create_h5p + create_book + add_to_content_bank. Same pattern:
        // register the new functions inside the upgrade, then re-sync.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::sync_all_functions();

        upgrade_plugin_savepoint(true, 2026073300, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026091400) {
        // 1.2.0: keys remember the panel that minted them, so re-pairing the
        // site with another panel (or another license) can be detected and the
        // orphaned keys regenerated instead of failing silently.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_mcpconnector_keys');
        $field = new xmldb_field(
            'panelfingerprint',
            XMLDB_TYPE_CHAR,
            '64',
            null,
            null,
            null,
            null,
            'status'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Backfill: which panel do the keys already in the table belong to?
        // Ask the panel once — a site that moved between panels before this
        // release (the very case this feature exists for) has keys the current
        // panel has never heard of, and stamping them as current would hide
        // exactly the problem. A failure to reach the panel falls back to the
        // optimistic assumption so the upgrade never blocks or cries wolf.
        $fingerprint = license::fingerprint();
        if ($fingerprint !== '') {
            set_config('panel_fingerprint', $fingerprint, 'local_mcpconnector');

            $known = null;
            try {
                $list = panel::list_keys();
                if (
                    !empty($list['ok']) && empty($list['data']['truncated']) && isset($list['data']['keys'])
                        && is_array($list['data']['keys'])
                ) {
                    $known = [];
                    foreach ($list['data']['keys'] as $key) {
                        if (!empty($key['id'])) {
                            $known[] = (string) $key['id'];
                        }
                    }
                }
            } catch (Exception $e) {
                $known = null;
            }

            if ($known === null) {
                // Panel unreachable: assume the keys are the current panel's.
                $DB->set_field_select(
                    'local_mcpconnector_keys',
                    'panelfingerprint',
                    $fingerprint,
                    'panelfingerprint IS NULL'
                );
            } else if (!empty($known)) {
                [$insql, $params] = $DB->get_in_or_equal($known, SQL_PARAMS_NAMED);
                $DB->set_field_select(
                    'local_mcpconnector_keys',
                    'panelfingerprint',
                    $fingerprint,
                    "panelfingerprint IS NULL AND panelkeyid {$insql}",
                    $params
                );
            }

            // Whatever is still unstamped was minted for another panel.
            if (
                $DB->record_exists_select(
                    'local_mcpconnector_keys',
                    "status <> 'revoked' AND panelfingerprint IS NULL"
                )
            ) {
                set_config('panel_changed_at', time(), 'local_mcpconnector');
            }
        }

        upgrade_plugin_savepoint(true, 2026091400, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026092900) {
        // 1.3.4: installs made before this release created the services before
        // Moodle had registered this plugin's functions, so they were left
        // without any local_mcpconnector_*. Add the missing ones — additively,
        // keeping every change the administrator made to the services.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::add_missing_plugin_functions();

        upgrade_plugin_savepoint(true, 2026092900, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026101100) {
        // 1.4.0: indexes for the key table's status filters and the Keys tab's
        // newest-first listing.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_mcpconnector_keys');
        foreach (['status', 'timecreated'] as $name) {
            $index = new xmldb_index($name, XMLDB_INDEX_NOTUNIQUE, [$name]);
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }

        // 1.3.5 stopped asking for the panel URL, and the fingerprint kept
        // reading that empty setting: every key minted since was stamped ''
        // and panel-change detection was off. Those keys were minted by the
        // panel the site talks to now (nothing else could have minted them),
        // so they get its fingerprint.
        $fingerprint = license::fingerprint();
        if ($fingerprint !== '') {
            $DB->set_field('local_mcpconnector_keys', 'panelfingerprint', $fingerprint, ['panelfingerprint' => '']);
            $stored = (string) get_config('local_mcpconnector', 'panel_fingerprint');
            if ($stored === '') {
                set_config('panel_fingerprint', $fingerprint, 'local_mcpconnector');
            }
            if (
                (string) get_config('local_mcpconnector', 'chat_panelkeyid') !== ''
                && (string) get_config('local_mcpconnector', 'chat_panelfingerprint') === ''
            ) {
                set_config('chat_panelfingerprint', $fingerprint, 'local_mcpconnector');
            }
        }

        upgrade_plugin_savepoint(true, 2026101100, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026101101) {
        // 1.4.0: background jobs for async course backup/restore, and the new
        // local_mcpconnector_get_job function in the role services. Additive:
        // the services keep every change the administrator made.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_mcpconnector_jobs');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('type', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'queued');
        $table->add_field('params', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('result', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('error', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('timemodified', XMLDB_INDEX_NOTUNIQUE, ['timemodified']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::add_missing_plugin_functions();

        upgrade_plugin_savepoint(true, 2026101101, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026120400) {
        // 1.6.0: new local_mcpconnector_unenrol_user function in the role
        // services. Additive: the services keep every change the
        // administrator made.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::add_missing_plugin_functions();

        upgrade_plugin_savepoint(true, 2026120400, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026120800) {
        // 1.7.0: new local_mcpconnector_create_supervideo and
        // local_mcpconnector_update_supervideo functions in the role
        // services. Additive: the services keep every change the
        // administrator made.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::add_missing_plugin_functions();

        upgrade_plugin_savepoint(true, 2026120800, 'local', 'mcpconnector');
    }

    if ($oldversion < 2026120901) {
        // 1.8.0: settings of any activity, block, enrolment method, badge and
        // grade item through their own forms, activity content, course
        // structure, enrolments, permission overrides and badge criteria in
        // the role services, and the site settings (get/set_site_config) in
        // the administrator's service only, and the read-only
        // local_mcpconnector_get_grade_categories in the non-editing teacher's
        // too. Additive: the services keep every change the administrator made.
        //
        // The definitions also gained functions of core and of mod_customcert
        // that the services did not carry. Those are added to the existing
        // services too, under the same rules: only what the definition of each
        // service lists, only what this Moodle knows (the assignment overrides
        // need Moodle 5.3, mod_forum_mark_posts_read 5.0, set_read_state 5.3,
        // and the certificate ones mod_customcert), and nothing is removed.
        // services::ensure() only creates the services that are missing, with
        // their whole list; it never resyncs the ones that exist.
        require_once($CFG->libdir . '/upgradelib.php');
        external_update_descriptions('local_mcpconnector');
        services::ensure();
        services::add_missing_plugin_functions();
        services::add_missing_functions([
            'mod_assign_get_overrides',
            'mod_assign_save_overrides',
            'mod_assign_delete_overrides',
            'mod_customcert_list_issues',
            'mod_customcert_delete_issue',
            'mod_customcert_get_element_html',
            'mod_customcert_save_element',
            'mod_forum_mark_posts_read',
            'mod_forum_set_read_state',
        ]);

        upgrade_plugin_savepoint(true, 2026120901, 'local', 'mcpconnector');
    }

    return true;
}
