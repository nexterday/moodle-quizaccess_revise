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
 * Decides which topics become the stops of a path, and in which order.
 *
 * It is given what the student may know (see verdict) and never uses more than that. Order and number of the stops are
 * results too: "most lost marks first" would tell the marks of a quiz that hides them.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class path_builder {
    /**
     * A builder for one quiz and one person.
     *
     * @param settings $settings the settings of the quiz
     * @param \Closure $usable function(material): bool, whether the person can open it now
     */
    public function __construct(
        /** @var settings the settings of the quiz */
        private readonly settings $settings,
        /** @var \Closure function(material): bool, whether the person can open it now */
        private readonly \Closure $usable,
    ) {
    }

    /**
     * The stops.
     *
     * @param topic[] $topics all topics of the quiz; their order counts only when nothing may be known
     * @param answered_question[] $questions what became of the questions
     * @param int $level what the student may know, one of the constants of verdict
     * @param int $round how many paths this person had before in this quiz
     * @param int[] $before topic id => how often it was a stop before
     * @return array list of [topic, material]
     */
    public function stops(array $topics, array $questions, int $level, int $round = 0, array $before = []): array {
        $stops = [];
        foreach ($this->order($topics, $questions, $level) as $topic) {
            // Topics without anything to open are left out before counting, so they do not take the place of others.
            $materials = array_values(array_filter($topic->materials, $this->usable));
            if ($materials) {
                // Somebody who comes back to a topic gets the next material, not the one that did not help.
                $stops[] = [$topic, $materials[($before[$topic->id] ?? 0) % count($materials)]];
            }
        }
        $max = $this->settings->maxstops;
        if ($level === verdict::NOTHING && count($stops) > $max) {
            // Everybody gets the same part of a long list, and the next part after the next attempt.
            $start = $round * $max % count($stops);
            $stops = [...array_slice($stops, $start), ...array_slice($stops, 0, $start)];
        }
        return array_slice($stops, 0, $max);
    }

    /**
     * Topics that count, the most important first.
     *
     * @param topic[] $topics all topics
     * @param answered_question[] $questions what became of the questions
     * @param int $level what the student may know
     * @return topic[]
     */
    private function order(array $topics, array $questions, int $level): array {
        if ($level === verdict::NOTHING) {
            return $topics;
        }
        $ranked = [];
        foreach ($topics as $topic) {
            $missed = self::missed($topic, $questions, $this->settings, $level);
            if ($missed) {
                $lost = $level === verdict::MARKS ? round(array_sum(array_column($missed, 'lost')), 5) : 0;
                // With the same result, the topic that came up first in the quiz comes first.
                $ranked[] = [[-$lost, -count($missed), min(array_column($missed, 'slot')), $topic->id], $topic];
            }
        }
        usort($ranked, fn($a, $b) => $a[0] <=> $b[0]);
        return array_column($ranked, 1);
    }

    /**
     * The wrong answers of a topic, if it went badly enough to be looked at again.
     *
     * @param topic $topic the topic
     * @param answered_question[] $questions what became of the questions
     * @param settings $settings settings of the quiz
     * @param int $level what may be used, one of the constants of verdict
     * @return answered_question[] empty when the topic went well
     */
    public static function missed(topic $topic, array $questions, settings $settings, int $level): array {
        $all = array_filter($questions, fn($question) => $topic->covers($question, $settings->topicsource));
        $missed = array_filter($all, fn($question) => $question->was_missed());
        return $missed && self::counts($all, $settings, $level) ? $missed : [];
    }

    /**
     * Whether a topic went badly enough. Only the setting "per topic" makes a difference here.
     *
     * @param answered_question[] $questions all questions of the topic
     * @param settings $settings settings of the quiz
     * @param int $level what may be used
     * @return bool
     */
    private static function counts(array $questions, settings $settings, int $level): bool {
        if ($settings->threshold !== settings::FROM_TOPIC) {
            return true;
        }
        $marked = array_filter($questions, fn($question) => $question->outcome !== answered_question::NOTHING);
        if ($level === verdict::MARKS) {
            $worth = array_sum(array_column($marked, 'maxmark'));
            $reached = $worth - array_sum(array_column($marked, 'lost'));
        } else {
            // Without marks only the number of right answers may play a part.
            $worth = count($marked);
            $reached = count(array_filter($marked, fn($question) => !$question->was_missed()));
        }
        return $worth <= 0 || $reached / $worth * 100 < $settings->topicshare - 0.00001;
    }
}
