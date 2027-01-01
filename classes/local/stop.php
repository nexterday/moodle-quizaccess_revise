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
 * One topic of a path.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class stop {
    /**
     * Values of one stop.
     *
     * @param int $id the row
     * @param int $pathid its path
     * @param int $topicid its topic
     * @param string $topic name of the topic, plain text
     * @param material|null $material what to look at, nothing when the teacher has removed it since
     * @param int $timeopened when the material was opened first, 0 for not yet
     * @param int $timedone when it was done, 0 for not yet
     * @param string $answer sentence or chosen answer of the check
     */
    public function __construct(
        /** @var int the row */
        public readonly int $id,
        /** @var int its path */
        public readonly int $pathid,
        /** @var int its topic */
        public readonly int $topicid,
        /** @var string name of the topic, plain text */
        public readonly string $topic,
        /** @var material|null what to look at, nothing when the teacher has removed it since */
        public readonly ?material $material,
        /** @var int when the material was opened first, 0 for not yet */
        public readonly int $timeopened,
        /** @var int when it was done, 0 for not yet */
        public readonly int $timedone,
        /** @var string sentence or chosen answer of the check */
        public readonly string $answer,
    ) {
    }
}
