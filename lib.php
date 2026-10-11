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
 * Library callbacks for the MCP Connector.
 *
 * Only Moodle callbacks live here; the plugin's code is in autoloaded classes
 * under classes/ (classes/local/ for the domain logic).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Legacy page callback for Moodle 4.2/4.3: the "no working license" warning.
 *
 * Moodle 4.4+ uses the hook registered in db/hooks.php instead and skips this
 * function because that hook is present (no deprecation notice).
 *
 * @return string HTML, or '' when there is nothing to say.
 */
function local_mcpconnector_before_standard_top_of_body_html(): string {
    return \local_mcpconnector\hook_callbacks::license_notice();
}
