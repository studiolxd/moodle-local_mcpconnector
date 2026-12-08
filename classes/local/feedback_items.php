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

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Questions ("items") of a Feedback activity: readable item definitions
 * saved through each item type's own editing form, and copies between
 * activities.
 *
 * The stored format of an item ("presentation": r>>>>>a|b|c, 1####x|2####y,
 * 30|255…) is private to mod_feedback; each type's form builds it in its
 * get_data(). So every item is posted to its own form, as the "Add question"
 * page does, and saved by the type's save_item().
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class feedback_items {
    /** Readable item types (mod_feedback's names). */
    public const TYPES = ['multichoice', 'multichoicerated', 'numeric', 'textfield', 'textarea', 'label', 'info', 'pagebreak'];

    /** Choice variants and their stored letter. */
    private const VARIANTS = ['radio' => 'r', 'checkbox' => 'c', 'dropdown' => 'd'];

    /** What an "info" item shows. */
    private const INFOTYPES = ['responsetime' => 1, 'course' => 2, 'category' => 3];

    /**
     * The structure of one item definition.
     *
     * @return external_single_structure
     */
    public static function item_structure(): external_single_structure {
        return new external_single_structure([
            'type' => new external_value(PARAM_ALPHA, 'multichoice, multichoicerated, numeric, textfield, textarea, '
                . 'label (a block of HTML), info (shows response time, course or category) or pagebreak'),
            'name' => new external_value(PARAM_RAW, 'Question text (not for label and pagebreak)', VALUE_DEFAULT, ''),
            'label' => new external_value(
                PARAM_TEXT,
                'Short label: shown in the analysis and used by dependson',
                VALUE_DEFAULT,
                ''
            ),
            'required' => new external_value(PARAM_INT, '1 = an answer is required', VALUE_DEFAULT, 0),
            'variant' => new external_value(
                PARAM_ALPHA,
                'multichoice: radio, checkbox or dropdown; multichoicerated: radio or dropdown',
                VALUE_DEFAULT,
                'radio'
            ),
            'options' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Option text'),
                'multichoice and multichoicerated: the options, in order',
                VALUE_DEFAULT,
                []
            ),
            'values' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Value'),
                'multichoicerated: the value of each option (default 1, 2, 3…)',
                VALUE_DEFAULT,
                []
            ),
            'horizontal' => new external_value(PARAM_INT, 'Choices side by side: 1, or 0 (default)', VALUE_DEFAULT, 0),
            'hidenotselected' => new external_value(
                PARAM_INT,
                'radio: hide the "Not selected" option: 1 (default) or 0',
                VALUE_DEFAULT,
                1
            ),
            'ignoreempty' => new external_value(
                PARAM_INT,
                'Choices: leave empty answers out of the analysis: 1, or 0 (default)',
                VALUE_DEFAULT,
                0
            ),
            'min' => new external_value(PARAM_RAW, 'numeric: lowest accepted number; empty = no limit', VALUE_DEFAULT, ''),
            'max' => new external_value(PARAM_RAW, 'numeric: highest accepted number; empty = no limit', VALUE_DEFAULT, ''),
            'size' => new external_value(
                PARAM_INT,
                'textfield: box width in characters (5–255, default 30); textarea: width (5–80, default 30)',
                VALUE_DEFAULT,
                0
            ),
            'maxlength' => new external_value(PARAM_INT, 'textfield: maximum characters (default 255)', VALUE_DEFAULT, 0),
            'rows' => new external_value(PARAM_INT, 'textarea: height in rows (5–40, default 5)', VALUE_DEFAULT, 0),
            'content' => new external_value(PARAM_RAW, 'label: the HTML shown', VALUE_DEFAULT, ''),
            'infotype' => new external_value(
                PARAM_ALPHA,
                'info: responsetime, course (default) or category',
                VALUE_DEFAULT,
                'course'
            ),
            'dependson' => new external_value(
                PARAM_RAW,
                'Show this item only when another one was answered with dependvalue: that item\'s label (an existing item '
                    . 'or one earlier in this call) or id. Only works across a page break, as in Moodle',
                VALUE_DEFAULT,
                ''
            ),
            'dependvalue' => new external_value(PARAM_RAW, 'The answer that shows this item (the option text)', VALUE_DEFAULT, ''),
            'position' => new external_value(PARAM_INT, '1-based position; 0 (default) = at the end', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Adds items, in order. The caller runs it in a transaction.
     *
     * @param \cm_info $cm
     * @param \stdClass $feedback
     * @param array $specs Item definitions (item_structure()).
     * @return array[] [id, position, type] of each item.
     */
    public static function add(\cm_info $cm, \stdClass $feedback, array $specs): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/feedback/lib.php');

        $added = [];
        foreach (array_values($specs) as $i => $spec) {
            $type = (string) $spec['type'];
            if (!in_array($type, self::TYPES, true)) {
                self::fail($i, 'type must be one of ' . implode(', ', self::TYPES));
            }
            $count = $DB->count_records('feedback_item', ['feedback' => $feedback->id]);
            $position = (int) ($spec['position'] ?? 0);
            if ($position < 0 || $position > $count + 1) {
                self::fail($i, 'position must be between 1 and ' . ($count + 1) . ' (0 = at the end)');
            }
            $position = $position ?: $count + 1;

            if ($type === 'pagebreak') {
                if (!feedback_create_pagebreak($feedback->id)) {
                    self::fail($i, get_string('cannotcreatepagebreak', 'feedback'));
                }
                $item = $DB->get_record_sql(
                    "SELECT * FROM {feedback_item} WHERE feedback = ? AND typ = 'pagebreak' ORDER BY id DESC",
                    [$feedback->id],
                    IGNORE_MULTIPLE
                );
            } else {
                $item = self::save_through_form($cm, $feedback, $type, self::post($i, $cm, $feedback, $spec), $i);
            }
            if ((int) $item->position !== $position) {
                feedback_move_item($item, $position);
            }
            $added[] = ['id' => (int) $item->id, 'type' => $type];
        }
        $positions = $DB->get_records_menu('feedback_item', ['feedback' => $feedback->id], '', 'id, position');
        foreach ($added as &$item) {
            $item['position'] = (int) $positions[$item['id']];
        }
        return $added;
    }

    /**
     * The form post for one item.
     *
     * @param int $i Index in the call, for errors.
     * @param \cm_info $cm
     * @param \stdClass $feedback
     * @param array $spec
     * @return array
     */
    private static function post(int $i, \cm_info $cm, \stdClass $feedback, array $spec): array {
        global $DB;
        $type = $spec['type'];
        $post = [
            'cmid' => $cm->id,
            'id' => '',
            'feedback' => $feedback->id,
            'template' => 0,
            'typ' => $type,
            'hasvalue' => 0,
            'options' => '',
            'clone_item' => 0,
            'save_item' => 1,
            'required' => (int) !empty($spec['required']),
            'name' => (string) ($spec['name'] ?? ''),
            'label' => (string) ($spec['label'] ?? ''),
            'position' => $DB->count_records('feedback_item', ['feedback' => $feedback->id]) + 1,
            'dependitem' => 0,
            'dependvalue' => '',
        ];

        if (($spec['dependson'] ?? '') !== '') {
            $candidates = feedback_get_depend_candidates_for_item($feedback, (object) ['id' => null]);
            unset($candidates[0]);
            $ref = (string) $spec['dependson'];
            $id = isset($candidates[(int) $ref]) && ctype_digit($ref) ? (int) $ref : array_search($ref, $candidates, true);
            if (!$id) {
                self::fail($i, 'dependson "' . $ref . '" is not the label or id of an item with answers; candidates: '
                    . ($candidates ? implode(', ', $candidates) : 'none (give the questions a label)'));
            }
            $post['dependitem'] = (int) $id;
            $post['dependvalue'] = (string) ($spec['dependvalue'] ?? '');
        }

        switch ($type) {
            case 'multichoice':
            case 'multichoicerated':
                $variants = $type === 'multichoice' ? self::VARIANTS : ['radio' => 'r', 'dropdown' => 'd'];
                $variant = (string) ($spec['variant'] ?? 'radio');
                if (!isset($variants[$variant])) {
                    self::fail($i, 'variant must be ' . implode(' or ', array_keys($variants)));
                }
                $options = array_values(array_map(
                    fn($o) => trim(str_replace(["\r", "\n", '|'], ' ', (string) $o)),
                    $spec['options'] ?? []
                ));
                if (!$options || in_array('', $options, true)) {
                    self::fail($i, 'options must list the (non-empty) option texts');
                }
                if ($type === 'multichoicerated') {
                    $values = array_values($spec['values'] ?? []) ?: range(1, count($options));
                    if (count($values) !== count($options)) {
                        self::fail($i, 'values must have one number per option');
                    }
                    $options = array_map(fn($v, $o) => (int) $v . '/' . $o, $values, $options);
                }
                $post += [
                    'subtype' => $variants[$variant],
                    'horizontal' => (int) !empty($spec['horizontal']),
                    'hidenoselect' => (int) ($spec['hidenotselected'] ?? 1) ? 1 : 0,
                    'ignoreempty' => (int) !empty($spec['ignoreempty']),
                    'values' => implode("\n", $options),
                ];
                break;
            case 'numeric':
                foreach (['min' => 'rangefrom', 'max' => 'rangeto'] as $name => $field) {
                    $value = trim((string) ($spec[$name] ?? ''));
                    if ($value !== '' && !is_numeric($value)) {
                        self::fail($i, $name . ' must be a number or empty');
                    }
                    $post[$field] = $value;
                }
                break;
            case 'textfield':
                $post['itemsize'] = self::between($i, 'size', (int) ($spec['size'] ?? 0) ?: 30, 5, 255);
                $post['itemmaxlength'] = self::between($i, 'maxlength', (int) ($spec['maxlength'] ?? 0) ?: 255, 1, 255);
                break;
            case 'textarea':
                $post['itemwidth'] = self::between($i, 'size', (int) ($spec['size'] ?? 0) ?: 30, 5, 80);
                $post['itemheight'] = self::between($i, 'rows', (int) ($spec['rows'] ?? 0) ?: 5, 5, 40);
                break;
            case 'label':
                $post['required'] = 0;
                $post['name'] = 'label';
                $post['label'] = '';
                $post['presentation_editor'] = posted_form::editor((string) ($spec['content'] ?? ''));
                break;
            case 'info':
                $infotype = (string) ($spec['infotype'] ?? 'course');
                if (!isset(self::INFOTYPES[$infotype])) {
                    self::fail($i, 'infotype must be ' . implode(', ', array_keys(self::INFOTYPES)));
                }
                if ($infotype === 'responsetime' && (int) $feedback->anonymous !== FEEDBACK_ANONYMOUS_NO) {
                    self::fail($i, 'infotype responsetime is not offered in an anonymous feedback (Moodle hides it)');
                }
                $post['required'] = 0;
                $post['presentation'] = self::INFOTYPES[$infotype];
                break;
        }
        if (!in_array($type, ['label', 'info'], true) && trim($post['name']) === '') {
            self::fail($i, 'name (the question) is required');
        }
        return $post;
    }

    /**
     * Posts an item to its type's editing form and saves it.
     *
     * @param \cm_info $cm
     * @param \stdClass $feedback
     * @param string $type
     * @param array $post
     * @param int $i
     * @return \stdClass The saved item.
     */
    private static function save_through_form(\cm_info $cm, \stdClass $feedback, string $type, array $post, int $i): \stdClass {
        $itemobj = feedback_get_item_class($type);
        $item = (object) ['id' => null, 'position' => -1, 'typ' => $type, 'options' => ''];
        return posted_form::with('feedback_' . $type . '_form', $post, function () use ($itemobj, $item, $feedback, $cm, $i) {
            $itemobj->build_editform($item, $feedback, $cm->get_course_module_record());
            $form = \Closure::bind(function () {
                return $this->item_form;
            }, $itemobj, \feedback_item_base::class)();
            if (!$form->get_data()) {
                self::fail($i, implode('; ', posted_form::errors($form)));
            }
            if ($unoffered = posted_form::unoffered($form, $_POST)) {
                self::fail($i, 'not offered by the form: ' . implode('; ', $unoffered));
            }
            $saved = $itemobj->save_item();
            if (!$saved) {
                self::fail($i, 'the item was not saved');
            }
            return $saved;
        });
    }

    /**
     * Copies every item of one feedback to another (dependencies and the
     * files of label items included), as core's templates copy them.
     *
     * @param \stdClass $from Source feedback.
     * @param \stdClass $to Target feedback.
     * @param bool $replace Delete the target's items first.
     * @return int Items copied.
     */
    public static function copy(\stdClass $from, \stdClass $to, bool $replace): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/feedback/lib.php');

        $items = $DB->get_records('feedback_item', ['feedback' => $from->id], 'position');
        if (!$items) {
            reject::because('error_feedbacknoitems');
        }
        if ($replace) {
            self::delete_all($to);
        }
        $fromcontext = \context_module::instance(get_coursemodule_from_instance('feedback', $from->id)->id);
        $tocontext = \context_module::instance(get_coursemodule_from_instance('feedback', $to->id)->id);
        $offset = $DB->count_records('feedback_item', ['feedback' => $to->id]);
        $fs = get_file_storage();
        $map = [];
        foreach ($items as $item) {
            $copy = clone($item);
            unset($copy->id);
            $copy->feedback = $to->id;
            $copy->template = 0;
            $copy->position = $item->position + $offset;
            $copy->id = $DB->insert_record('feedback_item', $copy);
            foreach ($fs->get_area_files($fromcontext->id, 'mod_feedback', 'item', $item->id, 'id', false) as $file) {
                $fs->create_file_from_storedfile(['contextid' => $tocontext->id, 'itemid' => $copy->id], $file);
            }
            $map[$item->id] = $copy->id;
        }
        foreach ($items as $item) {
            if ($item->dependitem && isset($map[$item->dependitem])) {
                $DB->set_field('feedback_item', 'dependitem', $map[$item->dependitem], ['id' => $map[$item->id]]);
            }
        }
        feedback_renumber_items($to->id);
        return count($items);
    }

    /**
     * Deletes every item of a feedback, refusing when it has responses:
     * Moodle's "delete old items" also deletes every response, which is not
     * a side effect a copy should have.
     *
     * @param \stdClass $feedback
     */
    public static function delete_all(\stdClass $feedback): void {
        global $DB;
        if ($DB->record_exists('feedback_completed', ['feedback' => $feedback->id])) {
            reject::because('error_feedbackhasresponses');
        }
        foreach ($DB->get_records('feedback_item', ['feedback' => $feedback->id], '', 'id') as $item) {
            feedback_delete_item($item->id, false);
        }
        $DB->delete_records('feedback_completedtmp', ['feedback' => $feedback->id]);
    }

    /**
     * Checks a number is within a range.
     *
     * @param int $i
     * @param string $name
     * @param int $value
     * @param int $min
     * @param int $max
     * @return int
     */
    private static function between(int $i, string $name, int $value, int $min, int $max): int {
        if ($value < $min || $value > $max) {
            self::fail($i, "{$name} must be between {$min} and {$max}");
        }
        return $value;
    }

    /**
     * Rejects one item of the call.
     *
     * @param int $i
     * @param string $reason
     */
    private static function fail(int $i, string $reason): void {
        reject::because('error_feedbackitem', (object) ['index' => $i + 1, 'reason' => $reason]);
    }
}
