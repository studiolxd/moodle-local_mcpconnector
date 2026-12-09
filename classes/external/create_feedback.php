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
 * Create a feedback activity (mod_feedback) with its settings.
 *
 * Core has no webservice that creates or configures a feedback. This builds
 * it through its own settings form (site defaults, the module's own
 * validation), with readable parameters for the settings people change;
 * any other field goes in settings. Questions are added separately.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class create_feedback extends external_api {
    /**
     * The feedback parameters shared with update_feedback.
     *
     * @return array<string,external_value>
     */
    public static function feedback_parameters(): array {
        return [
            'anonymous' => new external_value(
                PARAM_BOOL,
                'true = responses are anonymous; false = user names are recorded and shown with the responses',
                VALUE_DEFAULT,
                null
            ),
            'multiple_submit' => new external_value(
                PARAM_BOOL,
                'Allow a user to submit more than once (only for anonymous feedback outside a course, or any '
                . 'non-anonymous one)',
                VALUE_DEFAULT,
                null
            ),
            'autonumbering' => new external_value(PARAM_BOOL, 'Number the questions automatically', VALUE_DEFAULT, null),
            'page_after_submit' => new external_value(
                PARAM_RAW,
                'Completion page: HTML shown after submitting ("" = the default message)',
                VALUE_DEFAULT,
                null
            ),
            'email_notification' => new external_value(
                PARAM_BOOL,
                'Email the teachers (who can view the responses) when a response is submitted',
                VALUE_DEFAULT,
                null
            ),
            'publish_stats' => new external_value(
                PARAM_BOOL,
                'Show the analysis (response statistics) to users who have submitted',
                VALUE_DEFAULT,
                null
            ),
            'timeopen' => new external_value(PARAM_INT, 'Open from, unix timestamp (0 = no open date)', VALUE_DEFAULT, null),
            'timeclose' => new external_value(PARAM_INT, 'Close at, unix timestamp (0 = no close date)', VALUE_DEFAULT, null),
            'completionsubmit' => new external_value(
                PARAM_BOOL,
                'Activity completion: true = completed when the user submits the feedback (switches completion to '
                . 'automatic); false = not a condition',
                VALUE_DEFAULT,
                null
            ),
        ];
    }

    /**
     * The feedback parameters as form settings.
     *
     * @param array $params Validated parameters.
     * @return array
     */
    public static function feedback_settings(array $params): array {
        $yesno = fn($value) => $value === null ? null : (int) $value;
        $settings = [
            // FEEDBACK_ANONYMOUS_YES = 1, FEEDBACK_ANONYMOUS_NO = 2.
            'anonymous' => $params['anonymous'] === null ? null : ($params['anonymous'] ? 1 : 2),
            'multiple_submit' => $yesno($params['multiple_submit']),
            'autonumbering' => $yesno($params['autonumbering']),
            'page_after_submit_editor' => $params['page_after_submit'],
            'email_notification' => $yesno($params['email_notification']),
            'publish_stats' => $yesno($params['publish_stats']),
            'timeopen' => activity_settings::date($params['timeopen']),
            'timeclose' => activity_settings::date($params['timeclose']),
            'completionsubmit' => $yesno($params['completionsubmit']),
        ];
        if ($params['completionsubmit']) {
            $settings['completion'] = COMPLETION_TRACKING_AUTOMATIC;
        }
        return $settings;
    }

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_REQUIRED),
            'sectionnum' => new external_value(PARAM_INT, 'Section NUMBER (0 = General)', VALUE_REQUIRED),
            'name' => new external_value(PARAM_TEXT, 'Feedback name', VALUE_REQUIRED),
            'intro' => new external_value(PARAM_RAW, 'Description (HTML)', VALUE_DEFAULT, ''),
            'visible' => new external_value(PARAM_INT, 'Visibility: 1 visible, 0 hidden', VALUE_DEFAULT, 1),
        ] + self::feedback_parameters() + [
            'settings' => module_form::settings_parameter(),
            'validate_only' => module_form::validate_only_parameter('the feedback\'s own settings form'),
        ]);
    }

    /**
     * Create the feedback.
     *
     * @param int $courseid
     * @param int $sectionnum
     * @param string $name
     * @param string $intro
     * @param int $visible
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
        int $courseid,
        int $sectionnum,
        string $name,
        string $intro = '',
        int $visible = 1,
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
            'courseid' => $courseid,
            'sectionnum' => $sectionnum,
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

        $course = $DB->get_record('course', ['id' => $params['courseid']], '*', MUST_EXIST);
        self::validate_context(\context_course::instance($course->id));

        $named = [
            'name' => $params['name'],
            'intro' => $params['intro'] === '' ? null : $params['intro'],
            'visible' => $params['visible'],
        ] + self::feedback_settings($params);
        return activity_settings::create(
            $course,
            'feedback',
            $params['sectionnum'],
            $named,
            $params['settings'],
            $params['validate_only']
        );
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'New course module id (0 with validate_only)'),
            'instanceid' => new external_value(PARAM_INT, 'New feedback instance id (0 with validate_only)'),
        ] + module_form::result_returns());
    }
}
