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
 * Health tab: connection state, keys by status, sync and versions at a
 * glance — everything support asks for, on one page.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_mcpconnector\local\panel;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_mcpconnector_health');

$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'sendtelemetry' && confirm_sesskey()) {
    $result = panel::send_telemetry(true);
    redirect(
        $PAGE->url,
        $result['ok']
            ? get_string('health_telemetry_sent', 'local_mcpconnector')
            : get_string('health_telemetry_failed', 'local_mcpconnector', s((string) $result['error'])),
        null,
        $result['ok']
            ? \core\output\notification::NOTIFY_SUCCESS
            : \core\output\notification::NOTIFY_ERROR
    );
}

echo $OUTPUT->header();
$renderer = $PAGE->get_renderer('local_mcpconnector');
echo $renderer->tabs('health');
echo $renderer->render(new \local_mcpconnector\output\health_page());

echo $OUTPUT->footer();
