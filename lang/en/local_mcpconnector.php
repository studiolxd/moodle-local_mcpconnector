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
 * English language pack for Studio LXD
 *
 * Strings are ordered alphabetically, as moodle.Files.LangFilesOrdering
 * requires — grouping comments are not allowed here, so anything worth saying
 * about a string belongs in this header or next to the code that uses it.
 *
 * The 'error_*' strings are the webservice guard rejections
 * (\local_mcpconnector\local\reject): they have to ride the exception
 * MESSAGE, because with debugging off Moodle never sends debuginfo and
 * invalid_parameter_exception details are invisible to API callers. Their
 * callers are mostly AI agents that act on the detail (ids, allowed values,
 * what to do next), so translations must keep all of it. 'warning_*' strings
 * are non-fatal notes returned in a webservice result.
 *
 * @package    local_mcpconnector
 * @category   string
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['authorize_allow'] = 'Allow';
$string['authorize_denied'] = 'The MCP client was not authorised.';
$string['authorize_deny'] = 'Cancel';
$string['authorize_error_delivery'] = 'The MCP panel could not receive the authorisation. Try again in a few minutes.';
$string['authorize_error_guest'] = 'Log in with your own account to connect an MCP client: the guest account cannot be used.';
$string['authorize_error_invalid_state'] = 'This authorisation request is invalid or has expired. Start the connection again from your MCP client.';
$string['authorize_error_no_service'] = 'The MCP service for your role is not set up on this site. Contact the site administrator.';
$string['authorize_error_not_assigned'] = 'Your account does not have MCP access on this site yet. Ask the site administrator to give you access, then connect again.';
$string['authorize_error_not_eligible'] = 'Your account is not allowed to use the MCP service.';
$string['authorize_heading'] = 'Connect an MCP client';
$string['authorize_intro'] = 'An MCP client (an AI assistant) is asking to access {$a->site} as {$a->name}, with the permissions of the role "{$a->role}".';
$string['authorize_scope'] = 'If you allow it, the assistant will be able to read and change in Moodle whatever your account can, until the key is revoked. Only continue if you started this connection yourself.';
$string['auto_email'] = 'Send MCP keys automatically by email';
$string['auto_email_desc'] = 'When enabled, Studio LXD emails keys the first time they are created.';
$string['auto_sync_admin'] = 'Auto-sync admins';
$string['auto_sync_admin_desc'] = 'Automatically sync when site administrator role is assigned or removed.';
$string['auto_sync_editingteacher'] = 'Auto-sync editing teachers';
$string['auto_sync_editingteacher_desc'] = 'Automatically sync when editing teacher role is assigned or removed.';
$string['auto_sync_manager'] = 'Auto-sync managers';
$string['auto_sync_manager_desc'] = 'Automatically sync when manager role is assigned or removed.';
$string['auto_sync_section'] = 'Automatic synchronization';
$string['auto_sync_student'] = 'Auto-sync students';
$string['auto_sync_student_desc'] = 'Automatically sync when student is enrolled or unenrolled.';
$string['auto_sync_teacher'] = 'Auto-sync teachers';
$string['auto_sync_teacher_desc'] = 'Automatically sync when non-editing teacher role is assigned or removed.';
$string['auto_sync_user'] = 'Auto-sync users';
$string['auto_sync_user_desc'] = 'Automatically sync when a new user is created on the platform.';
$string['chat_auth_broken'] = 'Authentication method "{$a}": Moodle reads that as a DISABLED account and refuses its token in EVERY web-service call, so the chat cannot talk to Moodle. Regenerate the identity to put it right.';
$string['chat_auth_ok'] = 'Authentication method "{$a}": enabled, so web services accept its token. It still cannot log in — the account has no usable password.';
$string['chat_check'] = 'Check now';
$string['chat_create'] = 'Create the chat identity';
$string['chat_create_confirm'] = 'The chat identity will be created with the role "{$a}" assigned at system level, so the assistant will be able to do whatever that role allows across the whole site, and every member of your organisation in the panel will chat through it. Continue?';
$string['chat_error_auth_disabled'] = 'This site has the "manual" authentication method disabled, so the service account cannot be created with it — and any account Moodle considers disabled has its web-service token refused. Enable it in Site administration > Plugins > Authentication > Manage authentication, and try again.';
$string['chat_error_invalid_license'] = 'The license is not validated, so the key cannot be registered in the panel.';
$string['chat_error_missing_service'] = 'The web service for that role does not exist in Moodle. Open the Services tab and try again.';
$string['chat_error_panel_error'] = 'The panel refused to register the key.';
$string['chat_error_role_not_available'] = 'That role no longer exists on this site.';
$string['chat_error_token_failed'] = 'The Moodle web-service token could not be created.';
$string['chat_error_user_create_failed'] = 'The service account could not be created in Moodle. Check the site debug output for the reason.';
$string['chat_error_username_taken'] = 'The username mcpconnector_chat is already taken by an account this plugin did not create, so it cannot be used as the chat identity. Rename or delete that account and try again.';
$string['chat_heading'] = 'Chat identity';
$string['chat_intro'] = 'The panel chat talks to Moodle through a service account of its own: a Moodle user that cannot log in, holds the role you choose here, and owns the token the assistant uses. Nothing is created until you ask for it below.';
$string['chat_key_never_shown'] = 'The key is registered straight into the panel: it is never shown here, never emailed and never stored in Moodle.';
$string['chat_missing_license'] = 'Validate the license on the License tab first: without it the key cannot be registered in the panel.';
$string['chat_no_roles'] = 'This site has none of the roles the panel understands (manager, editing teacher, non-editing teacher, student, authenticated user), so there is nothing to assign.';
$string['chat_panel_checked_at'] = 'Last checked against the panel: {$a}';
$string['chat_panel_foreign'] = 'The key was registered for a DIFFERENT panel and no longer works. Regenerate it.';
$string['chat_panel_gone'] = 'The panel no longer knows this key: it was deleted or revoked there. Regenerate it.';
$string['chat_panel_missing'] = 'No key registered in the panel.';
$string['chat_panel_ok'] = 'Key registered in the panel and still live (ending in {$a}).';
$string['chat_panel_unknown'] = 'Key registered in the panel (ending in {$a}); press "Check now" to confirm it is still live there.';
$string['chat_provision_failed'] = 'The chat identity could not be set up: {$a}';
$string['chat_provision_success'] = 'Chat identity ready: the account, its role, its token and the panel key are all in place.';
$string['chat_regenerate'] = 'Regenerate the chat identity';
$string['chat_regenerate_confirm'] = 'The chat identity will be rebuilt with the role "{$a}" assigned at system level: the account is recreated if it is gone, its previous token is withdrawn and a new key is registered in the panel, which revokes the previous one. The chat stops working with the old credentials the moment this runs. Continue?';
$string['chat_registered_at'] = 'Registered in the panel: {$a}';
$string['chat_role_label'] = 'Role for the chat identity';
$string['chat_role_missing'] = 'The account has LOST the role "{$a}" at system level. Regenerate to assign it again.';
$string['chat_role_none'] = 'No role chosen yet.';
$string['chat_role_ok'] = 'Role "{$a}" assigned at system level.';
$string['chat_role_select'] = 'Role and creation';
$string['chat_role_select_help'] = 'Only roles that already exist on this site are offered — the plugin does not define a role of its own. Pick the smallest one that lets the assistant do what you need.';
$string['chat_scope_narrow'] = 'You can narrow this down afterwards from the panel: read-only mode, a specific set of tools, or specific courses.';
$string['chat_scope_warning'] = 'Read this before creating it: the role is assigned AT SYSTEM LEVEL, so the assistant will see and do whatever that role allows across the WHOLE site, not inside one course. And ANY member of your organisation in the panel will use this identity when they chat — the chat does not run under each person\'s own Moodle account.';
$string['chat_service_missing'] = 'The account is NOT authorized for the web service of its role.';
$string['chat_service_ok'] = 'Authorized for the web service of its role.';
$string['chat_status_heading'] = 'Status';
$string['chat_status_incomplete'] = 'The chat identity is incomplete: the chat will not work until you regenerate it.';
$string['chat_status_none'] = 'The chat identity has not been created yet.';
$string['chat_status_ready'] = 'The chat identity is ready.';
$string['chat_token_broken'] = 'Its token does NOT work: a real web-service call with it was refused ({$a}). Regenerate the identity.';
$string['chat_token_missing'] = 'It has NO Moodle web-service token.';
$string['chat_token_ok'] = 'It has a live Moodle web-service token.';
$string['chat_token_untested'] = 'Its token has not been tried yet: press "Check now" to make a real web-service call with it.';
$string['chat_token_works'] = 'Verified against Moodle itself: a real web-service call with that token works.';
$string['chat_user_missing'] = 'The Moodle service account does not exist (it was never created, or it was deleted).';
$string['chat_user_ok'] = 'Moodle service account: {$a->name} ({$a->username}, {$a->email}), with no interactive access.';
$string['deprovision'] = 'Deprovision';
$string['deprovision_confirm'] = 'This will revoke every MCP key on the panel and permanently delete all services, tokens and user authorizations created by Studio LXD. This cannot be undone. Continue?';
$string['deprovision_help'] = 'Revokes every MCP key on the panel and removes all services, tokens and authorizations this plugin has created in Moodle. The license and panel connection are kept, so the plugin can re-provision itself afterwards.';
$string['deprovision_panel_warning'] = 'Moodle-side services and tokens were removed, but the panel could not confirm the key revocation: {$a}. Please check the panel manually.';
$string['deprovision_success'] = 'Deprovisioned successfully: {$a} service(s) removed and every panel key revoked.';
$string['editfunctions'] = 'Edit functions';
$string['email_body'] = 'Email body';
$string['email_body_default'] = 'Hello, {$a->firstname}:' . "

" .
    'Your LMS MCP access is ready. There are two ways to connect your AI assistant:' . "

" .
    '1) Claude Desktop or ChatGPT (recommended). Add a connector with the following URL, choose OAuth authentication and sign in:' . "

" .
    '   {$a->mcpurl}' . "

" .
    '2) Tools that accept a token (Cursor, scripts, CLI). Use the URL above and send this key as a header:' . "

" .
    '   Authorization: Bearer {$a->mcpkey}' . "

" .
    'Keep this key somewhere safe and contact your administrator if you need a new one.' . "

" .
    'The full documentation on how to set up the MCP is available at: {$a->docsurl}';
$string['email_body_desc'] = 'Body template for the MCP key email. Placeholders: {$a->firstname}, {$a->lastname}, {$a->username}, {$a->email}, {$a->mcpkey}, {$a->mcpurl} (the MCP endpoint), {$a->docsurl} (the connection guide).';
$string['email_section'] = 'Email key delivery';
$string['email_subject'] = 'Email subject';
$string['email_subject_default'] = 'Your LMS MCP access';
$string['email_subject_desc'] = 'Subject line for the MCP key email.';
$string['error_aggregationinvalid'] = 'Aggregation {$a->value} is not a valid aggregation method (allowed: {$a->allowed})';
$string['error_attemptreopenmethod'] = 'attemptreopenmethod must be "none", "manual" or "untilpass"';
$string['error_availabilitydisabled'] = 'Restricted access is disabled site-wide — enable the core setting enableavailability first (Site administration > Advanced features)';
$string['error_availabilityinvalid'] = 'Invalid availability tree: {$a}';
$string['error_availabilitynotjson'] = 'availability must be a JSON availability tree (e.g. {"op":"&","c":[{"type":"completion","cm":123,"e":1}],"showc":[true]}) or an empty string to remove all restrictions';
$string['error_backupnofile'] = 'The backup produced no file';
$string['error_badgeactive'] = 'The badge "{$a}" is enabled or has already been issued, so its details and criteria cannot change (disable it first with core_badges_disable_badges; an issued badge stays as it is)';
$string['error_badgeaggregation'] = 'aggregation must be all or any';
$string['error_badgecriterianothing'] = 'Pass type (a criterion to set) and/or aggregation';
$string['error_badgecriteriatype'] = '"{$a->name}" is not a criterion type this badge accepts; valid: {$a->valid}';
$string['error_badgecriterionmissing'] = 'The badge has no "{$a}" criterion';
$string['error_badgeissuerrole'] = 'You cannot award badge {$a}: you do not hold any of the roles its "Manual issue by role" criterion accepts in the badge context';
$string['error_badgenocriteria'] = 'The badge has no criteria yet: add one first (type and settings)';
$string['error_badgenotactive'] = 'Badge {$a} is not active — enable (activate) it in its badge settings first';
$string['error_badgenotfound'] = 'Badge {$a} not found';
$string['error_badgenotmanual'] = 'Badge {$a} cannot be awarded manually: it has no "Manual issue by role" criterion (add one in the badge criteria first)';
$string['error_badgerecipientnotenrolled'] = 'User {$a->userid} is not enrolled in course {$a->courseid}, so cannot receive its course badge';
$string['error_badgesave'] = 'The badge could not be saved';
$string['error_badgesdisabled'] = 'Badges are disabled site-wide (enablebadges)';
$string['error_blockcannotdelete'] = 'This {$a} block cannot be removed: the site protects it, the theme requires it, or you cannot delete it on the course page';
$string['error_blocknotaddable'] = 'The block "{$a->name}" cannot be added to this course page (not installed, hidden, already there and single, or not allowed for you). Addable: {$a->valid}';
$string['error_blocknotoncoursepage'] = 'Block {$a} is not shown on the course page (only on some of its activities\' pages), so it is not configured from there';
$string['error_blockregion'] = 'The theme has no block region "{$a->region}" on the course page; regions: {$a->valid}';
$string['error_blocktarget'] = 'Pass blockinstanceid (an existing block) or courseid and blockname (a new one)';
$string['error_blockunknown'] = 'Block {$a} is not a block of a course (core_block_get_course_blocks lists them)';
$string['error_bookchaptertitle'] = 'Chapter {$a} has no title; nothing was saved';
$string['error_bookchapterunknown'] = 'Chapter {$a} is not a chapter of this book';
$string['error_bookfirstsubchapter'] = 'The first chapter cannot be a subchapter';
$string['error_booknochapters'] = 'A book needs at least one chapter';
$string['error_bookorder'] = 'chapterids must list every chapter of the book exactly once';
$string['error_bookposition'] = 'position must be between 1 and {$a} (0 = at the end)';
$string['error_captiondefaults'] = 'At most one caption track can be the default (isdefault=1)';
$string['error_captioninvalid'] = 'Caption track "{$a->label}" is not valid: {$a->reason}';
$string['error_captionlabel'] = 'captions[{$a}].label is required (at most 255 characters)';
$string['error_captionlanguage'] = 'Caption track "{$a->label}": "{$a->language}" is not a valid BCP 47 language tag (e.g. es, en, pt-BR)';
$string['error_captionsneedupload'] = 'Caption tracks and the transcript need an uploaded video (this activity plays from "{$a}"): pass videourl to upload one';
$string['error_captiontoolarge'] = 'Caption track "{$a->label}" is larger than {$a->max}';
$string['error_certificatetoolmissing'] = 'Course certificates need the Certificate manager tool (tool_certificate), which is not installed on this site';
$string['error_certtemplatehasissues'] = 'The template cannot change: this activity has already issued {$a} certificate(s) with the current one (as in the settings form)';
$string['error_certtemplatenotavailable'] = 'Certificate template {$a->id} does not exist or cannot be used in this course. Templates available: {$a->valid}';
$string['error_cmnocompletion'] = 'cmid {$a} has no completion tracking configured — set it first with local_mcpconnector_update_module';
$string['error_cmnotincourse'] = 'cmid {$a->cmid} is not in course {$a->courseid}';
$string['error_completionaggregation'] = 'Aggregation must be "all" or "any"';
$string['error_completionlocked'] = 'The completion criteria of course {$a} are locked because learners already have course-completion data. Saving would delete that data: call again with unlock=true to do so (like the form\'s "Unlock criteria and delete existing completion data" button)';
$string['error_completionnothingtorequire'] = 'Nothing to require: no tracked activities in the course and no gradepass given';
$string['error_completionpercentrange'] = 'completionpercent must be between 0 and 100 (got {$a})';
$string['error_completionscormstatus'] = 'completionscormstatus must be "passed", "completed", "passedorcompleted" or "none"';
$string['error_configforced'] = '"{$a}" is set in config.php and cannot be changed here. Nothing was saved';
$string['error_configinvalid'] = 'The settings rejected the values and nothing was saved: {$a}';
$string['error_configmask'] = '"{$a}" is a password: "********" is how it is shown, not a value. Nothing was saved';
$string['error_confignothing'] = 'Pass at least one setting';
$string['error_configquery'] = 'Pass names, section or search';
$string['error_configsection'] = 'There is no settings page "{$a}" that you can reach';
$string['error_configunknown'] = '"{$a}" is not a setting of Site administration that you can reach ("name" for core, "plugin/name" for plugins; get_site_config with search finds them). Only settings of the administration pages are read or written';
$string['error_configvalue'] = '"{$a->name}": {$a->reason}. Nothing was saved';
$string['error_contentbankcontext'] = 'The content bank is not available in this context (the site restricts where it can be used)';
$string['error_contentbankrejected'] = 'The content bank did not accept the file (unsupported type?)';
$string['error_contentbankunsupported'] = 'The content bank cannot store "{$a->filename}": its extension is missing or not supported for you here. Supported extensions: {$a->supported}';
$string['error_contentpageonly'] = 'content is only supported for mod_page (got "{$a}"); a label\'s body is its intro';
$string['error_copyfailed'] = 'The activity could not be copied: {$a}';
$string['error_copynotsupported'] = 'Activities of type {$a} cannot be copied: the module does not support backup';
$string['error_coursebadgesdisabled'] = 'Course badges are disabled site-wide (badges_allowcoursebadges)';
$string['error_coursecategorydelete'] = 'Refusing to delete the course-level category (it would wipe the whole gradebook tree)';
$string['error_coursecompletiondisabled'] = 'The course has completion tracking disabled — enable it first (local_mcpconnector_set_course_completion does, or core_course_update_courses enablecompletion=1)';
$string['error_courseimagedisabled'] = 'The site has course images turned off (Site administration > Courses > Course default settings: courseoverviewfileslimit is 0)';
$string['error_courseimagenotimage'] = '"{$a}" is not an image';
$string['error_courseimagetype'] = '"{$a->name}" is not a file type the site accepts for course images ({$a->types})';
$string['error_datafield'] = 'Field {$a->index}: {$a->reason}; nothing was saved';
$string['error_datafieldunknown'] = 'Field {$a} is not a field of this database (mod_data_get_fields lists them)';
$string['error_datapresetfailed'] = 'Moodle could not apply the preset';
$string['error_datapresetinvalid'] = 'The file is not a database preset (.zip with preset.xml)';
$string['error_datapresetremoves'] = 'The database has entries and the preset would delete these fields with their content: {$a}. Nothing was changed';
$string['error_datapresetsource'] = 'Give either preset or fileurl';
$string['error_datapresetunknown'] = 'No preset "{$a->preset}"; available: {$a->valid}';
$string['error_downloadempty'] = 'Download failed: the file is empty';
$string['error_downloadfailed'] = 'Download failed: {$a}';
$string['error_downloadnofile'] = 'The download produced no file';
$string['error_enrolcannotadd'] = 'A "{$a}" enrolment method cannot be added to this course (the plugin does not offer another one, or you may not)';
$string['error_enrolcannotdelete'] = 'This "{$a}" enrolment method cannot be deleted (the plugin does not allow it, or you may not)';
$string['error_enrolhasusers'] = '{$a} users are enrolled through this method and deleting it unenrols them: pass deleteenrolments = true to do so. Nothing was changed';
$string['error_enrolinstance'] = 'Enrolment method {$a} not found in this course (get_enrol_instances lists them)';
$string['error_enrolnoform'] = 'The enrolment plugin "{$a}" is not configured per course with a settings form (it is set up in Site administration)';
$string['error_enrolnotallowed'] = 'Users cannot be enrolled through this "{$a}" method (use a manual enrolment method)';
$string['error_enrolplugin'] = '"{$a->name}" is not an enrolment plugin enabled on the site; enabled: {$a->valid}';
$string['error_enrolpluginmissing'] = 'The enrolment method "{$a}" is not installed on this site, so its enrolments cannot be removed';
$string['error_enroltarget'] = 'Pass instanceid (an existing method) or courseid and enrol (a new one)';
$string['error_enroluser'] = 'User {$a->index}: {$a->reason}; nobody was enrolled';
$string['error_exportfilenotfound'] = 'No file {$a->path} in that context (core_files_get_files lists them)';
$string['error_exportnopackage'] = 'This {$a->modname} activity has no package to export: {$a->reason}';
$string['error_exportnotallowed'] = 'Exporting files needs the right to manage their context (edit the activity, course, category or site); a user\'s files can only be exported by that user';
$string['error_externalurlinvalid'] = 'externalurl must be a valid http(s) URL (required for mod_url)';
$string['error_feedbackhasresponses'] = 'The feedback already has responses: replacing its questions would delete them, so nothing was changed (use mode append, or delete the responses in Moodle first)';
$string['error_feedbackitem'] = 'Item {$a->index}: {$a->reason}; nothing was saved';
$string['error_feedbackmode'] = 'mode must be append or replace';
$string['error_feedbacknoitems'] = 'There are no questions to copy';
$string['error_feedbacksame'] = 'The source and the target are the same feedback';
$string['error_feedbacktemplate'] = 'Template {$a} is not available in this course (list_feedback_templates lists them)';
$string['error_filetoolarge'] = 'The file exceeds the 512 MiB limit';
$string['error_filetoolargehere'] = 'The file ({$a->size}) is larger than the {$a->max} allowed here';
$string['error_folderfilenotfound'] = 'The folder has no file {$a}';
$string['error_foldernothing'] = 'Nothing to do: give files to add or to delete';
$string['error_formsectionunknown'] = 'The settings form has no section "{$a->name}"; its sections are: {$a->valid}';
$string['error_gradecategorynotincourse'] = 'Grade category {$a->id} not found in course {$a->courseid}';
$string['error_gradeitemcategory'] = 'Grade item {$a} is the total of a category or of the course: it is set up with its category, not with this form';
$string['error_gradeitemhasgrades'] = 'The item has {$a} grades and deleting it deletes them: pass deletegrades = true to do so. Nothing was changed';
$string['error_gradeitemnotfound'] = 'Grade item {$a} not found';
$string['error_gradeitemnotincourse'] = 'Grade item {$a->id} not found in course {$a->courseid}';
$string['error_gradeitemnotmanual'] = 'Grade item {$a} belongs to an activity or an outcome: it goes away with its activity, not on its own';
$string['error_gradeitemoutcome'] = 'Grade item {$a} is an outcome item, which has its own form';
$string['error_gradeitemtarget'] = 'Pass itemid (an existing item) or courseid (a new one)';
$string['error_grademaxitemtype'] = 'grademax is not supported on "{$a}" items';
$string['error_grademaxpositive'] = 'grademax must be greater than 0';
$string['error_grademaxquizonly'] = 'grademax is supported for quiz module items only (this item belongs to mod_{$a}); change that activity\'s own grade setting instead';
$string['error_gradeorscale'] = 'Pass grade (points) OR scaleid, not both';
$string['error_httpsurlrequired'] = '{$a} must be an https:// URL';
$string['error_idnumbertaken'] = 'The ID number "{$a->idnumber}" is already used in course {$a->courseid} (by another activity or grade item)';
$string['error_importcmtype'] = 'cmid must be a quiz or a question bank module (got "{$a}")';
$string['error_importfailed'] = 'The question import failed: {$a}';
$string['error_importformat'] = 'format must be one of: {$a}';
$string['error_importonesource'] = 'Pass exactly one of questions (inline text) or fileurl';
$string['error_importonetarget'] = 'Pass exactly one of cmid (quiz or qbank) or courseid (course bank)';
$string['error_jobnotfound'] = 'Job {$a} not found (jobs can only be read by the user who started them, and are kept for 30 days)';
$string['error_lessonpage'] = 'Page {$a->index}: {$a->reason}; nothing was changed';
$string['error_lessonpageunknown'] = 'Page {$a} is not a page of this lesson (mod_lesson_get_pages lists them)';
$string['error_limitnegative'] = 'limit must be 0 (no limit) or a positive number of questions';
$string['error_ltineedstool'] = 'An External tool (lti) activity is created from a preconfigured tool: pass settings {"typeid": N} with an id from local_mcpconnector_list_lti_tools (Moodle no longer creates manually configured tools)';
$string['error_matchgrades'] = 'matchgrades must be "error" or "nearest"';
$string['error_moduledisabled'] = 'The module "{$a}" is disabled on this site (Site administration > Plugins > Activity modules > Manage activities)';
$string['error_moduleformmissing'] = 'The module "{$a}" has no settings form (mod_form.php), so its settings cannot be read or changed this way';
$string['error_moduleformredirects'] = 'The settings page of "{$a}" sends you elsewhere instead of showing a form (subsections are edited as course sections: use local_mcpconnector_update_section), so it cannot be used here';
$string['error_moduleformtarget'] = 'Pass cmid (an existing activity) or courseid and modname (a new one)';
$string['error_notcoursebackup'] = 'The archive is not a Moodle course backup (no moodle_backup.xml)';
$string['error_noth5ppackage'] = 'The file is not an H5P package (no h5p.json in the zip)';
$string['error_notmbz'] = 'The file is not a valid .mbz archive';
$string['error_notmodtype'] = 'Course module {$a->cmid} does not exist or is not a {$a->modname} activity';
$string['error_notscormpackage'] = 'The file is not a SCORM package (no imsmanifest.xml in the zip)';
$string['error_notvideo'] = 'The file is not a video (detected type: {$a}); use MP4, M4V or WebM';
$string['error_nouserenrolment'] = 'User {$a->userid} has no enrolment in course {$a->courseid} matching method "{$a->enrol}" and instance {$a->instanceid} — core_enrol_get_course_enrolment_methods lists the course\'s methods';
$string['error_permcapability'] = 'The capability "{$a}" does not exist or does not apply in this context';
$string['error_permcontext'] = 'Pass contextid, or contextlevel ({$a}) and instanceid';
$string['error_permlocked'] = '"{$a->capability}" is prohibited for this role in {$a->context}, so it cannot be overridden here';
$string['error_permnocontext'] = 'Context not found: {$a}';
$string['error_permrole'] = 'Role {$a} cannot be overridden here by you (get_role_permissions lists the roles you can)';
$string['error_permsystem'] = 'Permissions are not overridden in the system context: role definitions are changed in Site administration > Users > Define roles';
$string['error_permunsafe'] = '"{$a}" carries risks and you can only override safe capabilities here (moodle/role:safeoverride)';
$string['error_permvalue'] = 'permission must be one of: {$a}';
$string['error_purgeonetarget'] = 'Pass exactly one of categoryid or questionids';
$string['error_quizgrademaxrequires42'] = 'Changing the quiz maximum grade requires Moodle 4.2 or later';
$string['error_quizhasattempts'] = 'The quiz already has attempts, so its questions and pages cannot change (as on the Questions page); delete the attempts in Moodle first';
$string['error_quizlastbreak'] = 'The last slot of a quiz has no page break after it';
$string['error_quizlastinsection'] = 'Slot {$a} is the only one of its section: remove the section first (set_quiz_sections) or move another question into it';
$string['error_quizmoveself'] = 'A slot cannot be moved after itself';
$string['error_quizpage'] = 'Page {$a->page} does not exist: pages go from 1 to {$a->max}';
$string['error_quizperpage'] = 'questionsperpage must be 0 or more (-1 = do not repaginate)';
$string['error_quizquestion'] = 'Question {$a->index}: {$a->reason}; nothing was changed';
$string['error_quizrulesonly'] = 'completionpassorattemptsexhausted/completionminattempts are only for mod_quiz (got "{$a}")';
$string['error_quizsectionpage'] = 'A section starts at the first slot of a page, and slot {$a} is not: add a page break before it first (set_quiz_page_breaks)';
$string['error_quizsections'] = 'sections must list every section once, the first starting at slot 1';
$string['error_quizsectionslot'] = 'A section cannot start at slot {$a->slot}: the quiz has {$a->max} slots';
$string['error_quizslotunknown'] = 'Slot {$a} is not a slot of this quiz (get_quiz_structure lists them)';
$string['error_randomcountrange'] = 'count must be between 1 and 100';
$string['error_recyclebindelete'] = 'Give itemids, or all = true to empty the bin; not both';
$string['error_recyclebindisabled'] = 'This recycle bin is disabled on the site (tool_recyclebin | {$a})';
$string['error_recyclebinitem'] = 'Item {$a} is not in this recycle bin (list_recyclebin lists them)';
$string['error_recyclebintarget'] = 'Give either courseid (its bin of deleted activities) or categoryid (its bin of deleted courses)';
$string['error_requirescategorymanager'] = '{$a} requires Moodle 4.5 or later (this site runs an older release)';
$string['error_requiresqbankmodel'] = '{$a} requires Moodle 5.0 or later (question banks are course modules from 5.0; this site runs an older release)';
$string['error_resetnothing'] = 'No reset option is selected: name the options (get_course_reset_form lists them) or use usedefaults';
$string['error_restoreprecheck'] = 'Restore precheck failed: {$a}';
$string['error_scalenotincourse'] = 'Scale {$a->id} cannot be used in course {$a->courseid}: it must be a site (standard) scale or one of this course\'s own scales';
$string['error_scaletooshort'] = 'The scale must have at least 2 comma-separated values (worst first)';
$string['error_scormnothingtoupdate'] = 'Nothing to update — pass packageurl and/or at least one setting';
$string['error_scormrulesonly'] = 'completionscormstatus/completionstatusallscos are only for mod_scorm (got "{$a}")';
$string['error_sectionnothingtoupdate'] = 'Nothing to update — pass at least one of name, summary, summaryformat or visible';
$string['error_sectionnumoutofrange'] = 'Section number {$a->sectionnum} is out of range: new sections must be between 0 and {$a->max} (the site maximum, moodlecourse/maxsections)';
$string['error_settinglocked'] = 'The setting "{$a->name}" of this {$a->modname} is locked by its settings form right now (an administrator lock, existing data…), so it cannot be changed';
$string['error_settingnotallowed'] = '{$a->name} must be one of: {$a->allowed} (got "{$a->value}")';
$string['error_settingsinvalid'] = 'The {$a->modname} settings form rejected the values, nothing was saved: {$a->errors}';
$string['error_settingsnotjson'] = 'settings must be a JSON object as a string, e.g. {"timeopen": 1767225600, "attempts": 2} ({$a->lister} lists the fields)';
$string['error_settingstored'] = '{$a->name}: {$a->message} (a value saved earlier that this call did not change and the Moodle form no longer accepts; fix it in the same call, e.g. settings {$a->fix})';
$string['error_settingunavailable'] = 'The {$a->modname} settings form has no field "{$a->name}" here: {$a->reason}';
$string['error_settingunknown'] = 'The {$a->modname} settings form has no field "{$a->name}" ({$a->lister} lists the fields)';
$string['error_settingvalue'] = 'Invalid value for "{$a->name}": {$a->reason}';
$string['error_shortnametaken'] = 'The short name "{$a}" is already used by another course — choose another one, or omit it to derive a unique one from the backup';
$string['error_sitecompletiondisabled'] = 'Completion tracking is disabled site-wide (Site administration > Advanced features)';
$string['error_supervideonotcreated'] = 'The Super Video activity did not come out as requested and was deleted: {$a}';
$string['error_supervideonothingtoupdate'] = 'Nothing to update — pass videourl, captions, captionsmode=replace and/or at least one setting';
$string['error_supervideoversion'] = 'Super Video (mod_supervideo) {$a->required} (3.4.2) or later is required; this site has {$a->installed}';
$string['error_tempfilewrite'] = 'Cannot write the temporary file for the download';
$string['error_toomanycaptions'] = 'An activity can have at most {$a->max} caption tracks ({$a->existing} kept + {$a->given} given)';
$string['error_transcriptneedscaptions'] = 'The transcript (transcriptenabled=1) needs at least one caption track';
$string['error_unenrolnocapability'] = 'User enrolment {$a->ueid} (method "{$a->enrol}", instance {$a->instanceid}) needs the capability enrol/{$a->enrol}:unenrol in course {$a->courseid}';
$string['error_unenrolnotallowed'] = 'The "{$a->enrol}" enrolment method does not allow removing user enrolment {$a->ueid} (instance {$a->instanceid}) by hand — it is managed by the method itself (e.g. a cohort, meta link or external database)';
$string['error_unknownmodule'] = 'Unknown module type "{$a}"';
$string['error_uploadfailed'] = 'Upload failed: {$a}';
$string['error_uploadurlhttps'] = 'uploadurl must be an https:// URL (mint one with moodle_request_file_upload)';
$string['error_urlonlyparams'] = 'externalurl/display are only for mod_url (got "{$a}")';
$string['error_usernotfound'] = 'User {$a} not found';
$string['error_weightrange'] = 'weight must be a 0-100 percentage';
$string['event_chat_identity_provisioned'] = 'Chat identity provisioned';
$string['event_key_activated'] = 'MCP key reactivated';
$string['event_key_regenerated'] = 'MCP key regenerated';
$string['event_key_revoked'] = 'MCP key revoked';
$string['event_key_suspended'] = 'MCP key suspended';
$string['event_license_updated'] = 'MCP Connector license updated';
$string['event_oauth_token_issued'] = 'MCP client authorised (OAuth)';
$string['event_services_deprovisioned'] = 'MCP services deprovisioned';
$string['existing_users'] = 'Existing users';
$string['field_automaticsend'] = 'Automatic sending';
$string['field_automaticsend_help'] = 'On: the certificate is issued and emailed automatically to every student who can access the activity (its access restrictions decide when). Off: students get it when they open the activity. It is not a field of the settings form but the switch on the activity page, saved with mod_coursecertificate\'s own function; settings takes it like any other field.';
$string['fixhint_or'] = 'or';
$string['health_auto_sync'] = 'Auto-sync services';
$string['health_heading'] = 'Connection health';
$string['health_keys'] = 'MCP keys';
$string['health_keys_detail'] = '{$a->active} active · {$a->suspended} suspended · {$a->revoked} revoked · {$a->expired} expired';
$string['health_last_sync'] = 'Last user sync';
$string['health_panel_checked'] = 'Last license check';
$string['health_panel_status'] = 'Panel connectivity (cached)';
$string['health_telemetry'] = 'Telemetry (opt-in)';
$string['health_telemetry_failed'] = 'Telemetry failed: {$a}';
$string['health_telemetry_hint'] = 'Enable telemetry in the Settings tab to share versions and key counts with the panel (helps support — never personal data).';
$string['health_telemetry_last'] = 'last sent:';
$string['health_telemetry_send'] = 'Send now';
$string['health_telemetry_sent'] = 'Telemetry sent to the panel.';
$string['health_versions'] = 'Versions';
$string['invalidservice'] = 'Unknown service.';
$string['key_action_for'] = '{$a->action} ({$a->user})';
$string['key_activate'] = 'Activate';
$string['key_activate_failed'] = 'Failed to activate key.';
$string['key_activated'] = 'Key activated.';
$string['key_lifetime_days'] = 'Key lifetime (days)';
$string['key_lifetime_days_desc'] = 'How long a newly issued MCP key stays valid. 0 means no expiry. Keys are renewed automatically before they lapse (the user is emailed a new key).';
$string['key_regen_failed'] = 'Failed to regenerate key.';
$string['key_regenerate_confirm'] = 'Regenerate the MCP key for {$a}? The current key is revoked and a new one is emailed.';
$string['key_regenerate_email'] = 'Regenerate & email key';
$string['key_regenerated'] = 'Key regenerated.';
$string['key_revoke'] = 'Revoke';
$string['key_revoke_confirm'] = 'Revoke the MCP key for {$a}? This is permanent and cannot be undone.';
$string['key_revoke_failed'] = 'Failed to revoke key.';
$string['key_revoked'] = 'Key revoked.';
$string['key_send_failed'] = 'Failed to send key email.';
$string['key_send_queued'] = 'Key regenerated. The email is being sent in the background.';
$string['key_sent'] = 'Key email sent.';
$string['key_status_active'] = 'Active';
$string['key_status_other_panel'] = 'Other panel';
$string['key_status_other_panel_help'] = 'This key was issued for a different panel and stopped working when this site was paired with the current one. Regenerate it to issue a working key.';
$string['key_status_revoked'] = 'Revoked';
$string['key_status_suspended'] = 'Suspended';
$string['key_suspend'] = 'Suspend';
$string['key_suspend_failed'] = 'Failed to suspend key.';
$string['key_suspended'] = 'Key suspended.';
$string['keys_actions'] = 'Actions';
$string['keys_created'] = 'Created';
$string['keys_empty'] = 'No keys are registered for this license yet.';
$string['keys_key'] = 'Key';
$string['keys_missing_license'] = 'Configure a license before managing keys.';
$string['keys_refresh'] = 'Refresh from panel';
$string['keys_refresh_failed'] = 'Failed to refresh keys from the panel: {$a}';
$string['keys_refreshed'] = 'Key statuses refreshed from the panel.';
$string['keys_regenerate_all'] = 'Regenerate all keys and email them';
$string['keys_regenerate_all_confirm'] = 'Regenerate the MCP keys of every affected user? Users affected: {$a}. Each current key is revoked and replaced, and every user is emailed a new key — their old key stops working immediately.';
$string['keys_regenerate_all_done'] = 'Keys regenerated and emailed: {$a}.';
$string['keys_regenerate_all_failed'] = 'Keys that could not be regenerated: {$a}.';
$string['keys_regenerate_all_none'] = 'Every key already belongs to the current panel.';
$string['keys_regenerate_all_queued'] = 'Keys are being regenerated in the background (users affected: {$a}). Each user is emailed a new key as it is issued.';
$string['keys_role'] = 'Roles';
$string['keys_section'] = 'MCP keys';
$string['keys_sent'] = 'Sent';
$string['keys_status'] = 'Status';
$string['keys_user'] = 'User';
$string['license_admin_notice'] = 'MCP Connector needs a valid license to work. Configure it under {$a}.';
$string['license_checked_at'] = 'Last checked: {$a}';
$string['license_config_required'] = 'Changing the license or the panel secret requires the site configuration capability (moodle/site:config).';
$string['license_empty'] = 'License key is required.';
$string['license_error'] = 'License is incorrect or could not be verified.';
$string['license_heading'] = 'License';
$string['license_help'] = 'Enter your license key and validate it.';
$string['license_label'] = 'License key';
$string['license_ok'] = 'License verified.';
$string['license_ok_panel_changed'] = 'License verified — against a different panel from the one in use so far. The keys issued for the previous panel no longer work: regenerate them.';
$string['license_recheck'] = 'Verify now';
$string['license_required'] = 'A valid license is required to activate Studio LXD.';
$string['license_save'] = 'Validate license';
$string['license_status_error'] = 'Incorrect';
$string['license_status_label'] = 'License status: {$a}';
$string['license_status_missing'] = 'Missing';
$string['license_status_ok'] = 'Configured';
$string['mcpconnector:manage'] = 'Manage MCP Connector';
$string['missing'] = 'Missing';
$string['missingservice'] = 'Service record is missing.';
$string['ok'] = 'OK';
$string['panel_changed_warning'] = 'MCP keys issued for a different panel: {$a}. They stopped working when this site was paired with the current panel, and stay broken until they are regenerated. Regenerating revokes each of them and emails its user a new key.';
$string['panel_error_email_failed'] = 'The key was regenerated but the email could not be sent.';
$string['panel_error_invalid_body'] = 'The panel rejected the request as malformed.';
$string['panel_error_invalid_credentials'] = 'The panel rejected the license key or panel secret.';
$string['panel_error_invalid_license'] = 'Configure and validate a license before performing this action.';
$string['panel_error_invalid_user'] = 'The Moodle user for this key no longer exists.';
$string['panel_error_key_revoked'] = 'The key is revoked and can no longer be changed.';
$string['panel_error_missing_panel_secret'] = 'The panel secret is not configured. Enter the license key and panel secret pair issued by your panel.';
$string['panel_error_missing_signature'] = 'The request signature was missing or could not be verified. Check the panel secret.';
$string['panel_error_no_service'] = 'The user is no longer assigned to any MCP service.';
$string['panel_error_not_found'] = 'The key was not found on the panel.';
$string['panel_error_rate_limited'] = 'Too many requests to the panel. Try again in a minute.';
$string['panel_error_regenerate_failed'] = 'The key could not be regenerated.';
$string['panel_error_revoke_failed'] = 'The previous key could not be revoked on the panel.';
$string['panel_error_server_error'] = 'The panel reported an internal error.';
$string['panel_error_unknown'] = 'The panel returned an unexpected error.';
$string['panel_error_url_mismatch'] = 'This site URL does not match the URL registered in the panel.';
$string['panel_pair_notice'] = 'The license key and panel secret pair is shown only ONCE by the panel when the connection is created. If the secret is lost, it cannot be recovered: rotate (re-generate) the pair in the panel and enter the new values here.';
$string['panel_secret'] = 'Panel secret';
$string['panel_secret_help'] = 'Shared secret used to sign every request the plugin sends to the panel.';
$string['panel_secret_missing'] = 'The panel secret is not configured. Enter the license key and panel secret pair issued by your panel.';
$string['panel_url'] = 'Panel URL';
$string['pluginname'] = 'MCP Connector for Moodle';
$string['potential_users'] = 'Potential users';
$string['privacy:metadata:jobs'] = 'Background jobs (course backup or restore) a user started through the web services.';
$string['privacy:metadata:jobs:error'] = 'Why the job failed, if it did.';
$string['privacy:metadata:jobs:params'] = 'The job parameters (course, category, names and transfer URLs), removed when the job ends.';
$string['privacy:metadata:jobs:result'] = 'The job result (backup file name and size, or the restored course).';
$string['privacy:metadata:jobs:status'] = 'The job status.';
$string['privacy:metadata:jobs:timecreated'] = 'When the job was started.';
$string['privacy:metadata:jobs:timemodified'] = 'When the job status last changed.';
$string['privacy:metadata:jobs:type'] = 'The kind of job (backup or restore).';
$string['privacy:metadata:jobs:userid'] = 'The user who started the job.';
$string['privacy:metadata:localkeys'] = 'MCP key metadata stored locally (never key values or tokens).';
$string['privacy:metadata:localkeys:expiresat'] = 'When the key expires, if it has an expiry.';
$string['privacy:metadata:localkeys:keylast4'] = 'The last 4 characters of the key, for identification.';
$string['privacy:metadata:localkeys:panelfingerprint'] = 'A hash identifying the panel connection that issued the key.';
$string['privacy:metadata:localkeys:panelkeyid'] = 'The panel-side identifier of the key.';
$string['privacy:metadata:localkeys:roles'] = 'The Moodle roles the key may act with.';
$string['privacy:metadata:localkeys:sentat'] = 'When the key was emailed to the user.';
$string['privacy:metadata:localkeys:status'] = 'The key status (active, suspended or revoked).';
$string['privacy:metadata:localkeys:timecreated'] = 'When the key was created.';
$string['privacy:metadata:localkeys:timemodified'] = 'When the key record was last changed.';
$string['privacy:metadata:localkeys:userid'] = 'The user the MCP key belongs to.';
$string['privacy:metadata:moodlemcp'] = 'Data sent to the MCP Connector panel (the Studio LXD service) to create and manage the user\'s MCP keys. With that key, the AI assistant the user connects can read and change in Moodle whatever the user\'s web-service token allows.';
$string['privacy:metadata:moodlemcp:expiresat'] = 'When the key expires, if it has an expiry.';
$string['privacy:metadata:moodlemcp:fullname'] = 'The user\'s full name and main role, used as the key\'s label in the panel.';
$string['privacy:metadata:moodlemcp:roles'] = 'The user roles mapped to MCP services.';
$string['privacy:metadata:moodlemcp:token'] = 'The web service token generated for the user, which the panel uses to call Moodle on the user\'s behalf.';
$string['privacy:metadata:moodlemcp:userid'] = 'The Moodle user ID.';
$string['privacy:metadata:preference:optout'] = 'The MCP services an administrator removed the user from, so the automatic sync does not add them back.';
$string['secret_keep_blank'] = 'Leave blank to keep the current value.';
$string['service_edit_heading'] = 'Edit functions for service "{$a}"';
$string['service_functions'] = 'Allowed functions';
$string['service_name_admin'] = 'Administrator';
$string['service_name_editingteacher'] = 'Teacher';
$string['service_name_manager'] = 'Manager';
$string['service_name_student'] = 'Student';
$string['service_name_teacher'] = 'Non-editing teacher';
$string['service_name_user'] = 'Authenticated user';
$string['service_restore'] = 'Restore service';
$string['service_restore_confirm'] = 'Restore service "{$a}" to its baseline function list? This overwrites the current whitelist.';
$string['service_restore_failed'] = 'Unable to restore service baseline.';
$string['service_restored'] = 'Service "{$a}" restored to baseline.';
$string['service_updated'] = 'Service "{$a}" updated.';
$string['services_created'] = '{$a} Studio LXD service(s) were created.';
$string['services_heading'] = 'Services';
$string['services_table_actions'] = 'Actions';
$string['services_table_service'] = 'Service';
$string['services_table_status'] = 'Status';
$string['settingmissing_availability'] = 'access restrictions are disabled on the site, and the form leaves them out while they are. A site administrator enables them in Site administration > Advanced features > Enable restricted access, or with local_mcpconnector_set_site_config {"enableavailability": true}';
$string['settingmissing_competencies'] = 'competencies are disabled on the site, and the form leaves them out while they are. A site administrator enables them in Site administration > Competencies > Competencies settings, or with local_mcpconnector_set_site_config {"core_competency/enabled": true}';
$string['settingmissing_completioncourse'] = 'completion tracking is disabled in this course (id {$a->courseid}), and the form leaves out every completion setting while it is. Enable it with core_course_update_courses (courses: [{"id": {$a->courseid}, "enablecompletion": 1}]) or in the course settings (Completion tracking > Enable completion tracking: Yes), then try again';
$string['settingmissing_completionsite'] = 'completion tracking is disabled on the site, and the form leaves out every completion setting while it is. A site administrator enables it in Site administration > Advanced features > Enable completion tracking, or with local_mcpconnector_set_site_config {"enablecompletion": true}; the course needs it enabled too (core_course_update_courses with "enablecompletion": 1)';
$string['settingmissing_downloadcontent'] = 'downloading course content is disabled on the site, and the form leaves the setting out while it is. A site administrator enables it in Site administration > Courses > Download course content, or with local_mcpconnector_set_site_config {"downloadcoursecontentallowed": true}';
$string['settingmissing_lang'] = 'forcing an activity\'s language needs the capability moodle/course:setforcedlanguage in this course, which you do not have, so the form leaves the setting out';
$string['settingmissing_outcomes'] = 'outcomes are disabled on the site, and the form leaves them out while they are. A site administrator enables them in Site administration > Advanced features > Enable outcomes, or with local_mcpconnector_set_site_config {"enableoutcomes": true}';
$string['settingmissing_tags'] = 'tags are disabled on the site or for activities, and the form leaves them out while they are. A site administrator enables them in Site administration > Advanced features > Enable tags (local_mcpconnector_set_site_config {"usetags": true}) and the "Activities" tag area in Site administration > Appearance > Manage tags';
$string['tab_chat'] = 'Chat';
$string['tab_health'] = 'Health';
$string['tab_keys'] = 'Keys';
$string['tab_license'] = 'License';
$string['tab_services'] = 'Services';
$string['tab_settings'] = 'Settings';
$string['tab_users'] = 'Users';
$string['task_course_transfer'] = 'MCP Connector background job (backup, restore, copy, export)';
$string['task_sync_users'] = 'Sync Studio LXD users';
$string['taskfailed'] = 'MCP Connector task failed: {$a}';
$string['telemetry_enabled'] = 'Send telemetry to the panel';
$string['telemetry_enabled_desc'] = 'Opt-in: shares plugin/Moodle/PHP versions and key COUNTS with the panel about once a day (never personal data). Helps support diagnose issues proactively.';
$string['telemetry_section'] = 'Telemetry';
$string['users_add'] = 'Add';
$string['users_add_failed_plural'] = '{$a} users could not be added.';
$string['users_add_failed_singular'] = '1 user could not be added.';
$string['users_added_email_queued'] = 'The keys are being emailed in the background.';
$string['users_added_plural'] = '{$a} users added.';
$string['users_added_singular'] = '1 user added.';
$string['users_assigned'] = 'Assigned users';
$string['users_available'] = 'Available users';
$string['users_bulk_queued'] = '{$a} users will be processed in the background over the next few minutes (cron). Their keys are emailed as they are created.';
$string['users_manage'] = 'Manage users';
$string['users_remove'] = 'Remove';
$string['users_removed_plural'] = '{$a} users removed.';
$string['users_removed_singular'] = '1 user removed.';
$string['users_sync_all'] = 'Sync all';
$string['users_sync_queued'] = 'Sync queued. It will run in the background.';
$string['warning_completionunlocked'] = 'Completion settings were unlocked because learners already have completion data for this activity: Moodle recalculates their completion with the new rules';
$string['warning_gradepassabovemax'] = 'gradepass ({$a->gradepass}) is above grademax ({$a->grademax}); set a coherent gradepass with this same tool';
$string['warning_minutesrounded'] = '{$a->name}: the minutes were rounded down to a multiple of {$a->step}, the step the form allows';
$string['warning_settingadjusted'] = '{$a->name} was stored as {$a->stored} instead of {$a->wanted} (the module adjusted it)';
$string['warning_settingnoeffect'] = '{$a->name} has no effect with the other values: {$a->onlyif}';
$string['warning_supervideocompletionkept'] = 'completionpercent changed: completions already recorded are not recalculated';
$string['warning_supervideocompletionreset'] = 'Completion switched to automatic: every learner\'s completion of this activity was reset and recalculated';
$string['warning_supervideofilename'] = 'The video was stored as "{$a}" (the name given did not end in .mp4, .m4v or .webm)';
$string['warning_supervideotranscriptoff'] = 'The transcript was turned off: the activity has no caption tracks left';
$string['warning_supervideovideofiles'] = 'The activity\'s video area holds {$a} files instead of one; check the activity in Moodle';
$string['warning_supervideoviews'] = 'Video replaced: recorded views and completions are kept; if the length changed, the percentage stored for each learner is still the old one';
