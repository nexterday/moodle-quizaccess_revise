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
 * What the gate says about the next attempt.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class decision {
    /** @var string There is nothing to look at again. */
    public const NOTHING = 'nothing';

    /** @var string The answers are being marked by Moodle at this moment. */
    public const MARKING = 'marking';

    /** @var string A person has to mark an answer first. */
    public const WAITING = 'waiting';

    /** @var string There is a path with stops left. */
    public const REVISE = 'revise';

    /** @var string The path is done. */
    public const DONE = 'done';

    /**
     * A decision.
     *
     * @param string $status one of the constants
     * @param bool $blocks whether the next attempt waits
     * @param path|null $path the path, if there is one
     * @param int $opens when the next attempt opens anyway, 0 for never
     * @param int $left number of stops left
     */
    public function __construct(
        /** @var string one of the constants */
        public readonly string $status,
        /** @var bool whether the next attempt waits */
        public readonly bool $blocks = false,
        /** @var path|null the path, if there is one */
        public readonly ?path $path = null,
        /** @var int when the next attempt opens anyway, 0 for never */
        public readonly int $opens = 0,
        /** @var int number of stops left */
        public readonly int $left = 0,
    ) {
    }
}
