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

namespace quizaccess_revise;

use core_external\external_api;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use mod_quiz\task\precreate_attempts;
use mod_quiz_external as quiz_external;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\tests\revise_testcase;

/**
 * How the quiz of Moodle asks before an attempt. The gate is built on these answers, so a change in core has to show here.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\quizaccess_revise::class)]
final class core_start_test extends revise_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->add_question($this->motion);
    }

    /**
     * Makes the quiz wait an hour between attempts. This rule of Moodle refuses at the same place as our gate.
     */
    private function wait_between_attempts(): void {
        global $DB;
        $DB->update_record('quiz', ['id' => $this->quiz->id, 'delay1' => HOURSECS, 'delay2' => HOURSECS]);
    }

    /**
     * Prepares attempts as the scheduled task does before a quiz opens.
     *
     * @return int number of prepared attempts
     */
    private function prepare_attempts(): int {
        global $DB;
        $DB->update_record('quiz', ['id' => $this->quiz->id, 'timeopen' => time() + MINSECS, 'precreateattempts' => 1]);
        set_config('precreateperiod', HOURSECS, 'quiz');
        set_config('precreateattempts', 1, 'quiz');
        ob_start();
        (new precreate_attempts())->execute();
        ob_end_clean();
        $DB->update_record('quiz', ['id' => $this->quiz->id, 'timeopen' => 0]);
        return $DB->count_records('quiz_attempts', ['quiz' => $this->quiz->id, 'state' => quiz_attempt::NOT_STARTED]);
    }

    public function test_second_attempt_is_refused_before_it_exists(): void {
        global $DB;
        $this->attempt([1 => 'False']);
        $this->wait_between_attempts();
        $this->setUser($this->mara);
        $quizobj = quiz_settings::create($this->quiz->id, $this->mara->id);
        [$current, $number, $last, $messages] =
            quiz_validate_new_attempt($quizobj, $quizobj->get_access_manager(time()), false, -1, false);
        $this->assertNull($current);
        $this->assertSame(2, $number);
        $this->assertEquals($this->mara->id, $last->userid);
        $this->assertNotEmpty($messages);
        $this->assertSame(1, $DB->count_records('quiz_attempts', ['quiz' => $this->quiz->id]));
    }

    public function test_only_first_attempts_are_prepared(): void {
        global $DB;
        $this->assertSame(1, $this->prepare_attempts());
        // Started from the prepared one, so the number of attempts stays 1.
        $this->attempt([1 => 'False']);
        $this->assertSame(1, $DB->count_records('quiz_attempts', ['quiz' => $this->quiz->id]));
        $this->assertSame(0, $this->prepare_attempts());
    }

    public function test_handed_in_but_unmarked_attempt_allows_the_next_one(): void {
        global $DB;
        $attempt = $this->attempt([1 => 'False']);
        $DB->set_field('quiz_attempts', 'state', quiz_attempt::SUBMITTED, ['id' => $attempt->id]);
        $this->setUser($this->mara);
        $quizobj = quiz_settings::create($this->quiz->id, $this->mara->id);
        [$current, $number, $last, $messages] =
            quiz_validate_new_attempt($quizobj, $quizobj->get_access_manager(time()), false, -1, false);
        // Nobody knows the result yet, and core would start attempt 2. The gate has to answer for this state as well.
        $this->assertNull($current);
        $this->assertSame(2, $number);
        $this->assertSame(quiz_attempt::SUBMITTED, $last->state);
        $this->assertSame([], $messages);
    }

    public function test_app_gets_the_reason_and_no_attempt(): void {
        global $DB;
        $this->attempt([1 => 'False']);
        $this->wait_between_attempts();
        $this->setUser($this->mara);
        $result = external_api::clean_returnvalue(
            quiz_external::start_attempt_returns(),
            quiz_external::start_attempt($this->quiz->id),
        );
        $this->assertArrayNotHasKey('id', $result['attempt']);
        $this->assertCount(1, $result['warnings']);
        $this->assertNotSame('', trim($result['warnings'][0]['message']));
        $this->assertSame(1, $DB->count_records('quiz_attempts', ['quiz' => $this->quiz->id]));

        $info = external_api::clean_returnvalue(
            quiz_external::get_attempt_access_information_returns(),
            quiz_external::get_attempt_access_information($this->quiz->id),
        );
        $this->assertCount(1, $info['preventnewattemptreasons']);
    }
}
