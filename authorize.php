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

use local_mcpconnector\local\oauth;
use local_mcpconnector\local\panel;
use local_mcpconnector\local\services;
use local_mcpconnector\local\tokens;

require(__DIR__ . '/../../config.php');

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

// Verify the panel-signed state (authenticity + not expired). An invalid one
// has nothing waiting on the panel's side: our own error page is the answer.
$panelsecret = panel::secret();
if ($panelsecret === '' || !oauth::verify_state($state, $panelsecret)) {
    throw new moodle_exception('authorize_error_invalid_state', 'local_mcpconnector');
}

// Ends the request without a token: the panel answers the MCP client at once
// and hands back where to send the browser. If the panel cannot be told, our own
// message stands ($errorcode, or the site home for a cancel) and the handshake
// simply expires on its side.
$refuse = static function (string $state, string $reason, string $errorcode): void {
    $callback = oauth::deny($state, $reason);
    if ($callback !== null) {
        redirect(new moodle_url($callback));
    }
    if ($errorcode === '') {
        redirect(
            new moodle_url('/'),
            get_string('authorize_denied', 'local_mcpconnector'),
            null,
            \core\output\notification::NOTIFY_INFO
        );
    }
    throw new moodle_exception($errorcode, 'local_mcpconnector');
};

// The guest account is shared by every anonymous visitor: never hand it a token.
if (isguestuser()) {
    $refuse($state, 'guest', 'authorize_error_guest');
}

$userid = (int) $USER->id;
// Works out the service only; the auto-sync, if it applies, waits for consent.
try {
    [$shortname, $roles] = oauth::service_for_user($userid, false);
} catch (moodle_exception $e) {
    if (!in_array($e->errorcode, ['authorize_error_not_assigned', 'authorize_error_not_eligible'], true)) {
        throw $e;
    }
    $refuse($state, 'no_access', $e->errorcode);
}
$idmap = services::id_map();
$serviceid = isset($idmap[$shortname]) ? (int) $idmap[$shortname] : 0;
if ($serviceid <= 0) {
    throw new moodle_exception('authorize_error_no_service', 'local_mcpconnector');
}

if ($deny !== '') {
    require_sesskey();
    $refuse($state, 'cancelled', '');
}

if (!$confirm) {
    echo $OUTPUT->header();
    echo $OUTPUT->render(new \local_mcpconnector\output\authorize_consent(
        $state,
        fullname($USER),
        services::display_name($shortname)
    ));
    echo $OUTPUT->footer();
    die();
}

require_sesskey();

// Consent given: now apply the auto-sync, if that is how this user gets access.
[$shortname, $roles] = oauth::service_for_user($userid);
$serviceid = (int) ($idmap[$shortname] ?? 0);
if ($serviceid <= 0) {
    throw new moodle_exception('authorize_error_no_service', 'local_mcpconnector');
}

// Reuse the user's token for that service (the one behind their key), or mint it.
$token = tokens::get($userid, $serviceid);
if (!$token) {
    $token = tokens::rotate($userid, $serviceid, 0);
}

// Deliver server-to-server; the panel returns the one-time browser callback.
$result = oauth::deliver_token($state, $userid, $token, $roles, 0);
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
