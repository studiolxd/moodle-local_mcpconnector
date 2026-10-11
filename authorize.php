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
 * OAuth authorize endpoint for the Moodle-identity MCP flow (Fase C).
 *
 * The panel's /mcp/login ("sign in with your Moodle") redirects the browser here
 * with a panel-signed `state`. We authenticate the user with require_login()
 * (native login OR the site's configured SSO), ask them to confirm that the MCP
 * client may act as them, mint their role-scoped webservice token, and deliver
 * it to the panel over the existing signed server-to-server channel (never
 * through the browser), then bounce the browser to the panel's one-time
 * callback to complete the OAuth flow.
 *
 * Only users the administrator has given access may connect: assigned to one
 * of the plugin's services by hand (Users tab), or covered by the automatic
 * sync of their role. Signing in is not a way to grant oneself access.
 *
 * Nothing is issued on a plain GET: a signed state proves the request started
 * at the panel, not that the person whose session is open here started it. The
 * consent form (POST + sesskey) is what stops a link someone else generated
 * from silently handing over this user's token.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/mcpconnector/lib.php');

// Authenticate: native login or the site's SSO, whichever this Moodle uses.
require_login(0, false);

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/mcpconnector/authorize.php'));
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('authorize_heading', 'local_mcpconnector'));

$state = required_param('state', PARAM_RAW);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$deny = optional_param('deny', '', PARAM_RAW);

// The guest account is shared by every anonymous visitor: never hand it a token.
if (isguestuser()) {
    throw new moodle_exception('authorize_error_guest', 'local_mcpconnector');
}

// Verify the panel-signed state (authenticity + not expired).
$panelsecret = local_mcpconnector_get_panel_secret();
if ($panelsecret === '' || !local_mcpconnector_verify_oauth_state($state, $panelsecret)) {
    throw new moodle_exception('authorize_error_invalid_state', 'local_mcpconnector');
}

$userid = (int) $USER->id;
// Works out the service only; the auto-sync, if it applies, waits for consent.
[$shortname, $roles] = local_mcpconnector_oauth_service_for_user($userid, false);
$idmap = local_mcpconnector_get_service_id_map();
$serviceid = isset($idmap[$shortname]) ? (int) $idmap[$shortname] : 0;
if ($serviceid <= 0) {
    throw new moodle_exception('authorize_error_no_service', 'local_mcpconnector');
}

if ($deny !== '') {
    require_sesskey();
    redirect(
        new moodle_url('/'),
        get_string('authorize_denied', 'local_mcpconnector'),
        null,
        \core\output\notification::NOTIFY_INFO
    );
}

if (!$confirm) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('authorize_heading', 'local_mcpconnector'), 2);
    echo html_writer::tag('p', get_string('authorize_intro', 'local_mcpconnector', (object) [
        'name' => s(fullname($USER)),
        'role' => s(local_mcpconnector_get_service_display_name($shortname)),
        'site' => format_string($SITE->fullname, true, ['context' => $context]),
    ]));
    echo html_writer::tag('p', get_string('authorize_scope', 'local_mcpconnector'));

    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'state', 'value' => $state]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'confirm', 'value' => 1]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'btn btn-primary me-2',
        'value' => get_string('authorize_allow', 'local_mcpconnector'),
    ]);
    echo html_writer::empty_tag('input', [
        'type' => 'submit',
        'name' => 'deny',
        'class' => 'btn btn-secondary',
        'value' => get_string('authorize_deny', 'local_mcpconnector'),
    ]);
    echo html_writer::end_tag('form');
    echo $OUTPUT->footer();
    die();
}

require_sesskey();

// Consent given: now apply the auto-sync, if that is how this user gets access.
[$shortname, $roles] = local_mcpconnector_oauth_service_for_user($userid);
$serviceid = (int) ($idmap[$shortname] ?? 0);
if ($serviceid <= 0) {
    throw new moodle_exception('authorize_error_no_service', 'local_mcpconnector');
}

// Reuse the user's token for that service (the one behind their key), or mint it.
$token = local_mcpconnector_get_user_service_token($userid, $serviceid);
if (!$token) {
    $token = local_mcpconnector_rotate_user_token($userid, $serviceid, 0);
}

// Deliver server-to-server; the panel returns the one-time browser callback.
$result = local_mcpconnector_oauth_deliver_token($state, $userid, $token, $roles, 0);
if (empty($result['ok']) || empty($result['data']['callbackUrl'])) {
    throw new moodle_exception('authorize_error_delivery', 'local_mcpconnector');
}

\local_mcpconnector\event\oauth_token_issued::create([
    'context' => $context,
    'userid' => $userid,
    'relateduserid' => $userid,
    'other' => ['service' => $shortname],
])->trigger();

redirect(new moodle_url($result['data']['callbackUrl']));
