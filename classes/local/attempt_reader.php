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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Reads which questions came in an attempt and what became of them.
 *
 * It says nothing about what the student may know. Ask verdict first, and hand nothing of this to a page without it.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempt_reader {
    /**
     * All places of the quiz in the order of the quiz.
     *
     * A place that draws at random has no question of its own, so everything starts from the question usage of the attempt.
     * After "redo question" the usage also holds the earlier tries, under numbers that are not places of the quiz; these
     * are left out.
     *
     * @param \stdClass $attempt row of quiz_attempts
     * @return answered_question[] number of the place => question
     */
    public static function questions(\stdClass $attempt): array {
        global $DB;
        $places = $DB->get_records_menu('quiz_slots', ['quizid' => $attempt->quiz], 'slot', 'slot, id');
        if (!$places) {
            return [];
        }
        $steps = [];
        $usage = new \qubaid_list([$attempt->uniqueid]);
        foreach ((new \question_engine_data_mapper())->load_questions_usages_latest_steps($usage) as $step) {
            if (isset($places[$step->slot])) {
                $steps[(int) $step->slot] = $step;
            }
        }
        ksort($steps);
        $bank = self::bank_data(array_map(fn($step) => (int) $step->questionid, $steps));
        $questions = [];
        foreach ($steps as $slot => $step) {
            $entry = $bank[(int) $step->questionid] ?? null;
            $questions[$slot] = new answered_question(
                (int) $places[$slot],
                $slot,
                (int) $step->questionid,
                $entry->entryid ?? 0,
                $entry->categoryid ?? 0,
                self::outcome($step),
                self::lost($step),
                $entry->tags ?? [],
            );
        }
        return $questions;
    }

    /**
     * Category and tags for questions.
     *
     * Tags hang on one version of a question. A tag added after the attempt is on a newer version than the one that was
     * answered, and it is the one the teacher sees in the question bank, so the newest version decides.
     *
     * @param int[] $questionids the questions that came
     * @return \stdClass[] question id => object with entryid, categoryid and tags
     */
    private static function bank_data(array $questionids): array {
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

    /**
     * What became of a question.
     *
     * A question that was given up has no fraction at all, not 0, so the state has to be asked as well.
     *
     * @param \stdClass $step newest step of the question
     * @return string one of the constants of answered_question
     */
    private static function outcome(\stdClass $step): string {
        $state = \question_state::get($step->state);
        if ($state === \question_state::$needsgrading || !$state->is_finished()) {
            return answered_question::WAITING;
        }
        if ($state->is_gave_up()) {
            return answered_question::WRONG;
        }
        if ($step->fraction === null) {
            return answered_question::NOTHING;
        }
        // Thirds add up to 0.9999999, which is still a right answer.
        if ($step->fraction > 0.999999) {
            return answered_question::RIGHT;
        }
        return $step->fraction > 0.000001 ? answered_question::PARTLY : answered_question::WRONG;
    }

    /**
     * Marks that were lost. Penalties can push a fraction below 0, but nobody loses more than the question is worth.
     *
     * @param \stdClass $step newest step of the question
     * @return float
     */
    private static function lost(\stdClass $step): float {
        $outcome = self::outcome($step);
        if ($outcome === answered_question::WAITING || $outcome === answered_question::NOTHING) {
            return 0.0;
        }
        return (float) $step->maxmark * (1 - max(0.0, min(1.0, (float) $step->fraction)));
    }
}
