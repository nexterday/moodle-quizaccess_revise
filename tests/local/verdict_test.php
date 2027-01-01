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

use mod_quiz\question\display_options;
use mod_quiz\quiz_attempt;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\tests\revise_testcase;

/**
 * What a student may know about the result, and when.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(verdict::class)]
final class verdict_test extends revise_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->add_question($this->motion);
        $this->add_question($this->energy);
    }

    public function test_everything_shown(): void {
        $this->assertSame(verdict::MARKS, verdict::of_attempt($this->attempt([1 => 'True', 2 => 'False'])));
    }

    public function test_right_and_wrong_hidden(): void {
        $attempt = $this->attempt([1 => 'True', 2 => 'False']);
        $this->set_review(['reviewcorrectness' => display_options::DURING]);
        $this->assertSame(verdict::NOTHING, verdict::of_attempt($attempt));
    }

    public function test_attempt_hidden_hides_the_verdict_too(): void {
        $attempt = $this->attempt([1 => 'True', 2 => 'False']);
        $this->set_review(['reviewattempt' => display_options::DURING]);
        $this->assertSame(verdict::NOTHING, verdict::of_attempt($attempt));
    }

    public function test_marks_hidden_leaves_right_and_wrong(): void {
        $attempt = $this->attempt([1 => 'True', 2 => 'False']);
        // The quiz now hides its own grade item. That must not count as hidden by staff.
        $this->set_review(['reviewmarks' => 0]);
        $this->assertSame(verdict::CORRECTNESS, verdict::of_attempt($attempt));
    }

    public function test_answer_changes_two_minutes_after_handing_in(): void {
        $this->set_review(['reviewcorrectness' => display_options::IMMEDIATELY_AFTER]);
        $fresh = $this->attempt([1 => 'True', 2 => 'False']);
        $this->assertSame(verdict::MARKS, verdict::of_attempt($fresh));
        $fresh->timefinish -= quiz_attempt::IMMEDIATELY_AFTER_PERIOD + 1;
        $this->assertSame(verdict::NOTHING, verdict::of_attempt($fresh));
    }

    public function test_only_after_closing_follows_the_date_of_the_student(): void {
        global $DB;
        $this->set_review(['reviewcorrectness' => display_options::AFTER_CLOSE, 'timeclose' => time() + DAYSECS]);
        $attempt = $this->attempt([1 => 'True', 2 => 'False']);
        $this->assertSame(verdict::NOTHING, verdict::of_attempt($attempt));
        $DB->insert_record('quiz_overrides', [
            'quiz' => $this->quiz->id,
            'userid' => $this->mara->id,
            'timeclose' => time() - MINSECS,
        ]);
        $this->assertSame(verdict::MARKS, verdict::of_attempt($attempt));
    }

    public function test_grade_hidden_by_staff(): void {
        $attempt = $this->attempt([1 => 'True', 2 => 'False']);
        $item = \grade_item::fetch(['iteminstance' => $this->quiz->id, 'itemmodule' => 'quiz', 'itemnumber' => 0]);
        $item->set_hidden(1);
        $this->assertSame(verdict::NOTHING, verdict::of_attempt($attempt));
        $item->set_hidden(0);
        $this->assertSame(verdict::MARKS, verdict::of_attempt($attempt));
    }

    public function test_one_grade_hidden_by_staff_while_the_quiz_hides_marks(): void {
        $attempt = $this->attempt([1 => 'True', 2 => 'False']);
        $this->set_review(['reviewmarks' => 0]);
        $item = \grade_item::fetch(['iteminstance' => $this->quiz->id, 'itemmodule' => 'quiz', 'itemnumber' => 0]);
        $grade = $item->get_grade($this->mara->id, true);
        $grade->set_hidden(1);
        $this->assertSame(verdict::NOTHING, verdict::of_attempt($attempt));
    }

    public function test_answer_does_not_depend_on_who_asks(): void {
        $attempt = $this->attempt([1 => 'True', 2 => 'False']);
        $this->set_review(['reviewcorrectness' => 0]);
        // A teacher sees everything in the review itself. The question here is what the student may know.
        $this->setUser($this->teacher);
        $this->assertSame(verdict::NOTHING, verdict::of_attempt($attempt));
    }

    public function test_handed_in_but_not_marked_yet(): void {
        $attempt = $this->attempt([1 => 'True', 2 => 'False']);
        $attempt->state = quiz_attempt::SUBMITTED;
        $this->assertSame(verdict::NOTHING, verdict::of_attempt($attempt));
        $attempt->state = quiz_attempt::IN_PROGRESS;
        $this->assertSame(verdict::NOTHING, verdict::of_attempt($attempt));
    }
}
