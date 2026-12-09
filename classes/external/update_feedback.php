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

namespace local_mcpconnector\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_mcpconnector\local\activity_settings;
use local_mcpconnector\local\module_form;

/**
 * Change the settings of a feedback activity (mod_feedback).
 *
 * The update counterpart of create_feedback: the same readable parameters
 * plus any field of the feedback settings form in settings, saved through
 * the form and its validation. Only what is given changes.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_feedback extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the feedback', VALUE_REQUIRED),
            'name' => new external_value(PARAM_TEXT, 'New name (omit to keep)', VALUE_DEFAULT, null),
            'intro' => new external_value(PARAM_RAW, 'New description, HTML (omit to keep)', VALUE_DEFAULT, null),
            'visible' => new external_value(PARAM_INT, 'Visibility: 1 visible, 0 hidden (omit to keep)', VALUE_DEFAULT, null),
        ] + create_feedback::feedback_parameters() + [
            'settings' => module_form::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the feedback\'s own settings form'),
        ]);
    }

    /**
     * Update the feedback.
     *
     * @param int $cmid
     * @param string|null $name
     * @param string|null $intro
     * @param int|null $visible
     * @param bool|null $anonymous
     * @param bool|null $multiplesubmit
     * @param bool|null $autonumbering
     * @param string|null $pageaftersubmit
     * @param bool|null $emailnotification
     * @param bool|null $publishstats
     * @param int|null $timeopen
     * @param int|null $timeclose
     * @param bool|null $completionsubmit
     * @param string|null $settings
     * @param bool $validateonly
     * @return array
     */
    public static function execute(
        int $cmid,
        ?string $name = null,
        ?string $intro = null,
        ?int $visible = null,
        ?bool $anonymous = null,
        ?bool $multiplesubmit = null,
        ?bool $autonumbering = null,
        ?string $pageaftersubmit = null,
        ?bool $emailnotification = null,
        ?bool $publishstats = null,
        ?int $timeopen = null,
        ?int $timeclose = null,
        ?bool $completionsubmit = null,
        ?string $settings = null,
        bool $validateonly = false
    ): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'name' => $name,
            'intro' => $intro,
            'visible' => $visible,
            'anonymous' => $anonymous,
            'multiple_submit' => $multiplesubmit,
            'autonumbering' => $autonumbering,
            'page_after_submit' => $pageaftersubmit,
            'email_notification' => $emailnotification,
            'publish_stats' => $publishstats,
            'timeopen' => $timeopen,
            'timeclose' => $timeclose,
            'completionsubmit' => $completionsubmit,
            'settings' => $settings,
            'validate_only' => $validateonly,
        ]);

        $cm = activity_settings::cm($params['cmid'], 'feedback');
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));

        $named = [
            'name' => $params['name'],
            'intro' => $params['intro'],
            'visible' => $params['visible'],
        ] + create_feedback::feedback_settings($params);
        $result = activity_settings::update($cm, $course, $named, $params['settings'], $params['validate_only']);

        return [
            'success' => true,
            'cmid' => (int) $cm->id,
            'changes' => $result['changes'],
            'warnings' => $result['warnings'],
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Saved (with validate_only: would be saved)'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ] + module_form::result_returns());
    }
}
