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
use mod_quiz\quiz_settings;
use quizaccess_revise\task\tell_staff;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * Decides after an attempt whether there are topics to look at again, and whether the next attempt waits for them.
 *
 * A path is made when it is asked for the first time and brought up to date when the result or what may be known of it
 * changes. The rules: nothing is used that the student may not know, and a fault never keeps anybody out of the quiz.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gate {
    /** @var int Moodle marks within seconds. After this time something is wrong with its tasks, and nobody waits longer. */
    private const MARKING_TIME = HOURSECS;

    /** @var catalogue activities as the student sees them */
    public readonly catalogue $catalogue;

    /** @var exemptions decisions of staff about single people */
    private readonly exemptions $exemptions;

    /** @var float|null passing grade of the quiz, once it was read */
    private ?float $pass = null;

    /**
     * The gate for one student.
     *
     * @param quiz_settings $quizobj the quiz
     * @param settings $settings settings of this plugin
     * @param int $userid the student
     */
    public function __construct(
        /** @var quiz_settings the quiz */
        private readonly quiz_settings $quizobj,
        /** @var settings settings of this plugin */
        private readonly settings $settings,
        /** @var int the student */
        private readonly int $userid,
    ) {
        $modinfo = get_fast_modinfo($quizobj->get_courseid(), $userid);
        $this->catalogue = new catalogue($modinfo, (int) $quizobj->get_cmid());
        $this->exemptions = new exemptions((int) $quizobj->get_quizid(), (int) $quizobj->get_courseid());
    }

    /**
     * The last attempt that was handed in or given up.
     *
     * @param int $quizid the quiz
     * @param int $userid the student
     * @return \stdClass|null row of quiz_attempts
     */
    public static function last_attempt(int $quizid, int $userid): ?\stdClass {
        $attempts = quiz_get_user_attempts($quizid, $userid, 'finished');
        return $attempts ? end($attempts) : null;
    }

    /**
     * Decides, and opens the quiz if that fails.
     *
     * @param \stdClass $attempt the last attempt
     * @param int $now the time
     * @return decision
     */
    public function decide_safely(\stdClass $attempt, int $now): decision {
        try {
            return $this->decide($attempt, $now);
        } catch (\Throwable $e) {
            debugging('Revise before retry let a student pass after an error: ' . $e->getMessage(), DEBUG_NORMAL, $e->getTrace());
            return new decision(decision::NOTHING);
        }
    }

    /**
     * Decides about the attempt after this one.
     *
     * @param \stdClass $attempt the last attempt, row of quiz_attempts
     * @param int $now the time
     * @return decision
     */
    public function decide(\stdClass $attempt, int $now): decision {
        if (!empty($attempt->preview) || (int) $attempt->attempt < $this->settings->startafter) {
            return new decision(decision::NOTHING);
        }
        if ($attempt->state === quiz_attempt::SUBMITTED) {
            $opens = (int) $attempt->timefinish + self::MARKING_TIME;
            $waits = $this->settings->gate && $now < $opens
                && !$this->exemptions->is_free($this->userid, (int) $attempt->id) && $this->has_material($attempt);
            return new decision(decision::MARKING, $waits, null, $opens);
        }
        $path = paths::find((int) $attempt->id);
        $level = verdict::of_attempt($attempt);
        $basis = $this->basis($attempt, $level);
        if (!$path || ($path->state !== path::DONE && $path->basis !== $basis)) {
            $questions = $level === verdict::NOTHING ? [] : attempt_reader::questions($attempt);
            foreach ($questions as $question) {
                if ($question->outcome === answered_question::WAITING) {
                    return new decision(decision::WAITING, false, $path);
                }
            }
            $path = $this->update($path, $attempt, $level, $basis, $questions, $now);
        }
        return $path ? $this->about($path, $attempt, $now) : new decision(decision::NOTHING);
    }

    /**
     * Whether the student can open material now.
     *
     * @param material $material the material
     * @return bool
     */
    public function is_usable(material $material): bool {
        return $material->cmid && $this->catalogue->state($material->cmid, $material->part) === catalogue::OPEN;
    }

    /**
     * What an existing path means for the next attempt.
     *
     * @param path $path the path
     * @param \stdClass $attempt the attempt it follows
     * @param int $now the time
     * @return decision
     */
    private function about(path $path, \stdClass $attempt, int $now): decision {
        if ($path->state === path::LIFTED) {
            return new decision(decision::NOTHING);
        }
        $left = count($path->left($this->is_usable(...)));
        if (!$left || $path->state === path::DONE) {
            $done = array_filter($path->stops, fn($stop) => $stop->timedone);
            return new decision($done ? decision::DONE : decision::NOTHING, false, $path);
        }
        // Somebody in the middle keeps the earlier promise, and gets an easier setting at once.
        $opens = array_filter([$path->timeopens, self::opens($attempt, $this->settings)]);
        $opens = $opens ? min($opens) : 0;
        $waits = $this->settings->gate && !($opens && $now >= $opens)
            && !$this->exemptions->is_free($this->userid, (int) $attempt->id);
        return new decision(decision::REVISE, $waits, $path, $opens, $left);
    }

    /**
     * Everything the stops of a path are made from, in short. When it changes, the path is made again.
     *
     * @param \stdClass $attempt the attempt
     * @param int $level what the student may know
     * @return string at most 40 characters
     */
    private function basis(\stdClass $attempt, int $level): string {
        $quiz = $this->quizobj->get_quiz();
        $settings = $this->settings;
        $rules = [$settings->threshold, $settings->topicshare, $settings->topicsource];
        if ($settings->threshold === settings::FROM_PASS && $level === verdict::MARKS) {
            $rules = [...$rules, $this->passing_grade(), (float) $quiz->grade, (float) $quiz->sumgrades];
        }
        return implode('-', [$level, $attempt->timemodified, $this->max_stops(), substr(sha1(json_encode($rules)), 0, 10)]);
    }

    /**
     * Whether the quiz has any material that could become a stop.
     *
     * @param \stdClass $attempt the attempt
     * @return bool
     */
    private function has_material(\stdClass $attempt): bool {
        $topics = (new topic_map((int) $attempt->quiz, $this->settings->topicsource))->stored();
        return (bool) array_filter($topics, fn($topic) => array_filter($topic->materials, $this->is_usable(...)));
    }

    /**
     * Number of topics this student gets at most.
     *
     * @return int
     */
    private function max_stops(): int {
        return $this->exemptions->max_stops($this->userid, $this->settings->maxstops);
    }

    /**
     * Makes the path or changes it to the present result.
     *
     * @param path|null $path the present path
     * @param \stdClass $attempt the attempt
     * @param int $level what the student may know
     * @param string $basis what the stops are made from
     * @param answered_question[] $questions the answers, empty when nothing may be known
     * @param int $now the time
     * @return path|null nothing when there is no reason for a path
     */
    private function update(
        ?path $path,
        \stdClass $attempt,
        int $level,
        string $basis,
        array $questions,
        int $now,
    ): ?path {
        if (!$path && !$this->is_needed($attempt, $level, $questions)) {
            // Nobody who passed has to wait for a lock.
            return null;
        }
        // Two windows of one person, or a reload, must not make two paths.
        $lock = \core\lock\lock_config::get_lock_factory('quizaccess_revise')->get_lock('path' . $attempt->id, 5);
        if (!$lock) {
            return paths::find((int) $attempt->id);
        }
        try {
            $path = paths::find((int) $attempt->id);
            $stops = $this->is_needed($attempt, $level, $questions) ? $this->plan($attempt, $level, $questions) : [];
            if (!$stops && !$path) {
                return null;
            }
            $begun = $path && array_filter($path->stops, fn($stop) => $stop->timeopened || $stop->timedone);
            paths::save($path, $attempt, [
                'state' => $stops ? path::OPEN : path::LIFTED,
                'basis' => $basis,
                'level' => $level,
                'proof' => $begun ? $path->proof : $this->settings->proof,
                'timeopens' => $begun ? $path->timeopens : self::opens($attempt, $this->settings),
            ], $stops);
            // A path made while results were hidden said nothing about the person, so staff hear of it once they are shown.
            if ($level !== verdict::NOTHING && (!$path || $path->level === verdict::NOTHING)) {
                $this->tell_staff($attempt, array_column($stops, 0));
            }
            return paths::find((int) $attempt->id);
        } finally {
            $lock->release();
        }
    }

    /**
     * Lets staff know when somebody comes back to the same topic too often. It is sent later, so nobody waits for it here.
     *
     * @param \stdClass $attempt the attempt
     * @param topic[] $topics topics of the new path
     */
    private function tell_staff(\stdClass $attempt, array $topics): void {
        $rounds = $this->settings->tellstaff;
        if ($rounds && array_intersect_key(self::repeated($attempt, $rounds), array_column($topics, null, 'id'))) {
            \core\task\manager::queue_adhoc_task(tell_staff::for_attempt((int) $attempt->id));
        }
    }

    /**
     * Topics this person had before in this quiz and has missed again.
     *
     * @param \stdClass $attempt the attempt the present path follows
     * @param int $rounds how often at least
     * @return int[] topic id => how often before
     */
    public static function repeated(\stdClass $attempt, int $rounds = 1): array {
        return array_filter(paths::before($attempt, true)[1], fn($count) => $count >= $rounds);
    }

    /**
     * The stops for this result.
     *
     * @param \stdClass $attempt the attempt
     * @param int $level what the student may know
     * @param answered_question[] $questions the answers
     * @return array list of [topic, material]
     */
    private function plan(\stdClass $attempt, int $level, array $questions): array {
        $map = new topic_map((int) $attempt->quiz, $this->settings->topicsource);
        $topics = $map->stored();
        if ($topics && $level === verdict::NOTHING) {
            // All topics count, so those that left the quiz have to be sorted out.
            $topics = $map->in_quiz(places::of_quiz((int) $attempt->quiz, $this->quizobj->get_context()));
        }
        [$round, $before] = paths::before($attempt);
        $settings = $this->settings->with(['maxstops' => $this->max_stops()]);
        $builder = new path_builder($settings, $this->is_usable(...));
        return $builder->stops($topics, $questions, $level, $round, $before);
    }

    /**
     * Whether the result is a reason for a path.
     *
     * @param \stdClass $attempt the attempt
     * @param int $level what the student may know
     * @param answered_question[] $questions the answers
     * @return bool
     */
    private function is_needed(\stdClass $attempt, int $level, array $questions): bool {
        if ($level === verdict::NOTHING) {
            // Everybody gets a path. Leaving somebody out would tell that the result was good.
            return true;
        }
        $pass = $this->settings->threshold === settings::FROM_PASS ? $this->passing_grade() : 0.0;
        if ($pass > 0 && $level === verdict::MARKS) {
            $grade = (float) quiz_rescale_grade($attempt->sumgrades, $this->quizobj->get_quiz(), false);
            return grade_floatval($grade) < grade_floatval($pass);
        }
        // Without a passing grade, or where marks are hidden, every wrong answer counts.
        return (bool) array_filter($questions, fn($question) => $question->was_missed());
    }

    /**
     * Passing grade of the quiz, 0 when there is none.
     *
     * @return float
     */
    private function passing_grade(): float {
        if ($this->pass !== null) {
            return $this->pass;
        }
        $item = \grade_item::fetch([
            'courseid' => $this->quizobj->get_courseid(),
            'itemtype' => 'mod',
            'itemmodule' => 'quiz',
            'iteminstance' => $this->quizobj->get_quizid(),
            'itemnumber' => 0,
        ]);
        $this->pass = $item ? (float) $item->gradepass : 0.0;
        return $this->pass;
    }

    /**
     * When the next attempt opens anyway by these settings.
     *
     * @param \stdClass $attempt the last attempt
     * @param settings $settings the settings
     * @return int 0 for never
     */
    private static function opens(\stdClass $attempt, settings $settings): int {
        return $settings->opensafter ? (int) $attempt->timefinish + $settings->opensafter * DAYSECS : 0;
    }
}
