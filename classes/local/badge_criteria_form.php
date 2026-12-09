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
 * One criterion of a badge (completing activities, a manual award by role,
 * completing the course, other badges, profile fields, cohorts…), read and
 * written through the criteria page's own form, edit_criteria_form, as
 * badges/criteria_settings.php: the criterion builds the options
 * (get_options), the form validates them and the criterion saves them
 * (award_criteria::save).
 *
 * The first criterion of a badge also creates its overall criterion (all
 * criteria required), as the page does.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class badge_criteria_form extends settings_form {
    /** @var badge The badge. */
    private badge $badge;

    /** @var \award_criteria The criterion (id 0 for a new one). */
    private \award_criteria $criteria;

    /** @var bool The course selector of a set of courses (adding courses). */
    private bool $addcourse;

    /** @var int|null Criterion id once saved. */
    private ?int $savedid = null;

    /**
     * Private: use for_type().
     *
     * @param badge $badge
     * @param \award_criteria $criteria
     * @param bool $addcourse
     */
    private function __construct(badge $badge, \award_criteria $criteria, bool $addcourse) {
        $this->badge = $badge;
        $this->criteria = $criteria;
        $this->addcourse = $addcourse;
    }

    /**
     * The criterion types a badge accepts, by name (overall excluded).
     *
     * @param badge $badge
     * @return array<string,int>
     */
    public static function types(badge $badge): array {
        $names = badges_list_criteria();
        $types = [];
        foreach ($badge->get_accepted_criteria() as $type) {
            if ($type != BADGE_CRITERIA_TYPE_OVERALL && isset($names[$type])) {
                $types[$names[$type]] = (int) $type;
            }
        }
        return $types;
    }

    /**
     * The type of a criterion, by name.
     *
     * @param badge $badge
     * @param string $name activity, manual, course, courseset, profile, badge, cohort or competency.
     * @return int
     */
    public static function type(badge $badge, string $name): int {
        $types = self::types($badge);
        if (!isset($types[$name])) {
            reject::because('error_badgecriteriatype', (object) [
                'name' => $name,
                'valid' => implode(', ', array_keys($types)),
            ]);
        }
        return $types[$name];
    }

    /**
     * Refuses a badge whose criteria cannot change: active or already issued
     * (the page redirects away from them).
     *
     * @param badge $badge
     */
    public static function require_editable(badge $badge): void {
        if ($badge->is_active() || $badge->is_locked()) {
            reject::because('error_badgeactive', format_string($badge->name));
        }
    }

    /**
     * The form of a badge's criterion of a type: its current one, or a new
     * one. For a set of courses, $addcourse gives the course selector (the
     * first step of a new one, or the page's "Add course").
     *
     * @param badge $badge
     * @param string $type
     * @param bool $addcourse
     * @return self
     */
    public static function for_type(badge $badge, string $type, bool $addcourse = false): self {
        global $CFG;
        require_once($CFG->dirroot . '/badges/criteria_form.php');
        self::require_editable($badge);
        $typeid = self::type($badge, $type);
        if (isset($badge->criteria[$typeid])) {
            $criteria = $badge->criteria[$typeid];
        } else {
            $criteria = \award_criteria::build(['criteriatype' => $typeid, 'badgeid' => $badge->id]);
        }
        $addcourse = $typeid == BADGE_CRITERIA_TYPE_COURSESET && ($addcourse || !$criteria->id);
        return new self($badge, $criteria, $addcourse);
    }

    /**
     * What the form is about, for messages.
     *
     * @return string
     */
    public function label(): string {
        return 'badge criterion';
    }

    /**
     * The function that lists the fields.
     *
     * @return string
     */
    protected function lister(): string {
        return 'local_mcpconnector_get_badge_criteria_form';
    }

    /**
     * The form class.
     *
     * @return string
     */
    protected function formclass(): string {
        return 'edit_criteria_form';
    }

    /**
     * Sets up the page as badges/criteria_settings.php.
     */
    protected function prepare_page(): void {
        $this->set_up_page(new \moodle_url('/badges/criteria_settings.php', [
            'badgeid' => $this->badge->id,
            'type' => $this->criteria->criteriatype,
            'edit' => $this->criteria->id ? 1 : 0,
        ]));
    }

    /**
     * The criteria form, as badges/criteria_settings.php builds it.
     *
     * @return \moodleform
     */
    protected function make_form(): \moodleform {
        return new \edit_criteria_form(null, [
            'criteria' => $this->criteria,
            'addcourse' => $this->addcourse ? 'addcourse' : '',
            'course' => $this->badge->courseid,
        ]);
    }

    /**
     * The course record (the site's for a site badge).
     *
     * @return \stdClass
     */
    protected function course_record(): \stdClass {
        return get_course($this->badge->courseid ?: SITEID);
    }

    /**
     * Saves as badges/criteria_settings.php.
     *
     * @param \stdClass $fromform
     * @param \moodleform $form
     */
    protected function save(\stdClass $fromform, \moodleform $form): void {
        if (count($this->badge->criteria) == 0) {
            $overall = \award_criteria::build(['criteriatype' => BADGE_CRITERIA_TYPE_OVERALL, 'badgeid' => $this->badge->id]);
            $overall->save(['agg' => BADGE_CRITERIA_AGGREGATION_ALL]);
        }
        if ($this->addcourse) {
            $this->savedid = (int) $this->criteria->add_courses($fromform->courses ?? []);
            return;
        }
        $this->criteria->save((array) $fromform);
        $this->savedid = (int) ($this->criteria->id ?: self::criterion_id($this->badge->id, $this->criteria->criteriatype));
    }

    /**
     * The id of a badge's criterion of a type.
     *
     * @param int $badgeid
     * @param int $type
     * @return int
     */
    private static function criterion_id(int $badgeid, int $type): int {
        global $DB;
        return (int) $DB->get_field('badge_criteria', 'id', ['badgeid' => $badgeid, 'criteriatype' => $type]);
    }

    /**
     * The form of the criterion just saved.
     *
     * @return settings_form|null
     */
    protected function saved(): ?settings_form {
        $badge = new badge($this->badge->id);
        $type = $this->criteria->criteriatype;
        return new self($badge, $badge->criteria[$type], false);
    }

    /**
     * The badge and criterion ids.
     *
     * @return array<string,int>
     */
    protected function ids(): array {
        return [
            'badgeid' => (int) $this->badge->id,
            'criteriaid' => $this->savedid ?? (int) $this->criteria->id,
        ];
    }
}
