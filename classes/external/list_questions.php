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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * List the questions of a question bank category (latest version of each),
 * with the ids add_quiz_questions takes.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class list_questions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'categoryid' => new external_value(PARAM_INT, 'Question category id (list_question_banks gives them)'),
            'search' => new external_value(PARAM_TEXT, 'Only questions whose name contains this', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * List the questions.
     *
     * @param int $categoryid
     * @param string $search
     * @return array
     */
    public static function execute(int $categoryid, string $search = ''): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['categoryid' => $categoryid, 'search' => $search]);
        $category = $DB->get_record('question_categories', ['id' => $params['categoryid']], '*', MUST_EXIST);
        $context = \context::instance_by_id($category->contextid);
        self::validate_context($context);
        $caps = ['moodle/question:viewall', 'moodle/question:useall', 'moodle/question:editall'];
        if (!has_any_capability($caps, $context)) {
            throw new \required_capability_exception($context, 'moodle/question:viewall', 'nopermissions', '');
        }

        $where = '';
        $sqlparams = ['categoryid' => $category->id];
        if (trim($params['search']) !== '') {
            $where = ' AND ' . $DB->sql_like('q.name', ':search', false);
            $sqlparams['search'] = '%' . $DB->sql_like_escape(trim($params['search'])) . '%';
        }
        $sql = "SELECT q.id, q.name, q.qtype, q.defaultmark, qv.version, qv.status
                  FROM {question_bank_entries} qbe
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                  JOIN {question} q ON q.id = qv.questionid
                 WHERE qbe.questioncategoryid = :categoryid
                   AND q.parent = 0
                   AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v WHERE v.questionbankentryid = qbe.id)
                       {$where}
              ORDER BY q.name, q.id";
        $questions = [];
        foreach ($DB->get_records_sql($sql, $sqlparams, 0, 1000) as $q) {
            $questions[] = [
                'id' => (int) $q->id,
                'name' => format_string($q->name, true, ['context' => $context]),
                'qtype' => (string) $q->qtype,
                'defaultmark' => (float) $q->defaultmark,
                'version' => (int) $q->version,
                'status' => (string) $q->status,
            ];
        }
        return ['questions' => $questions];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'questions' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Question id (latest version)'),
                'name' => new external_value(PARAM_TEXT, 'Name'),
                'qtype' => new external_value(PARAM_ALPHANUMEXT, 'Question type'),
                'defaultmark' => new external_value(PARAM_FLOAT, 'Default mark'),
                'version' => new external_value(PARAM_INT, 'Version number'),
                'status' => new external_value(PARAM_ALPHA, 'ready, hidden or draft'),
            ]), 'At most 1000, by name'),
        ]);
    }
}
