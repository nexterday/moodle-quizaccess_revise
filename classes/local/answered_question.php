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
 * One place of the quiz in one attempt: which question came, and what became of it.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answered_question {
    /** @var string Full marks. */
    public const RIGHT = 'right';

    /** @var string Some marks. */
    public const PARTLY = 'partly';

    /** @var string No marks, also when nothing was answered. */
    public const WRONG = 'wrong';

    /** @var string A person has to mark it first. */
    public const WAITING = 'waiting';

    /** @var string Nothing to be right or wrong about, such as a description. */
    public const NOTHING = 'nothing';

    /**
     * Values of one place.
     *
     * @param int $slotid id of the place in the quiz
     * @param int $slot its number
     * @param int $questionid the question that came, in the version that was answered
     * @param int $entryid its entry in the question bank, the same for all versions
     * @param int $categoryid category of the question
     * @param string $outcome one of the constants
     * @param float $lost marks that were lost
     * @param float $maxmark marks it is worth
     * @param string[] $tags tags of the newest version, tag id => name
     */
    public function __construct(
        /** @var int id of the place in the quiz */
        public readonly int $slotid,
        /** @var int its number */
        public readonly int $slot,
        /** @var int the question that came, in the version that was answered */
        public readonly int $questionid,
        /** @var int its entry in the question bank, the same for all versions */
        public readonly int $entryid,
        /** @var int category of the question */
        public readonly int $categoryid,
        /** @var string one of the constants */
        public readonly string $outcome,
        /** @var float marks that were lost */
        public readonly float $lost,
        /** @var float marks it is worth */
        public readonly float $maxmark,
        /** @var string[] tags of the newest version, tag id => name */
        public readonly array $tags,
    ) {
    }

    /**
     * Whether this question is a reason to look at its topic again.
     *
     * @return bool
     */
    public function was_missed(): bool {
        return $this->outcome === self::WRONG || $this->outcome === self::PARTLY;
    }
}
