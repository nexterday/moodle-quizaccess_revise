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

use mod_quiz\quiz_settings;
use quizaccess_revise\event\path_done;

/**
 * The page with the topics of one student: who may see it, what it is about, and what a click changes.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class student_page {
    /** @var gate the gate for this student */
    public readonly gate $gate;

    /** @var settings settings of the quiz */
    public readonly settings $settings;

    /** @var \stdClass|null the last attempt that was handed in */
    public readonly ?\stdClass $attempt;

    /** @var decision what the gate says */
    public readonly decision $decision;

    /**
     * Works out where the student stands.
     *
     * @param \cm_info $cm the quiz
     * @param quiz_settings $quizobj the quiz with the dates of this student
     * @param int $userid the student
     * @param int $now the time
     */
    private function __construct(
        /** @var \cm_info the quiz */
        public readonly \cm_info $cm,
        /** @var quiz_settings the quiz with the dates of this student */
        public readonly quiz_settings $quizobj,
        /** @var int the student */
        public readonly int $userid,
        /** @var int the time */
        public readonly int $now,
    ) {
        $quiz = $quizobj->get_quiz();
        $this->settings = store::of_quiz($quiz);
        $this->gate = new gate($quizobj, $this->settings, $userid);
        $this->attempt = gate::last_attempt((int) $quiz->id, $userid);
        $active = $this->attempt && !empty($quiz->revise_enabled);
        $this->decision = $active
            ? $this->gate->decide_safely($this->attempt, $now)
            : new decision(decision::NOTHING);
    }

    /**
     * Checks the right and prepares the page. The login is checked by the page itself before.
     *
     * @param \cm_info $cm the quiz
     * @return self
     */
    public static function open(\cm_info $cm): self {
        global $PAGE, $USER;
        access::require_attempt($cm->context);
        $PAGE->set_url(self::url((int) $cm->id));
        $PAGE->set_pagelayout('incourse');
        $PAGE->activityheader->disable();
        $PAGE->set_title(implode(\moodle_page::TITLE_SEPARATOR, [
            get_string('path', 'quizaccess_revise'),
            $cm->get_formatted_name(['escape' => false]),
        ]));
        $PAGE->set_heading($cm->get_course()->fullname);
        return new self($cm, quiz_settings::create((int) $cm->instance, (int) $USER->id), (int) $USER->id, time());
    }

    /**
     * Address of the page.
     *
     * @param int $cmid the quiz
     * @param int $stopid a stop to show, 0 for the next one
     * @param string $script "path", or "open" for the way to the activity itself
     * @return \moodle_url
     */
    public static function url(int $cmid, int $stopid = 0, string $script = 'path'): \moodle_url {
        $params = ['cmid' => $cmid] + ($stopid ? ['stop' => $stopid] : []);
        return new \moodle_url("/mod/quiz/accessrule/revise/$script.php", $params);
    }

    /**
     * The attempt the student could start next.
     *
     * @return int its number, 0 when there is none left or one is running
     */
    public function next_attempt(): int {
        $quiz = $this->quizobj->get_quiz();
        $last = (int) ($this->attempt->attempt ?? 0);
        if (!$last || $this->is_over()) {
            return 0;
        }
        return quiz_get_user_attempt_unfinished((int) $quiz->id, $this->userid) ? 0 : $last + 1;
    }

    /**
     * Whether there is no further attempt to come, so that the topics are for revising only.
     *
     * @return bool
     */
    public function is_over(): bool {
        $quiz = $this->quizobj->get_quiz();
        $closed = $quiz->timeclose && $this->now > $quiz->timeclose;
        return $closed || ($quiz->attempts && $this->attempt && $this->attempt->attempt >= $quiz->attempts);
    }

    /**
     * Where somebody finds help who was sent to the same topic before.
     *
     * @param stop $stop the stop
     * @return \cm_info|null the activity the teacher chose, if this student can open it
     */
    public function help(stop $stop): ?\cm_info {
        $cmid = $this->settings->help;
        // With hidden results everybody meets the topics again and again, which says nothing about this student.
        if (!$cmid || $this->decision->path->level === verdict::NOTHING) {
            return null;
        }
        if ($this->gate->catalogue->state($cmid, 0) !== catalogue::OPEN) {
            return null;
        }
        return isset(gate::repeated($this->attempt)[$stop->topicid]) ? $this->cm->get_modinfo()->get_cm($cmid) : null;
    }

    /**
     * Whether the topic can be written into a new discussion for the student.
     *
     * @param \cm_info $cm the activity for help
     * @return bool
     */
    public static function can_prefill(\cm_info $cm): bool {
        return $cm->modname === 'forum' && has_capability('mod/forum:startdiscussion', $cm->context);
    }

    /**
     * Stops to show.
     *
     * @return stop[] id => stop
     */
    public function stops(): array {
        return $this->decision->path ? $this->decision->path->shown($this->gate->is_usable(...)) : [];
    }

    /**
     * The stop that is open on the page: the one asked for, else the next one to do.
     *
     * @param int $stopid the one asked for, 0 for none
     * @return stop|null
     */
    public function current(int $stopid): ?stop {
        $stops = $this->stops();
        // An id of somebody else or of an older path is simply not among them.
        if (isset($stops[$stopid]) && $this->is_usable($stops[$stopid])) {
            return $stops[$stopid];
        }
        foreach ($stops as $stop) {
            if (!$stop->timedone) {
                return $stop;
            }
        }
        return null;
    }

    /**
     * Whether the material of a stop can be opened now.
     *
     * @param stop $stop the stop
     * @return bool
     */
    public function is_usable(stop $stop): bool {
        return $stop->material && $this->gate->is_usable($stop->material);
    }

    /**
     * The check of a stop.
     *
     * @param stop $stop a stop with material that can be opened
     * @return stop_check
     */
    public function check(stop $stop): stop_check {
        $cm = $this->cm->get_modinfo()->get_cm($stop->material->cmid);
        return new stop_check($stop, $this->decision->path->proof, $cm, $this->userid);
    }

    /**
     * Tries to finish a stop. The last one finishes the path.
     *
     * @param stop $stop the stop
     * @param string $answer sentence or number of the chosen answer
     * @return array|null what is missing, see stop_check::missing()
     */
    public function finish(stop $stop, string $answer): ?array {
        if ($stop->timedone) {
            return null;
        }
        $check = $this->check($stop);
        $missing = $check->missing($answer, $this->now);
        if ($missing) {
            return $missing;
        }
        paths::done($stop, $check->to_store($answer), $this->now);
        $path = paths::find((int) $this->attempt->id);
        if ($path && !$path->left($this->gate->is_usable(...))) {
            paths::close($path, path::DONE, $this->now);
            path_done::create([
                'objectid' => $path->id,
                'context' => $this->cm->context,
                'other' => ['attemptid' => $path->attemptid],
            ])->trigger();
        }
        return null;
    }
}
