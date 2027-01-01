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
use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\tests\revise_testcase;

/**
 * The next attempt waits for the path, and never longer than it should.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(gate::class)]
#[CoversClass(paths::class)]
#[CoversClass(path::class)]
#[CoversClass(stop::class)]
#[CoversClass(decision::class)]
#[CoversClass(\quizaccess_revise::class)]
#[CoversClass(\quizaccess_revise\output\notice::class)]
#[CoversClass(\quizaccess_revise\hook_callbacks::class)]
#[CoversClass(\quizaccess_revise\observers::class)]
final class gate_test extends revise_testcase {
    /** @var int the page about motion */
    private int $motionpage;

    /** @var int the page about energy */
    private int $energypage;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->add_question($this->motion);
        $this->add_question($this->energy, 2);
        $this->motionpage = $this->add_page('Sled on ice');
        $this->energypage = $this->add_page('Energy of a spring');
        $this->add_material($this->motion, $this->motionpage);
        $this->add_material($this->energy, $this->energypage);
    }

    /**
     * What keeps Mara from the next attempt, as core asks for it.
     *
     * @return string
     */
    private function prevented(): string {
        $quizobj = quiz_settings::create((int) $this->quiz->id, (int) $this->mara->id);
        $this->setUser($this->mara);
        $attempts = quiz_get_user_attempts($this->quiz->id, $this->mara->id, 'finished');
        return implode(' ', $quizobj->get_access_manager(time())->prevent_new_attempt(count($attempts), end($attempts)));
    }

    /**
     * Marks all stops of a path as done.
     *
     * @param path $path the path
     */
    private function finish(path $path): void {
        foreach ($path->stops as $stop) {
            paths::done($stop, '', time());
        }
    }

    public function test_waits_until_the_path_is_done(): void {
        $this->switch_on();
        $this->assertSame('', $this->prevented_without_attempt());
        $this->attempt([1 => 'False', 2 => 'False']);
        $decision = $this->decide();
        $this->assertTrue($decision->blocks);
        // Energy has cost two marks, motion one.
        $this->assertSame(['Energy', 'Motion'], $this->topics_of($decision->path));
        $this->assertStringContainsString('Before attempt 2, look at 2 topics again.', $this->prevented());
        $this->assertStringContainsString('path.php?cmid=' . $this->quiz->cmid, $this->prevented());

        $this->finish($decision->path);
        $this->assertSame(decision::DONE, $this->decide()->status);
        $this->assertSame('', $this->prevented());
    }

    /**
     * What the rule says before the first attempt.
     *
     * @return string
     */
    private function prevented_without_attempt(): string {
        $quizobj = quiz_settings::create((int) $this->quiz->id, (int) $this->mara->id);
        return implode(' ', $quizobj->get_access_manager(time())->prevent_new_attempt(0, false));
    }

    public function test_only_missed_topics_and_everything_right_gives_none(): void {
        $this->switch_on();
        $this->attempt([1 => 'False', 2 => 'True']);
        $this->assertSame(['Motion'], $this->topics_of($this->decide()->path));
        $this->attempt([1 => 'True', 2 => 'True']);
        $this->assertSame(decision::NOTHING, $this->decide()->status);
    }

    public function test_passing_grade(): void {
        $this->switch_on();
        $this->set_passing_grade(6);
        // Two of three marks are 6.67 of 10 points.
        $this->attempt([1 => 'False', 2 => 'True']);
        $this->assertSame(decision::NOTHING, $this->decide()->status);
        $this->attempt([1 => 'True', 2 => 'False']);
        $this->assertSame(['Energy'], $this->topics_of($this->decide()->path));
    }

    public function test_lower_passing_grade_reaches_somebody_who_waits(): void {
        $this->switch_on();
        $this->set_passing_grade(8);
        $this->attempt([1 => 'False', 2 => 'True']);
        $this->assertTrue($this->decide()->blocks);
        $this->set_passing_grade(6);
        $this->assertFalse($this->decide()->blocks);
    }

    public function test_exactly_the_passing_grade_is_enough(): void {
        $this->switch_on();
        $this->set_passing_grade(6.66667);
        $this->attempt([1 => 'False', 2 => 'True']);
        $this->assertFalse($this->decide()->blocks);
    }

    public function test_marks_hidden_makes_the_passing_grade_silent(): void {
        $this->switch_on();
        $this->set_passing_grade(6);
        $this->set_review(['reviewmarks' => 0]);
        // A missing path would tell that the grade was high enough.
        $this->attempt([1 => 'False', 2 => 'True']);
        $this->assertSame(['Motion'], $this->topics_of($this->decide()->path));
    }

    public function test_right_and_wrong_hidden_gives_everybody_the_same(): void {
        $this->switch_on();
        $this->set_review(['reviewcorrectness' => 0, 'reviewmarks' => 0]);
        $this->attempt([1 => 'True', 2 => 'True']);
        $perfect = $this->decide();
        $this->attempt([1 => 'False', 2 => 'False']);
        $poor = $this->decide();
        $this->assertSame(['Motion', 'Energy'], $this->topics_of($perfect->path));
        $this->assertSame($this->topics_of($perfect->path), $this->topics_of($poor->path));
        $this->assertTrue($perfect->blocks);
        $this->assertSame($perfect->left, $poor->left);
    }

    public function test_answers_still_being_marked(): void {
        global $DB;
        $this->switch_on();
        $attempt = $this->attempt([1 => 'False', 2 => 'False']);
        $DB->set_field('quiz_attempts', 'state', quiz_attempt::SUBMITTED, ['id' => $attempt->id]);
        $decision = $this->decide();
        $this->assertSame(decision::MARKING, $decision->status);
        $this->assertTrue($decision->blocks);
        $this->assertNull($decision->path);
        $this->assertStringContainsString('being marked', $this->prevented());
        $exemptions = new exemptions((int) $this->quiz->id, (int) $this->course->id);
        $exemptions->add(new exemption(0, (int) $this->mara->id, 0, exemption::FREE, 0, 0, 'Was ill'));
        $this->assertFalse($this->decide()->blocks);
        $exemptions->delete(array_key_first($exemptions->all()));
        $this->assertTrue($this->decide()->blocks);
        // A task that does not run must not keep people out.
        $this->assertFalse($this->decide(time() + 2 * HOURSECS)->blocks);
    }

    public function test_an_answer_waits_for_a_person(): void {
        $question = $this->getDataGenerator()->get_plugin_generator('core_question')
            ->create_question('essay', 'plain', ['category' => $this->motion->id]);
        $this->place($question, 1, $this->quiz);
        $this->switch_on();
        $attempt = $this->attempt([1 => 'False', 2 => 'True', 3 => 'Ice has little friction.']);
        $decision = $this->decide();
        $this->assertSame(decision::WAITING, $decision->status);
        $this->assertFalse($decision->blocks);
        $this->assertSame('', $this->prevented());

        $this->setAdminUser();
        $attemptobj = quiz_attempt::create($attempt->id);
        $quba = $attemptobj->get_question_usage();
        $quba->manual_grade(3, '', 1, FORMAT_HTML);
        \question_engine::save_questions_usage_by_activity($quba);
        $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $attemptobj->get_quizobj()->get_grade_calculator()->recompute_all_attempt_sumgrades();
        $this->assertSame(decision::REVISE, $this->decide()->status);
    }

    public function test_opens_anyway_after_days(): void {
        $this->switch_on(settings::WORKFIRST, ['opensafter' => 2]);
        $attempt = $this->attempt([1 => 'False', 2 => 'True']);
        $decision = $this->decide();
        $this->assertTrue($decision->blocks);
        $this->assertEquals($attempt->timefinish + 2 * DAYSECS, $decision->opens);
        $this->assertTrue($this->decide($decision->opens - 1)->blocks);
        $later = $this->decide($decision->opens);
        $this->assertFalse($later->blocks);
        // The topics are still there for those who want them.
        $this->assertSame(1, $later->left);
    }

    public function test_never_opens_by_itself(): void {
        $this->switch_on(settings::WORKFIRST, ['opensafter' => 0]);
        $this->attempt([1 => 'False', 2 => 'True']);
        $this->assertTrue($this->decide(time() + YEARSECS)->blocks);
        $this->assertStringNotContainsString('anyway', $this->prevented());
    }

    public function test_gentle_offers_without_waiting(): void {
        $this->switch_on(settings::GENTLE);
        $this->attempt([1 => 'False', 2 => 'True']);
        $decision = $this->decide();
        $this->assertSame(decision::REVISE, $decision->status);
        $this->assertFalse($decision->blocks);
        $this->assertSame('', $this->prevented());
        $quizobj = quiz_settings::create((int) $this->quiz->id, (int) $this->mara->id);
        $texts = implode(' ', $quizobj->get_access_manager(time())->describe_rules());
        $this->assertStringContainsString('there is one topic to look at again', $texts);
    }

    public function test_starts_after_a_later_attempt(): void {
        $this->switch_on(settings::WORKFIRST, ['startafter' => 2]);
        $this->attempt([1 => 'False', 2 => 'False']);
        $this->assertSame(decision::NOTHING, $this->decide()->status);
        $this->attempt([1 => 'False', 2 => 'False']);
        $this->assertSame(decision::REVISE, $this->decide()->status);
    }

    public function test_hidden_and_deleted_material_opens_the_quiz(): void {
        $this->switch_on();
        $this->attempt([1 => 'False', 2 => 'False']);
        $this->assertSame(2, $this->decide()->left);
        set_coursemodule_visible($this->energypage, 0);
        get_fast_modinfo(0, 0, true);
        $this->assertSame(1, $this->decide()->left);
        $this->delete_activity($this->motionpage);
        get_fast_modinfo(0, 0, true);
        $decision = $this->decide();
        $this->assertFalse($decision->blocks);
        $this->assertSame(decision::NOTHING, $decision->status);
        $this->assertSame('', $this->prevented());
        // Shown again, it counts again.
        set_coursemodule_visible($this->energypage, 1);
        get_fast_modinfo(0, 0, true);
        $this->assertTrue($this->decide()->blocks);
    }

    /**
     * Gives an attempt other marks, as a regrade does.
     *
     * @param \stdClass $attempt the attempt
     * @param array $fractions number of the place => share of the marks
     */
    private function regrade(\stdClass $attempt, array $fractions): void {
        global $DB;
        $this->setAdminUser();
        $quba = \question_engine::load_questions_usage_by_activity($attempt->uniqueid);
        foreach ($fractions as $slot => $fraction) {
            $quba->manual_grade($slot, '', $fraction * $quba->get_question_max_mark($slot), FORMAT_HTML);
        }
        \question_engine::save_questions_usage_by_activity($quba);
        $changed = ['sumgrades' => $quba->get_total_mark(), 'timemodified' => $attempt->timemodified + 10];
        $DB->update_record('quiz_attempts', ['id' => $attempt->id] + $changed);
    }

    public function test_regrade_from_fail_to_pass_and_back(): void {
        $this->switch_on();
        $attempt = $this->attempt([1 => 'False', 2 => 'False']);
        $this->assertTrue($this->decide()->blocks);
        $this->regrade($attempt, [1 => 1, 2 => 1]);
        $this->assertSame(decision::NOTHING, $this->decide()->status);
        $this->assertSame('', $this->prevented());
        $attempt->timemodified += 10;
        $this->regrade($attempt, [1 => 0, 2 => 1]);
        $decision = $this->decide();
        $this->assertTrue($decision->blocks);
        $this->assertSame(['Motion'], $this->topics_of($decision->path));
    }

    public function test_regrade_keeps_what_was_done(): void {
        $this->switch_on();
        $attempt = $this->attempt([1 => 'False', 2 => 'False']);
        $energy = current($this->decide()->path->stops);
        paths::opened($energy, time());
        paths::done($energy, '', time());
        $this->regrade($attempt, [1 => 0, 2 => 1]);
        $decision = $this->decide();
        $this->assertSame(1, $decision->left);
        $this->assertEqualsCanonicalizing(['Energy', 'Motion'], $this->topics_of($decision->path));
    }

    public function test_harder_setting_does_not_reach_somebody_in_the_middle(): void {
        $this->switch_on(settings::WORKFIRST, ['opensafter' => 2]);
        $this->attempt([1 => 'False', 2 => 'True']);
        $before = $this->decide();
        $this->switch_on(settings::MASTERY);
        $after = $this->decide();
        $this->assertSame($before->opens, $after->opens);
        $this->assertSame(settings::PROOF_OPENED, $after->path->proof);
        $this->switch_on(settings::WORKFIRST, ['opensafter' => 1]);
        $this->assertSame($before->opens - DAYSECS, $this->decide()->opens);
        // And switching the waiting off frees everybody at once.
        $this->switch_on(settings::GENTLE);
        $this->assertFalse($this->decide()->blocks);
    }

    public function test_asked_twice_makes_one_path(): void {
        global $DB;
        $this->switch_on();
        $this->attempt([1 => 'False', 2 => 'False']);
        $first = $this->decide()->path;
        $this->assertSame($first->id, $this->decide()->path->id);
        $this->assertSame(1, $DB->count_records('quizaccess_revise_path'));
        $this->assertSame(2, $DB->count_records('quizaccess_revise_stop'));
    }

    public function test_next_round_takes_the_next_material(): void {
        $this->add_material($this->motion, $this->add_page('Pushing a cart'));
        $this->switch_on();
        $this->attempt([1 => 'False', 2 => 'True']);
        $this->assertSame($this->motionpage, current($this->decide()->path->stops)->material->cmid);
        $this->attempt([1 => 'False', 2 => 'True']);
        $this->assertNotSame($this->motionpage, current($this->decide()->path->stops)->material->cmid);
    }

    public function test_preview_and_last_allowed_attempt(): void {
        global $DB;
        $this->switch_on();
        $attempt = $this->attempt([1 => 'False', 2 => 'False']);
        $DB->set_field('quiz', 'attempts', 1, ['id' => $this->quiz->id]);
        // Nothing waits when there is no next attempt, and the topics stay as a list.
        $this->assertStringNotContainsString('Before attempt', $this->prevented());
        $this->assertSame(0, $this->student_page()->next_attempt());
        $this->assertCount(2, $this->student_page()->stops());
        $DB->set_field('quiz_attempts', 'preview', 1, ['id' => $attempt->id]);
        $quizobj = quiz_settings::create((int) $this->quiz->id, (int) $this->mara->id);
        $gate = new gate($quizobj, store::of_quiz($quizobj->get_quiz()), (int) $this->mara->id);
        $row = $DB->get_record('quiz_attempts', ['id' => $attempt->id]);
        $this->assertSame(decision::NOTHING, $gate->decide($row, time())->status);
    }

    public function test_an_error_lets_people_pass(): void {
        global $CFG, $DB;
        $this->switch_on();
        $this->attempt([1 => 'False', 2 => 'False']);
        $CFG->lock_factory = '\\no\\such\\factory';
        // The test itself may run inside of a transaction.
        $before = $DB->is_transaction_started();
        $this->assertSame('', $this->prevented());
        $this->assertDebuggingCalled();
        $this->assertSame($before, $DB->is_transaction_started());
    }

    public function test_deleted_attempt_takes_its_path_along(): void {
        global $DB;
        $this->switch_on();
        $attempt = $this->attempt([1 => 'False', 2 => 'False']);
        $this->decide();
        $this->setAdminUser();
        quiz_delete_attempt($attempt, $DB->get_record('quiz', ['id' => $this->quiz->id]));
        $this->assertSame(0, $DB->count_records('quizaccess_revise_path'));
        $this->assertSame(0, $DB->count_records('quizaccess_revise_stop'));
    }

    public function test_course_reset_removes_paths(): void {
        global $DB;
        $this->switch_on();
        $this->attempt([1 => 'False', 2 => 'False']);
        $this->decide();
        $this->setAdminUser();
        reset_course_userdata((object) ['id' => $this->course->id, 'courseid' => $this->course->id, 'reset_quiz_attempts' => 1]);
        $this->assertSame(0, $DB->count_records('quizaccess_revise_path'));
        $this->assertSame(0, $DB->count_records('quizaccess_revise_stop'));
        $this->assertSame(2, $DB->count_records('quizaccess_revise_topic'));
    }

    public function test_web_service_refuses_with_the_reason(): void {
        $this->switch_on();
        $this->attempt([1 => 'False', 2 => 'False']);
        $this->setUser($this->mara);
        $result = \mod_quiz_external::start_attempt($this->quiz->id);
        $this->assertEmpty($result['attempt']);
        $this->assertStringContainsString('Before attempt 2', $result['warnings'][0]['message']);
    }

    public function test_two_hundred_questions_in_sixty_topics(): void {
        global $DB;
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $contextid = \context_module::instance($this->quiz->cmid)->id;
        $answers = [1 => 'False', 2 => 'False'];
        for ($i = 1; $i <= 58; $i++) {
            $category = $questions->create_question_category(['contextid' => $contextid, 'name' => 'Topic ' . $i]);
            $this->add_question($category, 1);
            $this->add_material($category, $this->motionpage);
            $answers[] = 'False';
            for ($n = 0; $n < ($i <= 24 ? 3 : 2); $n++) {
                $this->add_question($category, 1);
                $answers[] = 'False';
            }
        }
        $this->assertCount(200, $answers);
        $this->switch_on();
        $this->attempt($answers);
        $this->assertCount(5, $this->decide()->path->stops);
        $before = $DB->perf_get_reads();
        $this->decide();
        // Later calls read the finished path, not the questions.
        $this->assertLessThan(25, $DB->perf_get_reads() - $before);
    }
}
