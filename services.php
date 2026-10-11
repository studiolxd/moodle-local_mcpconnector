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
 * Services management page for Studio LXD.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_mcpconnector\local\panel;
use local_mcpconnector\local\services;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_mcpconnector_services');

$action = optional_param('action', '', PARAM_ALPHANUMEXT);
$serviceshortname = optional_param('service', '', PARAM_ALPHANUMEXT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

// Handle restore service action (irreversible: it overwrites the function whitelist).
if ($action === 'restore_service' && confirm_sesskey()) {
    if (!$confirm) {
        $continueurl = new moodle_url($PAGE->url, [
            'action' => 'restore_service',
            'service' => $serviceshortname,
            'confirm' => 1,
            'sesskey' => sesskey(),
        ]);
        $cancelurl = new moodle_url('/local/mcpconnector/services.php');
        echo $OUTPUT->header();
        echo $PAGE->get_renderer('local_mcpconnector')->tabs('services');
        echo $OUTPUT->confirm(
            get_string('service_restore_confirm', 'local_mcpconnector', $serviceshortname),
            $continueurl,
            $cancelurl
        );
        echo $OUTPUT->footer();
        return;
    }

    if ($serviceshortname !== '' && services::restore_baseline($serviceshortname)) {
        redirect(
            $PAGE->url,
            get_string('service_restored', 'local_mcpconnector', $serviceshortname),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } else {
        redirect(
            $PAGE->url,
            get_string('service_restore_failed', 'local_mcpconnector'),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
}

// Handle deprovision action (irreversible: revokes every panel key and wipes
// every service/token this plugin has created, but keeps the plugin's
// license/panel connection intact so it can re-provision on its own).
if ($action === 'deprovision' && confirm_sesskey()) {
    // Revokes every key on the site, administrators' included.
    require_capability('moodle/site:config', context_system::instance());

    if (!$confirm) {
        $continueurl = new moodle_url($PAGE->url, [
            'action' => 'deprovision',
            'confirm' => 1,
            'sesskey' => sesskey(),
        ]);
        $cancelurl = new moodle_url('/local/mcpconnector/services.php');
        echo $OUTPUT->header();
        echo $PAGE->get_renderer('local_mcpconnector')->tabs('services');
        echo $OUTPUT->confirm(
            get_string('deprovision_confirm', 'local_mcpconnector'),
            $continueurl,
            $cancelurl
        );
        echo $OUTPUT->footer();
        return;
    }

    $result = services::deprovision('manual_deprovision');
    \local_mcpconnector\event\services_deprovisioned::create(['context' => context_system::instance()])->trigger();

    if (!$result['panel']['ok']) {
        redirect(
            $PAGE->url,
            get_string(
                'deprovision_panel_warning',
                'local_mcpconnector',
                panel::error_message((string) ($result['panel']['error'] ?? ''))
            ),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    } else {
        redirect(
            $PAGE->url,
            get_string('deprovision_success', 'local_mcpconnector', $result['servicesremoved']),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

$renderer = $PAGE->get_renderer('local_mcpconnector');

echo $OUTPUT->header();
echo $renderer->tabs('services');
echo $renderer->render(new \local_mcpconnector\output\services_page());
echo $OUTPUT->footer();
