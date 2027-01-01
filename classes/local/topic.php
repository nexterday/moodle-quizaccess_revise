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
 * One topic of a quiz with its material.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class topic {
    /**
     * Values of one topic.
     *
     * @param int $id the row, 0 while it has no material and was only found in the quiz
     * @param int $sourceid tag or category, 0 for a topic made by hand
     * @param string $name its name, plain text
     * @param int[] $slotids places that belong to it
     * @param material[] $materials id => material, in the order of the teacher
     */
    public function __construct(
        /** @var int the row, 0 while it has no material and was only found in the quiz */
        public readonly int $id,
        /** @var int tag or category, 0 for a topic made by hand */
        public readonly int $sourceid,
        /** @var string its name, plain text */
        public readonly string $name,
        /** @var int[] places that belong to it */
        public readonly array $slotids,
        /** @var material[] id => material, in the order of the teacher */
        public readonly array $materials,
    ) {
    }

    /**
     * Whether a question belongs to this topic.
     *
     * @param answered_question $question the question
     * @param string $source where the topics of the quiz come from
     * @return bool
     */
    public function covers(answered_question $question, string $source): bool {
        return match ($source) {
            settings::TOPICS_TAG => isset($question->tags[$this->sourceid]),
            settings::TOPICS_CATEGORY => $question->categoryid === $this->sourceid,
            default => in_array($question->slotid, $this->slotids, true),
        };
    }
}
