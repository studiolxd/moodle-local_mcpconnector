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
 * Tests for what the admin pages rely on: the user selector, the audit events
 * and the privacy export of the plugin's user preference.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\selector\potential_users
 * @covers     \local_mcpconnector_trigger_key_event
 * @covers     \local_mcpconnector\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(selector\potential_users::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(privacy\provider::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('local_mcpconnector_trigger_key_event')]
final class admin_pages_support_test extends \advanced_testcase {
    /**
     * Loads the library and seeds the services.
     */
    private function require_lib(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/mcpconnector/lib.php');
        local_mcpconnector_ensure_services();
    }

    public function test_admin_selector_finds_admins_beyond_the_first_page_of_users(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->require_lib();
        $generator = $this->getDataGenerator();

        // Plenty of non-admins sorting before the admin: filtering admins after
        // the LIMIT used to return nothing at all.
        for ($i = 0; $i < 5; $i++) {
            $generator->create_user(['lastname' => 'Aaa' . $i]);
        }
        $admin = $generator->create_user(['lastname' => 'Zzz']);
        $CFG->siteadmins .= ',' . $admin->id;

        $selector = new selector\potential_users('addselect', [
            'service' => 'mcpconnector_admin',
            'context' => \context_system::instance(),
            'perpage' => 3,
        ]);
        $groups = $selector->find_users('');
        $found = $groups ? array_keys(reset($groups)) : [];

        $this->assertContains((int) $admin->id, array_map('intval', $found));
        foreach ($found as $userid) {
            $this->assertTrue(is_siteadmin($userid));
        }
    }

    public function test_key_actions_are_logged(): void {
        global $DB;
        $this->resetAfterTest();
        $this->require_lib();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $id = $DB->insert_record('local_mcpconnector_keys', (object) [
            'userid' => $user->id,
            'panelkeyid' => 'logged-key',
            'status' => 'active',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $row = $DB->get_record('local_mcpconnector_keys', ['id' => $id]);

        $sink = $this->redirectEvents();
        local_mcpconnector_trigger_key_event('key_revoked', $row);
        local_mcpconnector_trigger_key_event('key_regenerated', $row);
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(2, $events);
        $this->assertInstanceOf(event\key_revoked::class, $events[0]);
        $this->assertEquals($id, $events[0]->objectid);
        $this->assertEquals($user->id, $events[0]->relateduserid);
        $this->assertInstanceOf(event\key_regenerated::class, $events[1]);
        $this->assertNotEmpty($events[0]->get_description());
    }

    public function test_opt_out_preference_is_exported(): void {
        $this->resetAfterTest();
        $this->require_lib();
        $user = $this->getDataGenerator()->create_user();
        local_mcpconnector_set_user_optout((int) $user->id, 'mcpconnector_student', true);

        privacy\provider::export_user_preferences((int) $user->id);

        $writer = \core_privacy\local\request\writer::with_context(\context_system::instance());
        $prefs = $writer->get_user_preferences('local_mcpconnector');
        $this->assertSame('mcpconnector_student', $prefs->local_mcpconnector_optout->value);
    }
}
