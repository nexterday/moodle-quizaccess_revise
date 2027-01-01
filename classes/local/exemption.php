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
 * One decision of staff: a person or a group has to do less than others, or nothing.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class exemption {
    /** @var string The attempt after the present path opens now, later ones wait again. */
    public const ONCE = 'once';
    /** @var string Shorter paths. */
    public const SHORT = 'short';
    /** @var string Attempts never wait. Topics are still offered. */
    public const FREE = 'free';

    /**
     * Values of one exemption.
     *
     * @param int $id the row, 0 for a new one
     * @param int $userid one person, or 0 for a group
     * @param int $groupid a group, or 0 for one person
     * @param string $kind one of the constants
     * @param int $attemptid for ONCE: the attempt after which the next one opens
     * @param int $stops for SHORT: topics at most
     * @param string $reason why, plain text
     * @param int $by who decided it
     * @param int $timecreated when
     */
    public function __construct(
        /** @var int the row, 0 for a new one */
        public readonly int $id,
        /** @var int one person, or 0 for a group */
        public readonly int $userid,
        /** @var int a group, or 0 for one person */
        public readonly int $groupid,
        /** @var string one of the constants */
        public readonly string $kind,
        /** @var int for ONCE: the attempt after which the next one opens */
        public readonly int $attemptid,
        /** @var int for SHORT: topics at most */
        public readonly int $stops,
        /** @var string why, plain text */
        public readonly string $reason,
        /** @var int who decided it */
        public readonly int $by = 0,
        /** @var int when */
        public readonly int $timecreated = 0,
    ) {
    }

    /**
     * All kinds, the smallest step first.
     *
     * @return string[]
     */
    public static function kinds(): array {
        return [self::ONCE, self::SHORT, self::FREE];
    }
}
