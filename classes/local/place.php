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
 * One place of a quiz as the teacher sees it, with every question that can come there.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class place {
    /**
     * Values of one place.
     *
     * @param int $slotid id of the place
     * @param int $slot its number
     * @param string $number the number the quiz shows
     * @param string $name name of the question, plain text
     * @param bool $random whether a question is drawn
     * @param float $maxmark marks it is worth
     * @param \stdClass[] $questions question id => object of question_data, with name
     */
    public function __construct(
        /** @var int id of the place */
        public readonly int $slotid,
        /** @var int its number */
        public readonly int $slot,
        /** @var string the number the quiz shows */
        public readonly string $number,
        /** @var string name of the question, plain text */
        public readonly string $name,
        /** @var bool whether a question is drawn */
        public readonly bool $random,
        /** @var float marks it is worth */
        public readonly float $maxmark,
        /** @var \stdClass[] question id => object of question_data, with name */
        public readonly array $questions,
    ) {
    }

    /**
     * The place as if one of its questions had been answered.
     *
     * @param int $questionid one of its questions
     * @param bool $right whether the answer was right
     * @return answered_question
     */
    public function answered(int $questionid, bool $right = false): answered_question {
        $data = $this->questions[$questionid];
        return new answered_question(
            $this->slotid,
            $this->slot,
            $questionid,
            $data->entryid,
            $data->categoryid,
            $right ? answered_question::RIGHT : answered_question::WRONG,
            $right ? 0.0 : $this->maxmark,
            $this->maxmark,
            $data->tags,
        );
    }
}
