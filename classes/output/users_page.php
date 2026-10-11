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

/**
 * The Users tab: who holds a service, who could, and the buttons between.
 *
 * The two lists are core user selectors (with their own AJAX search); this
 * page only lays them out around the plugin's actions.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class users_page implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \single_select $serviceselect The service picker.
     * @param \user_selector_base $existing Users holding the service.
     * @param \user_selector_base $potential Users who could get it.
     */
    public function __construct(
        /** @var \single_select The service picker. */
        private \single_select $serviceselect,
        /** @var \user_selector_base Users holding the service. */
        private \user_selector_base $existing,
        /** @var \user_selector_base Users who could get it. */
        private \user_selector_base $potential
    ) {
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $PAGE;

        return [
            'serviceselect' => $output->render($this->serviceselect),
            'existing' => $this->existing->display(true),
            'potential' => $this->potential->display(true),
            'actionurl' => $PAGE->url->out(false),
            'sesskey' => sesskey(),
        ];
    }
}
