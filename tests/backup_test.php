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

use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\local\exemption;
use quizaccess_revise\local\exemptions;
use quizaccess_revise\local\paths;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\store;
use quizaccess_revise\local\topic_map;
use quizaccess_revise\tests\revise_testcase;

/**
 * Copies, backups and restores of a quiz with this rule.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\backup_quizaccess_revise_subplugin::class)]
#[CoversClass(\restore_quizaccess_revise_subplugin::class)]
final class backup_test extends revise_testcase {
    /** @var int a book with a chapter about friction */
    private int $book;
    /** @var int the chapter */
    private int $chapter;
    /** @var int a page */
    private int $page;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $this->add_question($this->motion);
        $this->add_question($this->energy);
        $generator = $this->getDataGenerator();
        $book = $generator->create_module('book', ['course' => $this->course->id, 'name' => 'Forces']);
        $this->book = (int) $book->cmid;
        $this->chapter = (int) $generator->get_plugin_generator('mod_book')
            ->create_chapter(['bookid' => $book->id, 'title' => 'Friction'])->id;
        $this->page = $this->add_page('Energy of a spring');
        $this->add_material($this->motion, $this->book, ['part' => $this->chapter, 'name' => 'Forces > Friction']);
        $check = ['question' => 'What is stored?', 'answers' => ['Energy', 'Heat']];
        $this->add_material($this->energy, $this->page, $check + ['name' => 'Energy of a spring']);
        $this->switch_on(settings::MASTERY, ['help' => $this->page, 'maxstops' => 4]);
    }

    /**
     * Backs up and restores.
     *
     * @param int $cmid one activity, 0 for the whole course
     * @param \stdClass|null $target course to restore into, a new one when left out
     * @param bool $users with user data
     * @param bool $anonymous without names
     * @param int|null $userid who restores, the administrator when left out
     * @return \stdClass the restored quiz, with cmid
     */
    private function restore(
        int $cmid = 0,
        ?\stdClass $target = null,
        bool $users = false,
        bool $anonymous = false,
        ?int $userid = null,
    ): \stdClass {
        global $DB, $USER;
        $before = (int) $DB->get_field_sql('SELECT MAX(id) FROM {quiz}');
        $type = $cmid ? \backup::TYPE_1ACTIVITY : \backup::TYPE_1COURSE;
        $controller = new \backup_controller(
            $type,
            $cmid ?: $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
        );
        $controller->get_plan()->get_setting('users')->set_value($users);
        if ($anonymous) {
            $controller->get_plan()->get_setting('anonymize')->set_value(true);
        }
        $controller->execute_plan();
        $file = $controller->get_results()['backup_destination'];
        $controller->destroy();
        $folder = 'revise' . random_string(8);
        $file->extract_to_pathname(
            get_file_packer('application/vnd.moodle.backup'),
            make_backup_temp_directory($folder),
        );
        $target ??= $this->getDataGenerator()->create_course();
        $controller = new \restore_controller(
            $folder,
            $target->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $userid ?? $USER->id,
            \backup::TARGET_EXISTING_ADDING,
        );
        $controller->execute_precheck();
        $controller->execute_plan();
        $controller->destroy();
        $quiz = $DB->get_record_select('quiz', 'id > ?', [$before], '*', MUST_EXIST);
        $quiz->cmid = get_coursemodule_from_instance('quiz', $quiz->id)->id;
        return $quiz;
    }

    /**
     * Number of an activity in a course.
     *
     * @param int $courseid the course
     * @param string $name its name
     * @return int
     */
    private function activity(int $courseid, string $name): int {
        foreach (get_fast_modinfo($courseid)->get_cms() as $cm) {
            if ($cm->name === $name) {
                return (int) $cm->id;
            }
        }
        return 0;
    }

    /**
     * Topics of a quiz by name.
     *
     * @param \stdClass $quiz the quiz
     * @param string $source where they come from
     * @return local\topic[]
     */
    private function topics(\stdClass $quiz, string $source = settings::TOPICS_CATEGORY): array {
        return array_column((new topic_map((int) $quiz->id, $source))->stored(), null, 'name');
    }

    public function test_whole_course_with_students(): void {
        global $DB;
        $attempt = $this->attempt([1 => 'False', 2 => 'False']);
        $path = $this->decide()->path;
        $stop = array_values($path->stops)[0];
        paths::opened($stop, 1000);
        paths::done($stop, 'I forgot that v<c & p<0.05.', 2000);
        $DB->set_field('quizaccess_revise_stop', 'better', 1, ['id' => $stop->id]);
        $this->setUser($this->teacher);
        $exemptions = new exemptions((int) $this->quiz->id, (int) $this->course->id);
        $exemptions->add(new exemption(0, (int) $this->mara->id, 0, exemption::ONCE, (int) $attempt->id, 0, 'Was ill, p<0.05'));
        $this->setAdminUser();

        $new = $this->restore(0, null, true);
        [$enabled, $settings] = store::load((int) $new->id);
        $this->assertTrue($enabled);
        $this->assertSame([settings::MASTERY, 4], [$settings->preset, $settings->maxstops]);
        $page = $this->activity((int) $new->course, 'Energy of a spring');
        $this->assertSame($page, $settings->help);

        $topics = $this->topics($new);
        $motion = array_values($topics['Motion']->materials)[0];
        $this->assertSame($this->activity((int) $new->course, 'Forces'), $motion->cmid);
        $this->assertNotEquals($this->chapter, $motion->part);
        $this->assertSame('Friction', $DB->get_field('book_chapters', 'title', ['id' => $motion->part]));
        $energy = array_values($topics['Energy']->materials)[0];
        $this->assertSame([$page, 'What is stored?', ['Energy', 'Heat']], [$energy->cmid, $energy->question, $energy->answers]);

        $newattempt = $DB->get_record('quiz_attempts', ['quiz' => $new->id], '*', MUST_EXIST);
        $newpath = paths::find((int) $newattempt->id);
        $this->assertSame(['Motion', 'Energy'], $this->topics_of($newpath));
        $first = array_values($newpath->stops)[0];
        $this->assertSame([1000, 2000, 'I forgot that v<c & p<0.05.'], [$first->timeopened, $first->timedone, $first->answer]);
        $this->assertSame($motion->id, $first->material->id);
        $this->assertEquals(1, $DB->get_field('quizaccess_revise_stop', 'better', ['id' => $first->id]));
        $row = $DB->get_record('quizaccess_revise_exempt', ['quizid' => $new->id], '*', MUST_EXIST);
        $expected = [$newattempt->id, $this->teacher->id, 'Was ill, p<0.05'];
        $this->assertEquals($expected, [$row->attemptid, $row->usermodified, $row->reason]);
    }

    public function test_without_students(): void {
        global $DB;
        $this->attempt([1 => 'False', 2 => 'False']);
        $this->decide();
        $new = $this->restore();
        $this->assertCount(2, $this->topics($new));
        $this->assertFalse($DB->record_exists('quizaccess_revise_path', ['quizid' => $new->id]));
    }

    public function test_anonymous_backup_holds_no_written_texts(): void {
        global $DB;
        $attempt = $this->attempt([1 => 'False', 2 => 'False']);
        paths::done(array_values($this->decide()->path->stops)[0], 'Jon helped me.', 2000);
        (new exemptions((int) $this->quiz->id, (int) $this->course->id))
            ->add(new exemption(0, (int) $this->mara->id, 0, exemption::ONCE, (int) $attempt->id, 0, 'Was ill'));
        $new = $this->restore(0, null, true, true);
        $paths = $DB->get_records('quizaccess_revise_path', ['quizid' => $new->id]);
        $this->assertCount(1, $paths);
        $this->assertNotEquals($this->mara->id, reset($paths)->userid);
        $texts = $DB->get_records('quizaccess_revise_stop', ['pathid' => reset($paths)->id], '', 'id, answer');
        $this->assertSame('', implode('', array_column($texts, 'answer')));
        $this->assertSame('', $DB->get_field('quizaccess_revise_exempt', 'reason', ['quizid' => $new->id]));
    }

    public function test_copy_in_the_same_course_keeps_the_material(): void {
        $new = $this->restore((int) $this->quiz->cmid, $this->course);
        $topics = $this->topics($new);
        $motion = array_values($topics['Motion']->materials)[0];
        $this->assertSame([$this->book, $this->chapter], [$motion->cmid, $motion->part]);
        $this->assertSame($this->page, store::load((int) $new->id)[1]->help);
    }

    public function test_quiz_alone_in_another_course(): void {
        $new = $this->restore((int) $this->quiz->cmid);
        $motion = array_values($this->topics($new)['Motion']->materials)[0];
        $this->assertSame([0, 0, 'Forces > Friction'], [$motion->cmid, $motion->part, $motion->name]);
        $this->assertSame(0, store::load((int) $new->id)[1]->help);
    }

    public function test_topics_by_hand_and_tags(): void {
        global $DB;
        $places = array_values($this->places());
        $hand = new topic_map((int) $this->quiz->id, settings::TOPICS_HAND);
        $hand->save_by_hand(0, 'Springs', [$places[1]->slotid]);
        $this->tag(array_key_first($places[0]->questions), 'Friction');
        $tags = new topic_map((int) $this->quiz->id, settings::TOPICS_TAG);
        $found = topic_map::occurring($this->places(), settings::TOPICS_TAG);
        $tags->ensure(0, array_key_first($found), $this->places());

        // A number that means nothing here, as after a move to another site: the tag is found by its name.
        $DB->set_field('quizaccess_revise_topic', 'sourceid', 999999, ['source' => settings::TOPICS_TAG]);
        $new = $this->restore();
        $slotid = $DB->get_field('quiz_slots', 'id', ['quizid' => $new->id, 'slot' => 2]);
        $this->assertEquals([$slotid], $this->topics($new, settings::TOPICS_HAND)['Springs']->slotids);
        $this->assertSame(array_key_first($found), $this->topics($new, settings::TOPICS_TAG)['Friction']->sourceid);
    }

    public function test_values_nobody_could_choose(): void {
        global $DB;
        $this->attempt([1 => 'False', 2 => 'False']);
        $this->decide();
        $DB->set_field('quizaccess_revise_path', 'state', 'free');
        $DB->set_field('quizaccess_revise', 'settings', '{"format":1,"preset":"mastery","maxstops":9999,"proof":"none"}');
        $DB->set_field('quizaccess_revise_material', 'checkanswers', '{"a":{"b":1}}');
        $DB->set_field('quizaccess_revise_material', 'minutes', 9000);
        $DB->set_field('quizaccess_revise_topic', 'source', 'evil', ['name' => 'Energy']);
        $row = ['quizid' => $this->quiz->id, 'groupid' => 0, 'attemptid' => 0, 'stops' => 0, 'reason' => 'x'];
        $DB->insert_record('quizaccess_revise_exempt', $row + ['userid' => $this->mara->id, 'kind' => 'evil']);
        $DB->insert_record('quizaccess_revise_exempt', $row + ['userid' => 0, 'kind' => exemption::FREE]);
        $new = $this->restore(0, null, true);
        $settings = store::load((int) $new->id)[1];
        $this->assertLessThanOrEqual(settings::MAX_STOPS, $settings->maxstops);
        $this->assertContains($settings->proof, settings::proofs());
        $this->assertSame(['Motion'], array_keys($this->topics($new)));
        $motion = array_values($this->topics($new)['Motion']->materials)[0];
        $this->assertSame([[], 120], [$motion->answers, $motion->minutes]);
        $this->assertFalse($DB->record_exists('quizaccess_revise_path', ['quizid' => $new->id]));
        $this->assertFalse($DB->record_exists('quizaccess_revise_exempt', ['quizid' => $new->id]));
    }

    public function test_person_without_the_right(): void {
        global $DB;
        $target = $this->getDataGenerator()->create_course();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $other = $this->getDataGenerator()->create_and_enrol($target, 'editingteacher');
        assign_capability('quizaccess/revise:manage', CAP_PROHIBIT, $roleid, \context_course::instance($target->id)->id, true);
        $new = $this->restore((int) $this->quiz->cmid, $target, false, false, (int) $other->id);
        $this->assertFalse(store::load((int) $new->id)[0]);
        $this->assertSame([], $this->topics($new));
    }
}
