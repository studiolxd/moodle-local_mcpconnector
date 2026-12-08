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

use local_mcpconnector\external\create_module;

/**
 * Create or update one module type through its settings form, for the readable shortcuts.
 *
 * create_feedback, update_feedback, create_coursecertificate... only turn
 * their named parameters into form settings; this does the rest the same
 * way for all of them: the permission checks of the settings page, the
 * settings JSON on top (it wins), validation by the module's own form, the
 * save, and an optional extra step in the same transaction for what the
 * form does not hold (it runs only when the form saved).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_settings {
    /** Placeholder for "set to null" among the named parameters, where null means "not given". */
    public const OFF = "\0off";

    /**
     * Creates the activity.
     *
     * @param \stdClass $course
     * @param string $modname
     * @param int $sectionnum
     * @param array $named Settings from named parameters: null = not given, self::OFF = null (a date off).
     * @param string|null $json The settings parameter.
     * @param bool $validateonly
     * @param callable|null $after fn(int $cmid, int $instanceid): array of extra changes, run after saving.
     * @return array{cmid: int, instanceid: int, changes: array, warnings: array}
     */
    public static function create(
        \stdClass $course,
        string $modname,
        int $sectionnum,
        array $named,
        ?string $json,
        bool $validateonly,
        ?callable $after = null
    ): array {
        create_module::require_can_add($course, $modname, $sectionnum);
        $form = module_form::for_new($course, $modname, $sectionnum);
        return self::save($form, $named, $json, $validateonly, $after);
    }

    /**
     * Updates the activity.
     *
     * @param \stdClass $cm Course module (checked to be of the module type).
     * @param \stdClass $course
     * @param array $named Settings from named parameters: null = not given, self::OFF = null (a date off).
     * @param string|null $json The settings parameter.
     * @param bool $validateonly
     * @param callable|null $after fn(int $cmid, int $instanceid): array of extra changes, run after saving.
     * @return array{cmid: int, instanceid: int, changes: array, warnings: array}
     */
    public static function update(
        \stdClass $cm,
        \stdClass $course,
        array $named,
        ?string $json,
        bool $validateonly,
        ?callable $after = null
    ): array {
        require_capability('moodle/course:manageactivities', \context_module::instance($cm->id));
        $form = module_form::for_cm($cm, $course);
        return self::save($form, $named, $json, $validateonly, $after);
    }

    /**
     * The course module of an activity of the given type, or a clear error.
     *
     * @param int $cmid
     * @param string $modname
     * @return \stdClass
     */
    public static function cm(int $cmid, string $modname): \stdClass {
        $cm = get_coursemodule_from_id($modname, $cmid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            reject::because('error_notmodtype', (object) ['cmid' => $cmid, 'modname' => $modname]);
        }
        return $cm;
    }

    /**
     * Applies and saves.
     *
     * @param module_form $form
     * @param array $named
     * @param string|null $json
     * @param bool $validateonly
     * @param callable|null $after
     * @return array
     */
    private static function save(module_form $form, array $named, ?string $json, bool $validateonly, ?callable $after): array {
        global $DB;

        $settings = module_form::decode_settings($json) + self::finish($named);
        if ($validateonly || $after === null) {
            return $form->apply($settings, $validateonly);
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            $result = $form->apply($settings);
            $result['changes'] = array_merge($result['changes'], $after($result['cmid'], $result['instanceid']));
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        return $result;
    }

    /**
     * A date parameter as a setting: 0 switches the date off.
     *
     * @param int|null $timestamp
     * @return int|string|null self::OFF = switch off, null = not given.
     */
    public static function date(?int $timestamp) {
        if ($timestamp === null) {
            return null;
        }
        return $timestamp === 0 ? self::OFF : $timestamp;
    }

    /**
     * Drops the parameters not given (null) and turns the OFF placeholders into nulls.
     *
     * @param array $named
     * @return array
     */
    private static function finish(array $named): array {
        $named = array_filter($named, fn($value) => $value !== null);
        return array_map(fn($value) => $value === self::OFF ? null : $value, $named);
    }
}
