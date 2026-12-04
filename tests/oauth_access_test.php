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

use local_mcpconnector\local\oauth;
use local_mcpconnector\local\services;
use local_mcpconnector\local\sync;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_mcpconnector\local\oauth::class)]
/**
 * Tests for who may connect through OAuth: only users the administrator gave
 * access, by hand or through the automatic sync of their role.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\oauth::service_for_user
 */
final class oauth_access_test extends \advanced_testcase {
    /**
     * Seeds the services and validates a license.
     */
    private function setup_plugin(): void {
        set_config('license_key', 'lic-test', 'local_mcpconnector');
        set_config('license_status', 'ok', 'local_mcpconnector');
        set_config('panel_secret', 'secret', 'local_mcpconnector');
        services::ensure();
    }

    /**
     * Asserts that the user is refused with the given error.
     *
     * @param int $userid
     * @param string $errorcode
     */
    private function assert_refused(int $userid, string $errorcode): void {
        try {
            oauth::service_for_user($userid);
            $this->fail('OAuth access must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
    }

    public function test_signing_in_does_not_grant_access(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_plugin();
        $user = $this->getDataGenerator()->create_user();

        $this->assert_refused((int) $user->id, 'authorize_error_not_assigned');
        $this->assertFalse($DB->record_exists('external_services_users', ['userid' => $user->id]));
    }

    public function test_a_user_assigned_by_the_administrator_connects_to_their_main_service(): void {
        $this->resetAfterTest();
        $this->setup_plugin();
        $idmap = services::id_map();
        $user = $this->getDataGenerator()->create_user();
        services::authorize_user((int) $user->id, $idmap['mcpconnector_student']);
        services::authorize_user((int) $user->id, $idmap['mcpconnector_editingteacher']);

        [$service, $roles] = oauth::service_for_user((int) $user->id);

        $this->assertSame('mcpconnector_editingteacher', $service);
        $this->assertEqualsCanonicalizing(['editingteacher', 'student'], $roles);
    }

    public function test_auto_sync_covers_the_user_only_once_they_consent(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_plugin();
        set_config('auto_sync_student', 1, 'local_mcpconnector');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        $DB->delete_records('task_adhoc');

        // The consent page only works the answer out.
        [$service] = oauth::service_for_user((int) $user->id, false);
        $this->assertSame('mcpconnector_student', $service);
        $this->assertFalse($DB->record_exists('external_services_users', ['userid' => $user->id]));

        // Consent given: the user is synced as the scheduled sync would.
        \curl::mock_response(json_encode(['id' => 'oauth-key', 'keyLast4' => 'abcd', 'mcpKey' => 'mcp_value']));
        set_config('auto_email', 1, 'local_mcpconnector');
        $sink = $this->redirectEmails();
        [$service] = oauth::service_for_user((int) $user->id);
        $sink->close();

        $this->assertSame('mcpconnector_student', $service);
        $this->assertTrue($DB->record_exists('external_services_users', ['userid' => $user->id]));
    }

    public function test_a_user_the_administrator_removed_stays_out(): void {
        $this->resetAfterTest();
        $this->setup_plugin();
        set_config('auto_sync_student', 1, 'local_mcpconnector');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        sync::set_optout((int) $user->id, null, true);

        $this->assert_refused((int) $user->id, 'authorize_error_not_assigned');
    }

    public function test_deny_hands_back_the_panel_callback(): void {
        $this->resetAfterTest();
        $this->setup_plugin();

        \curl::mock_response(json_encode(['callbackUrl' => 'https://mcp.example.com/mcp/callback?denied=abc']));

        $this->assertSame('https://mcp.example.com/mcp/callback?denied=abc', oauth::deny('state.sig', 'cancelled'));
    }

    public function test_a_refused_deny_leaves_the_message_to_moodle(): void {
        $this->resetAfterTest();
        $this->setup_plugin();

        // Already delivered, expired, another connection...: the panel says no.
        \curl::mock_response(json_encode(['error' => 'invalid_state']));

        $this->assertNull(oauth::deny('state.sig', 'no_access'));
        $this->assertDebuggingCalled();
    }

    public function test_guest_is_never_allowed(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setup_plugin();

        $this->assert_refused((int) $CFG->siteguest, 'authorize_error_not_eligible');
    }
}
