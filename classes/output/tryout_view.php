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

namespace quizaccess_revise\output;

use mod_quiz\question\display_options;
use quizaccess_revise\local\material;
use quizaccess_revise\local\path_builder;
use quizaccess_revise\local\place;
use quizaccess_revise\local\teacher_page;
use quizaccess_revise\local\verdict;

/**
 * Data for the page where a teacher tries a path.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tryout_view implements \renderable, \templatable {
    /** @var int Questions of one pool in the list to choose from. */
    private const MAX_CHOICE = 50;

    /** @var int what students may know */
    private readonly int $level;

    /**
     * The page with one choice.
     *
     * @param teacher_page $page the opened page
     * @param int[] $wrong id of the place => question answered wrongly there, 0 for none
     * @param int $level what students may know, -1 to follow the quiz
     */
    public function __construct(
        /** @var teacher_page the opened page */
        private readonly teacher_page $page,
        /** @var int[] id of the place => question answered wrongly there, 0 for none */
        private readonly array $wrong,
        int $level,
    ) {
        $this->level = in_array($level, [verdict::NOTHING, verdict::CORRECTNESS, verdict::MARKS], true)
            ? $level : $this->usual_level();
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        global $PAGE;
        $answered = [];
        $places = [];
        foreach ($this->page->places() as $id => $place) {
            $chosen = (int) ($this->wrong[$id] ?? 0);
            $chosen = isset($place->questions[$chosen]) ? $chosen : 0;
            if ($chosen || $place->questions) {
                // At a random place nobody knows which question came, so the first one stands for a right answer.
                $answered[] = $place->answered($chosen ?: array_key_first($place->questions), !$chosen);
            }
            $places[] = $this->place($place, $chosen);
        }
        $levels = [];
        foreach ([verdict::MARKS, verdict::CORRECTNESS, verdict::NOTHING] as $value) {
            $levels[] = [
                'value' => $value,
                'label' => get_string("level_$value", 'quizaccess_revise'),
                'chosen' => $value === $this->level,
            ];
        }
        $tried = (bool) $this->wrong;
        $stops = $tried ? $this->stops($answered) : [];
        return [
            'cmid' => (int) $this->page->cm->id,
            'action' => $PAGE->url->out_omit_querystring(),
            'back' => $this->page->home()->out(false),
            'places' => $places,
            'levels' => $levels,
            'tried' => $tried,
            'stops' => $stops,
            'hasstops' => (bool) $stops,
            'gaps' => $tried ? $this->gaps($answered) : [],
            'hidden' => $this->level === verdict::NOTHING,
        ];
    }

    /**
     * What the review options of the quiz show after an attempt while the quiz is open.
     *
     * @return int
     */
    private function usual_level(): int {
        global $DB;
        $quiz = $DB->get_record('quiz', ['id' => $this->page->cm->instance], '*', MUST_EXIST);
        return verdict::of_options(display_options::make_from_quiz($quiz, display_options::LATER_WHILE_OPEN));
    }

    /**
     * One place to choose a wrong answer for.
     *
     * @param place $place the place
     * @param int $chosen the question that was answered wrongly, or 0
     * @return array
     */
    private function place(place $place, int $chosen): array {
        $questions = [];
        foreach (array_slice($place->questions, 0, self::MAX_CHOICE, true) as $id => $question) {
            $questions[] = ['id' => $id, 'name' => $question->name, 'chosen' => $id === $chosen];
        }
        return [
            'slotid' => $place->slotid,
            'label' => $place->number . '. ' . $place->name,
            'random' => $place->random,
            'questions' => $questions,
            'question' => array_key_first($place->questions) ?? 0,
            'chosen' => (bool) $chosen,
        ];
    }

    /**
     * Sentences about topics of the wrong answers that lead to no stop, because students can open nothing for them.
     *
     * The sentence is not built in the template: Moodle 5.0 and 5.1 render the result of a helper once more, so braces in
     * the name of a topic would work as template code.
     *
     * @param array $answered the answers
     * @return string[] plain text
     */
    private function gaps(array $answered): array {
        $source = $this->page->settings->topicsource;
        $gaps = array_filter(
            $this->page->map->in_quiz($this->page->places()),
            fn($topic) => array_filter($answered, fn($question) => $question->was_missed() && $topic->covers($question, $source))
                && !array_filter($topic->materials, $this->is_usable(...)),
        );
        return array_values(array_map(fn($topic) => get_string('tryout_gap', 'quizaccess_revise', $topic->name), $gaps));
    }

    /**
     * Whether students in general can open it.
     *
     * @param material $material the material
     * @return bool
     */
    private function is_usable(material $material): bool {
        $catalogue = $this->page->catalogue;
        return $catalogue->describe($material->cmid, $material->part)
            && $catalogue->limits($material->cmid, $material->part) !== 'hidden';
    }

    /**
     * The path for these answers, with everything that is open to students in general.
     *
     * @param array $answered the answers
     * @return array
     */
    private function stops(array $answered): array {
        $catalogue = $this->page->catalogue;
        $builder = new path_builder($this->page->settings, $this->is_usable(...));
        $stops = [];
        $topics = $this->page->map->in_quiz($this->page->places());
        foreach ($builder->stops($topics, $answered, $this->level) as $position => [$topic, $material]) {
            $stops[] = [
                'number' => $position + 1,
                'topic' => $topic->name,
                'title' => $catalogue->title($material->cmid, $material->part),
                'minutes' => get_string('minutes_short', 'quizaccess_revise', $material->minutes),
                'restricted' => $catalogue->limits($material->cmid, $material->part) === 'restricted',
            ];
        }
        return $stops;
    }
}
