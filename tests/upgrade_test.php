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

/**
 * Tests for the 1.4.0 upgrade step.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \xmldb_local_mcpconnector_upgrade
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_local_mcpconnector_upgrade')]
final class upgrade_test extends \advanced_testcase {
    public function test_keys_stamped_with_an_empty_fingerprint_get_the_current_panel(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/mcpconnector/lib.php');
        require_once($CFG->dirroot . '/local/mcpconnector/db/upgrade.php');
        require_once($CFG->libdir . '/upgradelib.php');
        $this->resetAfterTest();

        // A 1.3.5 site: no panel URL configured, so every key got ''.
        set_config('license_key', 'lic-1', 'local_mcpconnector');
        set_config('chat_panelkeyid', 'chat-key', 'local_mcpconnector');
        set_config('chat_panelfingerprint', '', 'local_mcpconnector');
        $user = $this->getDataGenerator()->create_user();
        foreach (['empty' => '', 'other' => str_repeat('a', 64)] as $id => $fingerprint) {
            $DB->insert_record('local_mcpconnector_keys', (object) [
                'userid' => $user->id,
                'panelkeyid' => $id,
                'status' => 'active',
                'panelfingerprint' => $fingerprint,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        // The savepoint refuses to "upgrade" to the version already installed.
        set_config('version', 2026092901, 'local_mcpconnector');
        xmldb_local_mcpconnector_upgrade(2026092901);

        $current = local_mcpconnector_panel_fingerprint();
        $this->assertSame($current, $DB->get_field('local_mcpconnector_keys', 'panelfingerprint', ['panelkeyid' => 'empty']));
        // A key really minted for another panel keeps its stamp.
        $this->assertSame(
            str_repeat('a', 64),
            $DB->get_field('local_mcpconnector_keys', 'panelfingerprint', ['panelkeyid' => 'other'])
        );
        $this->assertSame($current, get_config('local_mcpconnector', 'panel_fingerprint'));
        $this->assertSame($current, get_config('local_mcpconnector', 'chat_panelfingerprint'));
    }
}
