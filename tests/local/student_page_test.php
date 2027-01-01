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

use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\output\path_view;
use quizaccess_revise\tests\revise_testcase;

/**
 * What students see and what their clicks do.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(student_page::class)]
#[CoversClass(stop_check::class)]
#[CoversClass(reader::class)]
#[CoversClass(path_view::class)]
final class student_page_test extends revise_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->add_question($this->motion);
        $this->add_question($this->energy, 2);
    }

    /**
     * Data of the page.
     *
     * @param student_page $page the page
     * @param int $stopid the stop asked for
     * @return array
     */
    private function view(student_page $page, int $stopid = 0): array {
        global $OUTPUT;
        return (new path_view($page, $stopid))->export_for_template($OUTPUT);
    }

    /**
     * Sets when a stop was opened.
     *
     * @param stop $stop the stop
     * @param int $time the time
     */
    private function opened(stop $stop, int $time): void {
        global $DB;
        $DB->set_field('quizaccess_revise_stop', 'timeopened', $time, ['id' => $stop->id]);
    }

    public function test_least_time_comes_from_the_server(): void {
        $page = $this->add_page('Sled on ice', ['content' => '<p>No push needed.</p>']);
        $this->add_material($this->motion, $page, ['minutes' => 8]);
        $this->switch_on();
        $this->attempt([1 => 'False', 2 => 'True']);
        $page = $this->student_page();
        $stop = $page->current(0);
        $this->assertSame(['stop_open', null], $page->finish($stop, ''));

        // Showing the page starts the time. Two of eight minutes are asked for.
        $data = $this->view($page);
        $this->assertStringContainsString('No push needed.', $data['stops'][0]['panel']['content']);
        $page = $this->student_page();
        $this->assertSame('stop_longer', $page->finish($page->current(0), '')[0]);
        $this->opened($stop, time() - 121);
        $page = $this->student_page();
        $this->assertNull($page->finish($page->current(0), ''));

        $page = $this->student_page();
        $this->assertSame(decision::DONE, $page->decision->status);
        $this->assertSame(path::DONE, $page->decision->path->state);
        $data = $this->view($page);
        $this->assertTrue($data['stops'][0]['done']);
        $this->assertTrue($data['next']['open']);
    }

    public function test_one_sentence(): void {
        global $DB;
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $this->switch_on(settings::MASTERY);
        $this->attempt([1 => 'False', 2 => 'True']);
        $page = $this->student_page();
        $this->view($page);
        $page = $this->student_page();
        $stop = $page->current(0);
        $this->assertSame(['stop_sentence', null], $page->finish($stop, '   ok      '));
        $this->assertSame('stop_toolong', $page->finish($stop, str_repeat('a', 1001))[0]);
        $this->assertNull($page->finish($stop, ' I forgot the friction, <b>p<0.05</b>. '));
        $this->assertSame('I forgot the friction, <b>p<0.05</b>.', $DB->get_field('quizaccess_revise_stop', 'answer', []));
        // A second window sends again. The first answer stays.
        paths::done($stop, 'Something else entirely', time());
        $this->assertStringStartsWith('I forgot', $DB->get_field('quizaccess_revise_stop', 'answer', []));
    }

    public function test_own_question_with_answers(): void {
        $this->add_material($this->motion, $this->add_page('Sled on ice'), [
            'question' => 'What does the sled do?',
            'answers' => ['It keeps its speed', 'It stops', 'It gets faster'],
        ]);
        $this->switch_on(settings::MASTERY);
        $this->attempt([1 => 'False', 2 => 'True']);
        $page = $this->student_page();
        $check = $this->view($page)['stops'][0]['panel']['check'];
        $this->assertSame('What does the sled do?', $check['question']);
        $texts = array_column($check['options'], 'text', 'value');
        $this->assertEqualsCanonicalizing(['It keeps its speed', 'It stops', 'It gets faster'], $texts);

        $page = $this->student_page();
        $stop = $page->current(0);
        $this->assertSame(['stop_choose', null], $page->finish($stop, ''));
        $this->assertSame(['stop_choose', null], $page->finish($stop, '7'));
        $this->assertSame(['stop_wrong', null], $page->finish($stop, (string) array_search('It stops', $texts)));
        $this->assertNull($page->finish($stop, (string) array_search('It keeps its speed', $texts)));
    }

    public function test_completion(): void {
        global $CFG, $DB;
        $CFG->enablecompletion = 1;
        $DB->set_field('course', 'enablecompletion', 1, ['id' => $this->course->id]);
        $tracked = $this->add_page('Sled on ice', ['completion' => COMPLETION_TRACKING_MANUAL]);
        $this->add_material($this->motion, $tracked, ['minutes' => 4]);
        $this->switch_on(settings::WORKFIRST, ['proof' => settings::PROOF_COMPLETION]);
        $this->attempt([1 => 'False', 2 => 'True']);
        $page = $this->student_page();
        $this->view($page);
        $page = $this->student_page();
        $stop = $page->current(0);
        $this->assertSame(['stop_complete', null], $page->finish($stop, ''));
        $cm = $page->cm->get_modinfo()->get_cm($tracked);
        (new \completion_info($cm->get_course()))->update_state($cm, COMPLETION_COMPLETE, $this->mara->id);
        $this->assertNull($page->finish($stop, ''));

        // Complete since long ago: then only the time counts, else nobody could ever finish.
        $this->attempt([1 => 'False', 2 => 'True']);
        $DB->set_field('course_modules_completion', 'timemodified', time() - DAYSECS, []);
        \cache::make('core', 'completion')->purge();
        $page = $this->student_page();
        $this->assertSame(settings::PROOF_OPENED, $page->check($page->current(0))->proof());
    }

    public function test_activity_without_tracking_needs_the_time_only(): void {
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $this->switch_on(settings::WORKFIRST, ['proof' => settings::PROOF_COMPLETION]);
        $this->attempt([1 => 'False', 2 => 'True']);
        $page = $this->student_page();
        $this->assertSame(settings::PROOF_OPENED, $page->check($page->current(0))->proof());
    }

    public function test_stop_of_somebody_else(): void {
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $this->switch_on();
        $ines = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->attempt([1 => 'False', 2 => 'True'], $ines);
        $foreign = $this->student_page($ines)->current(0);
        $this->attempt([1 => 'False', 2 => 'True']);
        $own = $this->student_page()->current($foreign->id);
        $this->assertNotSame($foreign->id, $own->id);
    }

    public function test_teacher_without_attempts_is_refused(): void {
        $this->switch_on();
        $this->expectException(\required_capability_exception::class);
        $this->student_page($this->teacher);
    }

    public function test_before_the_first_attempt_and_switched_off(): void {
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $this->switch_on();
        $this->assertSame('Topics appear here after your first attempt.', $this->view($this->student_page())['message']);
        $this->attempt([1 => 'False', 2 => 'True']);
        store::save((int) $this->quiz->id, false, settings::from_preset(settings::WORKFIRST));
        $this->assertSame('There is nothing to look at again.', $this->view($this->student_page())['message']);
    }

    public function test_page_says_when_nothing_may_be_known(): void {
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $this->switch_on(settings::WORKFIRST, ['intro' => 'Take your time.', 'hiddenintro' => 'All topics, as agreed.']);
        $this->set_review(['reviewcorrectness' => 0, 'reviewmarks' => 0]);
        $this->attempt([1 => 'True', 2 => 'True']);
        $data = $this->view($this->student_page());
        $this->assertSame('All topics, as agreed.', $data['lines'][0]);
        $this->set_review(['reviewcorrectness' => 0x11110, 'reviewmarks' => 0x11110]);
        $this->attempt([1 => 'False', 2 => 'True']);
        $this->assertSame('Take your time.', $this->view($this->student_page())['lines'][0]);
    }

    public function test_chapter_entry_and_film(): void {
        $generator = $this->getDataGenerator();
        $book = $generator->create_module('book', ['course' => $this->course->id, 'name' => 'Forces']);
        $chapter = $generator->get_plugin_generator('mod_book')
            ->create_chapter(['bookid' => $book->id, 'title' => 'Inertia', 'content' => '<p>Bodies are lazy.</p>']);
        $glossary = $generator->create_module('glossary', ['course' => $this->course->id, 'name' => 'Terms']);
        $entry = $generator->get_plugin_generator('mod_glossary')->create_content($glossary, [
            'concept' => 'Joule',
            'definition' => '<p>Unit of energy</p><script>alert(1)</script>',
            'approved' => 1,
        ]);
        $url = ['course' => $this->course->id, 'name' => 'Spring film'];
        $film = $generator->create_module('url', $url + ['externalurl' => 'https://media.example.org/spring.mp4']);
        $youtube = $generator->create_module('url', $url + ['externalurl' => 'https://www.youtube.com/watch?v=JNJJ-QkZ8cM']);
        $plain = $generator->create_module('url', $url + ['externalurl' => 'https://example.org/article']);
        $this->setUser($this->mara);

        $this->assertStringContainsString('Bodies are lazy.', $this->content((int) $book->cmid, (int) $chapter->id));
        $definition = $this->content((int) $glossary->cmid, (int) $entry->id);
        $this->assertStringContainsString('Unit of energy', $definition);
        $this->assertStringNotContainsString('<script>', $definition);
        $this->assertStringContainsString('spring.mp4#t=205', $this->content((int) $film->cmid, 0, 205));
        $this->assertStringContainsString('205', $this->content((int) $youtube->cmid, 0, 205));
        $this->assertNull($this->content((int) $plain->cmid, 0));
        $this->assertNull($this->content((int) $book->cmid, 0));
    }

    public function test_address_nobody_can_read_leaves_the_link(): void {
        $address = 'https://example.com:99999/film.mp4';
        $url = ['course' => $this->course->id, 'name' => 'Broken film', 'externalurl' => $address];
        $film = $this->getDataGenerator()->create_module('url', $url);
        $third = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category([
            'contextid' => \context_module::instance($this->quiz->cmid)->id,
            'name' => 'Springs',
        ]);
        $this->add_question($third, 9);
        $this->add_material($third, (int) $film->cmid);
        $this->switch_on();
        $this->attempt([1 => 'False', 2 => 'False', 3 => 'False']);
        $current = array_values(array_filter($this->view($this->student_page())['stops'], fn($stop) => $stop['panel']))[0];
        $this->assertDebuggingCalled();
        $this->assertNull($current['panel']['content']);
        $this->assertNotNull($current['panel']['check']);
    }

    /**
     * Content of an activity beside the path.
     *
     * @param int $cmid the activity
     * @param int $part chapter or entry
     * @param int $start seconds
     * @return string|null
     */
    private function content(int $cmid, int $part, int $start = 0): ?string {
        $cm = get_fast_modinfo($this->course->id)->get_cm($cmid);
        return reader::content(new material(1, 1, $cmid, $part, $start, 'Material', 5, '', []), $cm);
    }
}
