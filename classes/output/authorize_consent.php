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
 * The OAuth consent screen: who is asking, as whom, with which role.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class authorize_consent implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param string $state The signed state, posted back on consent.
     * @param string $username The signed-in user's full name.
     * @param string $rolename The service the token is for, in words.
     */
    public function __construct(
        /** @var string The signed state. */
        private string $state,
        /** @var string The signed-in user's full name. */
        private string $username,
        /** @var string The service the token is for. */
        private string $rolename
    ) {
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $SITE;

        return [
            'intro' => get_string('authorize_intro', 'local_mcpconnector', (object) [
                'name' => s($this->username),
                'role' => s($this->rolename),
                'site' => format_string($SITE->fullname, true, ['context' => \context_system::instance()]),
            ]),
            'state' => $this->state,
            'actionurl' => (new \moodle_url('/local/mcpconnector/authorize.php'))->out(false),
            'sesskey' => sesskey(),
        ];
    }
}
