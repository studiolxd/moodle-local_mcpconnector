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
 * A grade item of the gradebook, read and written through the gradebook's
 * own item form, edit_item_form, as grade/edit/tree/item.php (the full
 * form of "Add grade item" and of an item's "Edit grade item"): new items
 * are manual; existing ones can be manual or of an activity (the settings
 * the gradebook lets change for them). Category totals, the course total
 * and outcome items have other forms and are not handled here.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grade_item_form extends settings_form {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \grade_item The item (without id for a new one). */
    private \grade_item $item;

    /** @var int|null Item id once saved. */
    private ?int $savedid = null;

    /**
     * Private: use for_item() or for_new().
     *
     * @param \stdClass $course
     * @param \grade_item $item
     */
    private function __construct(\stdClass $course, \grade_item $item) {
        $this->course = $course;
        $this->item = $item;
    }

    /**
     * Loads the gradebook libraries.
     */
    public static function require_libs(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/grade/lib.php');
        require_once($CFG->dirroot . '/grade/report/lib.php');
        require_once($CFG->dirroot . '/grade/edit/tree/item_form.php');
    }

    /**
     * A grade item of a course, if it exists.
     *
     * @param int $itemid
     * @return \grade_item
     */
    public static function item(int $itemid): \grade_item {
        self::require_libs();
        $item = \grade_item::fetch(['id' => $itemid]);
        if (!$item) {
            reject::because('error_gradeitemnotfound', $itemid);
        }
        return $item;
    }

    /**
     * The form of an existing item.
     *
     * @param \grade_item $item
     * @return self
     */
    public static function for_item(\grade_item $item): self {
        global $CFG;
        if ($item->is_course_item() || $item->is_category_item()) {
            reject::because('error_gradeitemcategory', $item->id);
        }
        if (!empty($item->outcomeid) && !empty($CFG->enableoutcomes)) {
            reject::because('error_gradeitemoutcome', $item->id);
        }
        return new self(get_course($item->courseid), $item);
    }

    /**
     * The form of a new manual item.
     *
     * @param \stdClass $course
     * @return self
     */
    public static function for_new(\stdClass $course): self {
        self::require_libs();
        return new self($course, new \grade_item(['courseid' => $course->id, 'itemtype' => 'manual'], false));
    }

    /**
     * What the form is about, for messages.
     *
     * @return string
     */
    public function label(): string {
        return 'grade item';
    }

    /**
     * The function that lists the fields.
     *
     * @return string
     */
    protected function lister(): string {
        return 'local_mcpconnector_get_grade_item_form';
    }

    /**
     * The form class.
     *
     * @return string
     */
    protected function formclass(): string {
        return 'edit_item_form';
    }

    /**
     * Sets up the page as grade/edit/tree/item.php.
     */
    protected function prepare_page(): void {
        $params = ['courseid' => $this->course->id];
        if (!empty($this->item->id)) {
            $params['id'] = $this->item->id;
        }
        $this->set_up_page(new \moodle_url('/grade/edit/tree/item.php', $params));
    }

    /**
     * The parent category of the item (the course's for a new one).
     *
     * @return \grade_category
     */
    private function parent_category(): \grade_category {
        return empty($this->item->id)
            ? \grade_category::fetch_course_category($this->course->id)
            : $this->item->get_parent_category();
    }

    /**
     * The item form, with the item's values as grade/edit/tree/item.php
     * prepares them.
     *
     * @return \moodleform
     */
    protected function make_form(): \moodleform {
        $item = $this->item->get_record_data();
        $parent = $this->parent_category();
        $item->parentcategory = $parent->id;
        $decimals = $this->item->get_decimals();
        if ($item->hidden > 1) {
            $item->hiddenuntil = $item->hidden;
            $item->hidden = 0;
        } else {
            $item->hiddenuntil = 0;
        }
        $item->locked = !empty($item->locked);
        $item->grademax = format_float($item->grademax, $decimals);
        $item->grademin = format_float($item->grademin, $decimals);
        $item->gradepass = format_float($item->gradepass, $decimals);
        $item->multfactor = format_float($item->multfactor, 4);
        $item->plusfactor = format_float($item->plusfactor, 4);
        if ($parent->aggregation == GRADE_AGGREGATE_SUM || $parent->aggregation == GRADE_AGGREGATE_WEIGHTED_MEAN2) {
            $item->aggregationcoef = $item->aggregationcoef == 0 ? 0 : 1;
        } else {
            $item->aggregationcoef = format_float($item->aggregationcoef, 4);
        }
        if ($parent->aggregation == GRADE_AGGREGATE_SUM) {
            $item->aggregationcoef2 = format_float($item->aggregationcoef2 * 100.0);
        }
        $item->cancontrolvisibility = $this->item->can_control_visibility();
        return new \edit_item_form(null, ['current' => $item, 'gpr' => new \grade_plugin_return()]);
    }

    /**
     * The course record.
     *
     * @return \stdClass
     */
    protected function course_record(): \stdClass {
        global $DB;
        return $DB->get_record('course', ['id' => $this->course->id], '*', MUST_EXIST);
    }

    /**
     * Saves as grade/edit/tree/item.php.
     *
     * @param \stdClass $data
     * @param \moodleform $form
     */
    protected function save(\stdClass $data, \moodleform $form): void {
        $id = (int) ($this->item->id ?? 0);
        $parent = $this->parent_category();
        // A new item in another category than the course's.
        if (!$id && isset($data->parentcategory) && $parent->id != $data->parentcategory) {
            $parent = \grade_category::fetch(['id' => $data->parentcategory]);
        }
        $defaults = \grade_category::get_default_aggregation_coefficient_values($parent->aggregation);
        if (!isset($data->aggregationcoef) || $data->aggregationcoef == '') {
            $data->aggregationcoef = $defaults['aggregationcoef'];
        }
        if (!isset($data->weightoverride)) {
            $data->weightoverride = $defaults['weightoverride'];
        }
        if (!isset($data->gradepass) || $data->gradepass == '') {
            $data->gradepass = 0;
        }
        if (!isset($data->grademin) || $data->grademin == '') {
            $data->grademin = 0;
        }
        $hide = empty($data->hiddenuntil) ? 0 : $data->hiddenuntil;
        if (!$hide) {
            $hide = empty($data->hidden) ? 0 : $data->hidden;
        }
        unset($data->hidden, $data->hiddenuntil);
        $locked = empty($data->locked) ? 0 : $data->locked;
        $locktime = empty($data->locktime) ? 0 : $data->locktime;
        unset($data->locked, $data->locktime);
        $convert = ['grademax', 'grademin', 'gradepass', 'multfactor', 'plusfactor', 'aggregationcoef', 'aggregationcoef2'];
        foreach ($convert as $param) {
            if (property_exists($data, $param)) {
                $data->$param = unformat_float($data->$param);
            }
        }
        if (isset($data->aggregationcoef2) && $parent->aggregation == GRADE_AGGREGATE_SUM) {
            $data->aggregationcoef2 = $data->aggregationcoef2 / 100.0;
        } else {
            $data->aggregationcoef2 = $defaults['aggregationcoef2'];
        }

        $gradeitem = new \grade_item(['id' => $id, 'courseid' => $this->course->id]);
        $oldmin = $gradeitem->grademin;
        $oldmax = $gradeitem->grademax;
        \grade_item::set_properties($gradeitem, $data);
        $gradeitem->outcomeid = null;
        if (!property_exists($data, 'decimals') || $data->decimals < 0) {
            $gradeitem->decimals = null;
        }
        if (empty($gradeitem->id)) {
            $gradeitem->itemtype = 'manual';
            $gradeitem->insert();
            if (isset($data->parentcategory)) {
                $gradeitem->set_parent($data->parentcategory, false);
            }
        } else {
            $gradeitem->update();
            if (!empty($data->rescalegrades) && $data->rescalegrades == 'yes') {
                $gradeitem->rescale_grades_keep_percentage(
                    $oldmin,
                    $oldmax,
                    $gradeitem->grademin,
                    $gradeitem->grademax,
                    'gradebook'
                );
            }
        }
        if ($this->item->can_control_visibility()) {
            $gradeitem->set_hidden($hide, true);
        }
        $gradeitem->set_locktime($locktime);
        $gradeitem->set_locked($locked, false, true);
        $this->savedid = (int) $gradeitem->id;
    }

    /**
     * The form of the item just saved.
     *
     * @return settings_form|null
     */
    protected function saved(): ?settings_form {
        return new self($this->course, \grade_item::fetch(['id' => $this->savedid]));
    }

    /**
     * The item id (0 for a new one not saved).
     *
     * @return array<string,int>
     */
    protected function ids(): array {
        return ['itemid' => $this->savedid ?? (int) ($this->item->id ?? 0)];
    }
}
