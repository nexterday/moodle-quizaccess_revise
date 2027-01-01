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

use core_question\local\bank\random_question_loader;
use mod_quiz\question\bank\qbank_helper;

/**
 * Reads the places of a quiz, for the pages of the teacher.
 *
 * An attempt is read by attempt_reader, which knows the question that came. Here nobody has answered yet, so a place that
 * draws at random stands for all questions it can draw.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class places {
    /** @var int More questions of one pool are not looked at. Their topics would not fit on a page either. */
    private const MAX_POOL = 500;

    /**
     * All places with something to answer, in the order of the quiz.
     *
     * @param int $quizid the quiz
     * @param \context_module $context its context
     * @return place[] id of the place => place
     */
    public static function of_quiz(int $quizid, \context_module $context): array {
        $found = [];
        $pools = [];
        foreach (qbank_helper::get_question_structure($quizid, $context) as $slot) {
            // Moodle 5.0 calls the type "random", later versions leave it empty. Both have the condition of the draw.
            if (!empty($slot->filtercondition)) {
                // Ten places often draw from the same pool, which is then read once.
                $key = json_encode($slot->filtercondition);
                $pools[$key] ??= self::pool($slot->filtercondition['filter'] ?? []);
                $found[] = [$slot, $pools[$key]];
            } else if ((int) $slot->length > 0 && is_numeric($slot->questionid)) {
                $found[] = [$slot, [(int) $slot->questionid => $slot->name]];
            }
        }
        $names = [];
        foreach ($found as [, $questions]) {
            $names += $questions;
        }
        $data = question_data::of(array_keys($names));
        $places = [];
        foreach ($found as $position => [$slot, $questions]) {
            $known = [];
            foreach ($questions as $id => $name) {
                if (isset($data[$id])) {
                    $known[$id] = clone $data[$id];
                    $known[$id]->name = $name;
                }
            }
            $places[(int) $slot->slotid] = new place(
                (int) $slot->slotid,
                (int) $slot->slot,
                trim((string) $slot->displaynumber) !== '' ? $slot->displaynumber : (string) ($position + 1),
                format_string($slot->name, true, ['context' => $context, 'escape' => false]),
                !empty($slot->filtercondition),
                (float) $slot->maxmark,
                $known,
            );
        }
        return $places;
    }

    /**
     * Questions a place can draw.
     *
     * @param array $filter condition of the place
     * @return string[] question id => name
     */
    private static function pool(array $filter): array {
        if (!$filter) {
            return [];
        }
        $loader = new random_question_loader(new \qubaid_list([]));
        $questions = $loader->get_filtered_questions($filter, self::MAX_POOL, 0, ['id', 'name']);
        return array_map(fn($question) => $question->name, $questions);
    }
}
