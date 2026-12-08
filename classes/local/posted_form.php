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
 * Submits one of Moodle's own forms server side, as the browser would post
 * it, so the form's own get_data() encodes and validates the values (the
 * feedback items' editing forms, the lesson pages' forms…).
 *
 * The request is swapped only while the callable runs: moodleform reads
 * $_POST when it is built.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class posted_form {
    /**
     * Runs $fn with $post as the request body of the form class $formclass.
     *
     * @param string $formclass The moodleform subclass the post is for.
     * @param array $post Field values (nested arrays for groups and editors).
     * @param callable $fn Builds the form and uses it; its result is returned.
     * @return mixed
     */
    public static function with(string $formclass, array $post, callable $fn) {
        $post += [
            '_qf__' . preg_replace('/[^a-z0-9_]/i', '_', $formclass) => 1,
            'sesskey' => sesskey(),
        ];
        [$savedpost, $savedrequest, $savedfiles] = [$_POST, $_REQUEST, $_FILES];
        [$_POST, $_REQUEST, $_FILES] = [$post, $post, []];
        try {
            return $fn();
        } finally {
            [$_POST, $_REQUEST, $_FILES] = [$savedpost, $savedrequest, $savedfiles];
        }
    }

    /**
     * The validation errors of a submitted form that get_data() refused, as
     * "field: message" strings.
     *
     * @param \moodleform $form
     * @return string[]
     */
    public static function errors(\moodleform $form): array {
        $qf = self::quickform($form);
        $errors = [];
        foreach ($qf->_errors as $element => $message) {
            $errors[] = $element . ': ' . trim(html_to_text((string) $message, 0, false));
        }
        return $errors ?: ['the form did not accept the values'];
    }

    /**
     * The posted values the form's own selects do not offer (Moodle drops
     * them silently): "field: value (offered: a, b)" strings.
     *
     * @param \moodleform $form
     * @param array $post
     * @return string[]
     */
    public static function unoffered(\moodleform $form, array $post): array {
        $qf = self::quickform($form);
        $problems = [];
        $flat = [];
        foreach ($post as $name => $value) {
            if (!is_array($value)) {
                $flat[$name] = $value;
                continue;
            }
            foreach ($value as $key => $inner) {
                if (!is_array($inner)) {
                    $flat[$name . '[' . $key . ']'] = $inner;
                }
            }
        }
        foreach ($flat as $name => $value) {
            if (!$qf->elementExists($name)) {
                continue;
            }
            $element = $qf->getElement($name);
            if (!$element instanceof \MoodleQuickForm_select) {
                continue;
            }
            $offered = array_map(fn($o) => (string) $o['attr']['value'], $element->_options);
            if (!in_array((string) $value, $offered, true)) {
                $problems[] = $name . ': ' . $value . ' (offered: ' . implode(', ', $offered) . ')';
            }
        }
        return $problems;
    }

    /**
     * The QuickForm behind a moodleform.
     *
     * @param \moodleform $form
     * @return \MoodleQuickForm
     */
    private static function quickform(\moodleform $form): \MoodleQuickForm {
        return \Closure::bind(function () {
            return $this->_form;
        }, $form, \moodleform::class)();
    }

    /**
     * A draft area holding an HTML text's editor value, for an editor
     * element: ['text' => …, 'format' => FORMAT_HTML, 'itemid' => draft].
     *
     * @param string $html
     * @return array
     */
    public static function editor(string $html): array {
        return ['text' => $html, 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()];
    }
}
