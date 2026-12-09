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

/**
 * The recycle bin (tool_recyclebin) of a course — deleted activities — or of
 * a category — deleted courses —, with the checks of its own page
 * (admin/tool/recyclebin/index.php): the bin enabled, its capabilities in
 * the course or category, and items that belong to that bin.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recyclebin {
    /**
     * The bin of a course or a category (exactly one of the two), after its
     * page's checks.
     *
     * @param int $courseid
     * @param int $categoryid
     * @param string $capability view, restore or delete.
     * @param bool $check false in a job: checked when it was queued.
     * @return array{0: \tool_recyclebin\base_bin, 1: \context}
     */
    public static function bin(int $courseid, int $categoryid, string $capability = 'view', bool $check = true): array {
        if (($courseid > 0) === ($categoryid > 0)) {
            reject::because('error_recyclebintarget');
        }
        if ($courseid > 0) {
            $context = \context_course::instance($courseid);
            $bin = new \tool_recyclebin\course_bin($courseid);
        } else {
            $context = \context_coursecat::instance($categoryid);
            $bin = new \tool_recyclebin\category_bin($categoryid);
        }
        if ($check) {
            \core_external\external_api::validate_context($context);
        }
        if (!$bin::is_enabled()) {
            reject::because('error_recyclebindisabled', $courseid > 0 ? 'coursebinenable' : 'categorybinenable');
        }
        $allowed = ['view' => $bin->can_view(), 'restore' => $bin->can_restore(), 'delete' => $bin->can_delete()];
        if ($check && !$allowed[$capability]) {
            throw new \required_capability_exception($context, 'tool/recyclebin:' . $capability . 'items', 'nopermissions', '');
        }
        return [$bin, $context];
    }

    /**
     * An item of that bin (the bin's own get_item() finds any bin's items).
     *
     * @param \tool_recyclebin\base_bin $bin
     * @param \context $context
     * @param int $itemid
     * @return \stdClass
     */
    public static function item(\tool_recyclebin\base_bin $bin, \context $context, int $itemid): \stdClass {
        global $DB;
        if ($context instanceof \context_course) {
            $item = $DB->get_record('tool_recyclebin_course', ['id' => $itemid, 'courseid' => $context->instanceid]);
        } else {
            $item = $DB->get_record('tool_recyclebin_category', ['id' => $itemid, 'categoryid' => $context->instanceid]);
        }
        if (!$item) {
            reject::because('error_recyclebinitem', $itemid);
        }
        return $item;
    }

    /**
     * An item as the functions return it.
     *
     * @param \stdClass $item
     * @param bool $course Whether it is from a course bin.
     * @return array
     */
    public static function describe(\stdClass $item, bool $course): array {
        global $DB;
        $expiry = (int) get_config('tool_recyclebin', $course ? 'coursebinexpiry' : 'categorybinexpiry');
        return [
            'id' => (int) $item->id,
            'name' => $course ? (string) $item->name : (string) $item->fullname,
            'type' => $course ? 'activity' : 'course',
            'modname' => $course ? (string) $DB->get_field('modules', 'name', ['id' => $item->module]) : '',
            'sectionnum' => $course ? (int) $DB->get_field('course_sections', 'section', ['id' => $item->section]) : 0,
            'shortname' => $course ? '' : (string) $item->shortname,
            'timedeleted' => (int) $item->timecreated,
            'expires' => $expiry > 0 ? (int) $item->timecreated + $expiry : 0,
        ];
    }

    /**
     * Restores an item as the bin's page does, and finds what it became.
     *
     * @param int $courseid
     * @param int $categoryid
     * @param int $itemid
     * @param bool $check false in a job: checked when it was queued.
     * @return array courseid, cmid (0 for a course), name.
     */
    public static function restore(int $courseid, int $categoryid, int $itemid, bool $check = true): array {
        global $DB;
        [$bin, $context] = self::bin($courseid, $categoryid, 'restore', $check);
        $item = self::item($bin, $context, $itemid);
        raise_memory_limit(MEMORY_EXTRA);
        if ($courseid > 0) {
            $last = (int) $DB->get_field_sql('SELECT MAX(id) FROM {course_modules}');
            $bin->restore_item($item);
            $cmid = (int) $DB->get_field_sql(
                'SELECT MAX(id) FROM {course_modules} WHERE course = ? AND id > ?',
                [$courseid, $last]
            );
            return ['courseid' => $courseid, 'cmid' => $cmid, 'name' => (string) $item->name];
        }
        $last = (int) $DB->get_field_sql('SELECT MAX(id) FROM {course}');
        $bin->restore_item($item);
        $course = $DB->get_record_sql(
            'SELECT id, fullname, shortname FROM {course} WHERE category = ? AND id > ? ORDER BY id DESC',
            [$categoryid, $last],
            IGNORE_MULTIPLE
        );
        return [
            'courseid' => $course ? (int) $course->id : 0,
            'cmid' => 0,
            'name' => $course ? (string) $course->fullname : (string) $item->fullname,
            'fullname' => $course ? (string) $course->fullname : '',
            'shortname' => $course ? (string) $course->shortname : '',
        ];
    }

    /**
     * The structure of describe().
     *
     * @return \core_external\external_single_structure
     */
    public static function item_structure(): \core_external\external_single_structure {
        $value = fn($type, $desc) => new \core_external\external_value($type, $desc);
        return new \core_external\external_single_structure([
            'id' => $value(PARAM_INT, 'Item id in the bin'),
            'name' => $value(PARAM_TEXT, 'Activity name, or course full name'),
            'type' => $value(PARAM_ALPHA, 'activity (course bin) or course (category bin)'),
            'modname' => $value(PARAM_PLUGIN, 'Activity type (course bin)'),
            'sectionnum' => $value(PARAM_INT, 'Section it was in (course bin)'),
            'shortname' => $value(PARAM_TEXT, 'Course short name (category bin)'),
            'timedeleted' => $value(PARAM_INT, 'When it was deleted'),
            'expires' => $value(PARAM_INT, 'When the bin deletes it for good; 0 = never'),
        ]);
    }
}
