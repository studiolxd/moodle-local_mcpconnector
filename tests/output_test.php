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

use local_mcpconnector\local\chat;
use local_mcpconnector\local\services;

#[\PHPUnit\Framework\Attributes\CoversClass(output\renderer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\license_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\keys_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\health_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\services_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\chat_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\users_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\authorize_consent::class)]
/**
 * Renders every admin page's template with real data, so a broken template,
 * a missing string or a bad context key fails here rather than in a browser.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\output\renderer
 */
final class output_test extends \advanced_testcase {
    /**
     * The plugin renderer, on an admin page.
     *
     * @return output\renderer
     */
    private function renderer(): output\renderer {
        global $PAGE;
        $PAGE->set_url(new \moodle_url('/local/mcpconnector/index.php'));
        $PAGE->set_context(\context_system::instance());
        return $PAGE->get_renderer('local_mcpconnector');
    }

    public function test_license_page_shows_the_form_only_to_who_may_change_it(): void {
        $this->resetAfterTest();
        $renderer = $this->renderer();

        $html = $renderer->render(new output\license_page('error', time(), 'Bad <b>key</b>', true, true, true));
        $this->assertStringContainsString('name="license_key"', $html);
        $this->assertStringContainsString('Bad &lt;b&gt;key&lt;/b&gt;', $html);

        $html = $renderer->render(new output\license_page('ok', 0, '', true, true, false));
        $this->assertStringNotContainsString('name="license_key"', $html);
    }

    public function test_keys_page_lists_keys_with_their_actions(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'García']);
        $row = (object) [
            'id' => 1,
            'userid' => $user->id,
            'panelkeyid' => 'key-uuid',
            'keylast4' => 'wxyz',
            'roles' => 'editingteacher',
            'status' => 'active',
            'panelfingerprint' => '',
            'sentat' => null,
            'timecreated' => time(),
            'user_id' => $user->id,
        ];
        foreach (\core_user\fields::get_name_fields() as $field) {
            $row->{'user_' . $field} = $user->$field;
        }

        $html = $this->renderer()->render(new output\keys_page([$row], 1, 0, 20));

        $this->assertStringContainsString('Ana García', $html);
        $this->assertStringContainsString('value="revoke"', $html);
        $this->assertStringContainsString('value="regenerate"', $html);
    }

    public function test_the_other_pages_render(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        services::ensure();
        $renderer = $this->renderer();

        $this->assertStringContainsString('<table', $renderer->render(new output\health_page()));
        $this->assertStringContainsString('value="deprovision"', $renderer->render(new output\services_page()));
        $this->assertStringContainsString(
            'name="role"',
            $renderer->render(new output\chat_page(chat::status(), chat::role_options(), true, 0, true))
        );
        $this->assertStringContainsString(
            'name="state"',
            $renderer->render(new output\authorize_consent('state.sig', 'Ana García', 'Teachers'))
        );

        $options = ['service' => 'mcpconnector_student', 'context' => \context_system::instance()];
        $html = $renderer->render(new output\users_page(
            new \single_select($PAGE->url, 'service', ['mcpconnector_student' => 'Students'], 'mcpconnector_student'),
            new selector\existing_users('removeselect', $options),
            new selector\potential_users('addselect', $options)
        ));
        $this->assertStringContainsString('id="addselect"', $html);
        $this->assertStringContainsString('/local/mcpconnector/keys.php', $renderer->tabs('users'));
    }
}
