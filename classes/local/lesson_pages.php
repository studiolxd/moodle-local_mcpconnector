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
 * Pages of a Lesson: readable page definitions (content pages with their
 * buttons, question pages with their answers, and the structure pages),
 * jumps by keyword or by page.
 *
 * Content and question pages are posted to their type's own editing form
 * (mod/lesson/editpage.php) and saved with lesson_page::create() or
 * update(), so the lesson's own rules apply. The structure pages (end of
 * branch, cluster, end of cluster) have no form: the "Add" links create
 * them directly, and so does this, with the same default jumps.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lesson_pages {
    /** Readable page types => lesson qtype. */
    public const TYPES = [
        'content' => 20,
        'multichoice' => 3,
        'truefalse' => 2,
        'shortanswer' => 1,
        'numerical' => 8,
        'essay' => 10,
        'matching' => 5,
        'endofbranch' => 21,
        'cluster' => 30,
        'endofcluster' => 31,
    ];

    /** Readable jumps => lesson jump constants. */
    public const JUMPS = [
        'this' => 0,
        'next' => -1,
        'previous' => -40,
        'end' => -9,
        'unseeninbranch' => -50,
        'randominbranch' => -60,
        'randombranch' => -70,
        'unseenincluster' => -80,
    ];

    /** @var array Jumps to set once every page of the call exists: [answerid => page reference]. */
    private array $pending = [];

    /** @var array Pages created in this call: [title => id]. */
    private array $created = [];

    /**
     * Constructor.
     *
     * @param \cm_info $cm
     * @param \lesson $lesson
     */
    public function __construct(
        /** @var \cm_info The activity. */
        private \cm_info $cm,
        /** @var \lesson The lesson. */
        private \lesson $lesson
    ) {
    }

    /**
     * The structure of one page definition.
     *
     * @param bool $update For update_lesson_page (no type, everything optional).
     * @return external_single_structure
     */
    public static function page_structure(bool $update = false): external_single_structure {
        $jump = 'Where it goes: next, this, previous, end, unseeninbranch, randominbranch, randombranch, unseenincluster, '
            . 'or a page (its id, or its exact title — also of a page added in the same call)';
        $fields = [
            'title' => new external_value(PARAM_TEXT, 'Page title' . ($update ? ' (empty = keep)' : ''), VALUE_DEFAULT, ''),
            'contents' => new external_value(
                PARAM_RAW,
                'Page contents (HTML); for a question, the question' . ($update ? ' (empty = keep)' : ''),
                VALUE_DEFAULT,
                ''
            ),
            'answers' => new external_multiple_structure(new external_single_structure([
                'text' => new external_value(PARAM_RAW, 'content: button text; multichoice: the answer (HTML); '
                    . 'shortanswer: an accepted answer (* wildcard); numerical: a number or a range min:max; truefalse and '
                    . 'matching: the message shown (first = correct, second = wrong)', VALUE_DEFAULT, ''),
                'response' => new external_value(PARAM_RAW, 'Feedback shown for it (HTML)', VALUE_DEFAULT, ''),
                'jump' => new external_value(
                    PARAM_RAW,
                    $jump . '. Default: next for the first, this for the rest',
                    VALUE_DEFAULT,
                    ''
                ),
                'score' => new external_value(
                    PARAM_INT,
                    'Score (only with custom scoring); default 1 for the first, 0 for the rest',
                    VALUE_OPTIONAL
                ),
            ]), 'content: its buttons; questions: the answers, the first is the correct one. truefalse and matching: '
                . 'exactly two (correct, wrong)' . ($update ? '; empty = keep the current ones' : ''), VALUE_DEFAULT, []),
            'pairs' => new external_multiple_structure(new external_single_structure([
                'question' => new external_value(PARAM_RAW, 'Item (HTML)'),
                'answer' => new external_value(PARAM_TEXT, 'Its match'),
            ]), 'matching: the pairs' . ($update ? '; empty = keep' : ''), VALUE_DEFAULT, []),
            'otheranswer' => new external_value(
                PARAM_RAW,
                'shortanswer and numerical: feedback for any other answer (HTML); enables "all other answers"',
                VALUE_DEFAULT,
                ''
            ),
            'otheranswerjump' => new external_value(PARAM_RAW, 'Its jump (default next)', VALUE_DEFAULT, ''),
            'multipleanswers' => new external_value(PARAM_INT, 'multichoice: several correct answers to tick', VALUE_DEFAULT, 0),
            'casesensitive' => new external_value(PARAM_INT, 'shortanswer: case sensitive', VALUE_DEFAULT, 0),
            'horizontal' => new external_value(PARAM_INT, 'content: buttons side by side', VALUE_DEFAULT, 0),
            'showinmenu' => new external_value(PARAM_INT, 'content: show in the left menu', VALUE_DEFAULT, 1),
            'jump' => new external_value(PARAM_RAW, 'essay and structure pages: ' . $jump, VALUE_DEFAULT, ''),
            'score' => new external_value(PARAM_INT, 'essay: score (only with custom scoring)', VALUE_DEFAULT, 1),
        ];
        if (!$update) {
            $fields = ['type' => new external_value(
                PARAM_ALPHA,
                'content, multichoice, truefalse, shortanswer, numerical, essay, matching, endofbranch, cluster or endofcluster'
            )] + $fields;
        }
        return new external_single_structure($fields);
    }

    /**
     * Adds pages one after the other.
     *
     * @param array $specs
     * @param int $afterpageid Page to add them after; 0 = at the start; -1 = at the end.
     * @return array[] [id, title, type]
     */
    public function add(array $specs, int $afterpageid): array {
        global $DB;
        $after = $afterpageid === -1 ? $this->last_page_id() : $afterpageid;
        if ($after && !$this->page_exists($after)) {
            reject::because('error_lessonpageunknown', $after);
        }
        $added = [];
        foreach (array_values($specs) as $i => $spec) {
            $type = (string) $spec['type'];
            if (!isset(self::TYPES[$type])) {
                self::fail($i, 'type must be one of ' . implode(', ', array_keys(self::TYPES)));
            }
            $id = in_array($type, ['endofbranch', 'cluster', 'endofcluster'], true)
                ? $this->add_structure($i, $type, $spec, $after)
                : $this->save($i, $type, $spec, $after, null);
            $title = (string) $DB->get_field('lesson_pages', 'title', ['id' => $id]);
            $this->created[$title] = $id;
            $added[] = ['id' => $id, 'title' => $title, 'type' => $type];
            $after = $id;
        }
        $this->resolve_pending();
        return $added;
    }

    /**
     * Updates a page: the parts given replace the current ones.
     *
     * @param int $pageid
     * @param array $spec
     * @return array [id, title, type]
     */
    public function update(int $pageid, array $spec): array {
        global $DB;
        $page = \lesson_page::load($pageid, $this->lesson);
        $type = (string) array_search((int) $page->qtype, self::TYPES, true);
        if ($type === '') {
            reject::because('error_lessonpageunknown', $pageid);
        }
        if (in_array($type, ['endofbranch', 'cluster', 'endofcluster'], true)) {
            $record = $DB->get_record('lesson_pages', ['id' => $pageid], '*', MUST_EXIST);
            if ($spec['title'] !== '') {
                $DB->set_field('lesson_pages', 'title', $spec['title'], ['id' => $pageid]);
            }
            if ($spec['jump'] !== '') {
                $answer = $DB->get_record('lesson_answers', ['pageid' => $pageid], 'id', IGNORE_MULTIPLE);
                $DB->set_field('lesson_answers', 'jumpto', $this->jump(0, $spec['jump'], $record->id), ['id' => $answer->id]);
            }
        } else {
            $spec = $this->complete_from_page($page, $type, $spec);
            $this->save(0, $type, $spec, (int) $page->prevpageid, $page);
            $this->resolve_pending();
        }
        $title = (string) $DB->get_field('lesson_pages', 'title', ['id' => $pageid]);
        return ['id' => $pageid, 'title' => $title, 'type' => $type];
    }

    /**
     * Moves a page after another one (0 = to the start), as the lesson's
     * "Move" action.
     *
     * @param int $pageid
     * @param int $afterpageid
     */
    public function move(int $pageid, int $afterpageid): void {
        if (!$this->page_exists($pageid) || ($afterpageid && !$this->page_exists($afterpageid)) || $afterpageid === $pageid) {
            reject::because('error_lessonpageunknown', $afterpageid ?: $pageid);
        }
        $this->lesson->resort_pages($pageid, $afterpageid);
    }

    /**
     * The current values of a page as a spec, for the parts not given.
     *
     * @param \lesson_page $page
     * @param string $type
     * @param array $spec
     * @return array
     */
    private function complete_from_page(\lesson_page $page, string $type, array $spec): array {
        $spec['type'] = $type;
        $spec['title'] = $spec['title'] !== '' ? $spec['title'] : $page->title;
        $spec['contents'] = $spec['contents'] !== '' ? $spec['contents'] : $page->contents;
        $answers = array_values($page->get_answers());
        if ($type === 'matching') {
            $current = $answers;
            if (!$spec['answers']) {
                $spec['answers'] = array_map(fn($a) => [
                    'text' => (string) $a->answer, 'response' => '', 'jump' => (string) $a->jumpto, 'score' => (int) $a->score,
                ], array_slice($current, 0, 2));
            }
            if (!$spec['pairs']) {
                $spec['pairs'] = array_map(fn($a) => [
                    'question' => (string) $a->answer, 'answer' => (string) $a->response,
                ], array_slice($current, 2));
            }
        } else if (!$spec['answers'] && $type !== 'essay') {
            $other = null;
            foreach ($answers as $a) {
                if ($a->answer === LESSON_OTHER_ANSWERS) {
                    $other = $a;
                    continue;
                }
                $spec['answers'][] = [
                    'text' => (string) $a->answer,
                    'response' => (string) $a->response,
                    'jump' => (string) $a->jumpto,
                    'score' => (int) $a->score,
                ];
            }
            if ($other && $spec['otheranswer'] === '') {
                $spec['otheranswer'] = (string) $other->response ?: ' ';
                $spec['otheranswerjump'] = $spec['otheranswerjump'] ?: (string) $other->jumpto;
            }
        }
        if ($type === 'essay' && $spec['jump'] === '' && $answers) {
            $spec['jump'] = (string) $answers[0]->jumpto;
        }
        if ($type === 'content') {
            $spec['horizontal'] = $spec['horizontal'] ?: (int) $page->layout;
        }
        if ($type === 'multichoice' || $type === 'shortanswer') {
            $flag = $type === 'multichoice' ? 'multipleanswers' : 'casesensitive';
            $spec[$flag] = $spec[$flag] ?: (int) $page->qoption;
        }
        return $spec;
    }

    /**
     * Posts a content or question page to its form and saves it.
     *
     * @param int $i Index in the call.
     * @param string $type
     * @param array $spec
     * @param int $after Page it goes after (new pages).
     * @param \lesson_page|null $page The page, when updating.
     * @return int Page id.
     */
    private function save(int $i, string $type, array $spec, int $after, ?\lesson_page $page): int {
        global $CFG, $DB;
        $this->refresh();
        $qtype = self::TYPES[$type];
        $context = \context_module::instance($this->cm->id);
        $maxbytes = (int) get_course($this->cm->course)->maxbytes;
        if (trim((string) $spec['title']) === '') {
            self::fail($i, 'title is required');
        }
        $post = [
            'id' => $this->cm->id,
            'pageid' => $page ? $page->id : $after,
            'qtype' => $qtype,
            'title' => (string) $spec['title'],
            'contents_editor' => posted_form::editor((string) $spec['contents']),
            'submitbutton' => 1,
        ];
        if ($page) {
            $post['edit'] = 1;
        } else if (!$DB->record_exists('lesson_pages', ['lessonid' => $this->lesson->id])) {
            // The first page of an empty lesson: the "Add a content page"
            // link says so, and the form reads it from the request.
            $post['firstpage'] = 1;
        }
        $deferred = $this->answers_post($i, $type, $spec, $post, $page ? (int) $page->id : $after);

        $manager = \lesson_page_type_manager::get($this->lesson);
        $editoroptions = ['noclean' => true, 'maxfiles' => EDITOR_UNLIMITED_FILES, 'maxbytes' => $CFG->maxbytes];
        $customdata = [
            'editoroptions' => $editoroptions,
            // The options depend on the request ("firstpage"), as on the page.
            'jumpto' => posted_form::with(
                '',
                $post,
                fn() => \lesson_page::get_jumptooptions($page ? $page->id : $after, $this->lesson)
            ),
            'lesson' => $this->lesson,
            'edit' => (bool) $page,
            'maxbytes' => $maxbytes,
            'returnto' => null,
        ];
        $formclass = 'lesson_add_page_form_' . ($type === 'content' ? 'branchtable' : $type);
        $data = posted_form::with($formclass, $post, function () use ($manager, $qtype, $customdata, $i, $post) {
            $form = $manager->get_page_form($qtype, $customdata);
            $data = $form->get_data();
            if (!$data) {
                // The form's field names, as the caller wrote them.
                $errors = preg_replace_callback(
                    '/\b(answer|response)_editor\[(\d+)\]/',
                    fn($m) => 'answer ' . ($m[2] + 1) . ' (' . ($m[1] === 'answer' ? 'text' : 'response') . ')',
                    posted_form::errors($form)
                );
                self::fail($i, implode('; ', $errors));
            }
            if ($unoffered = posted_form::unoffered($form, $post)) {
                self::fail($i, 'not offered by the form: ' . implode('; ', $unoffered));
            }
            return $data;
        });

        if ($page) {
            $data->lessonid = $data->id;
            $data->id = $data->pageid;
            unset($data->pageid, $data->edit);
            $page->update($data, $context, $maxbytes);
            $pageid = (int) $page->id;
        } else {
            $pageid = (int) \lesson_page::create($data, $this->lesson, $context, $maxbytes)->id;
        }
        $this->defer($pageid, $deferred);
        return $pageid;
    }

    /**
     * Fills the answer fields of the post; returns the jumps to pages that
     * must be set once the page exists ([answer index => reference]).
     *
     * @param int $i
     * @param string $type
     * @param array $spec
     * @param array $post
     * @param int $pageid The page the jumps are computed for.
     * @return array
     */
    private function answers_post(int $i, string $type, array $spec, array &$post, int $pageid): array {
        $answers = array_values($spec['answers'] ?? []);
        $max = (int) $this->lesson->maxanswers;
        $deferred = [];
        $jumpfor = function (int $index, string $jump, int $default) use ($i, &$deferred, $pageid) {
            if ($jump === '') {
                return $default;
            }
            $value = $this->jump($i, $jump, $pageid, true);
            if (is_string($value)) {
                $deferred[$index] = $value;
                return LESSON_NEXTPAGE;
            }
            return $value;
        };
        $post['jumpto'] = [];
        $post['score'] = [];
        switch ($type) {
            case 'essay':
                $post['jumpto'][0] = $jumpfor(0, (string) $spec['jump'], LESSON_NEXTPAGE);
                $post['score'][0] = (int) ($spec['score'] ?? 1);
                return $deferred;
            case 'truefalse':
            case 'matching':
                if (count($answers) !== 2) {
                    self::fail($i, $type . ' needs exactly two answers: the correct one and the wrong one');
                }
                break;
            default:
                if (!$answers) {
                    self::fail($i, $type === 'content'
                        ? 'a content page needs at least one button (answers)'
                        : 'answers are required');
                }
        }
        $limit = $type === 'matching' ? 2 : $max;
        if (count($answers) > $limit) {
            self::fail($i, 'the lesson allows ' . $max . ' answers per page (setting maxanswers of the lesson)');
        }
        $html = in_array($type, ['multichoice', 'truefalse', 'matching', 'content'], true);
        foreach ($answers as $n => $answer) {
            $text = (string) ($answer['text'] ?? '');
            if (trim(strip_tags($text)) === '' && $type !== 'matching') {
                self::fail($i, 'answer ' . ($n + 1) . ' has no text');
            }
            if ($type === 'numerical' && !preg_match('/^\s*-?[0-9.]+(\s*:\s*-?[0-9.]+)?\s*$/', $text)) {
                self::fail($i, 'answer ' . ($n + 1) . ' must be a number or a range min:max');
            }
            $post['answer_editor'][$n] = $html ? ['text' => $text, 'format' => FORMAT_HTML] : $text;
            if ($type !== 'content' && $type !== 'matching') {
                $post['response_editor'][$n] = ['text' => (string) ($answer['response'] ?? ''), 'format' => FORMAT_HTML];
            }
            $post['jumpto'][$n] = $jumpfor($n, (string) ($answer['jump'] ?? ''), $n === 0 ? LESSON_NEXTPAGE : LESSON_THISPAGE);
            $post['score'][$n] = (int) ($answer['score'] ?? ($n === 0 ? 1 : 0));
        }
        if ($type === 'matching') {
            $pairs = array_values($spec['pairs'] ?? []);
            if (count($pairs) < 2 || count($pairs) > $max) {
                self::fail($i, 'matching needs between 2 and ' . $max . ' pairs');
            }
            foreach ($pairs as $n => $pair) {
                $post['answer_editor'][$n + 2] = ['text' => (string) $pair['question'], 'format' => FORMAT_HTML];
                $post['response_editor'][$n + 2] = (string) $pair['answer'];
            }
        }
        // The browser posts every answer slot of the form, empty or not,
        // and lesson_page::update() counts them.
        $slots = $type === 'matching' ? $max + 2 : $max;
        for ($k = 0; $k < $slots; $k++) {
            if (!isset($post['answer_editor'][$k])) {
                $post['answer_editor'][$k] = $html ? ['text' => '', 'format' => FORMAT_HTML] : '';
            }
            if ($type !== 'content' && !isset($post['response_editor'][$k])) {
                $post['response_editor'][$k] = $type === 'matching' && $k >= 2 ? '' : ['text' => '', 'format' => FORMAT_HTML];
            }
        }
        ksort($post['answer_editor']);
        if (isset($post['response_editor'])) {
            ksort($post['response_editor']);
        }
        if (in_array($type, ['shortanswer', 'numerical'], true) && trim((string) $spec['otheranswer']) !== '') {
            // The form's "All other answers" fields come after every
            // answer slot, at maxanswers + 1.
            $n = $max + 1;
            $post['enableotheranswers'] = 1;
            $post['response_editor'][$n] = ['text' => (string) $spec['otheranswer'], 'format' => FORMAT_HTML];
            $post['jumpto'][$n] = $jumpfor($n, (string) $spec['otheranswerjump'], LESSON_NEXTPAGE);
            $post['score'][$n] = 0;
        }
        if ($type === 'multichoice' && !empty($spec['multipleanswers'])) {
            $post['qoption'] = 1;
        }
        if ($type === 'shortanswer' && !empty($spec['casesensitive'])) {
            $post['qoption'] = 1;
        }
        if ($type === 'content') {
            if (!empty($spec['horizontal'])) {
                $post['layout'] = 1;
            }
            if (!isset($spec['showinmenu']) || !empty($spec['showinmenu'])) {
                $post['display'] = 1;
            }
        }
        return $deferred;
    }

    /**
     * Adds an end of branch, a cluster or an end of cluster after a page,
     * as their "Add" links do.
     *
     * @param int $i
     * @param string $type
     * @param array $spec
     * @param int $after
     * @return int Page id.
     */
    private function add_structure(int $i, string $type, array $spec, int $after): int {
        global $DB;
        $this->refresh();
        $default = LESSON_NEXTPAGE;
        $title = get_string($type, 'lesson');
        if ($type === 'endofbranch') {
            // Back to the nearest content page before it, as Moodle does.
            $branch = $after ? $DB->get_record('lesson_pages', ['id' => $after]) : null;
            while ($branch && (int) $branch->qtype !== (int) LESSON_PAGE_BRANCHTABLE && $branch->prevpageid > 0) {
                $branch = $DB->get_record('lesson_pages', ['id' => $branch->prevpageid]);
            }
            if (!$branch || (int) $branch->qtype !== (int) LESSON_PAGE_BRANCHTABLE) {
                self::fail($i, get_string('nobranchtablefound', 'lesson'));
            }
            $default = (int) $branch->id;
        } else if ($type === 'cluster') {
            $default = LESSON_CLUSTERJUMP;
        }
        $data = (object) [
            'title' => trim((string) $spec['title']) !== '' ? (string) $spec['title'] : $title,
            'contents_editor' => ['text' => (string) ($spec['contents'] ?: $title), 'format' => FORMAT_HTML],
            'qtype' => self::TYPES[$type],
            'pageid' => $after,
            'jumpto' => [$default],
            'score' => [0],
        ];
        $deferred = [];
        if ((string) $spec['jump'] !== '') {
            $value = $this->jump($i, (string) $spec['jump'], $after, true);
            if (is_string($value)) {
                $deferred[0] = $value;
            } else {
                $data->jumpto = [$value];
            }
        }
        $context = \context_module::instance($this->cm->id);
        $pageid = (int) \lesson_page::create($data, $this->lesson, $context, (int) get_course($this->cm->course)->maxbytes)->id;
        $this->defer($pageid, $deferred);
        return $pageid;
    }

    /**
     * A readable jump as the lesson's value. With $defer, a page title not
     * found yet is returned as is, to be resolved once every page of the
     * call exists.
     *
     * @param int $i
     * @param string $jump
     * @param int $pageid
     * @param bool $defer
     * @return int|string
     */
    private function jump(int $i, string $jump, int $pageid, bool $defer = false) {
        global $DB;
        $jump = trim($jump);
        if (isset(self::JUMPS[$jump])) {
            return self::JUMPS[$jump];
        }
        if (preg_match('/^-?\d+$/', $jump)) {
            $value = (int) $jump;
            if ($value <= 0 ? in_array($value, self::JUMPS, true) : $this->page_exists($value)) {
                return $value;
            }
        }
        if (isset($this->created[$jump])) {
            return $this->created[$jump];
        }
        $ids = $DB->get_fieldset_select('lesson_pages', 'id', 'lessonid = ? AND title = ?', [$this->lesson->id, $jump]);
        if (count($ids) === 1) {
            return (int) reset($ids);
        }
        if ($defer && !$ids) {
            return $jump;
        }
        self::fail($i, 'jump "' . $jump . '" is not a keyword (' . implode(', ', array_keys(self::JUMPS))
            . '), a page id or a single page title');
    }

    /**
     * Records the jumps of a page to resolve at the end of the call.
     *
     * @param int $pageid
     * @param array $deferred [answer index => reference]
     */
    private function defer(int $pageid, array $deferred): void {
        global $DB;
        if (!$deferred) {
            return;
        }
        $answers = array_values($DB->get_records('lesson_answers', ['pageid' => $pageid], 'id', 'id'));
        foreach ($deferred as $index => $reference) {
            $this->pending[(int) $answers[$index]->id] = $reference;
        }
    }

    /**
     * Sets the jumps to pages that did not exist when their page was saved.
     */
    private function resolve_pending(): void {
        global $DB;
        foreach ($this->pending as $answerid => $reference) {
            $DB->set_field('lesson_answers', 'jumpto', $this->jump(0, $reference, 0), ['id' => $answerid]);
        }
        $this->pending = [];
    }

    /**
     * A fresh lesson object: it caches its pages, and each page added
     * changes them (each request of the editing pages starts afresh).
     */
    private function refresh(): void {
        global $DB;
        $this->lesson = new \lesson($DB->get_record('lesson', ['id' => $this->lesson->id], '*', MUST_EXIST), $this->cm);
    }

    /**
     * The id of the last page, or 0.
     *
     * @return int
     */
    private function last_page_id(): int {
        global $DB;
        return (int) $DB->get_field('lesson_pages', 'id', ['lessonid' => $this->lesson->id, 'nextpageid' => 0], IGNORE_MULTIPLE);
    }

    /**
     * Whether a page belongs to this lesson.
     *
     * @param int $pageid
     * @return bool
     */
    private function page_exists(int $pageid): bool {
        global $DB;
        return $DB->record_exists('lesson_pages', ['id' => $pageid, 'lessonid' => $this->lesson->id]);
    }

    /**
     * Rejects one page of the call.
     *
     * @param int $i
     * @param string $reason
     */
    private static function fail(int $i, string $reason): void {
        reject::because('error_lessonpage', (object) ['index' => $i + 1, 'reason' => $reason]);
    }
}
