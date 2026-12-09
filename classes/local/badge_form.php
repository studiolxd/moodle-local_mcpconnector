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

namespace local_mcpconnector\local;

use core_badges\badge;

/**
 * The details of a badge (name, description, image, issuer, expiry…), read
 * and written through its own form, \core_badges\form\badge, as
 * badges/edit.php (and badges/newbadge.php before Moodle 4.5).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class badge_form extends settings_form {
    /** @var int Course of the badge, 0 for a site badge. */
    private int $courseid;

    /** @var badge|null The badge, null for a new one. */
    private ?badge $badge;

    /** @var int|null Badge id once saved. */
    private ?int $savedid = null;

    /**
     * Private: use for_badge() or for_new().
     *
     * @param int $courseid
     * @param badge|null $badge
     */
    private function __construct(int $courseid, ?badge $badge) {
        $this->courseid = $courseid;
        $this->badge = $badge;
    }

    /**
     * Requires badges enabled on the site, and course badges for a course.
     *
     * @param int $courseid
     */
    public static function require_enabled(int $courseid): void {
        global $CFG;
        require_once($CFG->libdir . '/badgeslib.php');
        if (empty($CFG->enablebadges)) {
            reject::because('error_badgesdisabled');
        }
        if ($courseid && empty($CFG->badges_allowcoursebadges)) {
            reject::because('error_coursebadgesdisabled');
        }
    }

    /**
     * The context of badges of a course, or of the site.
     *
     * @param int $courseid
     * @return \context
     */
    public static function context_for(int $courseid): \context {
        return $courseid ? \context_course::instance(get_course($courseid)->id) : \context_system::instance();
    }

    /**
     * A badge, if it exists.
     *
     * @param int $badgeid
     * @return badge
     */
    public static function badge(int $badgeid): badge {
        global $CFG, $DB;
        require_once($CFG->libdir . '/badgeslib.php');
        if (!$DB->record_exists('badge', ['id' => $badgeid])) {
            reject::because('error_badgenotfound', $badgeid);
        }
        $badge = new badge($badgeid);
        self::require_enabled((int) $badge->courseid);
        return $badge;
    }

    /**
     * The form of an existing badge. Active or locked (already issued)
     * badges are frozen in the page: refused here too.
     *
     * @param badge $badge
     * @return self
     */
    public static function for_badge(badge $badge): self {
        if ($badge->is_active() || $badge->is_locked()) {
            reject::because('error_badgeactive', format_string($badge->name));
        }
        return new self((int) $badge->courseid, $badge);
    }

    /**
     * The form of a new badge of a course (or the site, 0).
     *
     * @param int $courseid
     * @return self
     */
    public static function for_new(int $courseid): self {
        self::require_enabled($courseid);
        return new self($courseid, null);
    }

    /**
     * What the form is about, for messages.
     *
     * @return string
     */
    public function label(): string {
        return 'badge';
    }

    /**
     * The function that lists the fields.
     *
     * @return string
     */
    protected function lister(): string {
        return 'local_mcpconnector_get_badge_form';
    }

    /**
     * The form class.
     *
     * @return string
     */
    protected function formclass(): string {
        return \core_badges\form\badge::class;
    }

    /**
     * Sets up the page as badges/edit.php.
     */
    protected function prepare_page(): void {
        $params = $this->badge
            ? ['id' => $this->badge->id, 'action' => 'badge']
            : ['courseid' => $this->courseid, 'action' => 'new'];
        $this->set_up_page(new \moodle_url('/badges/edit.php', $params));
    }

    /**
     * The badge form, as badges/edit.php builds it.
     *
     * @return \moodleform
     */
    protected function make_form(): \moodleform {
        $class = $this->formclass();
        $url = new \moodle_url('/badges/edit.php');
        if ($this->badge) {
            return new $class($url, ['action' => 'badge', 'badge' => $this->badge, 'editoroptions' => []]);
        }
        return new $class($url, ['action' => 'new', 'courseid' => $this->courseid]);
    }

    /**
     * The course record (the site's for a site badge).
     *
     * @return \stdClass
     */
    protected function course_record(): \stdClass {
        return get_course($this->courseid ?: SITEID);
    }

    /**
     * Saves as badges/edit.php, or as Moodle before 4.5 did.
     *
     * @param \stdClass $fromform
     * @param \moodleform $form
     */
    protected function save(\stdClass $fromform, \moodleform $form): void {
        $badge = $this->badge ? $this->update($fromform) : $this->create($fromform);
        $image = $form->save_temp_file('image');
        if ($image) {
            badges_process_badge_image($badge, $image);
        }
        $this->savedid = (int) $badge->id;
    }

    /**
     * Creates the badge: badge::create_badge() from Moodle 4.5, the code of
     * badges/newbadge.php before.
     *
     * @param \stdClass $data
     * @return badge
     */
    private function create(\stdClass $data): badge {
        global $CFG, $DB, $USER;
        if (method_exists(badge::class, 'create_badge')) {
            return badge::create_badge($data, $this->courseid ?: null);
        }
        // @codeCoverageIgnoreStart
        $now = time();
        $record = (object) [
            'id' => null,
            'name' => trim($data->name),
            'version' => $data->version ?? '',
            'language' => $data->language ?? null,
            'description' => $data->description,
            'imageauthorname' => $data->imageauthorname ?? null,
            'imageauthoremail' => $data->imageauthoremail ?? null,
            'imageauthorurl' => $data->imageauthorurl ?? null,
            'imagecaption' => $data->imagecaption ?? null,
            'timecreated' => $now,
            'timemodified' => $now,
            'usercreated' => $USER->id,
            'usermodified' => $USER->id,
            'expiredate' => ($data->expiry ?? 0) == 1 ? $data->expiredate : null,
            'expireperiod' => ($data->expiry ?? 0) == 2 ? $data->expireperiod : null,
            'type' => $this->courseid ? BADGE_TYPE_COURSE : BADGE_TYPE_SITE,
            'courseid' => $this->courseid ?: null,
            'messagesubject' => get_string('messagesubject', 'badges'),
            'message' => get_string('messagebody', 'badges', \html_writer::link(
                $CFG->wwwroot . '/badges/mybadges.php',
                get_string('managebadges', 'badges')
            )),
            'attachment' => 1,
            'notification' => BADGE_MESSAGE_NEVER,
            'status' => BADGE_STATUS_INACTIVE,
        ];
        if (isset($data->issuername)) {
            $record->issuername = $data->issuername;
            $record->issuerurl = $data->issuerurl;
            $record->issuercontact = $data->issuercontact;
        } else {
            $url = parse_url($CFG->wwwroot);
            $record->issuerurl = $url['scheme'] . '://' . $url['host'];
            $record->issuername = $CFG->badges_defaultissuername;
            $record->issuercontact = $CFG->badges_defaultissuercontact;
        }
        $id = $DB->insert_record('badge', $record);
        $context = self::context_for($this->courseid);
        \core\event\badge_created::create(['objectid' => $id, 'context' => $context])->trigger();
        if (isset($data->tags)) {
            \core_tag_tag::set_item_tags('core_badges', 'badge', $id, $context, $data->tags);
        }
        return new badge($id);
        // @codeCoverageIgnoreEnd
    }

    /**
     * Updates the badge: badge::update() from Moodle 4.5, the code of
     * badges/edit.php before.
     *
     * @param \stdClass $data
     * @return badge
     */
    private function update(\stdClass $data): badge {
        global $USER;
        $badge = $this->badge;
        if (method_exists($badge, 'update')) {
            if (!$badge->update($data)) {
                reject::because('error_badgesave');
            }
            return $badge;
        }
        // @codeCoverageIgnoreStart
        foreach (
            ['language', 'description', 'imageauthorname', 'imageauthoremail', 'imageauthorurl', 'imagecaption',
                'issuername', 'issuerurl', 'issuercontact'] as $field
        ) {
            if (property_exists($data, $field)) {
                $badge->$field = $data->$field;
            }
        }
        $badge->name = trim($data->name);
        $badge->version = trim($data->version ?? '');
        $badge->usermodified = $USER->id;
        $badge->expiredate = ($data->expiry ?? 0) == 1 ? $data->expiredate : null;
        $badge->expireperiod = ($data->expiry ?? 0) == 2 ? $data->expireperiod : null;
        unset($badge->messageformat, $badge->message_editor);
        if (!$badge->save()) {
            reject::because('error_badgesave');
        }
        if (isset($data->tags)) {
            \core_tag_tag::set_item_tags('core_badges', 'badge', $badge->id, $badge->get_context(), $data->tags);
        }
        return $badge;
        // @codeCoverageIgnoreEnd
    }

    /**
     * The form of the badge just saved.
     *
     * @return settings_form|null
     */
    protected function saved(): ?settings_form {
        return new self($this->courseid, new badge($this->savedid));
    }

    /**
     * The badge id (0 for a new one not saved).
     *
     * @return array<string,int>
     */
    protected function ids(): array {
        return ['badgeid' => $this->savedid ?? (int) ($this->badge->id ?? 0)];
    }
}
