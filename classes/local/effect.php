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

use mod_quiz\quiz_attempt;
use quizaccess_revise\task\measure_effect;

/**
 * Notes for every topic of a path how it went in the next attempt.
 *
 * It is worked out once after an attempt and stored with the stops, so the page for staff only has to count. It tells what
 * happened, not why.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class effect {
    /**
     * Has the effect worked out soon, if this attempt came after a path.
     *
     * @param int $quizid the quiz
     * @param int $userid the student
     * @param int $attemptid the attempt that was finished or marked
     */
    public static function measure_later(int $quizid, int $userid, int $attemptid): void {
        if (self::path_before($quizid, $userid, $attemptid)) {
            $task = new measure_effect();
            $task->set_custom_data(['attemptid' => $attemptid]);
            \core\task\manager::queue_adhoc_task($task, true);
        }
    }

    /**
     * Works out the effect of the path before an attempt.
     *
     * @param \stdClass $attempt row of quiz_attempts
     */
    public static function measure(\stdClass $attempt): void {
        global $DB;
        $pathid = self::path_before((int) $attempt->quiz, (int) $attempt->userid, (int) $attempt->id);
        if (!$pathid || $attempt->state !== quiz_attempt::FINISHED) {
            return;
        }
        [, $settings] = store::load((int) $attempt->quiz);
        $topics = (new topic_map((int) $attempt->quiz, $settings->topicsource))->stored();
        $topics = array_column($topics, null, 'id');
        $questions = attempt_reader::questions($attempt);
        foreach ($DB->get_records_menu('quizaccess_revise_stop', ['pathid' => $pathid], '', 'id, topicid') as $id => $topicid) {
            $topic = $topics[$topicid] ?? null;
            $better = $topic ? self::went_well($topic, $questions, $settings) : null;
            $DB->set_field('quizaccess_revise_stop', 'better', $better, ['id' => $id]);
        }
    }

    /**
     * Forgets the effect, because the attempt it came from is deleted.
     *
     * @param \stdClass $attempt row of quiz_attempts
     */
    public static function forget(\stdClass $attempt): void {
        global $DB;
        $pathid = self::path_before((int) $attempt->quiz, (int) $attempt->userid, (int) $attempt->id);
        if ($pathid) {
            $DB->set_field('quizaccess_revise_stop', 'better', null, ['pathid' => $pathid]);
        }
    }

    /**
     * Whether a topic went well in an attempt.
     *
     * @param topic $topic the topic
     * @param answered_question[] $questions the answers
     * @param settings $settings settings of the quiz
     * @return int|null 1 or 0, null when nobody can tell
     */
    private static function went_well(topic $topic, array $questions, settings $settings): ?int {
        $own = array_filter($questions, fn($question) => $topic->covers($question, $settings->topicsource));
        $outcomes = array_diff(array_column($own, 'outcome'), [answered_question::NOTHING]);
        // A random place may have drawn another topic, or an answer still waits for its marks.
        if (!$outcomes || in_array(answered_question::WAITING, $outcomes, true)) {
            return null;
        }
        return path_builder::missed($topic, $questions, $settings, verdict::MARKS) ? 0 : 1;
    }

    /**
     * The path directly before an attempt. With another attempt in between, nobody knows what the path did.
     *
     * @param int $quizid the quiz
     * @param int $userid the student
     * @param int $attemptid the attempt
     * @return int id of the path, 0 for none
     */
    private static function path_before(int $quizid, int $userid, int $attemptid): int {
        global $DB;
        return (int) $DB->get_field_sql(
            "SELECT p.id
               FROM {quizaccess_revise_path} p
              WHERE p.attemptid = (SELECT MAX(a.id)
                                     FROM {quiz_attempts} a
                                    WHERE a.quiz = ? AND a.userid = ? AND a.preview = 0 AND a.id < ?)",
            [$quizid, $userid, $attemptid],
        );
    }
}
