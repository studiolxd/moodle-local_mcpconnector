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
 * License management page for Studio LXD.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/mcpconnector/lib.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_mcpconnector');

$action = optional_param('action', '', PARAM_ALPHANUMEXT);
$serviceshortname = optional_param('service', '', PARAM_ALPHANUMEXT);
$notifications = [];

$created = local_mcpconnector_ensure_services();
if ($created > 0) {
    $notifications[] = [
        'message' => get_string('services_created', 'local_mcpconnector', $created),
        'type' => 'notifysuccess',
    ];
}

// The license and the panel secret decide which panel connection receives every
// MCP key and token this site issues — administrators' included — so changing
// them takes site configuration rights, not just the plugin's manage capability.
$canconfigure = has_capability('moodle/site:config', context_system::instance());

if ($action === 'save_license' && confirm_sesskey()) {
    require_capability('moodle/site:config', context_system::instance());

    $license = optional_param('license_key', '', PARAM_RAW_TRIMMED);
    $panelsecret = optional_param('panel_secret', '', PARAM_RAW_TRIMMED);

    if ($panelsecret !== '' || $license !== '') {
        \local_mcpconnector\event\license_updated::create(['context' => context_system::instance()])->trigger();
    }

    // Secrets are write-only: only overwrite when a new value is submitted, so a blank
    // field keeps the stored value instead of wiping it.
    if ($panelsecret !== '') {
        set_config('panel_secret', $panelsecret, 'local_mcpconnector');
    }
    if ($license !== '') {
        set_config('license_key', $license, 'local_mcpconnector');
    }

    // Validate the effective license (the freshly submitted one, or the stored one if blank).
    $effectivelicense = $license !== '' ? $license : local_mcpconnector_get_license_key();
    $result = local_mcpconnector_validate_license($effectivelicense);

    set_config('license_status', $result['status'], 'local_mcpconnector');
    set_config('license_checked_at', time(), 'local_mcpconnector');

    if ($result['message'] !== '') {
        set_config('license_last_error', $result['message'], 'local_mcpconnector');
    } else {
        unset_config('license_last_error', 'local_mcpconnector');
    }

    if ($result['status'] === 'ok') {
        // A validated license against a DIFFERENT panel orphans every key
        // minted so far: say so here, and again in the persistent notice.
        $message = !empty($result['panelchanged'])
            ? get_string('license_ok_panel_changed', 'local_mcpconnector')
            : get_string('license_ok', 'local_mcpconnector');
        redirect(
            $PAGE->url,
            $message,
            null,
            !empty($result['panelchanged'])
                ? \core\output\notification::NOTIFY_WARNING
                : \core\output\notification::NOTIFY_SUCCESS
        );
    } else {
        redirect(
            $PAGE->url,
            get_string('license_error', 'local_mcpconnector'),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
}

echo $OUTPUT->header();

if (!empty($notifications)) {
    foreach ($notifications as $notification) {
        echo $OUTPUT->notification($notification['message'], $notification['type']);
    }
}

local_mcpconnector_print_tabs('license');

$licensekey = (string) get_config('local_mcpconnector', 'license_key');
$panelsecret = (string) get_config('local_mcpconnector', 'panel_secret');
$licensestatus = (string) get_config('local_mcpconnector', 'license_status');
$licenseerror = (string) get_config('local_mcpconnector', 'license_last_error');
$checkedat = (int) get_config('local_mcpconnector', 'license_checked_at');

// Re-validate against the panel only when the cached status is stale or on
// explicit request. The synchronous signed HTTP call (up to 15s) used to run
// on EVERY page load — a slow/down panel froze the whole admin tab.
// An explicit re-check calls the panel and stores the verdict: POST + sesskey.
$recheck = optional_param('recheck', 0, PARAM_BOOL) && confirm_sesskey();
$licensecachettl = 600; // 10 minutes.
$licensestale = $checkedat === 0 || (time() - $checkedat) > $licensecachettl;

if ($licensekey !== '' && ($licensestale || $recheck)) {
    $result = local_mcpconnector_validate_license($licensekey);
    set_config('license_status', $result['status'], 'local_mcpconnector');
    set_config('license_checked_at', time(), 'local_mcpconnector');
    if ($result['message'] !== '') {
        set_config('license_last_error', $result['message'], 'local_mcpconnector');
    } else {
        unset_config('license_last_error', 'local_mcpconnector');
    }
    $licensestatus = $result['status'];
    $licenseerror = $result['message'];
    $checkedat = (int) get_config('local_mcpconnector', 'license_checked_at');
} else if ($licensekey === '' && $licensestatus !== 'missing') {
    set_config('license_status', 'missing', 'local_mcpconnector');
    unset_config('license_last_error', 'local_mcpconnector');
    $licensestatus = 'missing';
    $licenseerror = '';
}

if ($licensestatus !== 'ok') {
    echo $OUTPUT->notification(get_string('license_required', 'local_mcpconnector'), 'warning');
}

echo local_mcpconnector_render_panel_changed_notice();

echo $OUTPUT->heading(get_string('license_heading', 'local_mcpconnector'), 2);

$statuslabel = get_string('license_status_missing', 'local_mcpconnector');
if ($licensestatus === 'ok') {
    $statuslabel = get_string('license_status_ok', 'local_mcpconnector');
} else if ($licensestatus === 'error') {
    $statuslabel = get_string('license_status_error', 'local_mcpconnector');
}

echo html_writer::tag('p', get_string('license_status_label', 'local_mcpconnector', $statuslabel));

if ($checkedat > 0) {
    echo html_writer::tag('p', get_string('license_checked_at', 'local_mcpconnector', userdate($checkedat)));
}
if ($licensekey !== '') {
    echo html_writer::div(
        $OUTPUT->single_button(
            new moodle_url('/local/mcpconnector/index.php', ['recheck' => 1]),
            get_string('license_recheck', 'local_mcpconnector'),
            'post'
        )
    );
}

if (!empty($licenseerror) && $licensestatus !== 'ok') {
    echo $OUTPUT->notification(s($licenseerror), 'notifyproblem');
}

if (!$canconfigure) {
    echo $OUTPUT->notification(get_string('license_config_required', 'local_mcpconnector'), 'info');
    echo $OUTPUT->footer();
    die();
}

echo html_writer::tag('p', get_string('panel_pair_notice', 'local_mcpconnector'));

echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $PAGE->url,
    'class' => 'mb-4',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save_license']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);

// Secrets are never echoed back: the field is rendered empty and only overwrites
// the stored value when the admin types a new one.
echo html_writer::start_tag('p');
echo html_writer::tag('label', get_string('license_label', 'local_mcpconnector'), ['for' => 'local_mcpconnector_license']);
echo html_writer::empty_tag('input', [
    'type' => 'password',
    'name' => 'license_key',
    'id' => 'local_mcpconnector_license',
    'value' => '',
    'size' => 40,
    'autocomplete' => 'off',
]);
echo html_writer::end_tag('p');
echo html_writer::tag('p', get_string('license_help', 'local_mcpconnector'));
if ($licensekey !== '') {
    echo html_writer::tag('p', get_string('secret_keep_blank', 'local_mcpconnector'));
}

echo html_writer::start_tag('p');
echo html_writer::tag('label', get_string('panel_secret', 'local_mcpconnector'), ['for' => 'local_mcpconnector_panel_secret']);
echo html_writer::empty_tag('input', [
    'type' => 'password',
    'name' => 'panel_secret',
    'id' => 'local_mcpconnector_panel_secret',
    'value' => '',
    'size' => 40,
    'autocomplete' => 'off',
]);
echo html_writer::end_tag('p');
echo html_writer::tag('p', get_string('panel_secret_help', 'local_mcpconnector'));
if ($panelsecret !== '') {
    echo html_writer::tag('p', get_string('secret_keep_blank', 'local_mcpconnector'));
}

echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'value' => get_string('license_save', 'local_mcpconnector'),
    'class' => 'btn btn-primary',
]);
echo html_writer::end_tag('form');

echo $OUTPUT->footer();
