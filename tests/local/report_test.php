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
use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\output\report_view;
use quizaccess_revise\task\measure_effect;
use quizaccess_revise\tests\revise_testcase;

/**
 * The page for staff, the effect of a path, and people who are let through.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(report::class)]
#[CoversClass(report_view::class)]
#[CoversClass(effect::class)]
#[CoversClass(measure_effect::class)]
#[CoversClass(exemptions::class)]
#[CoversClass(exemption::class)]
#[CoversClass(access::class)]
#[CoversClass(gate::class)]
#[CoversClass(\quizaccess_revise\observers::class)]
#[CoversClass(\quizaccess_revise\hook_callbacks::class)]
#[CoversClass(\quizaccess_revise\form\exempt_form::class)]
final class report_test extends revise_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->add_question($this->motion);
        $this->add_question($this->energy);
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $this->add_material($this->energy, $this->add_page('Energy of a spring'));
    }

    /**
     * The quiz as the signed-in person sees it.
     *
     * @return \cm_info
     */
    private function cm(): \cm_info {
        return get_fast_modinfo($this->course->id)->get_cm($this->quiz->cmid);
    }

    /**
     * One attempt with its path.
     *
     * @param array $answers the answers
     * @param \stdClass|null $user somebody else than Mara
     * @return \stdClass the attempt
     */
    private function round(array $answers, ?\stdClass $user = null): \stdClass {
        $user ??= $this->mara;
        $attempt = $this->attempt($answers, $user);
        $quizobj = quiz_settings::create((int) $this->quiz->id, (int) $user->id);
        (new gate($quizobj, store::of_quiz($quizobj->get_quiz()), (int) $user->id))->decide($attempt, time());
        return $attempt;
    }

    /**
     * Mara or somebody else is let through.
     *
     * @param string $kind kind of the exemption
     * @param array $values other values
     */
    private function exempt(string $kind, array $values = []): void {
        $values += ['userid' => (int) $this->mara->id, 'groupid' => 0, 'attemptid' => 0, 'stops' => 0];
        (new exemptions((int) $this->quiz->id, (int) $this->course->id))->add(new exemption(
            0,
            $values['userid'],
            $values['groupid'],
            $kind,
            $values['attemptid'],
            $values['stops'],
            'Was ill',
        ));
    }

    public function test_effect_of_a_path(): void {
        $this->switch_on();
        $this->round([1 => 'False', 2 => 'False']);
        $report = new report($this->cm());
        $this->assertEquals([0, 0], array_column($report->topics(), 'known'));
        $second = $this->round([1 => 'True', 2 => 'False']);
        $this->runAdhocTasks(measure_effect::class);
        $topics = array_column($report->topics(), null, 'name');
        $this->assertEquals([1, 1, 1], [$topics['Motion']->people, $topics['Motion']->known, $topics['Motion']->better]);
        $this->assertEquals([1, 1, 0], [$topics['Energy']->people, $topics['Energy']->known, $topics['Energy']->better]);

        // Without the second attempt nobody knows any more.
        $quizobj = quiz_settings::create((int) $this->quiz->id);
        quiz_delete_attempt($second->id, $quizobj->get_quiz());
        $this->assertEquals([0, 0], array_column($report->topics(), 'known'));
    }

    public function test_new_marks_change_the_effect(): void {
        $this->switch_on();
        $this->round([1 => 'False', 2 => 'True']);
        $second = $this->round([1 => 'False', 2 => 'True']);
        $this->runAdhocTasks(measure_effect::class);
        $this->assertEquals([0], array_column((new report($this->cm()))->topics(), 'better'));
        $quba = \question_engine::load_questions_usage_by_activity($second->uniqueid);
        $quba->manual_grade(1, '', 1, FORMAT_HTML);
        \question_engine::save_questions_usage_by_activity($quba);
        \mod_quiz\event\attempt_regraded::create([
            'objectid' => $second->id,
            'relateduserid' => $second->userid,
            'courseid' => $this->course->id,
            'context' => \context_module::instance($this->quiz->cmid),
            'other' => ['quizid' => $this->quiz->id],
        ])->trigger();
        $this->runAdhocTasks(measure_effect::class);
        $this->assertEquals([1], array_column((new report($this->cm()))->topics(), 'better'));
    }

    public function test_hidden_results_are_not_counted(): void {
        $this->switch_on();
        $this->set_review(['reviewcorrectness' => 0, 'reviewmarks' => 0]);
        $this->round([1 => 'True', 2 => 'True']);
        $report = new report($this->cm());
        $this->assertSame([], $report->topics());
        $this->assertTrue($report->has_hidden());
        $this->assertCount(1, $report->people(time()));
    }

    public function test_material_that_helps_little(): void {
        global $DB;
        $this->switch_on();
        foreach (range(1, 5) as $number) {
            $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $this->round([1 => 'False', 2 => 'True'], $user);
            $DB->set_field('quizaccess_revise_stop', 'timeopened', time());
            $this->attempt([1 => $number === 1 ? 'True' : 'False', 2 => 'True'], $user);
        }
        $this->runAdhocTasks(measure_effect::class);
        $rows = array_values((new report($this->cm()))->materials());
        $this->assertCount(1, $rows);
        $this->assertEquals([5, 5, 1], [$rows[0]->people, $rows[0]->known, $rows[0]->better]);
        $this->assertTrue(report::helps_little($rows[0]));
        $this->assertFalse(report::helps_little((object) ['known' => 4, 'better' => 0]));
        $this->assertFalse(report::helps_little((object) ['known' => 6, 'better' => 3]));
    }

    public function test_people_who_are_stuck(): void {
        $this->switch_on();
        $this->round([1 => 'False', 2 => 'True']);
        $report = new report($this->cm());
        $row = array_values($report->people(time()))[0];
        $this->assertFalse($row->stuck);
        $this->assertTrue(array_values($report->people(time() + 8 * DAYSECS))[0]->stuck);
        $this->round([1 => 'False', 2 => 'True']);
        $this->round([1 => 'False', 2 => 'True']);
        $people = array_values($report->people(time()));
        $this->assertCount(1, $people);
        $this->assertEquals(3, $people[0]->attempt);
        $this->assertSame(['Motion'], $people[0]->again);
    }

    public function test_groups_hide_students_everywhere(): void {
        global $DB, $OUTPUT, $PAGE;
        $this->switch_on();
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $this->course->id]);
        $jon = $generator->create_and_enrol($this->course, 'student');
        groups_add_member($group->id, $jon->id);
        $this->round([1 => 'False', 2 => 'True']);
        $this->round([1 => 'False', 2 => 'True'], $jon);
        $this->exempt(exemption::FREE);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->quiz->cmid]);
        rebuild_course_cache($this->course->id, true);

        $tutor = $generator->create_and_enrol($this->course, 'teacher');
        $this->setUser($tutor);
        $report = new report($this->cm());
        $this->assertSame([], $report->people(time()));
        $this->assertSame([], $report->topics());
        $this->assertFalse(access::can_see_student($this->cm(), (int) $jon->id));
        $this->assertFalse(access::can_see_group($this->cm(), (int) $group->id));

        groups_add_member($group->id, $tutor->id);
        $report = new report($this->cm());
        $this->assertEquals([$jon->id], array_column($report->people(time()), 'userid'));
        $this->assertEquals([1], array_column($report->topics(), 'people'));
        $this->assertTrue(access::can_see_student($this->cm(), (int) $jon->id));
        $this->assertFalse(access::can_see_student($this->cm(), (int) $this->mara->id));
        $PAGE = new \moodle_page();
        $PAGE->set_cm($this->cm());
        $page = teacher_page::open($this->cm(), 'report', 'report', [], access::VIEW);
        $data = (new report_view($page, 0, time()))->export_for_template($OUTPUT);
        $this->assertSame([], $data['exemptions']);
        $this->assertCount(1, $data['people']);
    }

    public function test_settings_count_only_people_one_may_see(): void {
        global $DB;
        $this->switch_on();
        $this->round([1 => 'False', 2 => 'True']);
        $this->round([1 => 'False', 2 => 'True']);
        // Two rounds, and the older path was never finished: still one student.
        $this->assertSame(1, paths::count_open($this->cm()));
        $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->quiz->cmid]);
        rebuild_course_cache($this->course->id, true);
        $tutor = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->setUser($tutor);
        $this->assertSame(0, paths::count_open($this->cm()));
    }

    public function test_suspended_people_are_left_out(): void {
        global $DB;
        $this->switch_on();
        $this->round([1 => 'False', 2 => 'True']);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->mara->id]);
        $this->assertSame([], (new report($this->cm()))->people(time()));
    }

    public function test_student_is_refused(): void {
        $this->setUser($this->mara);
        $this->expectException(\required_capability_exception::class);
        access::require_right(access::VIEW, \context_module::instance($this->quiz->cmid));
    }

    public function test_let_through_once(): void {
        $this->switch_on(settings::MASTERY);
        $attempt = $this->round([1 => 'False', 2 => 'False']);
        $this->assertTrue($this->decide()->blocks);
        $this->exempt(exemption::ONCE, ['attemptid' => (int) $attempt->id]);
        $decision = $this->decide();
        $this->assertFalse($decision->blocks);
        $this->assertCount(2, $decision->path->stops);
        $this->round([1 => 'False', 2 => 'False']);
        $this->assertTrue($this->decide()->blocks);
    }

    public function test_shorter_path_in_the_middle(): void {
        $this->switch_on(settings::MASTERY);
        $this->round([1 => 'False', 2 => 'False']);
        $this->assertSame(['Motion', 'Energy'], $this->topics_of($this->decide()->path));
        $this->exempt(exemption::SHORT, ['stops' => 1]);
        $this->assertSame(['Motion'], $this->topics_of($this->decide()->path));
    }

    public function test_group_never_waits(): void {
        global $DB;
        $this->switch_on(settings::MASTERY);
        $this->round([1 => 'False', 2 => 'False']);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->exempt(exemption::FREE, ['userid' => 0, 'groupid' => (int) $group->id]);
        $this->assertTrue($this->decide()->blocks);
        groups_add_member($group->id, $this->mara->id);
        $this->assertFalse($this->decide()->blocks);
        groups_delete_group($group->id);
        $this->assertSame(0, $DB->count_records('quizaccess_revise_exempt'));
        $this->assertTrue($this->decide()->blocks);
    }

    public function test_newer_decision_replaces_the_older(): void {
        $this->exempt(exemption::SHORT, ['stops' => 2]);
        $this->exempt(exemption::FREE);
        $this->exempt(exemption::ONCE, ['attemptid' => 5]);
        $exemptions = new exemptions((int) $this->quiz->id, (int) $this->course->id);
        $this->assertEqualsCanonicalizing([exemption::FREE, exemption::ONCE], array_column($exemptions->all(), 'kind'));
    }

    public function test_reset_removes_what_belonged_to_an_attempt(): void {
        global $DB;
        $this->switch_on();
        $attempt = $this->round([1 => 'False', 2 => 'False']);
        $this->exempt(exemption::ONCE, ['attemptid' => (int) $attempt->id]);
        $this->exempt(exemption::FREE);
        $data = ['id' => $this->course->id, 'courseid' => $this->course->id, 'reset_quiz_attempts' => 1];
        reset_course_userdata((object) ($data + ['timeshift' => 0]));
        $this->assertSame([exemption::FREE], array_values($DB->get_records_menu('quizaccess_revise_exempt', [], '', 'id, kind')));
    }

    public function test_form_refuses_what_makes_no_sense(): void {
        $this->switch_on();
        $form = new \quizaccess_revise\form\exempt_form(null, ['cm' => $this->cm(), 'maxstops' => 5]);
        $mara = (int) $this->mara->id;
        $this->assertArrayHasKey('userid', $form->validation(['kind' => exemption::FREE, 'reason' => 'x'], []));
        $this->assertArrayHasKey('kind', $form->validation(['userid' => $mara, 'kind' => exemption::ONCE, 'reason' => 'x'], []));
        $this->assertArrayHasKey('reason', $form->validation(['userid' => $mara, 'kind' => exemption::FREE, 'reason' => ' '], []));
        $teacher = ['userid' => (int) $this->teacher->id, 'kind' => exemption::FREE, 'reason' => 'x'];
        $this->assertArrayHasKey('userid', $form->validation($teacher, []));
        $this->assertSame([], $form->validation(['userid' => $mara, 'kind' => exemption::FREE, 'reason' => 'x'], []));
    }

    public function test_every_text_of_the_plugin_exists(): void {
        global $CFG;
        $root = $CFG->dirroot . '/mod/quiz/accessrule/revise';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $missing = [];
        foreach ($files as $file) {
            $known = in_array($file->getExtension(), ['php', 'mustache', 'js'], true);
            if (!$known || str_contains($file->getPathname(), '/tests/')) {
                continue;
            }
            $text = file_get_contents($file->getPathname());
            preg_match_all("/get_string\\(\\s*'([a-z0-9_:]+)',\\s*'quizaccess_revise'/", $text, $php);
            preg_match_all('/{{#str}}\\s*([a-z0-9_:]+),\\s*quizaccess_revise/', $text, $mustache);
            foreach ([...$php[1], ...$mustache[1]] as $key) {
                if (!get_string_manager()->string_exists($key, 'quizaccess_revise')) {
                    $missing[] = $key;
                }
            }
        }
        $this->assertSame([], $missing);
    }
}
