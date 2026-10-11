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

namespace local_mcpconnector\output;

use local_mcpconnector\local\panel;

/**
 * The Health tab: what support asks first, on one screen.
 *
 * Everything shown is read locally (the License tab owns the live panel
 * re-check), so the page is instant even when the panel is down.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class health_page implements \renderable, \templatable {
    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $CFG, $DB;

        $never = get_string('never');
        $config = get_config('local_mcpconnector');
        $checkedat = (int) ($config->license_checked_at ?? 0);

        $keys = ['active' => 0, 'suspended' => 0, 'revoked' => 0];
        $counts = $DB->get_records_sql("SELECT status, COUNT(*) AS c FROM {local_mcpconnector_keys} GROUP BY status");
        foreach ($counts as $row) {
            $keys[$row->status] = (int) $row->c;
        }
        $keys['expired'] = (int) $DB->count_records_select(
            'local_mcpconnector_keys',
            "status = 'active' AND expiresat > 0 AND expiresat < ?",
            [time()]
        );

        $task = $DB->get_record('task_scheduled', [
            'component' => 'local_mcpconnector',
            'classname' => '\\local_mcpconnector\\task\\sync_users',
        ]);

        $autoservices = [];
        foreach (['admin', 'manager', 'editingteacher', 'teacher', 'student', 'user'] as $service) {
            if (!empty($config->{'auto_sync_' . $service})) {
                $autoservices[] = $service;
            }
        }

        $info = \core_plugin_manager::instance()->get_plugin_info('local_mcpconnector');
        $telemetryon = !empty($config->telemetry_enabled);
        $sentat = (int) ($config->telemetry_sent_at ?? 0);
        $licensestatus = (string) ($config->license_status ?? '');

        return [
            'panelok' => $licensestatus === 'ok',
            'panelstatus' => $licensestatus === 'ok' ? get_string('license_status_ok', 'local_mcpconnector') : $licensestatus,
            'panelerror' => $licensestatus !== 'ok' ? (string) ($config->license_last_error ?? '') : '',
            'rows' => [
                [
                    'label' => get_string('health_panel_checked', 'local_mcpconnector'),
                    'value' => $checkedat ? userdate($checkedat) : $never,
                ],
                ['label' => get_string('panel_url', 'local_mcpconnector'), 'value' => panel::base_url()],
                [
                    'label' => get_string('health_keys', 'local_mcpconnector'),
                    'value' => get_string('health_keys_detail', 'local_mcpconnector', (object) $keys),
                ],
                [
                    'label' => get_string('health_last_sync', 'local_mcpconnector'),
                    'value' => !empty($task->lastruntime) ? userdate((int) $task->lastruntime) : $never,
                ],
                [
                    'label' => get_string('health_auto_sync', 'local_mcpconnector'),
                    'value' => $autoservices === [] ? get_string('no') : implode(', ', $autoservices),
                ],
                [
                    'label' => get_string('health_versions', 'local_mcpconnector'),
                    'value' => 'plugin ' . ($info->release ?? '?') . ' · Moodle ' . $CFG->release . ' · PHP ' . PHP_VERSION,
                ],
                [
                    'label' => get_string('health_telemetry', 'local_mcpconnector'),
                    'value' => get_string($telemetryon ? 'yes' : 'no') . ' — '
                        . get_string('health_telemetry_last', 'local_mcpconnector') . ' '
                        . ($sentat ? userdate($sentat) : $never),
                ],
            ],
            'telemetryon' => $telemetryon,
            'actionurl' => (new \moodle_url('/local/mcpconnector/health.php'))->out(false),
            'sesskey' => sesskey(),
        ];
    }
}
