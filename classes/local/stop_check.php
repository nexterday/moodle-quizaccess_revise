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
require_once($CFG->libdir . '/completionlib.php');

/**
 * Decides whether a stop is done. The time comes from the server alone, so a changed page or clock helps nobody.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class stop_check {
    /** @var int Letters of a sentence. */
    public const MIN_LETTERS = 10;

    /** @var int Letters of a sentence at most. */
    public const MAX_LETTERS = 1000;

    /** @var int Nobody has to keep material open longer than this, in seconds. */
    private const MAX_SECONDS = 300;

    /**
     * Prepares the check of one stop.
     *
     * @param stop $stop the stop, with material
     * @param string $proof how stops of this path are done, one of the PROOF constants of settings
     * @param \cm_info $cm the activity
     * @param int $userid the student
     */
    public function __construct(
        /** @var stop the stop, with material */
        private readonly stop $stop,
        /** @var string how stops of this path are done, one of the PROOF constants of settings */
        private readonly string $proof,
        /** @var \cm_info the activity */
        private readonly \cm_info $cm,
        /** @var int the student */
        private readonly int $userid,
    ) {
    }

    /**
     * What is asked of the student.
     *
     * @return string one of the PROOF constants of settings
     */
    public function proof(): string {
        if ($this->proof !== settings::PROOF_COMPLETION) {
            return $this->proof;
        }
        // An activity without tracking, or one that was complete before, could never be completed now.
        $completion = new \completion_info($this->cm->get_course());
        if (!$completion->is_enabled($this->cm)) {
            return settings::PROOF_OPENED;
        }
        [$complete, $since] = $this->completion();
        $before = $complete && (!$this->stop->timeopened || $since < $this->stop->timeopened);
        return $before ? settings::PROOF_OPENED : settings::PROOF_COMPLETION;
    }

    /**
     * Seconds the material has to be open.
     *
     * @return int
     */
    public function seconds(): int {
        return min(self::MAX_SECONDS, intdiv($this->stop->material->minutes * MINSECS, 4));
    }

    /**
     * Answers to choose from, always in the same mixed order for one stop.
     *
     * @return string[] number to send => text
     */
    public function answers(): array {
        $answers = $this->stop->material->answers;
        // Mixed by the stop, so that a reload does not tell the right one and two students do not share a position.
        $keys = array_map(fn($position) => sha1($this->stop->id . '-' . $position), array_keys($answers));
        array_multisort($keys, $answers);
        return $answers;
    }

    /**
     * What is missing before the stop is done.
     *
     * @param string $answer sentence or number of the chosen answer
     * @param int $now the time
     * @return array|null [identifier of the text, value for it], nothing when it is done
     */
    public function missing(string $answer, int $now): ?array {
        if (!$this->stop->timeopened) {
            return ['stop_open', null];
        }
        return match ($this->proof()) {
            settings::PROOF_COMPLETION => $this->completion()[0] ? null : ['stop_complete', null],
            settings::PROOF_CHECK => $this->missing_answer($answer),
            default => $this->missing_time($now),
        };
    }

    /**
     * The answer as it is stored.
     *
     * @param string $answer sentence or number of the chosen answer
     * @return string
     */
    public function to_store(string $answer): string {
        if ($this->proof() !== settings::PROOF_CHECK) {
            return '';
        }
        return $this->stop->material->answers ? $this->stop->material->answers[0] : trim($answer);
    }

    /**
     * What is missing at the time.
     *
     * @param int $now the time
     * @return array|null
     */
    private function missing_time(int $now): ?array {
        $left = $this->stop->timeopened + $this->seconds() - $now;
        return $left > 0 ? ['stop_longer', format_time($left)] : null;
    }

    /**
     * What is missing at the answer.
     *
     * @param string $answer sentence or number of the chosen answer
     * @return array|null
     */
    private function missing_answer(string $answer): ?array {
        $material = $this->stop->material;
        if ($material->answers) {
            $chosen = ctype_digit($answer) ? $this->answers()[(int) $answer] ?? null : null;
            if ($chosen === null) {
                return ['stop_choose', null];
            }
            return $chosen === $material->answers[0] ? null : ['stop_wrong', null];
        }
        $length = \core_text::strlen(trim($answer));
        if ($length < self::MIN_LETTERS) {
            return ['stop_sentence', null];
        }
        return $length > self::MAX_LETTERS ? ['stop_toolong', self::MAX_LETTERS] : null;
    }

    /**
     * Completion of the activity.
     *
     * @return array [bool, time of the change]
     */
    private function completion(): array {
        $data = (new \completion_info($this->cm->get_course()))->get_data($this->cm, false, $this->userid);
        $complete = [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS];
        return [in_array((int) $data->completionstate, $complete, true), (int) $data->timemodified];
    }
}
