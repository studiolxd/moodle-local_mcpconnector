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

namespace local_mcpconnector\local;

/**
 * Guard rejections whose detail stays VISIBLE to API callers.
 *
 * invalid_parameter_exception($detail) buries the detail in debuginfo, which
 * Moodle only sends with debugging on — production callers just see the
 * generic "Invalid parameter value detected". Guards whose message matters
 * to the caller (e.g. "Grade category 23 not found in course 21") must put
 * it in the exception MESSAGE, which is what this throws.
 *
 * Every rejection is a real language string of this plugin (prefixed
 * 'error_'), so the message is translated for the site and the details —
 * ids, allowed values, what to do next — travel in $a. The callers are
 * mostly AI agents that act on that detail, so keep it in the string.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reject {
    /**
     * Throws a moodle_exception whose visible message is the given string.
     *
     * @param string $identifier String identifier in local_mcpconnector (error_*).
     * @param mixed $a Placeholder data for the string, if it needs any.
     * @return never
     */
    public static function because(string $identifier, $a = null): void {
        throw new \moodle_exception($identifier, 'local_mcpconnector', '', $a);
    }
}
