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

use mod_quiz\question\display_options;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * What a student may know about the result of an attempt at this moment.
 *
 * A list of topics tells which answers were wrong, its length tells how many, and its order tells where most marks were
 * lost. So each of them is a result and follows the review options of the quiz and the gradebook. The question is always
 * asked for the student who made the attempt, never for the signed-in person: a teacher or a task would see everything.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class verdict {
    /** @var int Neither right and wrong nor marks: the path has to look the same for everybody. */
    public const NOTHING = 0;

    /** @var int Right and wrong, but no marks: nothing may be ordered or chosen by marks. */
    public const CORRECTNESS = 1;

    /** @var int Right and wrong, and marks. */
    public const MARKS = 2;

    /**
     * What the student may know about this attempt now.
     *
     * @param \stdClass $attempt row of quiz_attempts
     * @return int one of the constants
     */
    public static function of_attempt(\stdClass $attempt): int {
        // Submitted answers can wait for their marks (state "submitted"), and then nothing is known yet.
        if ($attempt->state !== quiz_attempt::FINISHED) {
            return self::NOTHING;
        }
        // Created for the student, so that an own closing date counts.
        $quiz = quiz_settings::create((int) $attempt->quiz, (int) $attempt->userid)->get_quiz();
        $options = display_options::make_from_quiz($quiz, quiz_attempt_state($quiz, $attempt));
        return self::hidden_by_staff($quiz, (int) $attempt->userid) ? self::NOTHING : self::of_options($options);
    }

    /**
     * What the review options alone allow.
     *
     * @param display_options $options the options at one moment
     * @return int one of the constants
     */
    public static function of_options(display_options $options): int {
        if (!$options->attempt || !$options->correctness) {
            return self::NOTHING;
        }
        return $options->marks >= display_options::MARK_AND_MAX ? self::MARKS : self::CORRECTNESS;
    }

    /**
     * Whether somebody has hidden the grade in the gradebook by hand.
     *
     * The quiz hides its grade item by itself when marks are not part of the review. That says nothing about right and
     * wrong, which have an option of their own, so only a grade hidden on top of it counts here.
     *
     * @param \stdClass $quiz the quiz with the dates of the student
     * @param int $userid the student
     * @return bool
     */
    private static function hidden_by_staff(\stdClass $quiz, int $userid): bool {
        $item = \grade_item::fetch([
            'courseid' => $quiz->course,
            'itemtype' => 'mod',
            'itemmodule' => 'quiz',
            'iteminstance' => $quiz->id,
            'itemnumber' => 0,
        ]);
        if (!$item) {
            return false;
        }
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $userid]);
        if ($grade) {
            $grade->grade_item = $item;
        }
        if (!($grade ? $grade->is_hidden() : $item->is_hidden())) {
            return false;
        }
        return !self::hidden_by_quiz($quiz) || ($grade && (int) $grade->hidden !== 0);
    }

    /**
     * Whether the quiz itself keeps its grade item hidden now, by the same rule as quiz_grade_item_update().
     *
     * @param \stdClass $quiz the quiz
     * @return bool
     */
    private static function hidden_by_quiz(\stdClass $quiz): bool {
        $open = display_options::make_from_quiz($quiz, display_options::LATER_WHILE_OPEN);
        if ($open->marks >= display_options::MARK_AND_MAX) {
            return false;
        }
        $closed = display_options::make_from_quiz($quiz, display_options::AFTER_CLOSE);
        return $closed->marks < display_options::MARK_AND_MAX || !$quiz->timeclose || time() < $quiz->timeclose;
    }
}
