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
 * The License tab: validation status and the license/secret form.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class license_page implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param string $status Stored status: ok, error or missing.
     * @param int $checkedat When the panel last answered (0 = never).
     * @param string $error The last validation error, '' for none.
     * @param bool $haslicense Whether a license key is stored.
     * @param bool $hassecret Whether a panel secret is stored.
     * @param bool $canconfigure Whether the viewer may change them (moodle/site:config).
     */
    public function __construct(
        /** @var string Stored status. */
        private string $status,
        /** @var int When the panel last answered. */
        private int $checkedat,
        /** @var string The last validation error. */
        private string $error,
        /** @var bool Whether a license key is stored. */
        private bool $haslicense,
        /** @var bool Whether a panel secret is stored. */
        private bool $hassecret,
        /** @var bool Whether the viewer may change them. */
        private bool $canconfigure
    ) {
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $known = ['ok', 'error'];
        return [
            'statuslabel' => get_string(
                'license_status_' . (in_array($this->status, $known, true) ? $this->status : 'missing'),
                'local_mcpconnector'
            ),
            'checkedat' => $this->checkedat > 0 ? userdate($this->checkedat) : '',
            'error' => $this->status !== 'ok' ? $this->error : '',
            'haslicense' => $this->haslicense,
            'hassecret' => $this->hassecret,
            'canconfigure' => $this->canconfigure,
            'actionurl' => (new \moodle_url('/local/mcpconnector/index.php'))->out(false),
            'sesskey' => sesskey(),
        ];
    }
}
