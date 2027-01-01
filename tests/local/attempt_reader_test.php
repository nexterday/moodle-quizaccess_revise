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

use mod_quiz\quiz_attempt;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\tests\revise_testcase;

/**
 * Which question came at a place, and what became of it.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(attempt_reader::class)]
#[CoversClass(answered_question::class)]
final class attempt_reader_test extends revise_testcase {
    /**
     * Tags a question.
     *
     * @param int $questionid the question
     * @param string $tag name of the tag
     */
    private function tag(int $questionid, string $tag): void {
        $this->getDataGenerator()->get_plugin_generator('core_question')
            ->create_question_tag(['questionid' => $questionid, 'tag' => $tag]);
    }

    public function test_outcome_and_lost_marks(): void {
        $this->add_question($this->motion, 2);
        $this->add_question($this->energy, 3);
        $questions = attempt_reader::questions($this->attempt([1 => 'True', 2 => 'False']));
        $this->assertSame([1, 2], array_keys($questions));
        $this->assertSame(answered_question::RIGHT, $questions[1]->outcome);
        $this->assertEqualsWithDelta(0.0, $questions[1]->lost, 0.0001);
        $this->assertFalse($questions[1]->was_missed());
        $this->assertSame(answered_question::WRONG, $questions[2]->outcome);
        $this->assertEqualsWithDelta(3.0, $questions[2]->lost, 0.0001);
        $this->assertTrue($questions[2]->was_missed());
        $this->assertSame((int) $this->energy->id, $questions[2]->categoryid);
    }

    public function test_nothing_answered_counts_as_missed(): void {
        $this->add_question($this->motion, 2);
        $questions = attempt_reader::questions($this->attempt([]));
        $this->assertSame(answered_question::WRONG, $questions[1]->outcome);
        $this->assertEqualsWithDelta(2.0, $questions[1]->lost, 0.0001);
    }

    public function test_essay_waits_and_description_is_nothing(): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $essay = $generator->create_question('essay', 'plain', ['category' => $this->motion->id]);
        $text = $generator->create_question('description', null, ['category' => $this->motion->id]);
        $this->place($essay, 4, $this->quiz);
        $this->place($text, 0, $this->quiz);
        $questions = attempt_reader::questions(
            $this->attempt([1 => 'The sled keeps its speed.']),
        );
        $this->assertSame(answered_question::WAITING, $questions[1]->outcome);
        $this->assertEqualsWithDelta(0.0, $questions[1]->lost, 0.0001);
        $this->assertSame(answered_question::NOTHING, $questions[2]->outcome);
    }

    public function test_random_place_gives_the_question_that_came(): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $first = $generator->create_question('truefalse', null, ['category' => $this->motion->id]);
        $second = $generator->create_question('truefalse', null, ['category' => $this->motion->id]);
        $this->tag($first->id, 'Free fall');
        $this->tag($second->id, 'Inclined plane');
        $this->add_random_place($this->motion);

        $questions = attempt_reader::questions($this->attempt([1 => 'False'], null, [1 => $second->id]));
        $this->assertSame((int) $second->id, $questions[1]->questionid);
        $this->assertSame((int) $this->motion->id, $questions[1]->categoryid);
        $this->assertSame(['Inclined plane'], array_values($questions[1]->tags));

        $questions = attempt_reader::questions($this->attempt([1 => 'False'], null, [1 => $first->id]));
        $this->assertSame(['Free fall'], array_values($questions[1]->tags));
    }

    public function test_tag_added_after_the_attempt_counts(): void {
        $question = $this->add_question($this->motion);
        $attempt = $this->attempt([1 => 'False']);
        $newer = $this->getDataGenerator()->get_plugin_generator('core_question')->update_question($question);
        $this->assertNotEquals($question->id, $newer->id);
        $this->tag($newer->id, 'A & B <b>forces</b>');
        $questions = attempt_reader::questions($attempt);
        $this->assertSame((int) $question->id, $questions[1]->questionid);
        $this->assertCount(1, $questions[1]->tags);
        $this->assertStringContainsString('A & B', array_values($questions[1]->tags)[0]);
    }

    public function test_earlier_tries_after_redo_are_left_out(): void {
        global $DB;
        $DB->update_record('quiz', [
            'id' => $this->quiz->id,
            'preferredbehaviour' => 'immediatefeedback',
            'canredoquestions' => 1,
        ]);
        $this->add_question($this->motion);
        $this->setUser($this->mara);
        $quizzes = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $attempt = $quizzes->create_attempt($this->quiz->id, $this->mara->id);
        $quizzes->submit_responses($attempt->id, [1 => 'False'], true, false);
        quiz_attempt::create($attempt->id)->process_redo_question(1, time());
        $quizzes->submit_responses($attempt->id, [1 => 'True'], true, true);
        $row = $DB->get_record('quiz_attempts', ['id' => $attempt->id]);
        $this->assertSame(2, $DB->count_records('question_attempts', ['questionusageid' => $row->uniqueid]));
        $questions = attempt_reader::questions($row);
        $this->assertSame([1], array_keys($questions));
        $this->assertSame(answered_question::RIGHT, $questions[1]->outcome);
    }

    public function test_reads_do_not_grow_with_the_quiz(): void {
        global $DB;
        $this->add_question($this->motion);
        $small = $this->attempt([1 => 'False']);
        attempt_reader::questions($small);
        $before = $DB->perf_get_reads();
        attempt_reader::questions($small);
        $few = $DB->perf_get_reads() - $before;

        $other = $this->create_quiz();
        for ($i = 0; $i < 12; $i++) {
            $this->add_question($this->energy, 1, $other);
        }
        $this->quiz = $other;
        $large = $this->attempt([1 => 'False']);
        $before = $DB->perf_get_reads();
        $this->assertCount(12, attempt_reader::questions($large));
        $this->assertSame($few, $DB->perf_get_reads() - $before);
    }
}
