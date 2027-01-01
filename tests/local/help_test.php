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
use quizaccess_revise\output\path_view;
use quizaccess_revise\task\tell_staff;
use quizaccess_revise\task\tell_student;
use quizaccess_revise\tests\revise_testcase;

/**
 * Messages, the button for help, and the list after the last attempt.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(tell_staff::class)]
#[CoversClass(tell_student::class)]
#[CoversClass(\quizaccess_revise\task\attempt_task::class)]
#[CoversClass(\quizaccess_revise\observers::class)]
#[CoversClass(access::class)]
#[CoversClass(student_page::class)]
final class help_test extends revise_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->add_question($this->motion);
        $this->add_question($this->energy);
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
    }

    /**
     * One attempt that misses motion, with its path.
     */
    private function round(): void {
        $this->attempt([1 => 'False', 2 => 'True']);
        $this->decide();
    }

    /**
     * Runs the waiting tasks of one kind and returns the messages.
     *
     * @param string $class the task
     * @return \stdClass[]
     */
    private function messages(string $class): array {
        $sink = $this->redirectMessages();
        $this->runAdhocTasks($class);
        $messages = $sink->get_messages();
        $sink->close();
        return array_values(array_filter($messages, fn($message) => $message->component === 'quizaccess_revise'));
    }

    public function test_staff_hear_of_the_third_time_once(): void {
        global $DB;
        $DB->update_record('user', ['id' => $this->mara->id, 'firstname' => '<b>Ann</b>', 'lastname' => "O'Neill & Sons"]);
        $this->switch_on(settings::MASTERY);
        $this->round();
        $this->round();
        $this->assertSame([], $this->messages(tell_staff::class));
        $this->round();
        $this->decide();
        $messages = $this->messages(tell_staff::class);
        $this->assertCount(1, $messages);
        $this->assertEquals($this->teacher->id, $messages[0]->useridto);
        $this->assertStringContainsString('Motion', $messages[0]->fullmessage);
        $this->assertStringNotContainsString('<b>', $messages[0]->fullmessagehtml);
        $this->assertSame([], $this->messages(tell_staff::class));
    }

    public function test_staff_of_other_groups_hear_nothing(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->quiz->cmid]);
        rebuild_course_cache($this->course->id, true);
        $a = $generator->create_group(['courseid' => $this->course->id]);
        $b = $generator->create_group(['courseid' => $this->course->id]);
        $tutors = [];
        foreach ([$a->id, $b->id, 0] as $group) {
            $tutor = $generator->create_and_enrol($this->course, 'teacher');
            $tutors[] = $tutor->id;
            if ($group) {
                groups_add_member($group, $tutor->id);
            }
        }
        $cm = get_fast_modinfo($this->course->id)->get_cm($this->quiz->cmid);
        $everywhere = [$this->teacher->id];
        $this->assertEqualsCanonicalizing($everywhere, array_keys(access::staff_of($cm, (int) $this->mara->id)));
        groups_add_member($a->id, $this->mara->id);
        $this->assertEqualsCanonicalizing([...$everywhere, $tutors[0]], array_keys(access::staff_of($cm, (int) $this->mara->id)));
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $tutors[0]]);
        $this->assertEqualsCanonicalizing($everywhere, array_keys(access::staff_of($cm, (int) $this->mara->id)));
    }

    public function test_hidden_results_tell_staff_nothing(): void {
        $this->switch_on(settings::MASTERY);
        $this->set_review(['reviewcorrectness' => 0, 'reviewmarks' => 0]);
        for ($i = 0; $i < 4; $i++) {
            $this->round();
        }
        $this->assertSame([], $this->messages(tell_staff::class));
    }

    public function test_topics_everybody_got_do_not_count_as_missed(): void {
        global $DB;
        $this->switch_on(settings::MASTERY);
        $this->set_review(['reviewcorrectness' => 0, 'reviewmarks' => 0]);
        $this->round();
        $this->round();
        $quiz = $DB->get_record('quiz', ['id' => $this->quiz->id]);
        $shown = ['reviewcorrectness' => $this->quiz->reviewcorrectness, 'reviewmarks' => $this->quiz->reviewmarks];
        $this->set_review($shown);
        $this->round();
        $this->assertSame([], $this->messages(tell_staff::class));
        $this->assertNotSame($quiz->reviewmarks, $DB->get_field('quiz', 'reviewmarks', ['id' => $quiz->id]));
    }

    public function test_staff_hear_once_results_are_shown(): void {
        $this->switch_on(settings::MASTERY);
        $this->round();
        $this->round();
        $shown = ['reviewcorrectness' => $this->quiz->reviewcorrectness, 'reviewmarks' => $this->quiz->reviewmarks];
        $this->set_review(['reviewcorrectness' => 0, 'reviewmarks' => 0]);
        $this->round();
        $this->assertSame([], $this->messages(tell_staff::class));
        $this->set_review($shown);
        $this->decide();
        $this->assertCount(1, $this->messages(tell_staff::class));
    }

    /**
     * An attempt with an essay that waits for its marks.
     *
     * @return \stdClass the attempt
     */
    private function attempt_with_essay(): \stdClass {
        $question = $this->getDataGenerator()->get_plugin_generator('core_question')
            ->create_question('essay', 'plain', ['category' => $this->motion->id]);
        $this->place($question, 1, $this->quiz);
        $this->switch_on();
        return $this->attempt([1 => 'True', 2 => 'True', 3 => 'Ice has little friction.']);
    }

    /**
     * Marks the essay as staff do it.
     *
     * @param \stdClass $attempt the attempt
     */
    private function mark(\stdClass $attempt): void {
        $this->setAdminUser();
        $attemptobj = quiz_attempt::create($attempt->id);
        $quba = $attemptobj->get_question_usage();
        $quba->manual_grade(3, '', 0, FORMAT_HTML);
        \question_engine::save_questions_usage_by_activity($quba);
        $attemptobj->get_quizobj()->get_grade_calculator()->recompute_all_attempt_sumgrades();
        \mod_quiz\event\question_manually_graded::create([
            'objectid' => $attemptobj->get_question_attempt(3)->get_question_id(),
            'courseid' => $this->course->id,
            'context' => \context_module::instance($this->quiz->cmid),
            'other' => ['quizid' => $this->quiz->id, 'attemptid' => $attempt->id, 'slot' => 3],
        ])->trigger();
    }

    public function test_student_hears_once_after_marking(): void {
        $attempt = $this->attempt_with_essay();
        $this->assertSame(decision::WAITING, $this->decide()->status);
        $this->mark($attempt);
        $messages = $this->messages(tell_student::class);
        $this->assertCount(1, $messages);
        $this->assertEquals($this->mara->id, $messages[0]->useridto);
        $this->assertStringContainsString('path.php', $messages[0]->contexturl);
        $this->mark($attempt);
        $this->assertSame([], $this->messages(tell_student::class));
    }

    public function test_student_hears_nothing_while_results_are_hidden(): void {
        $attempt = $this->attempt_with_essay();
        $this->set_review(['reviewcorrectness' => 0, 'reviewmarks' => 0]);
        $this->mark($attempt);
        $this->assertSame([], $this->messages(tell_student::class));
    }

    public function test_suspended_student_hears_nothing(): void {
        global $DB;
        $attempt = $this->attempt_with_essay();
        $this->mark($attempt);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->mara->id]);
        $this->assertSame([], $this->messages(tell_student::class));
    }

    public function test_help_only_the_second_time(): void {
        global $OUTPUT;
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id, 'name' => 'Ask & answer']);
        $this->switch_on(settings::WORKFIRST, ['help' => $forum->cmid]);
        $this->round();
        $page = $this->student_page();
        $this->assertNull($page->help($page->current(0)));
        $this->round();
        $page = $this->student_page();
        $this->assertEquals($forum->cmid, $page->help($page->current(0))->id);
        $help = (new path_view($page, 0))->export_for_template($OUTPUT)['stops'][0]['panel']['help'];
        $this->assertSame('Ask & answer', $help['name']);
        $this->assertTrue($help['prefill']);

        set_coursemodule_visible($forum->cmid, 0);
        $page = $this->student_page();
        $this->assertNull($page->help($page->current(0)));
    }

    public function test_choice_for_help_survives_another_preset(): void {
        $old = settings::from_preset(settings::WORKFIRST)->with(['help' => 12]);
        $this->assertFalse($old->is_changed());
        $new = \quizaccess_revise\form\quiz_fields::read((object) ['revise_preset' => settings::MASTERY], $old);
        $this->assertSame(12, $new->help);
    }

    public function test_list_after_the_last_attempt(): void {
        global $DB, $OUTPUT;
        $DB->set_field('quiz', 'attempts', 1, ['id' => $this->quiz->id]);
        $this->switch_on();
        $this->round();
        $data = (new path_view($this->student_page(), 0))->export_for_template($OUTPUT);
        $this->assertNull($data['next']);
        $this->assertStringContainsString('stays here for revising', $data['lines'][0]);
        $DB->update_record('quiz', ['id' => $this->quiz->id, 'attempts' => 0, 'timeclose' => time() - 5]);
        $this->assertTrue($this->student_page()->is_over());
    }
}
