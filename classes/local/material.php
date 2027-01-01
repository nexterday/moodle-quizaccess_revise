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
 * Something to look at again: an activity of the course, or a part of it.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class material {
    /** @var int Nobody reads longer than this at one stop. */
    public const MAX_MINUTES = 120;

    /** @var int Characters of an own check question. */
    public const MAX_TEXT = 500;

    /** @var int Characters of one answer to choose from. */
    public const MAX_ANSWER = 200;

    /**
     * Values of one row.
     *
     * @param int $id the row, 0 for a new one
     * @param int $topicid its topic
     * @param int $cmid the activity, 0 when it is missing
     * @param int $part chapter of a book or entry of a glossary, else 0
     * @param int $start seconds into a film, else 0
     * @param string $name title when it was chosen, to name it when it is missing
     * @param int $minutes rough time
     * @param string $question own check question, empty for the usual sentence
     * @param string[] $answers answers to choose from, the right one first; empty for a written answer
     */
    public function __construct(
        /** @var int the row, 0 for a new one */
        public readonly int $id,
        /** @var int its topic */
        public readonly int $topicid,
        /** @var int the activity, 0 when it is missing */
        public readonly int $cmid,
        /** @var int chapter of a book or entry of a glossary, else 0 */
        public readonly int $part,
        /** @var int seconds into a film, else 0 */
        public readonly int $start,
        /** @var string title when it was chosen, to name it when it is missing */
        public readonly string $name,
        /** @var int rough time */
        public readonly int $minutes,
        /** @var string own check question, empty for the usual sentence */
        public readonly string $question,
        /** @var string[] answers to choose from, the right one first; empty for a written answer */
        public readonly array $answers,
    ) {
    }

    /**
     * From a row of the database.
     *
     * @param \stdClass $row the row
     * @return self
     */
    public static function from_row(\stdClass $row): self {
        $answers = json_decode((string) $row->checkanswers, true);
        return new self(
            (int) $row->id,
            (int) $row->topicid,
            (int) $row->cmid,
            (int) $row->part,
            (int) $row->start,
            (string) $row->name,
            (int) $row->minutes,
            (string) $row->checktext,
            is_array($answers) ? array_values(array_filter($answers, 'is_string')) : [],
        );
    }

    /**
     * The columns to store, cut to their limits.
     *
     * @return array column => value, without id, topic and order
     */
    public function to_columns(): array {
        $question = trim(\core_text::substr($this->question, 0, self::MAX_TEXT));
        $answers = array_filter(
            array_map(fn($answer) => trim(\core_text::substr($answer, 0, self::MAX_ANSWER)), array_slice($this->answers, 0, 4)),
            fn($answer) => $answer !== '',
        );
        // One answer is no choice, and answers without a question belong to nothing.
        $answers = $question === '' || count($answers) < 2 ? [] : array_values($answers);
        return [
            'cmid' => $this->cmid,
            'part' => $this->part,
            'start' => max(0, min(DAYSECS, $this->start)),
            'name' => \core_text::substr($this->name, 0, 255),
            'minutes' => max(1, min(self::MAX_MINUTES, $this->minutes)),
            'checktext' => $question,
            'checkanswers' => json_encode($answers, JSON_THROW_ON_ERROR),
        ];
    }
}
