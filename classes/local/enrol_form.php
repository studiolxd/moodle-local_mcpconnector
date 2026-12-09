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
 * An enrolment method of a course (an enrol instance), read and written
 * through its own edit form, as enrol/editinstance.php: the plugin builds
 * the form (edit_instance_form), validates it (edit_instance_validation) and
 * saves it (add_instance / update_instance).
 *
 * Only plugins with the standard editing page (use_standard_editing_ui):
 * manual, self, guest, cohort, meta, fee, paypal, lti… Plugins configured
 * elsewhere (database, flat file, LDAP, category) have no such page.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class enrol_form extends settings_form {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \enrol_plugin The plugin. */
    private \enrol_plugin $plugin;

    /** @var \stdClass The instance (id null for a new one). */
    private \stdClass $instance;

    /** @var int|null Instance id once saved. */
    private ?int $savedid = null;

    /**
     * Private: use for_instance() or for_new().
     *
     * @param \stdClass $course
     * @param \enrol_plugin $plugin
     * @param \stdClass $instance
     */
    private function __construct(\stdClass $course, \enrol_plugin $plugin, \stdClass $instance) {
        $this->course = $course;
        $this->plugin = $plugin;
        $this->instance = $instance;
    }

    /**
     * The plugin of a method, enabled and with the standard editing page.
     *
     * @param string $enrol Plugin name (manual, self…).
     * @return \enrol_plugin
     */
    public static function plugin(string $enrol): \enrol_plugin {
        $plugin = enrol_get_plugin($enrol);
        if (!$plugin || !enrol_is_enabled($enrol)) {
            reject::because('error_enrolplugin', (object) [
                'name' => $enrol,
                'valid' => implode(', ', array_keys(enrol_get_plugins(true))),
            ]);
        }
        if (!$plugin->use_standard_editing_ui()) {
            reject::because('error_enrolnoform', $enrol);
        }
        return $plugin;
    }

    /**
     * The form of an existing method, with its current values.
     *
     * @param int $instanceid
     * @return self
     */
    public static function for_instance(int $instanceid): self {
        global $DB;
        $instance = $DB->get_record('enrol', ['id' => $instanceid]);
        if (!$instance) {
            reject::because('error_enrolinstance', $instanceid);
        }
        return new self(get_course($instance->courseid), self::plugin($instance->enrol), $instance);
    }

    /**
     * The form of a new method, with the plugin's defaults, as the "Add
     * method" menu (refused when the plugin offers no new instance there,
     * e.g. a second guest access).
     *
     * @param \stdClass $course
     * @param string $enrol
     * @return self
     */
    public static function for_new(\stdClass $course, string $enrol): self {
        $plugin = self::plugin($enrol);
        if (!$plugin->can_add_instance($course->id)) {
            reject::because('error_enrolcannotadd', $enrol);
        }
        $instance = (object) $plugin->get_instance_defaults();
        $instance->id = null;
        $instance->courseid = $course->id;
        // As enrol/editinstance.php: new methods start enabled.
        $instance->status = ENROL_INSTANCE_ENABLED;
        $instance->enrol = $enrol;
        return new self($course, $plugin, $instance);
    }

    /**
     * The instance.
     *
     * @return \stdClass
     */
    public function instance(): \stdClass {
        return $this->instance;
    }

    /**
     * What the form is about, for messages.
     *
     * @return string
     */
    public function label(): string {
        return 'enrol_' . $this->instance->enrol;
    }

    /**
     * The function that lists the fields.
     *
     * @return string
     */
    protected function lister(): string {
        return 'local_mcpconnector_get_enrol_instance_form';
    }

    /**
     * The form class.
     *
     * @return string
     */
    protected function formclass(): string {
        global $CFG;
        require_once($CFG->dirroot . '/enrol/editinstance_form.php');
        return 'enrol_instance_edit_form';
    }

    /**
     * Sets up the page as enrol/editinstance.php.
     */
    protected function prepare_page(): void {
        $this->set_up_page(new \moodle_url('/enrol/editinstance.php', [
            'courseid' => $this->course->id,
            'id' => (int) $this->instance->id,
            'type' => $this->instance->enrol,
        ]));
    }

    /**
     * The method's form, as enrol/editinstance.php builds it.
     *
     * @return \moodleform
     */
    protected function make_form(): \moodleform {
        $class = $this->formclass();
        $context = \context_course::instance($this->course->id);
        $return = new \moodle_url('/enrol/instances.php', ['id' => $this->course->id]);
        return new $class(null, [clone $this->instance, $this->plugin, $context, $this->instance->enrol, $return]);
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
     * Saves as enrol/editinstance.php.
     *
     * @param \stdClass $fromform
     * @param \moodleform $form
     */
    protected function save(\stdClass $fromform, \moodleform $form): void {
        if ($this->instance->id) {
            $reset = isset($fromform->status) && (int) $this->instance->status !== (int) $fromform->status;
            $this->plugin->update_instance($this->instance, $fromform);
            if ($reset) {
                \context_course::instance($this->course->id)->mark_dirty();
            }
            $this->savedid = (int) $this->instance->id;
            return;
        }
        $id = $this->plugin->add_instance($this->course_record(), (array) $fromform);
        if (!$id) {
            reject::because('error_enrolcannotadd', $this->instance->enrol);
        }
        $this->savedid = (int) $id;
    }

    /**
     * The form of the method just saved.
     *
     * @return settings_form|null
     */
    protected function saved(): ?settings_form {
        return self::for_instance($this->savedid);
    }

    /**
     * The instance id (0 for a new one not saved).
     *
     * @return array<string,int>
     */
    protected function ids(): array {
        return ['instanceid' => $this->savedid ?? (int) $this->instance->id];
    }
}
