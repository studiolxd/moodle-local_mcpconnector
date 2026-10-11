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

use local_mcpconnector\local\license;

/**
 * Renderer for the MCP Connector admin pages.
 *
 * Each page's body is a renderable in this namespace with a template of the
 * same name (rendered by core from the class name); this class only adds the
 * pieces several pages share.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends \plugin_renderer_base {
    /**
     * The plugin's navigation tabs.
     *
     * @param string $current The current tab id.
     * @return string HTML
     */
    public function tabs(string $current): string {
        $tabs = [
            'license' => new \moodle_url('/local/mcpconnector/index.php'),
            'services' => new \moodle_url('/local/mcpconnector/services.php'),
            'users' => new \moodle_url('/local/mcpconnector/users.php'),
            'keys' => new \moodle_url('/local/mcpconnector/keys.php'),
            'chat' => new \moodle_url('/local/mcpconnector/chat.php'),
            'health' => new \moodle_url('/local/mcpconnector/health.php'),
            'settings' => new \moodle_url('/admin/settings.php', ['section' => 'local_mcpconnector_settings']),
        ];
        $objects = [];
        foreach ($tabs as $id => $url) {
            $objects[] = new \tabobject($id, $url, get_string('tab_' . $id, 'local_mcpconnector'));
        }
        return $this->render(new \tabtree($objects, $current));
    }

    /**
     * The "your keys belong to another panel" warning, with the bulk
     * regeneration button, when there is something to warn about.
     *
     * Printed on the License, Keys and Chat tabs: the admin who re-paired the
     * site sees it where they did it, and again where the keys live.
     *
     * @return string HTML, or '' when every live key matches the current panel.
     */
    public function panel_changed_notice(): string {
        $count = license::count_foreign_keys();
        if ($count === 0) {
            return '';
        }

        $content = $this->render_from_template('local_mcpconnector/panel_changed_notice', [
            'message' => get_string('panel_changed_warning', 'local_mcpconnector', $count),
            'actionurl' => (new \moodle_url('/local/mcpconnector/keys.php'))->out(false),
            'sesskey' => sesskey(),
        ]);
        return $this->output->notification($content, 'warning', false);
    }
}
