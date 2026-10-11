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

namespace local_mcpconnector;

use core\hook\output\before_standard_top_of_body_html_generation;

/**
 * Hook callbacks for the MCP Connector.
 *
 * Kept free of lib.php on purpose: the page hook runs on every page for every
 * user, and only a site administrator on an admin page can ever see its output.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Adds the "no working license" warning to Site administration pages.
     *
     * @param before_standard_top_of_body_html_generation $hook
     */
    public static function before_standard_top_of_body_html_generation(
        before_standard_top_of_body_html_generation $hook
    ): void {
        $hook->add_html(self::license_notice());
    }

    /**
     * Warns a site administrator, on every Site administration page, while the
     * plugin has no working license — including Notifications, where an admin
     * lands right after install/upgrade.
     *
     * Shared by the hook above (Moodle 4.4+) and the legacy lib.php callback
     * that Moodle 4.2/4.3 still call; 4.4+ ignores the legacy one because the
     * hook is registered.
     *
     * @return string HTML, or '' when there is nothing to say.
     */
    public static function license_notice(): string {
        global $PAGE, $OUTPUT;

        if (
            !is_siteadmin()
            || $PAGE->pagelayout !== 'admin'
            || get_config('local_mcpconnector', 'license_status') === 'ok'
        ) {
            return '';
        }

        $licenseurl = new \moodle_url('/local/mcpconnector/index.php');
        if ($PAGE->has_set_url() && $PAGE->url->compare($licenseurl, URL_MATCH_BASE)) {
            // Already shown inline on the License tab itself.
            return '';
        }

        $link = \html_writer::link($licenseurl, get_string('tab_license', 'local_mcpconnector'));
        return $OUTPUT->notification(get_string('license_admin_notice', 'local_mcpconnector', $link), 'warning');
    }
}
