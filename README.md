# MCP Connector for Moodle (local_mcpconnector)

[![Moodle Plugin CI](https://github.com/studiolxd/moodle-local_mcpconnector/actions/workflows/moodle-plugin-ci.yml/badge.svg)](https://github.com/studiolxd/moodle-local_mcpconnector/actions/workflows/moodle-plugin-ci.yml)

Connect your Moodle site to AI assistants (Claude, and any client that speaks
the [Model Context Protocol](https://modelcontextprotocol.io)) through the
[Studio LXD](https://slxd.app) panel. The plugin provisions role-scoped
Moodle web-service tokens and turns them into revocable **MCP keys** that an
assistant presents to query your site.

This repository is the **source of truth** for the plugin. It is developed
against the [`lmsmcp`](https://lmsmcp.slxd.app) panel — part of the
[Studio LXD](https://slxd.app) suite — and released independently of that
panel's codebase.

## Requires a Studio LXD account (commercial service)

**This plugin does not work on its own.** It is the Moodle-side client of the
[**Studio LXD**](https://slxd.app) hosted panel (product: `lmsmcp`, at
[lmsmcp.slxd.app](https://lmsmcp.slxd.app)) — a separate, commercial
subscription service. You need an account and a license there to use it; an
account can be created at [slxd.app](https://slxd.app) with a
30-day free trial. The plugin talks to that panel over a signed HTTPS API and
to no other third party.

### Data sent to the Studio LXD panel

When an administrator provisions a user, the plugin sends the following to the
panel (see the plugin's Privacy settings for the machine-readable declaration):

- the user's **full name** and, in the emailed key, their **email address**;
- the user's **effective roles** (admin / manager / teacher / student / …);
- a **Moodle web-service token** minted for that user, scoped to the MCP
  services this plugin creates.

The panel stores the token **encrypted** and returns an **MCP key** whose value
is shown **once** (it is emailed to the user and never stored by Moodle again —
only its last 4 characters and status are kept locally). Revoking or suspending
a key from the plugin, or deleting the Moodle user, revokes it on the panel.

Review the panel's own [terms](https://slxd.app/en/legal/terms) and
[privacy policy](https://slxd.app/en/legal/privacy) before enabling this
in production; permanent web-service tokens and MCP keys are delivered by
email.

## What it adds

Under *Site administration → Plugins → Local plugins → MCP Connector*:

- **License** — license key and signing secret (changing them requires
  `moodle/site:config`). The panel URL and the MCP endpoint URL need no input:
  the plugin talks to the default panel, which supplies the endpoint URL.
- **Services** — the six role-scoped web-service definitions and their allowed
  functions.
- **Users** — assign/remove users to a service (mints/revokes their key).
- **Keys** — per-user key lifecycle: suspend, activate, revoke, regenerate +
  email, and reconcile status with the panel. Keys issued for a *different*
  panel (see below) are flagged here and can be regenerated in bulk.
- **Chat** — the assistant's own identity: creates a Moodle service account
  (no interactive access), gives it a role you pick from the site's existing
  roles **at system level**, mints its token and registers it in the panel as
  the chat's service key. Nothing is created until you ask for it here, and
  the page says plainly what that role can reach and that every member of your
  organisation chats through that one identity. The status block verifies the
  token with a real web-service call, not just by checking it exists.
- **Settings** — a standard admin settings page (changes are logged and
  searchable): per-role auto-sync, key lifetime, the key-delivery email
  template and opt-in telemetry.

Every key action, license change, deprovision, chat provisioning and OAuth
authorisation is logged as a Moodle event (*Reports → Logs*). Users removed or
revoked by an administrator stay out: the automatic sync never re-adds them.

## Web-service functions

The six role services (*Services*) carry Moodle core functions (and those of
other plugins, such as mod_customcert, when installed) plus the plugin's own
`local_mcpconnector_*` functions, for what core has no web service for. The
plugin's functions are in the administrator, manager and editing teacher
services; the site settings ones only in the administrator's, and
`get_grade_categories` (read-only) in the non-editing teacher's too. A
service only gets the functions this Moodle knows, so those of a later Moodle
or of a plugin that is not installed are skipped; upgrades add new functions
without removing what the administrator changed.
Each function checks the same capabilities as the Moodle page it stands in for.
Many work through Moodle's own form for that page (activity settings, blocks,
enrolment methods, badges, grade items, course reset): `get_*_form` describes
the fields, `settings` takes the values as JSON and `validate_only` checks
them with that form without saving. A field the form leaves out for a known
reason (completion tracking off in the course, a site feature off…) is
refused with that reason and how to change it. The full reference for 1.8.0 (parameters, returns,
services, Moodle versions) is in [docs/1.8.0-functions.md](docs/1.8.0-functions.md).

### Activity settings (any activity, through its own settings form)

- `get_module_form` (read): Describe every field of an activity's settings form (current values or defaults), normalised for create_module/update_module settings.
- `create_module` (write): Create an activity module (forum, assign, …) in a course section with sensible defaults. Unlike core_courseformat_new_module it is not limited to quick-create modules.
- `update_module` (write): Update an existing course module: name, intro (description), visibility, completion, idnumber, or any field of its settings form (settings).
- `update_section` (write): Update a course section's name, summary, visibility and/or access restrictions.
- `list_lti_tools` (read): List the external tools (LTI) a course can use, with the typeid to create one.

### Activities created from files

- `create_scorm` (write): Create a SCORM activity downloading its package from an HTTPS URL.
- `update_scorm` (write): Replace an existing SCORM's package and/or its mod_scorm settings, preserving cmid/instance/attempts.
- `create_supervideo` (write): Create a Super Video (mod_supervideo 3.4.2+) activity downloading its video and WebVTT caption tracks from HTTPS URLs, with transcript and completion by percentage watched.
- `update_supervideo` (write): Replace the video and/or caption tracks of a Super Video activity, or change its settings, keeping its cmid, views and completions.
- `create_resource` (write): Create a File resource (mod_resource) downloading the file from an HTTPS URL.
- `create_h5p` (write): Create an H5P activity downloading its .h5p package from an HTTPS URL.
- `create_book` (write): Create a book with its chapters in one call (core can only read books).
- `add_to_content_bank` (write): Upload a file (e.g. .h5p) into the content bank from an HTTPS URL.

### Quizzes and questions

- `create_quiz` (write): Create a quiz (mod_quiz) from the site defaults: main settings, readable review options and overall feedback, or any field of its settings form.
- `update_quiz` (write): Change a quiz's settings: dates, attempts, grading, readable review options and overall feedback, or any field of its settings form.
- `get_quiz_structure` (read): A quiz's sections and slots (pages, questions, marks).
- `list_questions` (read): List the questions of a question bank category.
- `add_quiz_questions` (write): Add specific questions from the bank to a quiz.
- `remove_quiz_slots` (write): Remove slots from a quiz.
- `move_quiz_slot` (write): Move a quiz slot after another one.
- `set_quiz_page_breaks` (write): Repaginate a quiz and/or set page breaks after slots.
- `set_quiz_sections` (write): Set a quiz's sections (headings, shuffling).
- `import_questions` (write): Import questions (GIFT, Aiken or Moodle XML) into a quiz, a shared bank or the course bank.
- `add_random_questions` (write): Add N random-question slots to a quiz drawing from a question bank category.
- `list_question_banks` (read): List a course's question banks (shared qbank modules and quiz banks) with category ids and counts.
- `purge_questions` (write): Delete questions by id or by category (optionally with subcategories and the categories themselves).

### Feedback

- `create_feedback` (write): Create a feedback activity (mod_feedback) with its settings.
- `update_feedback` (write): Change a feedback activity's settings.
- `add_feedback_items` (write): Add questions to a Feedback activity, each through its type's own form.
- `copy_feedback_items` (write): Copy every question of one Feedback activity into another (append or replace).
- `list_feedback_templates` (read): List the Feedback templates a course can use.
- `use_feedback_template` (write): Load a Feedback template into an activity (append or replace).

### Course certificates

- `create_coursecertificate` (write): Create a course certificate (mod_coursecertificate): template, automatic sending, expiry, access restrictions and completion.
- `update_coursecertificate` (write): Change a course certificate's settings.
- `list_certificate_templates` (read): List the certificate templates a course certificate can use in a course.

### Lessons

- `add_lesson_pages` (write): Add pages (content, questions, structure) with answers and jumps to a Lesson.
- `update_lesson_page` (write): Change and/or move a Lesson page.
- `delete_lesson_page` (write): Delete a Lesson page.

### Databases

- `add_data_fields` (write): Add fields to a Database activity.
- `delete_data_field` (write): Delete a field of a Database activity.
- `list_data_presets` (read): List the presets a Database activity can use.
- `import_data_preset` (write): Apply a preset (site preset or .zip by URL) to a Database activity.

### Folders and books

- `update_folder_files` (write): Add, replace and delete files of a Folder activity (files by HTTPS URL).
- `add_book_chapters` (write): Add chapters to an existing Book.
- `update_book_chapter` (write): Edit a chapter of a Book.
- `reorder_book_chapters` (write): Put the chapters of a Book in a new order.

### Assignments

- `update_assign` (write): Configure an assignment: dates, grading (points or scale), attempts, submission types.

### Copy, export, backup and jobs

- `copy_module` (write): Copy an activity into a course and section (same or another course), sync or async.
- `export_file` (read): Upload one stored file to a presigned HTTPS PUT URL (needs the right to manage its context).
- `export_module_package` (read): Upload an activity's main package (SCORM, H5P, file, IMS CP, folder zip) to a presigned PUT URL.
- `backup_course` (write): Back a course up to .mbz and upload it to an HTTPS PUT URL (core has no backup webservice).
- `restore_course` (write): Restore a .mbz from an HTTPS URL into a new course (core has no restore webservice).
- `get_job` (read): Status and result of a background job (async backup, restore, copy, export, bin restore or reset).

### Course structure

- `list_recyclebin` (read): List the recycle bin of a course (deleted activities) or a category (deleted courses).
- `restore_recyclebin_item` (write): Restore an item of a course or category recycle bin, sync or async.
- `delete_recyclebin_items` (write): Delete recycle bin items for good, or empty the bin.
- `get_block_form` (read): Describe a course block's configuration form (fields, values, options).
- `add_block` (write): Add a block to a course page, configured through its own form.
- `configure_block` (write): Configure a course block through its own configuration form.
- `remove_block` (write): Remove a block from a course page.
- `set_course_image` (write): Set (from an HTTPS URL) or remove the course image.
- `get_course_reset_form` (read): Describe the reset options of a course, from its reset form.
- `reset_course` (write): Reset a course with explicitly named options, validated by its reset form; sync or async.
- `set_course_completion` (write): Replace a course's completion criteria (activities and/or passing grade).

### Enrolments

- `get_enrol_instances` (read): Every enrolment method of a course, in any state and of any plugin, with what can be done with each.
- `get_enrol_instance_form` (read): Describe the settings form of an enrolment method (existing or new), from the plugin's own form.
- `add_enrol_instance` (write): Add an enrolment method to a course through the plugin's own form and validation.
- `update_enrol_instance` (write): Change an enrolment method's settings through the plugin's own form and validation.
- `delete_enrol_instance` (write): Delete an enrolment method of a course (and, when asked, the enrolments through it).
- `enrol_users` (write): Enrol users with role, dates and status, choosing whether the course welcome message is sent.
- `unenrol_user` (write): Unenrol a user from a course through any enrolment method (fee, self, manual…), optionally only one method or instance. Needs enrol/<method>:unenrol in the course.

### Permissions

- `get_role_permissions` (read): Role permission overrides and results in a context, as its Permissions page.
- `set_role_permission` (write): Override a role's permission for a capability in a context, as its Permissions page.

### Badges

- `get_badge_form` (read): Describe the details form of a badge (existing or new), from its own form.
- `create_badge` (write): Create a course or site badge through its own form (image by URL).
- `update_badge` (write): Change a badge's details through its own form.
- `get_badge_criteria` (read): The criteria of a badge, how they combine and the types it accepts.
- `get_badge_criteria_form` (read): Describe the form of one criterion of a badge, from the criteria page's form.
- `set_badge_criteria` (write): Set a criterion of a badge through the criteria form, and how the criteria combine.
- `delete_badge_criteria` (write): Delete a criterion of a badge.
- `issue_badge` (write): Award a badge to a user (core has webservices to read badges but none to award).

### Gradebook

- `get_grade_item_form` (read): Describe the gradebook's form of a grade item (existing or a new manual one).
- `create_grade_item` (write): Create a manual grade item through the gradebook's own form.
- `edit_grade_item` (write): Change a grade item through the gradebook's own form.
- `delete_grade_item` (write): Delete a manual grade item (and, when asked, its grades).
- `update_grade_item` (write): Update a gradebook item: grade to pass, weight, visibility, category.
- `get_grade_categories` (read): Read a course's grade categories with their configuration (aggregation, scale, grade-to-pass).
- `update_grade_category` (write): Update a grade category: rename, aggregation, empty-grade handling, and its total's scale/grade-to-pass.
- `delete_grade_category` (write): Delete a grade category (its items and children move to the parent).
- `create_scale` (write): Create a grading scale in a course (idempotent by name).

### Site administration (mcpconnector_admin only)

- `get_site_config` (read): Read site settings of the Site administration tree (passwords masked). Site administrators only.
- `set_site_config` (write): Change site settings of the Site administration tree, each validated by itself. Site admins only.

## Moodle versions

Moodle 4.2 to 5.3. Some behaviour depends on the version:

- **Quiz review "max marks"** (`review.maxmarks` in `create_quiz` /
  `update_quiz`): Moodle 4.3+. On 4.2 it is refused, and "marks" shows the
  mark and its maximum together.
- **Course welcome message** (`welcome` in `enrol_users`): Moodle 4.4+, where
  enrolling sends it through the `after_user_enrolled` hook. On 4.2 and 4.3
  enrolling this way sends no welcome message, so `welcome` has no effect.
- **Subsections** (mod_subsection): Moodle 4.5+. They are edited as sections
  (`update_section`); `get_module_form` and `update_module` with `settings`
  refuse them.
- **Badges on Moodle 4.2–4.4**: `create_badge` and `update_badge` save as
  Moodle's own badge pages did in those versions (`badge::create_badge()` and
  `badge::update()` exist from 4.5).
- **External tools** (`list_lti_tools`): the per-course visibility and
  category restrictions apply from Moodle 4.3.
- `create_coursecertificate`, `update_coursecertificate` and
  `list_certificate_templates` need mod_coursecertificate and tool_certificate;
  `create_supervideo` / `update_supervideo` need mod_supervideo 3.4.2+.

## Install

1. Copy this directory to `<moodleroot>/local/mcpconnector` (or install the zip
   via *Site administration → Plugins → Install plugins*) and complete the
   upgrade.
2. In your [Studio LXD panel](https://lmsmcp.slxd.app), connect your Moodle
   site and copy the **license key** and **panel secret** (shown once).
3. In Moodle, open *MCP Connector → License*, paste the license key and the
   secret, and validate.
4. Assign users under *Users*; they receive their MCP key by email. The mail
   is sent by a background task, so the page returns as soon as the keys are
   minted — keys arrive as cron runs.

### Moving to another panel

A key only works on the panel that minted it. If you re-pair the site with a
different panel (or a different license), validating the new license raises a
warning on *License* and *Keys* saying how many keys were issued for the
previous one, with a **Regenerate all keys and email them** button: each
affected user's key is revoked and replaced, and they are emailed the new
value. Above ten affected users the work runs as a background task instead of
in the page (you get one email per user as the keys are issued).

## Security notes

- The plugin signs every panel request with HMAC-SHA256 over a per-install
  secret (±5-minute replay window); the license key only identifies the install.
- Web-service tokens and MCP key values are never written to Moodle logs.
- MCP keys and tokens are delivered by email — treat the mailbox accordingly.
- A key value only ever exists in the panel's create response. When the email
  is sent from a background task, the value travels in the task queue
  **encrypted** with the site key (`\core\encryption`); it is decrypted only to
  be sent, and if the site cannot encrypt it the email is sent inline instead.

## Testing and CI

This repository is the plugin's source of truth: `version.php` at the root
carries the release, and there is no nested `plugin/` directory to look for.

- **Manual testing against a local panel** — see [TESTING.md](TESTING.md) for
  the full runbook (symlinking this repo into a local Moodle checkout,
  license validation, key lifecycle, and the automatic sync flows).
- **Local CI** — `scripts/ci.sh` mirrors the `phpcs` job of the GitHub Actions
  workflow (Moodle coding style + `php -l`) against a local Moodle checkout,
  so you get the real verdict without pushing. `scripts/ci.sh --fix` runs
  `phpcbf` first; `scripts/ci.sh --tests` also runs the PHPUnit suite. Needs
  `phpcs` with the `moodle` standard (`composer global require
  moodlehq/moodle-cs`) and `MOODLE_ROOT` pointing at a Moodle checkout.
- **GitHub Actions** — every push runs the full `moodle-plugin-ci` suite
  (lint, coding style, PHPDoc, validation, upgrade savepoints, PHPUnit)
  across the supported Moodle/PHP/database matrix.

## Support & source

- Website: https://slxd.app
- Panel: https://lmsmcp.slxd.app
- Docs: https://slxd.app/docs/lmsmcp
- Source: https://github.com/studiolxd/moodle-local_mcpconnector
- Issues: https://github.com/studiolxd/moodle-local_mcpconnector/issues

## License

GNU GPL v3 or later — see the header of each source file.
