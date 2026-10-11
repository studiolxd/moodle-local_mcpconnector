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
 * Tests for the chat identity's Moodle side: the service account, its role and
 * the status the Chat tab reads back.
 *
 * Everything here stops short of the panel — registering the key is a signed
 * HTTP call — so what is pinned down is the part an administrator can break by
 * hand: deleting the account, taking its role away, dropping its token.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector_chat_ensure_user
 * @covers     \local_mcpconnector_chat_repair_user
 * @covers     \local_mcpconnector_chat_auth_is_usable
 * @covers     \local_mcpconnector_chat_assign_role
 * @covers     \local_mcpconnector_chat_status
 * @covers     \local_mcpconnector_chat_role_options
 * @covers     \local_mcpconnector_panel_list_keys
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('local_mcpconnector_chat_ensure_user')]
#[\PHPUnit\Framework\Attributes\CoversFunction('local_mcpconnector_chat_repair_user')]
#[\PHPUnit\Framework\Attributes\CoversFunction('local_mcpconnector_chat_auth_is_usable')]
#[\PHPUnit\Framework\Attributes\CoversFunction('local_mcpconnector_chat_assign_role')]
#[\PHPUnit\Framework\Attributes\CoversFunction('local_mcpconnector_chat_status')]
#[\PHPUnit\Framework\Attributes\CoversFunction('local_mcpconnector_chat_role_options')]
#[\PHPUnit\Framework\Attributes\CoversFunction('local_mcpconnector_panel_list_keys')]
final class chat_identity_test extends \advanced_testcase {
    /**
     * Loads the plugin library and seeds its services.
     */
    private function require_lib(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/mcpconnector/lib.php');
        local_mcpconnector_ensure_services();
    }

    public function test_service_account_has_no_interactive_access(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $user = local_mcpconnector_chat_ensure_user();

        $this->assertSame(LOCAL_MCPCONNECTOR_CHAT_USERNAME, $user->username);
        // The sentinel core uses for "there is no usable password here": this,
        // and not the authentication method, is what keeps the account out.
        $this->assertSame(AUTH_PASSWORD_NOT_CACHED, $user->password);
        $this->assertSame(LOCAL_MCPCONNECTOR_CHAT_EMAIL, $user->email);
        // A reserved TLD: the address can never be delivered to a real person.
        $this->assertStringEndsWith('.invalid', $user->email);
        $this->assertEquals(1, $user->emailstop);
    }

    public function test_service_account_uses_an_enabled_authentication_method(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $user = local_mcpconnector_chat_ensure_user();

        $this->assertSame(LOCAL_MCPCONNECTOR_CHAT_AUTH, $user->auth);
        // NOT 'nologin': Moodle reads that as a disabled account and the
        // web-service layer refuses its token ('wsaccessusernologin'), which is
        // exactly what broke every 1.3.0 install.
        $this->assertNotSame('nologin', $user->auth);
        $this->assertTrue(is_enabled_auth($user->auth));
        $this->assertTrue(local_mcpconnector_chat_auth_is_usable($user->auth));
    }

    public function test_nologin_is_never_considered_usable(): void {
        $this->resetAfterTest();
        $this->require_lib();

        // Core keeps 'nologin' in its always-on list, so is_enabled_auth() says
        // yes; the plugin's own check must still say no.
        $this->assertTrue(is_enabled_auth('nologin'));
        $this->assertFalse(local_mcpconnector_chat_auth_is_usable('nologin'));
        $this->assertFalse(local_mcpconnector_chat_auth_is_usable(''));
        $this->assertFalse(local_mcpconnector_chat_auth_is_usable('nosuchauthplugin'));
    }

    public function test_ensure_user_repairs_a_nologin_account_in_place(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        // An install that already ran 1.3.0: the account exists and is unusable.
        $broken = local_mcpconnector_chat_ensure_user();
        $DB->set_field('user', 'auth', 'nologin', ['id' => $broken->id]);
        set_config('chat_userid', $broken->id, 'local_mcpconnector');

        $repaired = local_mcpconnector_chat_ensure_user();

        // The SAME account, fixed: a second service account would leave the
        // panel's key pointing at the broken one.
        $this->assertEquals($broken->id, $repaired->id);
        $this->assertSame(LOCAL_MCPCONNECTOR_CHAT_AUTH, $repaired->auth);
        $this->assertSame(AUTH_PASSWORD_NOT_CACHED, $repaired->password);
        $this->assertEquals(
            1,
            $DB->count_records('user', ['username' => LOCAL_MCPCONNECTOR_CHAT_USERNAME, 'deleted' => 0])
        );
    }

    public function test_repair_leaves_a_healthy_account_untouched(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $user = local_mcpconnector_chat_ensure_user();
        $repaired = local_mcpconnector_chat_repair_user($user);

        $this->assertEquals($user->id, $repaired->id);
        $this->assertSame($user->auth, $repaired->auth);
        $this->assertEquals($user->timemodified, $repaired->timemodified);
    }

    public function test_status_flags_an_account_left_on_nologin(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $user = local_mcpconnector_chat_ensure_user();
        set_config('chat_userid', $user->id, 'local_mcpconnector');
        set_config('chat_role', 'manager', 'local_mcpconnector');
        local_mcpconnector_chat_assign_role((int) $user->id, 'manager');
        $serviceid = (int) local_mcpconnector_get_service_id('mcpconnector_manager');
        local_mcpconnector_authorize_user_for_service((int) $user->id, $serviceid);
        local_mcpconnector_rotate_user_token((int) $user->id, $serviceid, 0);

        // Everything else is in place; only the method is the 1.3.0 one.
        $DB->set_field('user', 'auth', 'nologin', ['id' => $user->id]);

        $status = local_mcpconnector_chat_status();

        $this->assertTrue($status['roleok']);
        $this->assertTrue($status['authorized']);
        $this->assertTrue($status['tokenok']);
        // Existing is not working: the account must NOT read as correct.
        $this->assertFalse($status['authok']);
        $this->assertFalse($status['ready']);
    }

    public function test_status_does_not_try_the_token_unless_asked(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $user = local_mcpconnector_chat_ensure_user();
        set_config('chat_userid', $user->id, 'local_mcpconnector');
        set_config('chat_role', 'manager', 'local_mcpconnector');
        local_mcpconnector_chat_assign_role((int) $user->id, 'manager');
        $serviceid = (int) local_mcpconnector_get_service_id('mcpconnector_manager');
        local_mcpconnector_authorize_user_for_service((int) $user->id, $serviceid);
        local_mcpconnector_rotate_user_token((int) $user->id, $serviceid, 0);

        $status = local_mcpconnector_chat_status();

        // The probe is an HTTP round trip: "Check now" asks for it, a page load
        // does not, and until it runs the answer is "not tried", not "fine".
        $this->assertTrue($status['tokenok']);
        $this->assertNull($status['tokenworks']);
        $this->assertNull($status['tokenerror']);
    }

    public function test_probe_refuses_an_empty_token_without_calling_anything(): void {
        $this->resetAfterTest();
        $this->require_lib();

        $result = local_mcpconnector_chat_probe_token('');

        $this->assertFalse($result['ok']);
        $this->assertSame('notoken', $result['error']);
    }

    public function test_ensure_user_reuses_the_existing_account(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $first = local_mcpconnector_chat_ensure_user();
        set_config('chat_userid', $first->id, 'local_mcpconnector');

        $second = local_mcpconnector_chat_ensure_user();

        $this->assertEquals($first->id, $second->id);
    }

    public function test_ensure_user_adopts_the_account_when_the_id_was_lost(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $first = local_mcpconnector_chat_ensure_user();
        // A restored database or a wiped config: the account is there, the id is not.
        unset_config('chat_userid', 'local_mcpconnector');

        $second = local_mcpconnector_chat_ensure_user();

        $this->assertEquals($first->id, $second->id);
    }

    public function test_ensure_user_refuses_an_account_the_plugin_did_not_create(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        // Someone registered the username first (self-registration, an import):
        // adopting it would hand that person the chat identity's system role.
        $squatter = $this->getDataGenerator()->create_user([
            'username' => LOCAL_MCPCONNECTOR_CHAT_USERNAME,
            'email' => 'someone@example.com',
        ]);

        try {
            local_mcpconnector_chat_ensure_user();
            $this->fail('A foreign account holding the username must not be adopted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('chat_error_username_taken', $e->errorcode);
        }
        $this->assertSame(0, local_mcpconnector_chat_userid());
        $this->assertSame('someone@example.com', $DB->get_field('user', 'email', ['id' => $squatter->id]));
    }

    public function test_adopting_the_account_drops_every_token_it_held(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $first = local_mcpconnector_chat_ensure_user();
        unset_config('chat_userid', 'local_mcpconnector');
        $DB->insert_record('external_tokens', (object) [
            'token' => md5('stray'),
            'tokentype' => 0,
            'userid' => $first->id,
            'externalserviceid' => (int) $DB->get_field('external_services', 'id', ['shortname' => 'mcpconnector_user']),
            'contextid' => \context_system::instance()->id,
            'creatorid' => $first->id,
            'timecreated' => time(),
            'name' => 'stray',
        ]);

        local_mcpconnector_chat_ensure_user();

        $this->assertSame(0, $DB->count_records('external_tokens', ['userid' => $first->id]));
    }

    public function test_role_is_assigned_at_system_level_and_replaced(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $user = local_mcpconnector_chat_ensure_user();

        $this->assertTrue(local_mcpconnector_chat_assign_role((int) $user->id, 'manager'));
        $this->assertTrue(local_mcpconnector_user_has_system_role((int) $user->id, ['manager']));

        $this->assertTrue(local_mcpconnector_chat_assign_role((int) $user->id, 'student', 'manager'));
        $this->assertTrue(local_mcpconnector_user_has_system_role((int) $user->id, ['student']));
        // The previous role is withdrawn: one identity, one scope.
        $this->assertFalse(local_mcpconnector_user_has_system_role((int) $user->id, ['manager']));
    }

    public function test_role_options_only_offer_roles_the_site_has(): void {
        global $DB;
        $this->resetAfterTest();
        $this->require_lib();

        $options = local_mcpconnector_chat_role_options();

        $this->assertArrayHasKey('manager', $options);
        $this->assertArrayHasKey('student', $options);
        // No stock Moodle has a role with shortname 'admin' — site administrators
        // are a config list, so the option must not appear out of thin air.
        $this->assertSame(
            $DB->record_exists('role', ['shortname' => 'admin']),
            array_key_exists('admin', $options)
        );
        foreach (array_keys($options) as $shortname) {
            $this->assertTrue($DB->record_exists('role', ['shortname' => $shortname]));
        }
    }

    public function test_status_reports_a_complete_identity_as_incomplete_without_a_key(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $user = local_mcpconnector_chat_ensure_user();
        set_config('chat_userid', $user->id, 'local_mcpconnector');
        set_config('chat_role', 'manager', 'local_mcpconnector');
        local_mcpconnector_chat_assign_role((int) $user->id, 'manager');
        $serviceid = local_mcpconnector_get_service_id('mcpconnector_manager');
        local_mcpconnector_authorize_user_for_service((int) $user->id, (int) $serviceid);
        local_mcpconnector_rotate_user_token((int) $user->id, (int) $serviceid, 0);

        $status = local_mcpconnector_chat_status();

        $this->assertNotNull($status['user']);
        $this->assertTrue($status['roleok']);
        $this->assertTrue($status['authorized']);
        $this->assertTrue($status['tokenok']);
        // Nothing registered in the panel yet, so the chat cannot work.
        $this->assertFalse($status['registered']);
        $this->assertFalse($status['ready']);
    }

    public function test_status_notices_the_role_was_taken_away(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $user = local_mcpconnector_chat_ensure_user();
        set_config('chat_userid', $user->id, 'local_mcpconnector');
        set_config('chat_role', 'manager', 'local_mcpconnector');
        local_mcpconnector_chat_assign_role((int) $user->id, 'manager');

        // Somebody removes the role by hand.
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_unassign($roleid, (int) $user->id, \context_system::instance()->id);

        $status = local_mcpconnector_chat_status();

        $this->assertFalse($status['roleok']);
        $this->assertFalse($status['ready']);
    }

    public function test_status_notices_the_account_was_deleted(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $user = local_mcpconnector_chat_ensure_user();
        set_config('chat_userid', $user->id, 'local_mcpconnector');
        set_config('chat_role', 'manager', 'local_mcpconnector');

        delete_user($user);

        $status = local_mcpconnector_chat_status();

        $this->assertNull($status['user']);
        $this->assertFalse($status['ready']);
    }

    public function test_provision_refuses_to_create_anything_without_a_valid_license(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $result = local_mcpconnector_chat_provision('manager');

        $this->assertFalse($result['ok']);
        $this->assertSame('invalid_license', $result['error']);
        $this->assertFalse($DB->record_exists('user', ['username' => LOCAL_MCPCONNECTOR_CHAT_USERNAME]));
    }

    /**
     * Marks the identity as registered on a validated panel, as provisioning does.
     *
     * @param string $panelkeyid
     */
    private function register_on_panel(string $panelkeyid): void {
        set_config('panel_url', 'https://panel.example.com', 'local_mcpconnector');
        set_config('license_key', 'lic-1', 'local_mcpconnector');
        set_config('panel_secret', 'secret-1', 'local_mcpconnector');
        set_config('license_status', 'ok', 'local_mcpconnector');
        set_config('chat_panelkeyid', $panelkeyid, 'local_mcpconnector');
        set_config('chat_panelfingerprint', local_mcpconnector_panel_fingerprint(), 'local_mcpconnector');
    }

    public function test_status_finds_the_chat_key_the_panel_lists_as_a_service_key(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $keyid = '6f9619ff-8b86-4d01-b42d-00c04fc964ff';
        $this->register_on_panel($keyid);
        // What the panel answers to createdBy 'all': the chat key is a
        // 'service' key, next to the users' 'moodle' ones.
        \curl::mock_response(json_encode([
            'keys' => [
                ['id' => '11111111-2222-4333-8444-555555555555', 'status' => 'active', 'createdBy' => 'moodle'],
                ['id' => $keyid, 'status' => 'active', 'createdBy' => 'service'],
            ],
            'truncated' => false,
        ]));

        $status = local_mcpconnector_chat_status(true);

        $this->assertNull($status['panelerror']);
        $this->assertTrue($status['panelknown']);
    }

    public function test_status_reports_the_chat_key_gone_only_when_the_panel_lacks_it(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_lib();

        $this->register_on_panel('6f9619ff-8b86-4d01-b42d-00c04fc964ff');
        \curl::mock_response(json_encode([
            'keys' => [
                ['id' => '11111111-2222-4333-8444-555555555555', 'status' => 'active', 'createdBy' => 'moodle'],
            ],
            'truncated' => false,
        ]));

        $status = local_mcpconnector_chat_status(true);

        $this->assertFalse($status['panelknown']);
        $this->assertFalse($status['ready']);
    }
}
