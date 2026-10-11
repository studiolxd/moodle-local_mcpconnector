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

use local_mcpconnector\local\services;

/**
 * The Services tab: the role services, their state and the deprovision action.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class services_page implements \renderable, \templatable {
    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $idmap = services::id_map();
        $rows = [];
        foreach (services::definitions() as $definition) {
            $shortname = $definition['shortname'];
            $rows[] = [
                'shortname' => $shortname,
                'label' => services::display_name($shortname),
                'exists' => isset($idmap[$shortname]),
                'editurl' => (new \moodle_url('/local/mcpconnector/service.php', ['service' => $shortname]))->out(false),
            ];
        }

        return [
            'rows' => $rows,
            'actionurl' => (new \moodle_url('/local/mcpconnector/services.php'))->out(false),
            'sesskey' => sesskey(),
        ];
    }
}
