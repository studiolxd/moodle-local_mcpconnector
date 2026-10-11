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
 * Admin settings registration for Studio LXD.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// The dedicated capability gates every page; also let a holder without site:config
// (e.g. a manager) see the category and pages in the admin tree.
$managecap = 'local/mcpconnector:manage';
if ($hassiteconfig || has_capability($managecap, context_system::instance())) {
    // The 'Studio LXD' category — a heading, so it carries no link of its own.
    $ADMIN->add('localplugins', new admin_category(
        'local_mcpconnector_category',
        get_string('pluginname', 'local_mcpconnector')
    ));

    // License.
    $ADMIN->add('local_mcpconnector_category', new admin_externalpage(
        'local_mcpconnector',
        get_string('tab_license', 'local_mcpconnector'),
        new moodle_url('/local/mcpconnector/index.php'),
        $managecap
    ));

    // Services.
    $ADMIN->add('local_mcpconnector_category', new admin_externalpage(
        'local_mcpconnector_services',
        get_string('tab_services', 'local_mcpconnector'),
        new moodle_url('/local/mcpconnector/services.php'),
        $managecap
    ));

    // Users.
    $ADMIN->add('local_mcpconnector_category', new admin_externalpage(
        'local_mcpconnector_users',
        get_string('tab_users', 'local_mcpconnector'),
        new moodle_url('/local/mcpconnector/users.php'),
        $managecap
    ));

    // Keys.
    $ADMIN->add('local_mcpconnector_category', new admin_externalpage(
        'local_mcpconnector_keys',
        get_string('tab_keys', 'local_mcpconnector'),
        new moodle_url('/local/mcpconnector/keys.php'),
        $managecap
    ));

    // Chat.
    $ADMIN->add('local_mcpconnector_category', new admin_externalpage(
        'local_mcpconnector_chat',
        get_string('tab_chat', 'local_mcpconnector'),
        new moodle_url('/local/mcpconnector/chat.php'),
        $managecap
    ));

    // Health.
    $ADMIN->add('local_mcpconnector_category', new admin_externalpage(
        'local_mcpconnector_health',
        get_string('tab_health', 'local_mcpconnector'),
        new moodle_url('/local/mcpconnector/health.php'),
        $managecap
    ));

    // Settings: a regular admin settings page, so changes are logged in the
    // config changes report, appear in the admin search and get their defaults
    // applied on install. It keeps core's moodle/site:config requirement: these
    // switches decide who gets a key (administrators included).
    $settings = new admin_settingpage('local_mcpconnector_settings', get_string('tab_settings', 'local_mcpconnector'));
    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_mcpconnector/auto_sync_section',
            get_string('auto_sync_section', 'local_mcpconnector'),
            ''
        ));
        foreach (['admin', 'manager', 'editingteacher', 'teacher', 'student', 'user'] as $role) {
            $settings->add(new admin_setting_configcheckbox(
                'local_mcpconnector/auto_sync_' . $role,
                get_string('auto_sync_' . $role, 'local_mcpconnector'),
                get_string('auto_sync_' . $role . '_desc', 'local_mcpconnector'),
                0
            ));
        }

        $settings->add(new admin_setting_heading(
            'local_mcpconnector/keys_section',
            get_string('keys_section', 'local_mcpconnector'),
            ''
        ));
        $settings->add(new admin_setting_configtext(
            'local_mcpconnector/key_lifetime_days',
            get_string('key_lifetime_days', 'local_mcpconnector'),
            get_string('key_lifetime_days_desc', 'local_mcpconnector'),
            0,
            '/^\d+$/',
            6
        ));

        $settings->add(new admin_setting_heading(
            'local_mcpconnector/email_section',
            get_string('email_section', 'local_mcpconnector'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_mcpconnector/auto_email',
            get_string('auto_email', 'local_mcpconnector'),
            get_string('auto_email_desc', 'local_mcpconnector'),
            0
        ));
        $settings->add(new admin_setting_configtext(
            'local_mcpconnector/email_subject',
            get_string('email_subject', 'local_mcpconnector'),
            get_string('email_subject_desc', 'local_mcpconnector'),
            get_string('email_subject_default', 'local_mcpconnector'),
            PARAM_TEXT
        ));
        // Plain-text template with {$a->...} placeholders, sent as plain text.
        $settings->add(new admin_setting_configtextarea(
            'local_mcpconnector/email_body',
            get_string('email_body', 'local_mcpconnector'),
            get_string('email_body_desc', 'local_mcpconnector'),
            get_string('email_body_default', 'local_mcpconnector'),
            PARAM_RAW,
            '60',
            '12'
        ));

        $settings->add(new admin_setting_heading(
            'local_mcpconnector/telemetry_section',
            get_string('telemetry_section', 'local_mcpconnector'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_mcpconnector/telemetry_enabled',
            get_string('telemetry_enabled', 'local_mcpconnector'),
            get_string('telemetry_enabled_desc', 'local_mcpconnector'),
            0
        ));
    }
    $ADMIN->add('local_mcpconnector_category', $settings);
}
