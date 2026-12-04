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

use local_mcpconnector\local\keys;
use local_mcpconnector\local\license;
use local_mcpconnector\local\roles;
use local_mcpconnector\local\services;
use local_mcpconnector\local\sync;
use local_mcpconnector\local\tokens;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_mcpconnector\local\sync::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_mcpconnector\local\roles::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_mcpconnector\local\keys::class)]
/**
 * Tests for the bulk user sync: the shared planning rules, the bulk role
 * lookup, the "settled" shortcut and the administrator's opt-out.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\sync::plan
 * @covers     \local_mcpconnector\local\roles::effective_bulk
 * @covers     \local_mcpconnector\local\sync::is_settled
 * @covers     \local_mcpconnector\local\sync::sync_all
 * @covers     \local_mcpconnector\local\sync::set_optout
 * @covers     \local_mcpconnector\local\keys::purge_revoked
 */
final class sync_users_test extends \advanced_testcase {
    /**
     * Seeds the services and validates a license.
     *
     * @return array<string,int> Service shortname => id.
     */
    private function setup_plugin(): array {
        set_config('license_key', 'lic-test', 'local_mcpconnector');
        set_config('license_status', 'ok', 'local_mcpconnector');
        set_config('panel_secret', 'secret', 'local_mcpconnector');
        services::ensure();
        return services::id_map();
    }

    /**
     * Gives a user a settled teacher key: assignment, token and one matching key row.
     *
     * @param \stdClass $user
     * @param array $idmap Service shortname => id.
     */
    private function settle_teacher(\stdClass $user, array $idmap): void {
        global $DB;

        $serviceid = $idmap['mcpconnector_editingteacher'];
        services::authorize_user((int) $user->id, $serviceid);
        tokens::rotate((int) $user->id, $serviceid, 0);
        $DB->insert_record('local_mcpconnector_keys', (object) [
            'userid' => $user->id,
            'panelkeyid' => 'settled-' . $user->id,
            'keylast4' => 'abcd',
            'roles' => 'editingteacher',
            'status' => 'active',
            'panelfingerprint' => license::fingerprint(),
            'sentat' => time(),
            'expiresat' => null,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    public function test_plan_adds_eligible_services_and_removes_lost_ones(): void {
        $this->resetAfterTest();
        $idmap = $this->setup_plugin();

        [$toadd, $toremove] = sync::plan(
            ['editingteacher', 'student'],
            [$idmap['mcpconnector_manager']],
            $idmap,
            null,
            false,
            null
        );
        $this->assertEqualsCanonicalizing(
            [$idmap['mcpconnector_editingteacher'], $idmap['mcpconnector_student']],
            $toadd
        );
        $this->assertSame([$idmap['mcpconnector_manager']], $toremove);
    }

    public function test_plan_on_automatic_paths_only_touches_enabled_services(): void {
        $this->resetAfterTest();
        $idmap = $this->setup_plugin();

        [$toadd, $toremove] = sync::plan(
            ['editingteacher'],
            [$idmap['mcpconnector_manager']],
            $idmap,
            null,
            false,
            ['mcpconnector_student']
        );
        // Not enabled: neither provisioned nor (a manual assignment) taken away.
        $this->assertSame([], $toadd);
        $this->assertSame([], $toremove);
    }

    public function test_plan_respects_the_administrators_opt_out(): void {
        $this->resetAfterTest();
        $idmap = $this->setup_plugin();
        $roles = ['editingteacher', 'student'];

        [$toadd] = sync::plan($roles, [], $idmap, null, false, null, ['mcpconnector_student']);
        $this->assertSame([$idmap['mcpconnector_editingteacher']], $toadd);

        [$toadd] = sync::plan($roles, [], $idmap, null, false, null, ['*']);
        $this->assertSame([], $toadd);
    }

    public function test_bulk_roles_match_the_role_rules(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setup_plugin();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        $admin = $generator->create_user();
        $CFG->siteadmins .= ',' . $admin->id;
        $manager = $generator->create_user();
        $generator->role_assign((int) $DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $noneditor = $generator->create_user();
        $generator->enrol_user($noneditor->id, $course->id, 'teacher');
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $plain = $generator->create_user();

        $roles = roles::effective_bulk([
            $admin->id, $manager->id, $teacher->id, $noneditor->id, $student->id, $plain->id,
        ]);

        $this->assertSame(['admin', 'user'], $roles[$admin->id]);
        $this->assertSame(['manager', 'user'], $roles[$manager->id]);
        $this->assertSame(['editingteacher'], $roles[$teacher->id]);
        $this->assertSame(['teacher'], $roles[$noneditor->id]);
        $this->assertSame(['student'], $roles[$student->id]);
        $this->assertSame(['user'], $roles[$plain->id]);
        $this->assertSame($roles[$teacher->id], roles::effective((int) $teacher->id));
    }

    public function test_settled_detection(): void {
        $this->resetAfterTest();
        $idmap = $this->setup_plugin();
        $sid = $idmap['mcpconnector_editingteacher'];
        $key = (object) ['status' => 'active', 'roles' => 'editingteacher', 'expiresat' => null];

        $this->assertTrue(sync::is_settled([$sid], $idmap, [$sid], [$key]));
        // Nothing assigned and nothing left behind.
        $this->assertTrue(sync::is_settled([], $idmap, [], []));

        // Missing token, stray token, two keys, suspended key, expiring key, stale roles.
        $this->assertFalse(sync::is_settled([$sid], $idmap, [], [$key]));
        $this->assertFalse(sync::is_settled([], $idmap, [$sid], []));
        $this->assertFalse(sync::is_settled([$sid], $idmap, [$sid], [$key, $key]));
        $suspended = clone $key;
        $suspended->status = 'suspended';
        $this->assertFalse(sync::is_settled([$sid], $idmap, [$sid], [$suspended]));
        $expiring = clone $key;
        $expiring->expiresat = time() + HOURSECS;
        $this->assertFalse(sync::is_settled([$sid], $idmap, [$sid], [$expiring]));
        $stale = clone $key;
        $stale->roles = 'student';
        $this->assertFalse(sync::is_settled([$sid], $idmap, [$sid], [$stale]));
    }

    public function test_bulk_sync_leaves_settled_users_alone_and_provisions_the_rest(): void {
        global $DB;
        $this->resetAfterTest();
        $idmap = $this->setup_plugin();
        set_config('auto_email', 1, 'local_mcpconnector');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        $settled = $generator->create_user();
        $generator->enrol_user($settled->id, $course->id, 'editingteacher');
        $this->settle_teacher($settled, $idmap);

        $newteacher = $generator->create_user();
        $generator->enrol_user($newteacher->id, $course->id, 'editingteacher');

        // Not a candidate at all: no role, no service, no key, and the 'user'
        // service is not part of this run.
        $generator->create_user();

        // One panel call is expected: the new teacher's key.
        \curl::mock_response(json_encode(['id' => 'new-key-uuid', 'keyLast4' => 'wxyz', 'mcpKey' => 'mcp_secret']));
        $sink = $this->redirectEmails();

        $result = sync::sync_all(null, ['mcpconnector_editingteacher']);

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['complete']);
        $this->assertSame(2, $result['checked']);
        $this->assertSame(1, $result['synced']);
        $this->assertTrue($DB->record_exists('external_services_users', [
            'userid' => $newteacher->id,
            'externalserviceid' => $idmap['mcpconnector_editingteacher'],
        ]));
        $this->assertTrue($DB->record_exists('local_mcpconnector_keys', ['userid' => $newteacher->id, 'status' => 'active']));
        $this->assertSame(1, $sink->count());
        // The settled user's key is untouched.
        $this->assertTrue($DB->record_exists('local_mcpconnector_keys', ['panelkeyid' => 'settled-' . $settled->id]));
        $sink->close();
    }

    public function test_bulk_sync_does_not_re_add_a_user_the_administrator_removed(): void {
        global $DB;
        $this->resetAfterTest();
        $idmap = $this->setup_plugin();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');

        sync::set_optout((int) $teacher->id, 'mcpconnector_editingteacher', true);

        $result = sync::sync_all(null, ['mcpconnector_editingteacher']);

        $this->assertTrue($result['ok']);
        $this->assertSame(0, $result['synced']);
        $this->assertFalse($DB->record_exists('external_services_users', ['userid' => $teacher->id]));

        // Assigning the service by hand lifts the mark for that service.
        sync::set_optout((int) $teacher->id, 'mcpconnector_editingteacher', false);
        $this->assertSame([], sync::optouts((int) $teacher->id));
    }

    public function test_blanket_opt_out_is_lifted_one_service_at_a_time(): void {
        $this->resetAfterTest();
        $this->setup_plugin();
        $user = $this->getDataGenerator()->create_user();

        sync::set_optout((int) $user->id, null, true);
        $this->assertSame(['*'], sync::optouts((int) $user->id));

        sync::set_optout((int) $user->id, 'mcpconnector_student', false);
        $optouts = sync::optouts((int) $user->id);
        $this->assertNotContains('mcpconnector_student', $optouts);
        $this->assertContains('mcpconnector_editingteacher', $optouts);
    }

    public function test_a_finished_scheduled_run_resets_the_cursor(): void {
        $this->resetAfterTest();
        $this->setup_plugin();
        set_config('sync_cursor', 12345678, 'local_mcpconnector');

        // The cursor is beyond every user: the run finds nothing and completes.
        $result = sync::sync_all(null, ['mcpconnector_student'], 600);

        $this->assertTrue($result['complete']);
        $this->assertFalse(get_config('local_mcpconnector', 'sync_cursor'));
    }

    public function test_old_revoked_keys_are_purged(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_plugin();
        $user = $this->getDataGenerator()->create_user();
        $old = time() - keys::REVOKED_RETENTION - DAYSECS;
        $rows = [
            'old-revoked' => ['revoked', $old],
            'new-revoked' => ['revoked', time()],
            'old-active' => ['active', $old],
        ];
        foreach ($rows as $id => [$status, $modified]) {
            $DB->insert_record('local_mcpconnector_keys', (object) [
                'userid' => $user->id,
                'panelkeyid' => $id,
                'status' => $status,
                'timecreated' => $modified,
                'timemodified' => $modified,
            ]);
        }

        $this->assertSame(1, keys::purge_revoked());
        $this->assertFalse($DB->record_exists('local_mcpconnector_keys', ['panelkeyid' => 'old-revoked']));
        $this->assertTrue($DB->record_exists('local_mcpconnector_keys', ['panelkeyid' => 'new-revoked']));
        $this->assertTrue($DB->record_exists('local_mcpconnector_keys', ['panelkeyid' => 'old-active']));
    }
}
