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
 * Finds material that probably belongs to a topic: the same tag, or the same words in the title.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class suggestions {
    /** @var int Shorter words, such as "the", say nothing about a topic. */
    private const MIN_LETTERS = 4;

    /** @var int Suggestions for one topic. */
    private const MAX = 2;

    /** @var string[][] chosen value => words of its title */
    private array $words = [];

    /** @var string[] chosen value => title */
    private array $titles = [];

    /** @var string[][] chosen value => names of its tags in lower case */
    private array $tags = [];

    /**
     * Prepares the titles and tags of a course.
     *
     * @param catalogue $catalogue the material to choose from
     */
    public function __construct(catalogue $catalogue) {
        foreach ($catalogue->options() as $options) {
            foreach ($options as $value => $title) {
                $this->titles[$value] = $title;
                // The chapter counts, not the book around it: else every chapter of "Energy" would fit.
                $parts = explode(' > ', $title);
                $this->words[$value] = self::words(end($parts));
            }
        }
        $cmids = array_map('intval', array_filter(array_keys($this->titles), fn($value) => str_ends_with($value, '-0')));
        foreach ($cmids ? \core_tag_tag::get_items_tags('core', 'course_modules', $cmids) : [] as $cmid => $tags) {
            $this->tags[$cmid . '-0'] = array_map(fn($tag) => $tag->name, $tags);
        }
    }

    /**
     * The best fits for a topic.
     *
     * @param topic $topic the topic
     * @return string[] value to choose => title as plain text
     */
    public function for_topic(topic $topic): array {
        $wanted = self::words($topic->name);
        $name = \core_text::strtolower($topic->name);
        $points = [];
        foreach ($this->words as $value => $words) {
            $shared = $wanted ? count(array_intersect($wanted, $words)) / count($wanted) : 0;
            $score = (in_array($name, $this->tags[$value] ?? [], true) ? 2 : 0) + ($shared >= 0.5 ? $shared : 0);
            if ($score > 0) {
                $points[$value] = $score;
            }
        }
        arsort($points);
        $best = [];
        foreach (array_slice($points, 0, self::MAX, true) as $value => $score) {
            $best[$value] = $this->titles[$value];
        }
        return $best;
    }

    /**
     * Words of a title that say something.
     *
     * @param string $text the title
     * @return string[]
     */
    private static function words(string $text): array {
        $words = preg_split('/[^\p{L}\p{N}]+/u', \core_text::strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_filter($words, fn($word) => \core_text::strlen($word) >= self::MIN_LETTERS)));
    }
}
