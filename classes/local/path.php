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
 * The topics somebody looks at again after one attempt.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class path {
    /** @var string There are stops left. */
    public const OPEN = 'open';

    /** @var string All stops are done. */
    public const DONE = 'done';

    /** @var string No longer needed, for example after a regrade. */
    public const LIFTED = 'lifted';

    /**
     * Values of one path.
     *
     * @param int $id the row
     * @param int $attemptid the attempt it follows
     * @param int $userid who it belongs to
     * @param string $state one of the constants
     * @param string $basis what the stops were made from
     * @param int $level what the student could know then, one of the constants of verdict
     * @param string $proof how a stop is done
     * @param int $timeopens when the next attempt opens anyway, 0 for never
     * @param stop[] $stops id => stop, in their order
     */
    public function __construct(
        /** @var int the row */
        public readonly int $id,
        /** @var int the attempt it follows */
        public readonly int $attemptid,
        /** @var int who it belongs to */
        public readonly int $userid,
        /** @var string one of the constants */
        public readonly string $state,
        /** @var string what the stops were made from */
        public readonly string $basis,
        /** @var int what the student could know then, one of the constants of verdict */
        public readonly int $level,
        /** @var string how a stop is done */
        public readonly string $proof,
        /** @var int when the next attempt opens anyway, 0 for never */
        public readonly int $timeopens,
        /** @var stop[] id => stop, in their order */
        public readonly array $stops,
    ) {
    }

    /**
     * Stops somebody can still work on. What cannot be opened any more is left out, so it keeps nobody waiting.
     *
     * @param \Closure $usable function(material): bool
     * @return stop[] id => stop
     */
    public function left(\Closure $usable): array {
        return array_filter($this->stops, fn($stop) => !$stop->timedone && $stop->material && $usable($stop->material));
    }

    /**
     * Stops to show: done, or still possible.
     *
     * @param \Closure $usable function(material): bool
     * @return stop[] id => stop
     */
    public function shown(\Closure $usable): array {
        $left = $this->left($usable);
        return array_filter($this->stops, fn($stop) => $stop->timedone || isset($left[$stop->id]));
    }
}
