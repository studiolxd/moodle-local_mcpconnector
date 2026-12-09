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
 * A course reset through its own page's form (course/reset_form.php):
 * every option it offers — dates, what to delete, which roles to unenrol,
 * and each activity type's own options (*_reset_course_form_definition) —
 * validated by the form and run with reset_course_userdata(), as
 * course/reset.php.
 *
 * The form starts with nothing selected, as the page does; "Select default"
 * (load_defaults) is the usedefaults option. Nothing is reset that the
 * caller did not name or ask for through the defaults.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reset_form extends settings_form {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var bool Start from Moodle's default selection. */
    private bool $usedefaults;

    /** @var bool Queue the reset as a job instead of running it. */
    private bool $async = false;

    /** @var \stdClass|null What the form returned. */
    private ?\stdClass $fromform = null;

    /** @var array What reset_course_userdata() reported. */
    private array $status = [];

    /** @var int The job, when queued. */
    private int $jobid = 0;

    /**
     * The reset form of a course.
     *
     * @param \stdClass $course
     * @param bool $usedefaults Start from "Select default".
     */
    public function __construct(\stdClass $course, bool $usedefaults = false) {
        $this->course = $course;
        $this->usedefaults = $usedefaults;
    }

    /**
     * Queue the reset as a job (get_job) instead of running it.
     *
     * @param bool $async
     */
    public function set_async(bool $async): void {
        $this->async = $async;
    }

    /**
     * Runs a reset with the data its form returned (the job's side).
     *
     * @param \stdClass $data
     * @return array[] component, item, error
     */
    public static function run(\stdClass $data): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $course = get_course($data->id);
        $data->reset_start_date_old = $course->startdate;
        $data->reset_end_date_old = $course->enddate;
        raise_memory_limit(MEMORY_EXTRA);
        \core_php_time_limit::raise();
        $transaction = $DB->start_delegated_transaction();
        $status = reset_course_userdata($data);
        $transaction->allow_commit();
        $result = [];
        foreach ($status as $item) {
            $result[] = [
                'component' => trim(html_to_text((string) $item['component'], 0, false)),
                'item' => trim(html_to_text((string) $item['item'], 0, false)),
                'error' => $item['error'] === false ? '' : trim(html_to_text((string) $item['error'], 0, false)),
            ];
        }
        return $result;
    }

    /**
     * The reset options the call selected, as the page would run them.
     *
     * @return array[] name, label, value (JSON)
     */
    public function actions(): array {
        $actions = [];
        if ($this->fromform === null) {
            return $actions;
        }
        foreach ($this->describe()['fields'] as $field) {
            $value = $this->fromform->{$field['name']} ?? null;
            if ($value === null || $value === '' || $value === 0 || $value === '0' || $value === []) {
                continue;
            }
            $actions[] = [
                'name' => $field['name'],
                'label' => $field['label'],
                'value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        }
        return $actions;
    }

    /**
     * What the reset reported, one line per thing done.
     *
     * @return array[]
     */
    public function status(): array {
        return $this->status;
    }

    /**
     * The job, when queued.
     *
     * @return int
     */
    public function jobid(): int {
        return $this->jobid;
    }

    /**
     * What the form is about, for messages.
     *
     * @return string
     */
    public function label(): string {
        return 'course reset';
    }

    /**
     * The function that lists the fields.
     *
     * @return string
     */
    protected function lister(): string {
        return 'local_mcpconnector_get_course_reset_form';
    }

    /**
     * The form class.
     *
     * @return string
     */
    protected function formclass(): string {
        global $CFG;
        require_once($CFG->dirroot . '/course/reset_form.php');
        return 'course_reset_form';
    }

    /**
     * Sets up the page as course/reset.php.
     */
    protected function prepare_page(): void {
        $this->set_up_page(new \moodle_url('/course/reset.php', ['id' => $this->course->id]));
    }

    /**
     * The reset form, with Moodle's default selection if asked.
     *
     * @return \moodleform
     */
    protected function make_form(): \moodleform {
        $class = $this->formclass();
        $form = new $class();
        if ($this->usedefaults) {
            $form->load_defaults();
        }
        return $form;
    }

    /**
     * The course record (the form reads $COURSE).
     *
     * @return \stdClass
     */
    protected function course_record(): \stdClass {
        global $DB;
        return $DB->get_record('course', ['id' => $this->course->id], '*', MUST_EXIST);
    }

    /**
     * Keeps what the form returned, and refuses a reset that does nothing.
     *
     * @param \stdClass $fromform
     */
    protected function validated(\stdClass $fromform): void {
        $this->fromform = $fromform;
        if (!$this->actions()) {
            reject::because('error_resetnothing');
        }
    }

    /**
     * Runs the reset as course/reset.php, or queues it.
     *
     * @param \stdClass $fromform
     * @param \moodleform $form
     */
    protected function save(\stdClass $fromform, \moodleform $form): void {
        $data = clone $fromform;
        unset($data->submitbutton, $data->selectdefault, $data->deselectall);
        if ($this->async) {
            $this->jobid = jobs::queue('reset', ['courseid' => (int) $this->course->id, 'data' => (array) $data]);
            return;
        }
        $this->status = self::run($data);
    }

    /**
     * A reset is not read back: its form has no current values.
     *
     * @return settings_form|null
     */
    protected function saved(): ?settings_form {
        return null;
    }

    /**
     * The course id.
     *
     * @return array<string,int>
     */
    protected function ids(): array {
        return ['courseid' => (int) $this->course->id];
    }
}
