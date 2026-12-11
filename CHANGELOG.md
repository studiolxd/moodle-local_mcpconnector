# Changelog

All notable changes to the MCP Connector for Moodle (`local_mcpconnector`).

## 1.8.2 — 2026-12-11

Changes asked for by the Moodle Marketplace review. No change in behaviour and
no database change.

- The default text of the MCP key email (`email_body_default`) is now one plain
  string in the language files, without concatenation, as the language string
  rules require. The text is the same.
- The privacy metadata strings of the data sent to the panel are now named
  `privacy:metadata:panel*`.

## 1.8.1 — 2026-12-09

Supported versions: **Moodle 4.5 to 5.3** (4.2–4.4 are out of support; 1.8.0
declared 4.2 but failed there). Fixes found by running CI on 4.5, 5.1 and on
PostgreSQL:

- Creating, editing and copying activities called a Moodle 5.0 API
  (`course_modinfo::is_mod_type_visible_on_course`) without checking for it:
  a fatal error on 4.5.
- `copy_module` into another section failed on Moodle 5.0 and 5.1
  (`moveto_module()` needs the module name there).
- On PostgreSQL, forms with a file picker left empty (e.g. `create_badge`
  without an image) failed with a database error instead of the form's own
  message.
- Tests: rollback checks run outside PHPUnit's per-test transaction on
  PostgreSQL; coverage metadata readable by the 4.5 code checker.

## 1.8.0 — 2026-12-09

Control of any activity's settings — and of the content of quizzes, lessons,
feedbacks, databases, folders and books, of a course's blocks, recycle
bins, image, reset, enrolment methods, enrolments, permission overrides,
badges and grade items, and of the site settings — from the MCP. **No
database change**; the upgrade adds the new functions to the role services
(the site settings only to the administrator's), and nine functions of
Moodle core and mod_customcert that the services lacked. 64 new functions
and 5 changed ones; the full reference (parameters, returns, services, Moodle
versions) is in `docs/1.8.0-functions.md`.

### Changed (behaviour)
- **`local_mcpconnector_create_quiz` now starts from the site's quiz
  defaults** (Site administration > Plugins > Activity modules > Quiz), like
  "Add an activity" does, instead of a fixed map with every review option
  visible. A site whose defaults hide, say, the right answer now gets quizzes
  that hide it too; pass `review` to choose. Its existing parameters keep
  their meaning (`timeopen`/`timeclose`/`timelimit` 0 = off).
- **The installable zip no longer carries `tests/`** (nor a generated
  `phpunit.xml` or `docs/`): only what runs on the site. The PHPUnit suite
  stays in the repository.
- **`local_mcpconnector_get_job` follows every background job**: besides
  backup and restore, `copy_module`, `export_file`, `export_module_package`,
  `restore_recyclebin_item` and `reset_course` with `async`; it now also
  returns `cmid` and `name`.

### Added
- **Settings of any activity through its own settings form**
  (`local\module_form`). The form behind "Settings" (`mod_form.php`) is
  built server side, the values given are applied over the current ones (or
  the defaults, for a new activity) exactly as a browser submits them —
  fields disabled or hidden by the form's own rules are not sent — and the
  module's own validation decides. If anything is invalid nothing is saved
  and the error names each field with Moodle's message. Values are
  normalised: dates as timestamps (null = off), durations in seconds, HTML
  for editors, option values (or exact labels) for selects, HTTPS URLs for
  files (downloaded with `url_file`), grades as points or negative scale ids.
  Completion settings locked by existing completion data are unlocked as the
  form's button does, with a warning. Tested with every module installed on
  the development site (core and third party).
- **`local_mcpconnector_get_module_form`** (read): every field of an
  activity's settings form — name, label, help, type, format, valid options,
  current value (or default), required, advanced, locked, form section and
  the dependencies as plain sentences ("only counts if…") — for an existing
  activity (`cmid`) or a new one (`courseid` + `modname`), optionally only
  some `sections` or `fields`.
- **`settings` and `validate_only` in `create_module` and `update_module`**:
  `settings` is a JSON object in a string (`{"field": value}`), the field
  names from `get_module_form`; `validate_only` checks with the module's form
  and reports what would change without saving. Both return `changes`
  (field, label, before, after) and `warnings` (settings without effect,
  values the module adjusted…). Without them both functions work as before.
  `update_module` also takes `externalurl` and `display` for URL resources.
- **`local_mcpconnector_update_quiz`** and new `create_quiz` parameters:
  readable `review` (`{ "rightanswer": { "immediately": false, "closed":
  true }, … }` for attempt, correctness, maxmarks, marks, specificfeedback,
  generalfeedback, rightanswer and overallfeedback; the quiz's rules are
  enforced: attempt is always shown during the attempt, overall feedback
  never, "closed" needs a close date, marks needs maxmarks, nothing after the
  attempt without attempt), `overallfeedback` bands (`[{ text, mingrade }]`,
  mingrade as a percentage), `settings` and `validate_only`. `update_quiz`
  changes the maximum grade as the questions page does (grades and bands
  rescaled) in the same transaction as the rest.
- **`local_mcpconnector_create_feedback` / `update_feedback`**: anonymous,
  multiple submissions, autonumbering, completion page, email notification,
  analysis for respondents, open and close dates, completion on submit.
- **`local_mcpconnector_create_coursecertificate` /
  `update_coursecertificate`**: template (checked to be usable in the course;
  it cannot change once certificates have been issued, as in the form),
  automatic sending (saved with mod_coursecertificate's own API), expiry
  (`{ type: never|date|after, date, seconds }`), access restrictions and
  completion. **`local_mcpconnector_list_certificate_templates`** (read)
  lists the templates the form would offer.
- **`local_mcpconnector_update_section` takes `availability`**: access
  restrictions of a whole section (empty string removes them).
- **External tools (`mod_lti`)**: `create_module` with modname `lti` and
  settings `{"typeid": N}` creates the activity from that preconfigured tool,
  as the activity chooser does (Moodle no longer creates manually configured
  tools; without `typeid` the call is refused with that explanation);
  `get_module_form` takes `typeid` to describe that form; `update_module`
  edits them like any other activity. **`local_mcpconnector_list_lti_tools`**
  (read) lists the tools a course can use — site and course tools, with the
  course visibility and category restrictions of the activity chooser — for
  anyone who can add activities (core's `mod_lti_get_tool_types` needs
  `moodle/site:config` and ignores the course).
- **Values saved earlier that the form now refuses are told apart.** A course
  restored from an older site can carry values Moodle's own form rejects (a
  SCORM with "minimum score" on and 0, a quiz completing on pass grade
  without a pass grade). Saving such an activity still fails, as in the
  browser, but each of those fields is reported as a value the call did not
  change, with the `settings` that fixes it in the same call (e.g.
  `{"completionscoreenabled": 0}`).
- **`local_mcpconnector_copy_module`**: copy an activity (with its content,
  files and questions) into a section of the same or another course, as
  "Duplicate" or the import page do — backup and restore of the one activity.
  Needs the import capabilities in both courses. In its own course the copy
  gets Moodle's "(copy)" name unless `name` is given. `async: 1` queues it as
  a job, followed with `get_job` (which now also returns `cmid` and `name`).
- **Files out of Moodle by presigned URL**, direct or as a job (`async`):
  **`local_mcpconnector_export_file`** uploads one stored file (context,
  component, area, item, path, name) with a clean PUT — only for whoever can
  manage its context (the activity, the course, the block, the category, the
  site, or their own user files), never less than downloading it;
  **`local_mcpconnector_export_module_package`** uploads an activity's main
  package: a SCORM's or H5P's package, a File resource's main file, an IMS
  content package, a Folder as a .zip.
- **Feedback questions**: **`add_feedback_items`** with readable types
  (multiple choice as radio, checkbox or dropdown; rated; numeric; short and
  long text; label; information; page break), required, label, dependency on
  another item and position — each saved through its type's own form, so
  Moodle encodes and validates it; **`copy_feedback_items`** between two
  activities (append or replace; dependencies and images follow);
  **`list_feedback_templates`** and **`use_feedback_template`** (append or
  replace). Replacing is refused while the activity has responses.
- **Quiz structure** (beyond core's `mod_quiz_update_slots`, which already
  edits marks, numbering and "requires previous"):
  **`get_quiz_structure`**, **`list_questions`** (a bank category's
  questions), **`add_quiz_questions`** (specific questions, page and mark),
  **`remove_quiz_slots`**, **`move_quiz_slot`**, **`set_quiz_page_breaks`**
  (repaginate and/or a break after given slots) and **`set_quiz_sections`**
  (headings and shuffling, declaratively). Refused once the quiz has
  attempts, as on the questions page; random questions stay with core's
  `mod_quiz_add_random_questions`.
- **Lesson pages**: **`add_lesson_pages`** (content pages, multiple choice,
  true/false, short answer, numerical, matching, essay; end of branch,
  cluster, end of cluster) with answers, responses, scores and jumps given as
  `next`, `end`, `previous`… or a page's id or exact title, also of a page
  added later in the same call; **`update_lesson_page`** (what is not given
  stays; can also move it) and **`delete_lesson_page`**. Each question page
  goes through its type's own form.
- **Database fields and presets**: **`add_data_fields`** (every field type,
  with readable settings and the choices of menus, radio buttons and
  checkboxes; each type's own validation; appended to the templates as the
  Fields page does), **`delete_data_field`**, **`list_data_presets`** and
  **`import_data_preset`** (a site preset or a preset .zip by URL; refused
  if it would delete fields of a database that has entries).
- **`local_mcpconnector_update_folder_files`**: add (by HTTPS URL, in any
  subfolder), replace and delete files of a Folder; every download happens
  before anything changes.
- **Book chapters**: **`add_book_chapters`** (at the end or at a position,
  chapters and subchapters, hidden), **`update_book_chapter`** and
  **`reorder_book_chapters`**.
- **Recycle bins** (`tool_recyclebin`) of a course (deleted activities) and
  of a category (deleted courses), with the checks of its page (bin
  enabled, its capabilities, items of that bin only):
  **`list_recyclebin`** (with when each item expires),
  **`restore_recyclebin_item`** (back into its course and section, or its
  category; returns the new cmid or course id; `async` as a job) and
  **`delete_recyclebin_items`** (some items or the whole bin, for good).
- **Blocks of a course through their own configuration form**, with the
  same engine as activity settings (now `local\settings_form`, shared by
  `module_form`, `block_form` and `reset_form`):
  **`get_block_form`** (the block's own fields and where it appears, for an
  existing block or one to add), **`add_block`** (at the end of the default
  region or a given one, configured with `settings` when given or when the
  block asks for its form on adding, otherwise as "Add a block"; added and
  configured in one transaction), **`configure_block`** (only the fields
  given change; `validate_only`) and **`remove_block`** (refused for blocks
  the site protects or the theme requires). Reading a course's blocks and
  the addable ones stays with core: `core_block_get_course_blocks` and
  `core_block_fetch_addable_blocks`.
- **`local_mcpconnector_set_course_image`**: the course image from an HTTPS
  URL (replacing the field's files), or removed with an empty URL; the
  site's limits and file types apply and the file must be an image.
- **Course reset with explicit options**: **`get_course_reset_form`**
  describes every option of the course's reset page (general, roles,
  gradebook, groups and each activity type the course uses), as the page
  opens or with Moodle's defaults; **`reset_course`** runs it with only the
  options named (or `usedefaults`), validated by that form, refused when
  nothing is selected, with `validate_only` to list the actions first and
  `async` to run it as a job. It returns the actions and what the reset
  reported.
- **Enrolment methods through their own forms** (`local\enrol_form`, over
  the plugin's edit page): **`get_enrol_instances`** (every method of a
  course, enabled or not, of any plugin, with its users and what can be done
  with it — core's `core_enrol_get_course_enrolment_methods` only returns
  enabled self and guest methods), **`get_enrol_instance_form`**,
  **`add_enrol_instance`** and **`update_enrol_instance`** (the plugin's
  defaults, its form and its own validation, `edit_instance_validation`;
  `validate_only`), and **`delete_enrol_instance`** (refused while users are
  enrolled through it unless `deleteenrolments`). Plugins configured only in
  Site administration (database, flat file, LDAP…) have no such form.
- **`local_mcpconnector_enrol_users`**: users with role, start and end dates
  and suspended status, through any method that allows it (manual), all or
  nothing. `welcome` omitted keeps the method's own "Send course welcome
  message"; `false` sends none, by handing `enrol_user()` a copy of the method
  with it off — the course's configuration is not touched. That welcome
  message exists from Moodle 4.4 (the `after_user_enrolled` hook); in 4.2 and
  4.3 enrolling this way never sends one, so `welcome` changes nothing there
  (the result says `unsupported`). Plugins listening to the enrolment event
  (local_enrolnotify, for one) are not affected.
- **Permission overrides**: **`get_role_permissions`** and
  **`set_role_permission`** in a course, activity, category, block or user
  context (by `contextid` or `contextlevel` + `instanceid`), as its
  Permissions page: `moodle/role:override`, or `moodle/role:safeoverride` for
  capabilities without risks; only roles overridable there and capabilities
  that apply there; inherit, allow, prevent or prohibit, written with
  `role_change_permission` (so no override is written where the parents
  already give the same). A prohibit above locks it; the system context is
  refused (role definitions are not overrides).
- **Badges through their own forms**: **`get_badge_form`**,
  **`create_badge`** (course or site badge, image by HTTPS URL; created
  disabled) and **`update_badge`** (refused for enabled or issued badges)
  over `core_badges\form\badge`; criteria through the criteria page's form
  (`local\badge_criteria_form`): **`get_badge_criteria`**,
  **`get_badge_criteria_form`**, **`set_badge_criteria`** (any type the badge
  accepts — activity, manual by role, course, set of courses, profile,
  badge, cohort, competency — and `aggregation` all/any) and
  **`delete_badge_criteria`**. Issuing stays in `issue_badge`; enabling and
  disabling in core's `core_badges_enable_badges` / `disable_badges`.
- **Grade items through the gradebook's form** (`local\grade_item_form`, over
  `grade/edit/tree/item.php`): **`get_grade_item_form`**,
  **`create_grade_item`** (manual items), **`edit_grade_item`** (manual or
  activity items, every setting the gradebook offers there) and
  **`delete_grade_item`** (manual items; refused while it has grades unless
  `deletegrades`).
- **Site settings** — only in the `mcpconnector_admin` service and only for
  site administrators (or `moodle/site:config`): **`get_site_config`** (by
  name, settings page or text; passwords masked; forced settings flagged) and
  **`set_site_config`** (every value validated by its own setting,
  `admin_setting::write_setting`, inside a transaction that is undone, then
  written with `admin_write_settings`, which runs the settings' callbacks and
  logs the change; all or nothing; `validate_only`). Only settings of Site
  administration's pages are read or written — never anything else — and
  never one forced in config.php.

- **Role services: functions of core and of other plugins.** Assignment
  overrides (`mod_assign_get_overrides`, `save_overrides`,
  `delete_overrides`; Moodle 5.3) in the administrator, manager and editing
  teacher services; mod_customcert's `list_issues` (administrator and
  manager), `delete_issue`, `get_element_html` and `save_element`
  (administrator, manager and editing teacher), when it is installed; forum
  read state (`mod_forum_mark_posts_read`, Moodle 5.0, and
  `mod_forum_set_read_state`, 5.3) in all six; and
  `local_mcpconnector_get_grade_categories` (read-only,
  `moodle/grade:viewall`) in the non-editing teacher's too. A service only
  gets the functions the Moodle knows, so on older Moodles or without
  mod_customcert they are skipped. The upgrade adds them to existing services
  only where each definition lists them, and removes nothing the
  administrator changed (`services::add_missing_functions()`).
- **A field the form leaves out for a known reason says so.** A completion
  setting (`completionsubmit`, `completionview`…) in a course without
  completion tracking used to be refused as an unknown field
  (`error_settingunknown`). Now it is refused with
  `error_settingunavailable`: completion tracking is disabled in this course,
  and how to turn it on (`core_course_update_courses` with `enablecompletion`
  1, or the course settings), or on the site (`set_site_config`
  `{"enablecompletion": true}`). The same for access restrictions, tags,
  outcomes, course content download and competencies turned off on the site,
  and the forced language without its capability — in `settings` and in
  `get_module_form`'s `fields`.
- **`automaticsend` of a course certificate is a setting like the form's.**
  `get_module_form` lists it (section `general`, boolean) and `settings` of
  `create_module`, `update_module`, `create_coursecertificate` and
  `update_coursecertificate` takes it, with `validate_only`; it is saved with
  mod_coursecertificate's own function in the same transaction as the form.
  Given in `settings` and as a parameter, `settings` wins.
- **`validate_only` names each function's own form**: the activity's, the
  quiz's, the block's configuration form, the enrolment method's, the
  badge's, the criterion's, the grade item's, the course reset form, the site
  settings' validation — no longer "the activity's own form" everywhere.

### Moodle versions
- Quiz review "max marks" (`review.maxmarks`): Moodle 4.3+. On 4.2 it is
  refused with that explanation, and `marks` alone is accepted (4.2 shows the
  mark and its maximum together).
- Course welcome message on `enrol_users`: Moodle 4.4+ (the
  `after_user_enrolled` hook). On 4.2 and 4.3 enrolling this way sends none.
- Subsections (Moodle 4.5+) are edited as course sections.
- Badges on 4.2–4.4 are saved as those versions' badge pages did
  (`badge::create_badge()` / `update()` exist from 4.5).
- External tools: per-course visibility and category restrictions apply from
  Moodle 4.3.

### Known limits
- Subsections are edited as course sections (`update_section`): their
  settings page redirects there.

## 1.7.1 — 2026-12-08

Hotfix. **No database change, no new function.**

### Fixed
- **`local_mcpconnector_backup_course`: the upload to the presigned URL was
  rejected** by Cloudflare R2 (`HTTP 400 InvalidArgument: Only one auth
  mechanism allowed`). Moodle's `curl::put()` adds an
  `Authorization: Basic anonymous…` header to every file PUT unless told
  otherwise, so the request carried that header on top of the URL's
  signature. The copy is now sent by `local\upload_curl`, a subclass of
  Moodle's curl that sends the PUT through the same `request()` (SSRF guard
  and emulated redirects unchanged) with no credentials at all: the only
  request header is `Content-Type: application/octet-stream`. It does not
  rely on `CURLOPT_USERPWD => false`, which only recent Moodle versions
  honour, so it behaves the same on Moodle 4.2 to 5.3. The downloads
  (`url_file` GETs) never sent credentials and are unchanged.

## 1.7.0 — 2026-12-08

New `local_mcpconnector_create_supervideo` and
`local_mcpconnector_update_supervideo` functions. **No database change**; the
upgrade adds both functions to the role services. They need Super Video
(`mod_supervideo`) **3.4.2** (`2026112500`) or later — the first version with
caption tracks and the interactive transcript — and reject older versions
(`error_supervideoversion`).

### Added
- **`local_mcpconnector_create_supervideo`: create a Super Video activity
  from an uploaded video.** Like `create_scorm`, the caller passes HTTPS URLs
  (`videourl` and one `url` per caption track, normally `fileUrl`s from
  `moodle_request_file_upload`) and the Moodle server downloads them with
  `url_file` (SSRF guard, 512 MiB cap). The video must be detected as
  `video/*` and is stored as `.mp4`, `.m4v` or `.webm` (`video.mp4` if the
  name has none of them); each WebVTT track is checked with Super Video's own
  parser (`caption\validator::webvtt`, 5 MiB) and stored as `.vtt`
  (`captions.vtt` as fallback). Parameters: `courseid`, `sectionnum`, `name`,
  `videourl`, `videofilename`, `intro`, `visible`, `captions[]` (`url`,
  `label`, `language`, `kind`, `isdefault`, `filename`; at most 20 and one
  default), `idnumber`, and the settings `transcriptenabled` (default 1 with
  captions, else 0; 1 without captions is rejected), `transcriptdownload`,
  `completionpercent` (above 0 = automatic completion, needs course
  completion), `grade_approval`, `showcontrols` and `autoplay` (default: the
  site's Super Video defaults) and `playersize`. Everything that can be
  checked is checked before downloading, the downloads before creating, and
  the tracks go through the plugin's `caption\manager::inspect` before
  `add_moduleinfo()`; the activity is built as the settings form submits it,
  so Super Video saves the video and the tracks itself. If the created
  activity does not come out as asked (video, number of tracks, transcript,
  completion) it is deleted and the call fails.
- **`local_mcpconnector_update_supervideo`: replace the video and/or caption
  tracks of an existing Super Video, or change its settings**, keeping its
  cmid, the recorded views (`supervideo_view`, never touched) and the
  completions. Optional `name`, `intro`, `visible`, `videourl` /
  `videofilename` (an activity playing from YouTube, a link… becomes an
  uploaded video), `captionsmode` (`keep`: the given tracks are added after
  the existing ones, and a new default takes the default mark; `replace`:
  only the given tracks remain) and the same settings as create. The caption
  form always carries every existing track, as Super Video requires.
  Completion is only unlocked when the tracking mode has to change (a
  `completionpercent` above 0 on an activity without automatic completion),
  because that resets and recalculates every learner's completion; changing
  only `completionpercent` leaves recorded completions as they are. Both
  cases, a replaced video (stored percentages refer to the old length) and
  a transcript switched off for lack of tracks come back in `warnings`.
- Both return the activity's state: `cmid`, `instanceid`, `origem`,
  `videofile` (`filename`, `filesize`), `captions[]` (`id`, `label`,
  `language`, `kind`, `isdefault`, `filename`), `transcriptenabled`,
  `transcriptdownload`, `completionpercent`, `completion`, `visible` and
  `warnings[]`; update adds `replaced` (`video`, `captions`) and
  `captionsadded`.
- `url_file::set_test_fetcher()`: PHPUnit-only stand-in for the HTTP leg, so
  the tests run the real validation and staging without a network.

## 1.6.0 — 2026-12-04

New `local_mcpconnector_unenrol_user` function. **No database change**; the
upgrade adds the function to the role services.

### Added
- **`local_mcpconnector_unenrol_user`: unenrol a user through any enrolment
  method.** Core had no way to do it for methods other than manual:
  `enrol_manual_unenrol_users` only touches the manual instance, and
  `core_enrol_unenrol_user_enrolment` needs a user enrolment id that no core
  webservice returns — so a paid enrolment (`enrol_fee`) could not be removed
  through the API. Takes `userid`, `courseid` and, optionally, `enrol` (method
  name) and `instanceid`; without them it removes every enrolment the user has
  in the course. Same rule as core's function: the method must allow manual
  unenrolment and the caller needs `enrol/<method>:unenrol`; the method's own
  `unenrol_user()` does the work. If nothing can be removed the call fails with
  the reason; if only some can, the rest come back as `warnings`. Added to the
  admin, manager and editing-teacher services (the ones that already have
  `core_enrol_unenrol_user_enrolment`); the upgrade adds it without touching the
  administrator's changes to the services.

### Style
- Code style clean under the current moodle-cs (3.9, PHP_CodeSniffer 4): one
  blank line after the `use` block in 17 files and an inline comment in
  `update_scorm` that starts with a capital. No functional change.

## 1.5.1 — 2026-10-20

### Fixed
- **`update_scorm` failed with `dmlwriteexception` on sites whose language uses
  a decimal comma.** `get_moduleinfo_data` prefills `gradepass` locale-formatted
  (`'0,00'` in Spanish); `update_scorm` passed it back to `update_moduleinfo`
  as is and `grade_items.gradepass` rejected it ("Data truncated"). The cause
  was already fixed in `update_module` and `update_assign`; `update_scorm` was
  the one caller left without `unformat_float`.

## 1.5.0 — 2026-10-11

Internal restructuring for maintainability and the Moodle plugins directory
review, plus an immediate answer to the MCP client when an OAuth request ends
without a token. **No database change.**

### Added
- **OAuth: the panel hears about a refusal at once.** When the user cancels
  on the consent screen, has no MCP access, or signed in as guest,
  `authorize.php` calls the signed `/api/moodle/oauth/deny` (`reason`
  `cancelled` | `no_access` | `guest`) and sends the browser to the
  callback the panel returns, so the MCP client gets an error right away
  instead of waiting for the handshake to expire. If the panel cannot be told,
  Moodle shows its own message as before. An invalid or expired state is never
  reported (there is nothing waiting on the panel).

### Changed
- **`lib.php` holds only the legacy page callback.** The code moved to
  autoloaded classes under `classes/local/`, one per responsibility: `panel`
  (signed API client), `license`, `oauth`, `services`, `tokens`, `roles`,
  `sync`, `keys`, `key_email` and `chat`. The `LOCAL_MCPCONNECTOR_*`
  constants are now class constants.
- **Admin pages render through Mustache templates**: a renderable per page
  (`classes/output/`) and its template (`templates/`) for License, Keys, Chat,
  Health, Services, Users and the OAuth consent screen, plus a plugin
  renderer for the tabs and the panel-change notice. CI lints the templates.

### Fixed
- The Keys tab showed empty user names since 1.4.0.

## 1.4.0 — 2026-10-11

Moodle 5.3 support, plus the fixes from a full audit (security, correctness,
performance and Moodle plugin practice). **Database change:** two indexes on
`local_mcpconnector_keys` (status, timecreated), a one-off fix of the keys'
panel fingerprint, and a new `local_mcpconnector_jobs` table.

### Moodle 5.3
- Supported range is now 4.2–5.3 (`$plugin->supported = [402, 503]`), and CI
  runs `MOODLE_503_STABLE` on PHP 8.3/8.4 with PostgreSQL 17 and MariaDB 11.4.
- The chat service account is created and repaired with
  `\core\user::create_user()` / `update_user()` when available:
  `user_create_user()` / `user_update_user()` are deprecated in 5.3.
- The "no working license" banner is registered in `db/hooks.php`
  (`before_standard_top_of_body_html_generation`). The legacy `lib.php`
  callback stays for 4.2/4.3; 4.4+ no longer prints a "should be migrated"
  debugging notice on every page.
- Tests carry PHPUnit `#[CoversClass]`/`#[CoversFunction]` attributes (PHPUnit
  11 deprecates doc-comment metadata).

### Security
- **The chat identity only adopts an account the plugin created** (the
  `.invalid` mailbox and the no-password sentinel). Any other account holding
  the username is refused instead of being given a system role; on adoption its
  sessions and every token it held are dropped.
- **OAuth (`authorize.php`) asks for consent** (POST + sesskey) before issuing
  a token, refuses the guest account, and logs the authorisation.
- **OAuth no longer grants access by itself.** Only users the administrator
  assigned to a service, or whose role is covered by auto-sync, may connect
  (an auto-synced user not yet reached by the cron is synced on consent).
  Before, any account — students and plain users included — got a token for
  the service of its role just by signing in.
- Changing the license or the panel secret, provisioning the chat identity,
  deprovisioning, and managing the admin service now require
  `moodle/site:config` (the plugin's `manage` capability alone could re-pair
  the site with another panel connection).
- `issue_badge` follows core's manual-award rules (manual criterion, the
  issuer's role, course badges enabled, recipient enrolled).
- Every activity creator checks `mod/X:addinstance` and that the module is
  enabled; `sectionnum` is bounded by `moodlecourse/maxsections`.
- `restore_course` requires `moodle/restore:uploadfile`; visibility changes
  require `activityvisibility`/`sectionvisibility`.
- URL downloads stop at 512 MiB while downloading, not after.
- Chat "Check now" and the license re-check are POST + sesskey; panel error
  codes and user names are escaped in notifications.

### Fixed
- **Panel-change detection was off since 1.3.5**: the fingerprint read the
  (now hidden) `panel_url` setting and came out empty. It uses the URL the
  plugin actually talks to; the upgrade stamps the keys minted meanwhile. The
  key email's docs link was empty for the same reason.
- An administrator's revoke (Keys) or removal (Users) is no longer undone by
  the automatic sync within the half hour (kept as a per-service user
  preference; assigning the service by hand lifts it).
- `set_course_completion` refuses to wipe learners' completion when the
  criteria are locked, unless `unlock=true`.
- `backup_course` no longer fails for non-managers (locked settings are left
  alone); a failed restore deletes the half-restored course and its temp dir.
- `update_assign`/`update_module` keep the multi-marker settings (5.2+); scales
  from another course and invalid aggregations are rejected.
- `create_module` no longer triggers a PHP warning when creating a forum.
- Privacy: the external-location metadata matches what is really sent, the
  table's remaining fields and the opt-out preference are declared and
  exported, and wiping the system context revokes the keys on the panel first.
- Tasks no longer retry forever on errors no retry can fix (invalid license).
- The Users tab no longer misses site administrators beyond the first 100
  users, and no longer creates services before checking access.

### Performance
- **The scheduled sync works in batches**: roles, assignments, tokens, keys
  and opt-outs are read for 500 users at a time, only users whose services or
  key need a change go through the full per-user sync, users who cannot be
  affected are skipped in SQL, and a 10-minute budget with a remembered
  position spreads a large site over several runs.
- Effective roles take one query instead of five; observers only do config
  reads and one lookup before queueing; deleting users without keys queues
  nothing.
- Bulk add/remove on the Users tab and bulk key regeneration run in ad-hoc
  tasks (regeneration in batches of 50, idempotent).
- Service function lists are written in bulk; the Keys tab no longer loads the
  whole table or one user per row; revoked keys older than a year are purged.
- `list_question_banks` uses one query instead of one per bank.
- The service definitions live in an autoloaded class, so the 3,500-line list
  is no longer parsed on every page.

### Added
- `backup_course` and `restore_course` take an optional `async` flag: the work
  runs in an ad-hoc task (as the requesting user) and the call returns a
  `jobid` at once, polled with the new `local_mcpconnector_get_job`. Without
  the flag nothing changes.
- `purge_questions` takes an optional `limit` and returns `remaining`, so a
  large bank can be purged in rounds.

### Changed
- Settings are a standard admin settings page (logged, searchable, with
  defaults); `settings_page.php` is gone.
- Pages load `config.php` the standard way (see TESTING.md for symlinked
  development checkouts).
- Webservice errors are translatable strings (`error_*`, en and es) instead of
  English text; their content is unchanged.
- Key actions, license changes, deprovisioning, chat provisioning and OAuth
  authorisations are logged as events.
- Bootstrap 5 classes alongside the Bootstrap 4 ones, heading levels, row
  headers and per-row button labels for screen readers.

## 1.3.5 — 2026-09-29

Less to configure by hand: the panel URL and the MCP endpoint URL were the two
fields most likely to be pasted wrong, and a clean install left the
administrator with no clue anything needed attention. **No database change.**

### Changed
- **The License tab no longer has a "Panel URL" field.** It already fell back
  to `https://lmsmcp.slxd.app` when empty (`local_mcpconnector_api_base_url()`);
  a developer who needs another panel still points at it with
  `$CFG->forced_plugin_settings['local_mcpconnector']['panel_url']` in
  `config.php` (documented in TESTING.md), which `get_config()` already
  honours. A `panel_url` saved by an earlier version keeps working — the
  upgrade does not touch it.
- **The "MCP Endpoint URL" field is gone too — the panel supplies it.**
  `/api/moodle/verify` can answer with an `mcpUrl` (the connection's own MCP
  URL); when it does and the value is a well-formed `https://` URL, the plugin
  stores it (`local_mcpconnector_is_https_url()`); an older panel that stays
  silent on it, or a malformed value, leaves whatever was stored before
  untouched. The field never appears anywhere in the UI — only in the key
  email, as before. Sending a key email with no `mcp_url` configured still
  goes out (the connect-URL line is simply blank; nothing throws).

### Added
- **A standing warning while the license isn't valid.** Fresh installs land
  on Notifications with nothing to click, since this plugin has no
  `admin_setting_*` of its own for Moodle to surface there. A site
  administrator now sees a banner, linking to the License tab, on every Site
  administration page (Notifications included) until validation succeeds —
  implemented as the plain legacy callback
  `local_mcpconnector_before_standard_top_of_body_html()`, which Moodle's hook
  system auto-dispatches as `\core\hook\output\before_standard_top_of_body_html_generation`
  on the versions that have it, and calls directly on the ones that don't: one
  function, no `db/hooks.php`, covering the whole 4.2–5.2 range.

## 1.3.4 — 2026-09-29

A clean install left the plugin's services without any of its own functions,
so the panel saw Moodle answer but reported the plugin as not installed; and
the Chat tab reported every freshly created identity as unknown to the panel.
**No schema change**; the upgrade repairs the services of sites already
affected.

### Fixed
- **Clean installs now give the services their `local_mcpconnector_*`
  functions.** Moodle registers a plugin's `db/services.php` only *after* its
  install hook runs, and the hook created the services by copying only the
  functions Moodle already knew — none of the plugin's own 24. The hook now
  registers them first (`external_update_descriptions()`, the same call the
  2.22 upgrade step uses; Moodle's own later call is idempotent). Until now
  the only way out was *Restore service* on the Services tab, or a later
  plugin update.
- **Sites installed before 1.3.4 are repaired on upgrade.** A new upgrade step
  adds to every `mcpconnector_*` service the plugin functions it lacks
  (`local_mcpconnector_add_missing_plugin_functions()`). It only adds, never
  removes: core functions the administrator added or removed by hand stay as
  they are. It deliberately runs once, at upgrade, and not on every admin
  page, so an administrator who later unticks one of the plugin's functions on
  a service keeps that choice.
- **The Chat tab no longer says "The panel no longer knows this key" about a
  key that is fine.** The check asked the panel for the plugin's keys with
  `createdBy: moodle`, the users' keys; the panel files the chat identity's key
  as a *service* key and filters by that field, so the key was never in the
  answer. The chat check now asks for `createdBy: all` and looks its key up by
  id, which works with the panel already deployed. The user sync still asks
  for `moodle` keys only (`local_mcpconnector_panel_list_keys()` keeps that
  default and takes the filter as a new optional parameter).

## 1.3.3 — 2026-09-18

The key email that Moodle users receive is the first thing anyone outside the
suite reads, and it still said "Studio LXD" and mixed the two connection
paths into one paragraph. Rewritten in Spanish by the product owner and
translated to English. **No database change.**

### Changed
- `email_subject_default` and `email_body_default` (en, es): the product is
  named "LMS MCP"; the two ways to connect are numbered steps, the OAuth path
  says to choose OAuth authentication, the token path shows the exact header
  (`Authorization: Bearer <key>`), and the documentation link closes the email.

## 1.3.2 — 2026-09-14

The panel learns the plugin's version at license validation time, not only
through opt-in telemetry (voluntary and throttled to once every 20 hours, so
it could show a stale version for hours after an update — or forever, if
telemetry is off). **No database change.**

### Added
- **License validation now reports the installed plugin release and version**
  (`pluginRelease`, `pluginVersion`), the same fields already sent by
  telemetry and read from `core_plugin_manager`. It is sent on every
  validation — automatic or from the button — so the panel's record is fresh
  right after an install or update, when this data actually changes. Both
  fields are optional on the panel's side: an older panel that does not read
  them keeps working exactly as before.

## 1.3.1 — 2026-09-14

Fixes the chat identity shipped in 1.3.0: its service account could not use web
services at all. **No database change.**

### Fixed
- **The service account is no longer created as `nologin`.** That looked like
  the careful choice — an account that cannot use the login form — but in
  Moodle `nologin` is the marker for a *disabled* account, and the web-service
  layer refuses it outright (`wsaccessusernologin`, thrown before any function
  runs). The consequence was total: the connection's health check reported
  `error`, and **the chat could not talk to Moodle**, because it uses that
  account's token. The account now uses `manual`, an enabled method, and keeps
  the unusable-password sentinel (`AUTH_PASSWORD_NOT_CACHED`), so it still
  cannot be logged into or have a password reset into it — it simply stops
  being flagged as disabled. Provisioning checks the method is enabled on the
  site first (`is_enabled_auth()`) and **fails with a clear message** rather
  than creating an account that cannot work.
- **Accounts already created by 1.3.0 are repaired, not duplicated.** The Chat
  tab's *Regenerate* button now notices a service account on a disabled
  authentication method and fixes that account in place, keeping its id, its
  role and its history.

### Added
- **The status block checks that the token actually works**, instead of only
  that it exists. *Check now* makes a real web-service call against this very
  site with the chat's token (`core_webservice_get_site_info`, the cheapest
  function every one of the plugin's services exposes, the same one the panel's
  health check uses) and shows the result, with Moodle's own error code when
  the call is refused. The block also reports the account's authentication
  method and says plainly when it is one Moodle treats as disabled — which is
  what 1.3.0 showed as correct.

## 1.3.0 — 2026-09-14

The chat gets an identity of its own. **No database change**: everything new
lives in plugin config.

### Added
- **A "Chat" tab that provisions the assistant's identity in one click.** The
  panel chat used to need a key created by hand, pasting a Moodle web-service
  token into the panel — enough friction that it rarely got done right. The
  plugin now creates a **service account** in Moodle (`mcpconnector_chat`:
  `nologin` authentication, an unusable password, a reserved `.invalid`
  mailbox that cannot collide with a real person), assigns it the role the
  administrator picks, authorizes it in the matching web service, mints its
  token and registers that token in the panel as a **service key**
  (`POST /api/moodle/keys` with `kind: "service"`, same license + panel-secret
  signature as every other call). The panel designates it as the chat's
  identity when the connection has none designated.
- **Nothing is created at install time or when the site is paired** — only
  when an administrator opens the tab and asks for it.
- **The role comes from the roles the site already has.** The dropdown offers
  the site's own roles that the panel understands (manager, editing teacher,
  non-editing teacher, student, authenticated user); the plugin defines no
  role of its own. A stock Moodle has no role with shortname `admin` — site
  administrators are a config list, not a role — so that option simply never
  appears.
- **The scope of the grant is spelled out before the button**, without
  euphemisms: the role is assigned **at system level**, so the assistant can
  do whatever it allows across the *whole* site, and **every member of the
  organisation in the panel chats through that one identity**. The notice also
  says the scope can be narrowed afterwards from the panel (read-only,
  specific tools, specific courses).
- **A status block that checks the real thing, not a cached verdict**, with a
  "Check now" button in the style of the License tab's: whether the account
  still exists, whether it still holds its role at system level, whether it is
  still authorized and still has a token, and — against the panel itself —
  whether its key is still there. A key registered for a previous panel is
  flagged like the user keys are.
- **"Regenerate" repairs whatever broke.** Someone deleted the service account,
  took its role away, revoked its token, or deleted the key in the panel: the
  same button recreates what is missing, keeps what survives, always mints a
  fresh token, and registers it again — which, per the panel contract, revokes
  the previous service key so no dead credential is left behind.

### Changed
- **The automatic provisioning paths skip the chat account.** It holds a system
  role, so the ordinary role-driven sync would have minted it a second,
  personal key and churned it on every run; `recalculate_user_key()`,
  `sync_user_auto()` and `assign_user_to_service()` now leave it alone, and it
  is excluded from the Users tab selectors like the guest account is.
- **Deleting the chat account in Moodle revokes its panel key.** Its key is not
  in the local key table (it belongs to the site, not to a person), so the
  `user_deleted` cleanup had to learn about it; **Deprovision** likewise forgets
  the key it has just revoked, keeping the account and the chosen role so
  re-provisioning reuses them.

## 1.2.0 — 2026-09-14

Panel migration and non-blocking provisioning. **Database change**: the key
metadata table gains a `panelfingerprint` column (the upgrade fills it in).

### Added
- **Changing panel no longer orphans the keys silently.** A key only works on
  the panel that minted it, so re-pairing a site with another panel (or
  another license) left every existing key dead while *License → Validate*
  cheerfully answered "License verified". Keys now record the panel they were
  issued for, validation notices when that panel changes, and both *License*
  and *Keys* show a persistent warning with the number of affected keys and a
  **"Regenerate all keys and email them"** button (confirmation required: the
  users' current keys stop working the moment they are replaced).
- **Bulk regeneration**, reusing the per-key *Regenerate & email* flow for
  each affected user, tolerating per-user failures and reporting a summary of
  successes and errors. Above **10 affected users** it runs as an ad-hoc task
  instead — two panel round trips plus an email per user is no longer a
  request — and the page says so.
- **The Keys tab marks keys issued for another panel** in their status, and
  "Refresh from panel" no longer buries them as revoked: the current panel has
  never heard of them, which is the point.

### Changed
- **Adding users no longer waits for the mail server.** The key email is
  handed to a new `local_mcpconnector\task\send_key_email` ad-hoc task and the
  page redirects as soon as the panel work is done; with a slow SMTP relay the
  page used to look hung and admins reloaded mid-provisioning. The key value
  exists only in the panel's create response, so it travels with the task
  **encrypted** with the site key (`\core\encryption`, Sodium) and is decrypted
  only to be sent; if encryption is unavailable the send stays inline rather
  than putting a live key in the clear in the task queue. From CLI/cron the
  send stays inline — nobody is waiting there. A failed send throws so Moodle
  retries; the delivery is only stamped once the mail is actually away.
- **Panel calls made from an admin page time out after 8 seconds** instead of
  15; cron keeps the patient timeout.

## 1.1.0 — 2026-08-31

Branding release: no functional change, no database change. This repository
is now the source of truth for the plugin (it used to be copied into
`apps/lmsmcp/plugin` in the SLXD monorepo and synced back here).

### Changed
- **Studio LXD branding throughout the visible surface**: admin pages, the
  license/settings/email strings in `lang/en` and `lang/es`, the privacy
  metadata summary, and mtrace log lines now say "Studio LXD" rather than
  the bare "SLXD" acronym.
- **Default panel URL** now points at `https://lmsmcp.slxd.app` (the actual
  panel for this product) instead of the generic `https://slxd.app` marketing
  domain.
- **README** documents this repo as the plugin's source of truth, how to run
  the local CI (`scripts/ci.sh`, `TESTING.md`), and links to the panel and to
  the suite's docs (`https://slxd.app/docs/lmsmcp`).
- **`scripts/ci.sh`** no longer assumes a nested `plugin/` directory (a
  leftover from the monorepo layout) — it runs directly against this repo's
  root, and its `php -l` step no longer calls a nonexistent
  `scripts/lint-plugin.sh`.

## 1.0.2 — 2026-08-10

Hardening release: no functional change, no database change.

### Fixed
- **Display options of a page are no longer read with `unserialize()`.** When
  updating a page, the plugin reads `page.displayoptions` to preserve the
  existing settings. That column is not trustworthy — mod_page's restore step
  inserts the record verbatim, so a restored backup decides its contents — and
  `unserialize()` instantiates whatever objects the data describes, running
  their `__wakeup()`. It now goes through core's `unserialize_array()`, which
  parses arrays only and rejects objects, exactly as core itself reads this
  field. Covered by a regression test that fails against the previous code.
- **Four development comments left in Spanish** in `settings.php`, missed by
  the 1.0.1 sweep.

## 1.0.1 — 2026-08-10

Housekeeping release: no functional change, no database change. Everything
below is about meeting the standards the moodle.org plugins directory checks.

### Added
- **Continuous integration.** A `moodle-plugin-ci` workflow now runs on every
  push, covering both ends of the supported range (Moodle 4.2 on PHP 8.1 and
  Moodle 5.2 on PHP 8.3) against PostgreSQL and MariaDB: lint, coding style,
  PHPDoc, validation, upgrade savepoints and the PHPUnit suite.

### Fixed
- **Moodle coding style.** 777 violations reported by `moodle-cs` are gone,
  the bulk of them indentation of multi-line function calls. Language files
  are now alphabetically ordered as `moodle.Files.LangFilesOrdering` requires
  — same 178 strings with the same values in both `en` and `es`, only the
  order changed.
- **Development comments left in Spanish** in `settings.php` are now English,
  as required for a published plugin.
- **The header of `db/service_functions.php`** pointed at a generator script
  that no longer exists, which made the provenance of that file impossible to
  verify. It now describes where the whitelists actually come from.

## 1.0.0 — 2026-08-06

Public launch. The 2.x series below was internal pre-release numbering;
1.0.0 succeeds 2.24 and is identical to it apart from the version. Moodle
keys plugin upgrades on the internal date version (`$plugin->version`,
`2026080600`), never on the release label, so upgrading over any installed
2.x works normally.

## 2.24 — 2026-08-03

### Added
- **"Deprovision" button on the Services admin page.** Uninstalling the
  plugin already revoked panel keys and wiped every service/token/authorization
  it created, but that cleanup only ever ran once, automatically, at
  uninstall time — there was no way to force it again, or to run it without
  removing the plugin. The button (behind a confirmation step, same as
  "Restore service") calls the exact same cleanup the uninstall hook uses,
  now shared via `local_mcpconnector_deprovision_resources()`, while keeping
  the license/panel connection intact so the plugin can re-provision itself
  afterwards.

### Fixed
- **Panel key revocation failures during cleanup were silent.** The
  uninstall hook's call to the panel's `revoke-all` endpoint only logged to
  `debugging()` (developer-mode only) on failure, so an unreachable panel at
  uninstall time left orphaned, still-active MCP keys with no visible trace.
  The shared cleanup now surfaces that failure to the caller; the new
  Deprovision button shows it as an explicit warning notification.

## 2.23 — 2026-07-17

### Added
- **`update_scorm`: replace a SCORM's package without losing its cmid,
  attempts or tracking.** Until now the only way to fix a published SCORM's
  content was to delete the activity and recreate it — breaking direct
  links/bookmarks and losing student attempts. Uses the same
  update_moduleinfo() path `update_module` uses for every other module;
  `packageurl` is optional (omit to only touch settings).
- **`create_scorm`/`update_scorm` now accept the mod_scorm settings**
  previously only reachable through the site's defaults: `grademethod`,
  `maxgrade`, `whatgrade`, `maxattempt`, `forcenewattempt`, `forcecompleted`,
  `lastattemptlock`, `masteryoverride`, `auto`, `popup`, `width`, `height`,
  `skipview`, `hidebrowse`, `displaycoursestructure`, `hidetoc`, `nav`,
  `navpositionleft`, `navpositiontop`, `displayattemptstatus`, `timeopen`,
  `timeclose`. All optional; omitted fields keep the previous behaviour
  (site defaults on create, current value on update).
- **`update_section`: update a course section's name, summary and/or
  visibility.** Of a course's three text surfaces (a label's body, the
  course summary, a section's summary) the section summary had no
  webservice able to write it. Uses `course_update_section()`, the same
  core helper the course-editing AJAX calls.

### Fixed
- **`create_scorm`'s `grademethod` was hardcoded to `GRADESCOES` (0,
  "highest grade of any SCO")** regardless of the site's actual grading
  intent — a SCORM created by this function silently graded differently
  from one created through the settings form. Now overridable (see above);
  the hardcoded value remains the default when omitted, for backwards
  compatibility with existing callers.

## 2.22 — 2026-07-15

### Added
- **Content authoring**: `create_h5p` (mod_h5pactivity from an HTTPS .h5p —
  validated zip with h5p.json, generator defaults: tracking on, highest
  attempt, review on completion), `create_book` (book + ordered chapters
  with HTML content in ONE call — core can only read books; import-tool
  storage model), and `add_to_content_bank` (upload e.g. an .h5p into the
  course or site content bank — no core write webservice exists). Lesson
  authoring (page graph) deliberately deferred to a later release.

## 2.21 — 2026-07-15

### Added
- **Course backup/restore over MCP** — core has NO webservice for either.
  `backup_course {courseid, uploadurl, includeusers?}` runs the real backup
  engine (backup_controller, MODE_GENERAL; content-only by default) and PUTs
  the .mbz to a presigned HTTPS URL (mint one with
  `moodle_request_file_upload`). `restore_course {fileurl, categoryid,
  fullname?, shortname?}` downloads a .mbz (SSRF-guarded, 512 MiB cap,
  validated as a Moodle backup BEFORE any course is created) and restores it
  into a NEW course via restore_controller with precheck — a failed precheck
  deletes the shell course. Both raise the PHP time limit to 300s; caps
  backup:backupcourse (+ backup:userinfo with includeusers) and
  course:create + restore:restorecourse respectively.

## 2.20 — 2026-07-15

### Added
- **`issue_badge`: award a badge by webservice.** Core can only READ badges
  over webservices — awarding is form-only. Uses the same core path as the
  manual-award UI (`core_badges\badge::issue`), so events, criteria locking
  and the user's badge-privacy preference all apply. Requires the badge to be
  active and `moodle/badges:awardbadge` in its context; awarding twice is an
  idempotent no-op (`alreadyissued`). Rejects clearly when badges are
  disabled site-wide.

## 2.19 — 2026-07-15

### Added
- **Health tab**: panel connectivity (cached license state + last check),
  MCP keys by status (incl. derived "expired"), last user sync + auto-sync
  services, plugin/Moodle/PHP versions and telemetry state — everything
  support asks for, on one page.
- **Opt-in telemetry**: new Settings toggle (default OFF). When enabled, the
  existing sync task posts a small snapshot (~daily, self-throttled) to the
  panel: versions and key COUNTS only, never personal data. "Send now"
  button on the Health tab.

## 2.18 — 2026-07-15

### Added
- **`create_module` creates working URL resources.** New `externalurl`
  (required for `modname:"url"`, validated http(s)) and optional `display`
  (0 auto, 1 embed, 3 new window, 5 open, 6 popup) parameters; the instance
  is created with its destination in one call. Both parameters reject on any
  other module type.

## 2.17 — 2026-07-15

### Fixed
- **Uninstall now revokes every live MCP key on the panel** (best-effort call
  to the new `/api/moodle/keys/revoke-all` BEFORE wiping local config — an
  unreachable panel never blocks the uninstall) so no credential survives an
  uninstalled site.
- **Uninstall removes the plugin's webservices again.** Since 2.3.1 the
  services are custom (component NULL), so the component-based cleanup found
  nothing and services + tokens survived; they are now collected by shortname
  as well.

## 2.16 — 2026-07-15

### Added
- **`update_module` supports `availability` (access restrictions).** Accepts
  Moodle's availability JSON tree as a string (e.g. completion conditions:
  `{"op":"&","c":[{"type":"completion","cm":123,"e":1}],"showc":[true]}`);
  empty string (or `null` literal) removes all restrictions. The tree is
  validated with `core_availability\tree` BEFORE saving (a corrupt value
  stored raw breaks the course page), rejects clearly when the site has
  `enableavailability` off, and the write goes through `update_moduleinfo`
  — the same path as the settings form, so the course cache rebuild and
  events come for free. Incremental like the rest of the tool.

## 2.15 — 2026-07-15

### Added
- **`update_grade_item` supports `grademax`.** For a quiz module item it goes
  through mod_quiz's grade calculator (updates the quiz "Maximum grade"
  setting, rescales attempt grades and feedback boundaries, refreshes the
  grade item — transactional and idempotent); writing `grade_items.grademax`
  directly would desync and be overwritten on recalculation. Manual/category/
  course items are set directly (they have no backing activity). Other module
  types reject with a clear message. The response includes a `warning` field
  when the resulting `gradepass` sits above the new `grademax` so callers fix
  it with the same tool.

## 2.14 — 2026-07-15

### Added
- **Calendar writes enabled.** The core webservices
  `core_calendar_create_calendar_events` and
  `core_calendar_delete_calendar_events` joined every role whitelist (Moodle
  enforces the per-event capability, so students can still only manage their
  own user events). The upgrade re-syncs the service whitelists; no new
  plugin functions.

## 2.13 — 2026-07-15

### Fixed
- **Moodle 4.x no longer fatals on the question-bank tools.** import_questions,
  list_question_banks, add_random_questions and purge_questions
  (deletecategories) depend on APIs introduced in Moodle 5.0 / 4.5; on older
  releases they crashed with a PHP class-not-found. They now reject with a
  clear message ("requires Moodle 5.0 or later"). Compatibility matrix: all
  other tools work on 4.2+; the question-bank subsystem requires 5.0
  (category deletion 4.5).
- **License validation is cached (10 min).** The License admin tab ran a
  synchronous signed HTTP call to the panel (up to 15s) on EVERY page load —
  a slow or unreachable panel froze the whole tab. It now reuses the cached
  status and offers a "Verify now" button.
- Hardened panel API client: a JSON-encoding failure and HTTP ≥ 400 responses
  without an `error` key are now treated as failures (the latter passed as ok).
- Added the missing Spanish translation for guard error messages
  (`errordetail`) — rejections showed in English on Spanish sites.

## 2.12 — 2026-07-15

### Added
- **`get_grade_categories`** (read-only) — a course's grade categories WITH
  their configuration: aggregation, aggregateonlygraded, item count, and the
  total item's grade type/scale/grade-to-pass. Deployments can now be
  AUDITED instead of re-asserted (no core WS reads category settings).

### Fixed
- **Guard errors are now visible to API callers.** Guard rejections
  (e.g. "grade category 23 not found in course 21") were thrown as
  invalid_parameter_exception, which buries the detail in debuginfo — sent
  only with debugging on, so production callers saw the generic "Invalid
  parameter value detected" (root cause of the "delete_grade_category lies"
  report: the deletes that "failed" were re-deleting already-deleted
  categories, and the explanatory message never reached the caller). All
  guard messages now travel in the exception MESSAGE.

## 2.11 — 2026-07-14

### Added
- **Quiz completion rules in `update_module`**: `completionpassorattemptsexhausted`
  (completed when the student passes OR runs out of attempts — enabling it
  also enables usegrade+passgrade, which Moodle requires for this rule; the
  OR is what softens "pass" into "done") and `completionminattempts`
  (require N attempts; 0 = off). Unrelated completion updates no longer wipe
  a configured min-attempts rule.
- **`update_grade_category`** — rename, aggregation, `aggregateonlygraded`,
  and the category TOTAL's scale (`scaleid` — core's
  create_gradecategories cannot set one: it's not a declared option) and
  grade-to-pass. A min-aggregated category showing an Apto/No Apto scale
  becomes an automatic all-must-pass verdict.
- **`delete_grade_category`** — items and child categories move to the
  parent (standard gradebook semantics); the course-level root is refused.

## 2.10 — 2026-07-14

### Added
- **SCORM status completion rules in `update_module`**: new
  `completionscormstatus` ('passed', 'completed', 'passedorcompleted' or
  'none' to turn the rule off — maps to mod_scorm's completionstatusrequired
  bitmask) and `completionstatusallscos` (require the status in ALL SCOs).
  Enabling a rule switches the module to automatic tracking; turning it off
  doesn't. Intro/other updates preserve the configured rule. The generic
  rules (view/grade/passgrade) can't express "complete by SCORM status".

## 2.9.1 — 2026-07-14

### Fixed
- **`update_module` crashed on QUIZZES** (any full update: completion fields,
  intro…) with `dmlwriteexception: Column 'password' cannot be null`.
  quiz_update_instance needs several fields only the mod_form seeds:
  `quizpassword` (read unconditionally), the review-option checkboxes (absent
  = every review bitmask zeroed) and the overall-feedback arrays
  (quiz_after_add_or_update DELETES all quiz_feedback rows and recreates them
  from the form data — absent = feedback wiped). The WS now seeds all of them
  from the current record, mirroring mod_form's data_preprocessing, with
  embedded feedback files carried through draft areas. Verified: completion
  rules apply, and an intro-only update preserves password, review options
  and overall feedback.

## 2.9 — 2026-07-14

### Added
- **`import_questions` respects `$CATEGORY:`** (standard Moodle behaviour):
  category pseudo-questions in GIFT/XML now create/use their nested path
  ('top/Padre/Hijo', '/' separator, accents and spaces fine, '//' escapes a
  literal slash). Paths are created IN the target context, so each course's
  bank stays isolated.
- **`import_questions` gains `category`**: a path or name inside the target
  bank, created if missing, used as the import's starting category. The
  response's `categoryid` is the resolved category's id.
- **`purge_questions`** — delete questions by explicit ids or by category
  (optionally with subcategories and, with `deletecategories`, the emptied
  categories themselves via core's category_manager). Core semantics kept:
  a question in use by a quiz is HIDDEN, not deleted (reported separately);
  the top/only category of a context is never deleted (reported as skipped).

## 2.8 — 2026-07-14

### Added
- **`create_scale`** — create a grading scale in a course (e.g.
  "No Apto, Apto"; worst value first). Idempotent by (course, name). No core
  WS manages scales. Apply it to an activity by setting its grade to
  MINUS the scale id (mod_assign convention).
- **`update_assign`** — configure an assignment: dates (due/from/cut-off/
  grading), grading by points or SCALE, attempts (`maxattempts` -1 =
  unlimited, `attemptreopenmethod`), submission types (online text / file,
  max files/size), drafts, and the "must submit" completion rule. Handles the
  mod_assign trap where update_instance DISABLES every submission/feedback
  plugin absent from the data: the current state of all plugins is seeded
  before applying changes.
- **`update_grade_item`** — grade to pass, weight (Natural aggregation
  percentage), visibility, and moving the item between grade categories. No
  core WS edits grade items (grade CATEGORIES are covered by core's
  core_grades_create_gradecategories).
- **`set_course_completion`** — replace a course's completion criteria:
  required activities (all tracked ones by default or an explicit cmid list)
  and optionally a passing grade; 'all'/'any' aggregation. Enables course
  completion tracking if off. NOTE (Moodle semantics, same as the form):
  saving clears previous criteria AND users' course-completion progress.
- **`update_module` completion rules** — new `completionview`,
  `completionusegrade`, `completionpassgrade`, `completionexpected`
  parameters.

### Fixed
- **`update_module`'s `completion` parameter was a silent no-op**:
  update_moduleinfo only applies completion fields when the form marks them
  unlocked (`completionunlocked=1`), which the WS never sent. Completion
  changes also now fail loudly when the course has completion tracking
  disabled (they were silently ignored).

## 2.7 — 2026-07-14

### Added
- **`import_questions` now targets any bank**: a quiz (as before), a shared
  question bank module (qbank cmid), or the COURSE's question bank via
  `courseid` — the hidden per-course system bank Moodle 5 creates, made on
  first use. The response now includes the `categoryid` the questions landed
  in, ready for random draws.
- **`add_random_questions`** — adds N random-question slots to a quiz drawing
  from a bank category (`categoryid` + `includesubcategories`), recomputing
  grades. Core's own `mod_quiz_add_random_questions` needs the editing UI's
  JSON filtercondition blob; this wrapper builds it server-side.
- **`list_question_banks`** — enumerates a course's banks (shared qbank
  modules and quiz banks) with their categories, ids and question counts.
  No core WS exposes this, and the category id is exactly what
  import/random need.

## 2.6 — 2026-07-14

### Added
- **`create_quiz` — create a quiz with its main settings configurable**
  (open/close dates, time limit, attempts, grading method, max grade and grade
  to pass, question behaviour, questions per page, shuffle, navigation,
  password). mod_quiz's own webservices are attempt/read only. Built on the
  canonical default map from mod/quiz's generator — quiz_add_instance reads
  most fields unconditionally, so all ~55 must be present.
  `create_module(modname='quiz')` now works too (same defaults registry).
- **`import_questions` — import GIFT, Aiken or Moodle XML questions into a
  quiz** and (by default) add them to it, recomputing the quiz's grades.
  Question import is form-only in core (qbank_importquestions); this WS runs
  the same qformat pipeline into the default category of the quiz's own
  context. These are TEXT formats, so questions travel INLINE in the
  `questions` parameter (an AI can author them directly); `fileurl` (HTTPS)
  is the alternative for large files. The pipeline's echoed notices are
  captured and returned as the error detail on failure — GIFT parse errors
  reach the caller instead of vanishing.

## 2.5 — 2026-07-14

### Added
- **`create_resource` — add any file (PDF, DOCX, image, video…) to a course
  from an HTTPS URL.** New File resource (mod_resource) built with the site's
  mod_resource defaults; optional `filename` override for URLs that hide the
  extension (Drive, signed URLs) — the extension drives Moodle's icon/viewer.
- **Files-by-URL is now the plugin's upload model**, extracted into the shared
  `local_mcpconnector\local\url_file` helper (Moodle-curl download with the
  SSRF guard, 512 MiB cap, optional payload validation, draft staging).
  MCP tool arguments are model-generated JSON and cannot carry binary
  payloads (1 MiB ≈ 350k output tokens), so every file-consuming function
  takes a URL and the MOODLE SERVER downloads it. `create_scorm` now uses the
  helper; future file tools (folders, file replacement) should too.

## 2.4.2 — 2026-07-14

### Fixed
- **`create_scorm` crashed with "Undefined constant SCORM_UPDATE_NEVER".**
  `SCORM_UPDATE_NEVER` and `GRADESCOES` are defined in `mod/scorm/locallib.php`
  — the WS only loaded `lib.php` (where just `SCORM_TYPE_LOCAL` lives). Same
  lib-vs-locallib class of bug as 2.4.1's page fix; the constants are now also
  written `\`-qualified. Verified end-to-end (download → manifest parse →
  SCOs deployed) against a real SCORM 1.2 package.

## 2.4.1 — 2026-07-14

### Fixed
- **2.4's `content` parameter crashed with a PHP Error.** `page_update_instance`
  calls `page_get_editor_options()` from `mod/page/locallib.php`, which the
  form flow loads but `update_moduleinfo` does not — the WS now requires it.
  Also, the draft area is now created with an EMPTY draft id so
  `file_prepare_draft_area` actually copies the page's existing embedded files
  into it (a pre-created id skips the copy, losing them).

## 2.4 — 2026-07-14

### Added
- **`update_module` can edit a page's content.** New optional `content`
  parameter (HTML) replaces a `mod_page` body through the supported
  `update_moduleinfo` path — the WS seeds the `page` editor array and the
  display fields the mod_form preprocessing would normally provide, and
  carries existing embedded files into the draft so surviving
  `@@PLUGINFILE@@` references keep resolving. Other content modules can be
  added the same way; a label's body is its `intro` (already editable).
- Module DELETION needs no plugin function: core's
  `core_course_edit_module(action='delete')` works and is whitelisted — the
  panel's tool catalog now advertises it properly.

## 2.3.1 — 2026-07-14

### Fixed
- **2.3 regression: installing/upgrading globally invalidated every MCP
  token.** Adding `db/services.php` made Moodle's post-upgrade sync treat the
  plugin's component-owned external services as file-managed — services not
  declared in the file are deleted TOGETHER WITH ALL THEIR TOKENS
  (`lib/upgradelib.php`, `external_update_descriptions`). The six role
  services are now created as CUSTOM services (component null, ignored by the
  sync), the upgrade detaches/recreates them, registers the new external
  functions early, and re-syncs the whitelists (which the 2.3 upgrade also
  missed, since it ran before Moodle registered the functions).
- **After upgrading, existing tokens cannot be restored** (Moodle deleted the
  rows): re-issue user keys from the plugin's Keys page, create a fresh token
  for the chat key's dedicated account and update it in the panel, and OAuth
  clients simply sign in with Moodle again (grants re-mint automatically).

## 2.3 — 2026-07-14

### Added
- **Three webservice functions filling core gaps** (verified against Moodle
  5.2: no core WS edits an activity's intro, the core quick-create functions
  only support `mod_subsection`, and nothing creates a SCORM or uploads its
  package). All gated by `moodle/course:manageactivities` and registered in
  the admin/manager/editingteacher role services (re-synced on upgrade):
  - `local_mcpconnector_update_module` — name, intro/introformat, visibility,
    completion, idnumber. Uses the supported `get_moduleinfo_data` +
    `update_moduleinfo` pair (files/caches/completion behave like a form save)
    with fast-path `set_coursemodule_name/visible` when intro isn't touched.
  - `local_mcpconnector_create_module` — creates any activity (forum, assign…)
    in a section by number via `add_moduleinfo()` with the type's defaults.
  - `local_mcpconnector_create_scorm` — downloads the package from an HTTPS
    URL (Moodle curl + curl_security_helper, 512 MiB cap, imsmanifest.xml
    check), stages it as a draft file and creates the instance with the site's
    mod_scorm defaults (`scorm_parse` validates/deploys the manifest).
- Note: no PHPUnit coverage for the new external functions yet (the plugin has
  no precedent for WS tests) — validated by php -l + live round-trip.

## 2.2 — 2026-07-13

### Changed
- **Key email covers both connection methods.** The auto-key email now explains
  the two ways to connect — "sign in with your Moodle" (OAuth, for Claude
  Desktop/ChatGPT, no key needed) and the `Bearer` key (for token clients) — and
  links to the connection guide. New `{$a->docsurl}` placeholder (derived from
  the panel URL) and `{$a->mcpurl}`; the default subject/body were updated.

## 2.1 — 2026-07-13

### Added
- **Sign in with your Moodle (OAuth SSO).** New `authorize.php` browser endpoint
  federates the MCP OAuth flow: `require_login()` (native or SSO), a panel-signed
  `state` verified on return, role→service eligibility, token mint, and signed
  HMAC delivery of the token to the panel. `local_mcpconnector_verify_oauth_state`
  and `local_mcpconnector_oauth_deliver_token` added to `lib.php`. Lets clients
  that can't send a custom header (Claude Desktop, ChatGPT) connect.

## 2.0 — 2026-07-10

Rebuilt against the panel v2 API and renamed from `local_moodlemcp`
to `local_mcpconnector`.

### Changed
- **Signed panel API.** Every request is HMAC-SHA256 signed with a per-install
  secret (±5-minute replay window) and versioned (`x-panel-version: 2`),
  replacing the previous license-key-in-body authentication.
- Panel URL, signing secret and MCP endpoint URL are now configurable on the
  License page (the panel URL was previously hard-coded).
- Key metadata is mirrored in a local table (`local_mcpconnector_keys`) — only
  the key's last 4 characters, roles and status, never values or tokens. The
  Keys page reads from it and reconciles with the panel on demand.

### Security
- MCP key values exist only in the panel's create response: they are emailed
  once and never stored. "Resend" is now "regenerate + email".
- Panel request/response payloads (which carry tokens) are no longer logged.

### Requirements
- Moodle 4.2–5.1. Requires a panel account (Studio LXD commercial service).
