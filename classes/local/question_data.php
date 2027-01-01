<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace quizaccess_revise\local;

/**
 * Where questions are in the question bank, and their tags.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question_data {
    /**
     * Category and tags for questions.
     *
     * Tags hang on one version of a question. A tag added after the attempt is on a newer version than the one that was
     * answered, and it is the one the teacher sees in the question bank, so the newest version decides.
     *
     * @param int[] $questionids the questions that came
     * @return \stdClass[] question id => object with entryid, categoryid and tags
     */
    public static function of(array $questionids): array {
        global $DB;
        if (!$questionids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_unique($questionids), SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT came.questionid, came.questionbankentryid AS entryid, entry.questioncategoryid AS categoryid,
                    newest.questionid AS newestid
               FROM {question_versions} came
               JOIN {question_bank_entries} entry ON entry.id = came.questionbankentryid
               JOIN {question_versions} newest ON newest.questionbankentryid = entry.id
              WHERE came.questionid $in
                AND newest.version = (SELECT MAX(version)
                                        FROM {question_versions}
                                       WHERE questionbankentryid = entry.id)",
            $params,
        );
        $newest = array_unique(array_map(fn($row) => (int) $row->newestid, $rows));
        $tags = $newest ? \core_tag_tag::get_items_tags('core_question', 'question', $newest) : [];
        $data = [];
        foreach ($rows as $row) {
            $names = [];
            foreach ($tags[$row->newestid] ?? [] as $tag) {
                // Plain text here; whoever prints it escapes it once.
                $names[(int) $tag->id] = $tag->get_display_name(false);
            }
            $data[(int) $row->questionid] = (object) [
                'entryid' => (int) $row->entryid,
                'categoryid' => (int) $row->categoryid,
                'tags' => $names,
            ];
        }
        return $data;
    }
}
