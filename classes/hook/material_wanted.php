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

namespace quizaccess_revise\hook;

/**
 * A topic has no material yet, and other plugins can offer some.
 *
 * It is called for each such topic when a teacher opens the page with topics and material. An offer is an activity of the
 * course, and for a book or glossary a chapter or entry. The teacher sees it as a suggestion and decides. Offers the teacher
 * could not choose by hand are left out.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets plugins offer material for a topic that has none yet.')]
#[\core\attribute\tags('quiz')]
final class material_wanted {
    /** @var string[] offers as the page reads them */
    private array $offers = [];

    /**
     * The question to other plugins.
     *
     * @param int $courseid the course
     * @param int $quizcmid course module of the quiz
     * @param string $topic name of the topic, plain text
     * @param string $source where it comes from: tag, category or hand
     * @param int $sourceid the tag or question category, 0 for a topic made by hand
     */
    public function __construct(
        /** @var int the course */
        public readonly int $courseid,
        /** @var int course module of the quiz */
        public readonly int $quizcmid,
        /** @var string name of the topic, plain text */
        public readonly string $topic,
        /** @var string where it comes from: tag, category or hand */
        public readonly string $source,
        /** @var int the tag or question category, 0 for a topic made by hand */
        public readonly int $sourceid,
    ) {
    }

    /**
     * Offers an activity.
     *
     * @param int $cmid course module in the same course
     * @param int $part chapter of a book or entry of a glossary, 0 for the whole activity
     */
    public function offer(int $cmid, int $part = 0): void {
        $this->offers["$cmid-$part"] = "$cmid-$part";
    }

    /**
     * All offers.
     *
     * @return string[] such as "12-0" or "12-345"
     */
    public function get_offers(): array {
        return array_values($this->offers);
    }
}
