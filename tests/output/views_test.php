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

namespace quizaccess_revise\output;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\store;
use quizaccess_revise\local\teacher_page;
use quizaccess_revise\local\verdict;
use quizaccess_revise\tests\revise_testcase;

/**
 * Tests for the pages of the teacher.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(map_view::class)]
#[CoversClass(tryout_view::class)]
#[CoversClass(teacher_page::class)]
final class views_test extends revise_testcase {
    /**
     * Opens a page as the signed-in person.
     *
     * @param string $script name of the page
     * @return teacher_page
     */
    private function open(string $script): teacher_page {
        global $PAGE;
        $PAGE = new \moodle_page();
        return teacher_page::open(get_fast_modinfo($this->course->id)->get_cm($this->quiz->cmid), $script, $script);
    }

    /**
     * A category without any material.
     *
     * @return \stdClass
     */
    private function gravity(): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category([
            'contextid' => \context_module::instance($this->quiz->cmid)->id,
            'name' => 'Gravity',
        ]);
    }

    public function test_page_escapes_names_once(): void {
        global $DB, $OUTPUT;
        $DB->set_field('question_categories', 'name', 'A & B <b>x</b>', ['id' => $this->motion->id]);
        $this->add_question($this->motion);
        $this->add_question($this->energy);
        $this->add_material($this->motion, $this->add_page('Ice & snow'));
        $this->setUser($this->teacher);
        $html = $OUTPUT->render_from_template(
            'quizaccess_revise/topics',
            (new map_view($this->open('topics')))->export_for_template($OUTPUT),
        );
        $this->assertStringContainsString('A &amp; B &lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertStringContainsString('Ice &amp; snow', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringContainsString('Topics with material: 1 of 2.', $html);
        $this->assertStringContainsString('revise-gap', $html);
    }

    public function test_deleted_and_hidden_material_is_marked(): void {
        global $OUTPUT;
        $this->add_question($this->motion);
        $gone = $this->add_page('Braking');
        $this->add_material($this->motion, $gone, ['name' => 'Braking']);
        $this->add_material($this->motion, $this->add_page('Draft', ['visible' => 0]));
        $this->delete_activity($gone);
        $this->setUser($this->teacher);
        $topic = (new map_view($this->open('topics')))->export_for_template($OUTPUT)['topics'][0];
        $this->assertSame('Braking', $topic['materials'][0]['title']);
        $this->assertStringStartsWith('Missing', $topic['materials'][0]['warning']);
        $this->assertStringStartsWith('Hidden', $topic['materials'][1]['warning']);
    }

    public function test_name_of_a_topic_is_no_template_code(): void {
        global $DB, $OUTPUT;
        $this->add_question($this->motion);
        $this->add_question($this->energy);
        $DB->set_field('question_categories', 'name', '{{#stops}}{{{topic}}}{{/stops}}', ['id' => $this->energy->id]);
        $DB->set_field('question_categories', 'name', '<img src=x>', ['id' => $this->motion->id]);
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $page = $this->open('tryout');
        $wrong = array_map(fn($place) => array_key_first($place->questions), $page->places());
        $html = $OUTPUT->render_from_template(
            'quizaccess_revise/tryout',
            (new tryout_view($page, $wrong, verdict::MARKS))->export_for_template($OUTPUT),
        );
        $this->assertStringContainsString('No stop for &quot;{{#stops}}', $html);
        $this->assertStringNotContainsString('<img src=x>', $html);
    }

    public function test_pages_are_refused_without_the_right(): void {
        $this->add_question($this->motion);
        $this->setUser($this->mara);
        $this->expectException(\required_capability_exception::class);
        $this->open('topics');
    }

    public function test_tryout_shows_the_path_of_wrong_answers(): void {
        global $OUTPUT;
        $this->add_question($this->motion);
        $question = $this->add_question($this->energy);
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $this->add_material($this->energy, $this->add_page('Springs'));
        $this->setUser($this->teacher);
        $page = $this->open('tryout');
        $wrong = [array_keys($page->places())[1] => (int) $question->id];
        $view = fn($level) => (new tryout_view($page, $wrong, $level))->export_for_template($OUTPUT);
        $this->assertSame(['Springs'], array_column($view(verdict::MARKS)['stops'], 'title'));
        $this->assertSame(['Sled on ice', 'Springs'], array_column($view(verdict::NOTHING)['stops'], 'title'));
        $this->assertSame(['Springs'], array_column($view(-1)['stops'], 'title'));
        $this->assertSame([], $view(verdict::MARKS)['gaps']);
        $this->add_question($this->gravity());
        $page = $this->open('tryout');
        $last = $page->places()[array_key_last($page->places())];
        $data = (new tryout_view($page, [$last->slotid => array_key_first($last->questions)], verdict::MARKS))
            ->export_for_template($OUTPUT);
        $this->assertSame([], $data['stops']);
        $this->assertStringContainsString('"Gravity"', $data['gaps'][0]);
        $this->set_review(['reviewcorrectness' => 0]);
        $this->assertTrue($view(-1)['hidden']);
    }

    /**
     * Times of a film player.
     *
     * @return array
     */
    public static function time_provider(): array {
        return [
            ['', 0], ['3:25', 205], ['1:02:05', 3725], ['90', 90], ['0:07', 7], ['12:00', 720],
            ['3:75', null], ['abc', null], ['-5', null], ['999999', null],
        ];
    }

    /**
     * Times are read as people write them.
     *
     * @dataProvider time_provider
     * @param string $text what was entered
     * @param int|null $seconds what it means
     */
    #[DataProvider('time_provider')]
    public function test_time(string $text, ?int $seconds): void {
        $this->assertSame($seconds, map_view::seconds($text));
        if ($seconds > 60) {
            $this->assertSame($seconds, map_view::seconds(map_view::clock($seconds)));
        }
    }

    public function test_preset_keeps_the_source_of_topics(): void {
        store::save((int) $this->quiz->id, true, settings::from_preset(settings::GENTLE)->with(['topicsource' => 'tag']));
        $this->quiz->coursemodule = $this->quiz->cmid;
        $this->quiz->revise_enabled = 1;
        $this->quiz->revise_preset = settings::MASTERY;
        \quizaccess_revise::save_settings($this->quiz);
        $settings = store::load((int) $this->quiz->id)[1];
        $this->assertSame(['mastery', 'check', 'tag'], [$settings->preset, $settings->proof, $settings->topicsource]);
    }
}
