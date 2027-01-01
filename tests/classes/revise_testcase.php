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

namespace quizaccess_revise\tests;

use mod_quiz\quiz_settings;

/**
 * Shared ground for the unit tests: a physics course with a quiz about motion and energy, and people with fixed names.
 *
 * Names from the generator are random and can be the same for two people, which breaks "this name is not shown".
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class revise_testcase extends \advanced_testcase {
    /** @var \stdClass the course */
    protected \stdClass $course;

    /** @var \stdClass the quiz */
    protected \stdClass $quiz;

    /** @var \stdClass a student */
    protected \stdClass $mara;

    /** @var \stdClass an editing teacher */
    protected \stdClass $teacher;

    /** @var \stdClass question category "Motion" */
    protected \stdClass $motion;

    /** @var \stdClass question category "Energy" */
    protected \stdClass $energy;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['fullname' => 'Physics 1']);
        $this->mara = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Mara', 'lastname' => 'Lindqvist']);
        $this->teacher = $generator->create_and_enrol(
            $this->course,
            'editingteacher',
            ['firstname' => 'Tomas', 'lastname' => 'Brandl'],
        );
        $this->quiz = $this->create_quiz();
        $context = \context_module::instance($this->quiz->cmid);
        $questions = $generator->get_plugin_generator('core_question');
        $this->motion = $questions->create_question_category(['contextid' => $context->id, 'name' => 'Motion']);
        $this->energy = $questions->create_question_category(['contextid' => $context->id, 'name' => 'Energy']);
    }

    /**
     * A quiz that shows everything after the attempt, unless the settings say something else.
     *
     * @param array $settings settings of the quiz
     * @return \stdClass
     */
    protected function create_quiz(array $settings = []): \stdClass {
        return $this->getDataGenerator()->create_module('quiz', $settings + [
            'course' => $this->course->id,
            'name' => 'Motion and energy',
            'grade' => 10,
            'sumgrades' => 0,
            'questionsperpage' => 0,
            'preferredbehaviour' => 'deferredfeedback',
        ]);
    }

    /**
     * Adds a question whose right answer is "True".
     *
     * @param \stdClass $category category of the question
     * @param float $mark marks it is worth
     * @param \stdClass|null $quiz another quiz than the usual one
     * @return \stdClass the question
     */
    protected function add_question(\stdClass $category, float $mark = 1, ?\stdClass $quiz = null): \stdClass {
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $question = $questions->create_question('truefalse', null, ['category' => $category->id]);
        $this->place($question, $mark, $quiz ?? $this->quiz);
        return $question;
    }

    /**
     * Puts an existing question at the end of a quiz.
     *
     * @param \stdClass $question the question
     * @param float $mark marks it is worth
     * @param \stdClass $quiz the quiz
     */
    protected function place(\stdClass $question, float $mark, \stdClass $quiz): void {
        quiz_add_quiz_question($question->id, $quiz, 0, $mark);
        quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    }

    /**
     * Adds a place that draws one question of a category at random.
     *
     * @param \stdClass $category the category
     */
    protected function add_random_place(\stdClass $category): void {
        $settings = quiz_settings::create($this->quiz->id);
        $settings->get_structure()->add_random_questions(0, 1, ['filter' => ['category' => [
            'jointype' => \core_question\local\bank\condition::JOINTYPE_DEFAULT,
            'values' => [$category->id],
            'filteroptions' => ['includesubcategories' => false],
        ]]]);
        $settings->get_grade_calculator()->recompute_quiz_sumgrades();
    }

    /**
     * One whole attempt of a student.
     *
     * @param array $answers number of the place => answer, such as [1 => 'True', 2 => 'False']
     * @param \stdClass|null $user somebody else than Mara
     * @param array $random number of the place => question that has to come at a random place
     * @param int|null $finished time of handing in, now when left out
     * @return \stdClass row of quiz_attempts
     */
    protected function attempt(array $answers, ?\stdClass $user = null, array $random = [], ?int $finished = null): \stdClass {
        global $DB, $USER;
        $before = $USER;
        $user ??= $this->mara;
        $this->setUser($user);
        $quizzes = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $attempt = $quizzes->create_attempt($this->quiz->id, $user->id, $random);
        $quizzes->submit_responses($attempt->id, $answers, false, true, $finished);
        $this->setUser($before);
        return $DB->get_record('quiz_attempts', ['id' => $attempt->id], '*', MUST_EXIST);
    }

    /**
     * Changes what the review of the quiz shows, as the settings form would.
     *
     * @param array $fields column of quiz => bits of display_options
     */
    protected function set_review(array $fields): void {
        global $DB;
        $DB->update_record('quiz', ['id' => $this->quiz->id] + $fields);
        quiz_grade_item_update($DB->get_record('quiz', ['id' => $this->quiz->id]));
    }
}
