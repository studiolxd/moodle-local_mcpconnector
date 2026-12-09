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
 * A block's configuration, read and written through its own configuration
 * form (blocks/X/edit_form.php, or block_edit_form), as the course page's
 * "Configure" does (block_manager::process_url_edit and block_edit_form's
 * modal): the block's own fields (config_*) and where it appears (bui_*),
 * saved with block_manager::save_block_data.
 *
 * A new block is added as the "Add a block" modal does: the block's form
 * with its defaults, then add_block_at_end_of_default_region (or the region
 * asked for) and save_block_data with what the form returned.
 *
 * Only blocks of a course page (the course or its activities): those are
 * the ones this plugin's roles manage.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class block_form extends settings_form {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \moodle_page The course page the block is on. */
    private \moodle_page $page;

    /** @var \block_base The block (an unsaved one, with no instance id, when adding). */
    private \block_base $block;

    /** @var string|null Region asked for a new block; null = the page's default region. */
    private ?string $region;

    /** @var int|null Instance id once saved. */
    private ?int $savedid = null;

    /**
     * Private: use for_instance() or for_new().
     *
     * @param \stdClass $course
     * @param \moodle_page $page
     * @param \block_base $block
     * @param string|null $region
     */
    private function __construct(\stdClass $course, \moodle_page $page, \block_base $block, ?string $region = null) {
        $this->course = $course;
        $this->page = $page;
        $this->block = $block;
        $this->region = $region;
    }

    /**
     * The course page with its blocks loaded, as the course page shows them.
     *
     * @param \stdClass $course
     * @return \moodle_page
     */
    public static function course_page(\stdClass $course): \moodle_page {
        global $CFG;
        require_once($CFG->libdir . '/blocklib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_url(new \moodle_url('/course/view.php', ['id' => $course->id]));
        if ((int) $course->id === (int) SITEID) {
            $page->set_pagelayout('frontpage');
            $page->set_pagetype('site-index');
        } else {
            $page->set_pagelayout('course');
            $page->set_pagetype('course-view-' . course_get_format($course)->get_format());
        }
        $page->blocks->load_blocks(true);
        $page->blocks->create_all_block_instances();
        return $page;
    }

    /**
     * The configuration form of a block of a course, with its current values.
     *
     * @param int $instanceid Block instance id.
     * @return self
     */
    public static function for_instance(int $instanceid): self {
        global $DB;
        $record = $DB->get_record('block_instances', ['id' => $instanceid]);
        $parent = $record ? \context::instance_by_id($record->parentcontextid, IGNORE_MISSING) : null;
        if (!$parent || !($coursecontext = $parent->get_course_context(false))) {
            reject::because('error_blockunknown', $instanceid);
        }
        $course = get_course($coursecontext->instanceid);
        $page = self::course_page($course);
        try {
            $block = $page->blocks->find_instance($instanceid);
        } catch (\block_not_on_page_exception $e) {
            // Shown on other pages of the course only (an activity's): it is
            // configured from those pages, not from the course page.
            reject::because('error_blocknotoncoursepage', $instanceid);
        }
        return new self($course, $page, $block);
    }

    /**
     * The configuration form of a new block, with its defaults.
     *
     * @param \stdClass $course
     * @param string $blockname
     * @param string $region Empty = the page's default region.
     * @return self
     */
    public static function for_new(\stdClass $course, string $blockname, string $region = ''): self {
        $page = self::course_page($course);
        $addable = $page->blocks->get_addable_blocks();
        if (!isset($addable[$blockname])) {
            reject::because('error_blocknotaddable', (object) [
                'name' => $blockname,
                'valid' => implode(', ', array_keys($addable)),
            ]);
        }
        if ($region !== '' && !$page->blocks->is_known_region($region)) {
            reject::because('error_blockregion', (object) [
                'region' => $region,
                'valid' => implode(', ', $page->blocks->get_regions()),
            ]);
        }
        // As block_edit_form::get_block() for a block being added.
        $block = block_instance($blockname);
        $block->page = $page;
        $block->context = $page->context;
        $block->instance = (object) ['parentcontextid' => $page->context->id, 'id' => null];
        return new self($course, $page, $block, $region === '' ? null : $region);
    }

    /**
     * The block.
     *
     * @return \block_base
     */
    public function block(): \block_base {
        return $this->block;
    }

    /**
     * The course page.
     *
     * @return \moodle_page
     */
    public function page(): \moodle_page {
        return $this->page;
    }

    /**
     * Whether the block shows its form when it is added ("Add a block"
     * opens it for blocks that need a choice, such as the RSS feed).
     *
     * @return bool
     */
    public function form_when_adding(): bool {
        $class = $this->formclass();
        return $class::display_form_when_adding();
    }

    /**
     * Adds the block as "Add a block" does for one without a form.
     *
     * @return int The new instance id.
     */
    public function add_without_form(): int {
        $new = $this->page->blocks->add_block_at_end_of_default_region($this->block->name(), $this->region);
        if (!$new) {
            reject::because('error_blocknotaddable', (object) ['name' => $this->block->name(), 'valid' => '']);
        }
        $this->savedid = (int) $new->instance->id;
        return $this->savedid;
    }

    /**
     * What the form is about, for messages.
     *
     * @return string
     */
    public function label(): string {
        return 'block_' . $this->block->name();
    }

    /**
     * The function that lists the fields.
     *
     * @return string
     */
    protected function lister(): string {
        return 'local_mcpconnector_get_block_form';
    }

    /**
     * Blocks' own fields are config_X: X alone works too.
     *
     * @param array $settings
     * @return array
     */
    protected function before_apply(array $settings): array {
        $named = [];
        foreach ($settings as $key => $value) {
            $key = (string) $key;
            if (!$this->has_field($key) && $this->has_field('config_' . $key)) {
                $key = 'config_' . $key;
            }
            $named[$key] = $value;
        }
        return $named;
    }

    /**
     * The block's form class, its file loaded.
     *
     * @return string
     */
    protected function formclass(): string {
        return \block_manager::get_block_edit_form_class($this->block->name());
    }

    /**
     * Sets up the global page as the course page.
     */
    protected function prepare_page(): void {
        $this->set_up_page(new \moodle_url('/course/view.php', ['id' => $this->course->id]));
    }

    /**
     * The block's form, as the course page builds it.
     *
     * @return \moodleform
     */
    protected function make_form(): \moodleform {
        $class = $this->formclass();
        $form = new $class(null, ['page' => $this->page, 'block' => $this->block, 'actionbuttons' => true]);
        $form->set_data(clone $this->block->instance);
        return $form;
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
     * Saves as the block's form does (block_edit_form::process_dynamic_submission).
     *
     * @param \stdClass $fromform
     * @param \moodleform $form
     */
    protected function save(\stdClass $fromform, \moodleform $form): void {
        global $DB;
        // Adding and configuring are two steps: a failure in the second
        // must not leave an unconfigured block (apply() rolls it back).
        $transaction = $DB->start_delegated_transaction();
        $this->save_steps($fromform, $form);
        $transaction->allow_commit();
    }

    /**
     * The steps of save().
     *
     * @param \stdClass $fromform
     * @param \moodleform $form
     */
    private function save_steps(\stdClass $fromform, \moodleform $form): void {
        if ($this->block->instance->id) {
            $this->page->blocks->save_block_data($this->block, $fromform);
            $this->savedid = (int) $this->block->instance->id;
            return;
        }
        $new = $this->page->blocks->add_block_at_end_of_default_region($this->block->name(), $this->region);
        if (!$new) {
            reject::because('error_blocknotaddable', (object) ['name' => $this->block->name(), 'valid' => '']);
        }
        // The page keeps the block instances it had: read it again.
        $this->page = self::course_page($this->course_record());
        $new = $this->page->blocks->find_instance($new->instance->id);
        // The defaults of the new instance (where it appears), then the form.
        $data = \Closure::bind(function ($instance) {
            return $this->prepare_defaults($instance);
        }, $form, \block_edit_form::class)(clone $new->instance);
        // The modal submits a new block without set_data(), so get_data()
        // carries none of the placeholder's "where it appears" (null here):
        // those come from the new instance.
        $placeholder = ['bui_parentcontextid', 'bui_contexts', 'bui_pagetypepattern', 'bui_subpagepattern'];
        foreach ((array) $fromform as $key => $value) {
            if (!in_array($key, $placeholder, true)) {
                $data->$key = $value;
            }
        }
        $this->page->blocks->save_block_data($new, $data);
        $this->savedid = (int) $new->instance->id;
    }

    /**
     * The form of the block just saved.
     *
     * @return settings_form|null
     */
    protected function saved(): ?settings_form {
        return self::for_instance($this->savedid);
    }

    /**
     * The block instance id (0 for a new block not saved).
     *
     * @return array<string,int>
     */
    protected function ids(): array {
        return ['blockinstanceid' => $this->savedid ?? (int) ($this->block->instance->id ?? 0)];
    }
}
