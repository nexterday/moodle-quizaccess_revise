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

use mod_quiz\access_manager;
use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\local\access;
use quizaccess_revise\local\settings;
use quizaccess_revise\tests\revise_testcase;

/**
 * Settings on the quiz form: who may change them, and what happens when they are missing.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\quizaccess_revise::class)]
#[CoversClass(local\access::class)]
final class rule_test extends revise_testcase {
    /**
     * Saves the quiz as the form would.
     *
     * @param array $fields fields of this plugin
     */
    private function save(array $fields): void {
        global $DB;
        $quiz = $DB->get_record('quiz', ['id' => $this->quiz->id]);
        $quiz->coursemodule = $this->quiz->cmid;
        access_manager::save_settings((object) ($fields + (array) $quiz));
    }

    /**
     * The stored row.
     *
     * @return \stdClass|false
     */
    private function stored(): \stdClass|false {
        global $DB;
        return $DB->get_record('quizaccess_revise', ['quizid' => $this->quiz->id]);
    }

    public function test_switched_on_and_off(): void {
        $this->assertFalse($this->stored());
        $this->save(['revise_enabled' => 1, 'revise_preset' => 'mastery']);
        $this->assertEquals(1, $this->stored()->enabled);
        $this->assertSame('mastery', settings::from_json($this->stored()->settings)->preset);
        $quizobj = quiz_settings::create($this->quiz->id);
        $this->assertContains('quizaccess_revise', $quizobj->get_access_manager(time())->get_active_rule_names());

        // Switched off, the choice is kept for the next time.
        $this->save(['revise_enabled' => 0]);
        $this->assertEquals(0, $this->stored()->enabled);
        $this->assertSame('mastery', settings::from_json($this->stored()->settings)->preset);
        $quizobj = quiz_settings::create($this->quiz->id);
        $this->assertNotContains('quizaccess_revise', $quizobj->get_access_manager(time())->get_active_rule_names());
    }

    public function test_never_used_leaves_no_row(): void {
        $this->save(['revise_enabled' => 0, 'revise_preset' => 'gentle']);
        $this->assertFalse($this->stored());
    }

    public function test_saved_without_the_fields_changes_nothing(): void {
        $this->save(['revise_enabled' => 1, 'revise_preset' => 'mastery']);
        $this->save([]);
        $this->assertEquals(1, $this->stored()->enabled);
    }

    public function test_right_is_needed(): void {
        $this->save(['revise_enabled' => 1, 'revise_preset' => 'mastery']);
        $this->setUser($this->teacher);
        $role = $this->getDataGenerator()->create_role();
        assign_capability('quizaccess/revise:manage', CAP_PROHIBIT, $role, \context_system::instance());
        role_assign($role, $this->teacher->id, \context_course::instance($this->course->id));
        $this->save(['revise_enabled' => 0]);
        $this->assertEquals(1, $this->stored()->enabled);
    }

    public function test_suspended_teacher_has_no_right_even_with_guest_access(): void {
        global $DB;
        $context = \context_module::instance($this->quiz->cmid);
        $this->setUser($this->teacher);
        $this->assertTrue(access::can_manage($context));

        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $this->course->id, 'enrol' => 'guest']);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->teacher->id]);
        $this->setUser($this->teacher);
        $this->assertTrue(has_capability('quizaccess/revise:manage', $context));
        $this->assertFalse(access::can_manage($context));
    }

    public function test_manager_without_enrolment_keeps_the_right(): void {
        global $DB;
        $manager = $this->getDataGenerator()->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, \context_system::instance());
        $this->setUser($manager);
        $this->assertTrue(access::can_manage(\context_module::instance($this->quiz->cmid)));
    }

    public function test_quiz_page_decides_once(): void {
        global $DB;
        $this->add_question($this->motion);
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $this->switch_on();
        $attempt = $this->attempt([1 => 'True']);
        $this->setUser($this->mara);
        $manager = \mod_quiz\quiz_settings::create($this->quiz->id, $this->mara->id)->get_access_manager(time());
        $manager->prevent_new_attempt(1, $attempt);
        $before = $DB->perf_get_reads();
        $manager->describe_rules();
        // The last attempt and whether another one is open, and nothing else.
        $this->assertLessThan(6, $DB->perf_get_reads() - $before);
    }

    public function test_deleted_with_the_quiz(): void {
        global $DB;
        $this->save(['revise_enabled' => 1]);
        quiz_delete_instance($this->quiz->id);
        $this->assertSame(0, $DB->count_records('quizaccess_revise'));
    }
}
