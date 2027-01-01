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
use quizaccess_revise\tests\revise_testcase;

/**
 * Tests for the topics of a quiz and their material.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(topic_map::class)]
#[CoversClass(topic::class)]
#[CoversClass(material::class)]
#[CoversClass(places::class)]
#[CoversClass(place::class)]
#[CoversClass(question_data::class)]
#[CoversClass(store::class)]
final class topic_map_test extends revise_testcase {
    public function test_categories_come_in_the_order_of_the_quiz(): void {
        $this->add_question($this->energy);
        $this->add_question($this->motion);
        $this->add_question($this->energy);
        $topics = (new topic_map((int) $this->quiz->id, settings::TOPICS_CATEGORY))->in_quiz($this->places());
        $this->assertSame(['Energy', 'Motion'], array_column($topics, 'name'));
        $this->assertSame([2, 1], array_map(fn($topic) => count($topic->slotids), $topics));
        $this->assertSame([0, 0], array_column($topics, 'id'));
    }

    public function test_looking_at_the_topics_stores_nothing(): void {
        global $DB;
        $this->add_question($this->energy);
        (new topic_map((int) $this->quiz->id, settings::TOPICS_CATEGORY))->in_quiz($this->places());
        $this->assertSame(0, $DB->count_records('quizaccess_revise_topic'));
    }

    public function test_random_place_stands_for_its_whole_pool(): void {
        $this->add_question($this->motion);
        $other = $this->create_quiz();
        $first = $this->add_question($this->energy, 1, $other);
        $second = $this->add_question($this->energy, 1, $other);
        $this->tag((int) $first->id, 'work');
        $this->tag((int) $second->id, 'power');
        $this->add_random_place($this->energy);
        $places = $this->places();
        $this->assertCount(2, $places);
        $random = end($places);
        $this->assertTrue($random->random);
        $this->assertEqualsCanonicalizing([(int) $first->id, (int) $second->id], array_keys($random->questions));
        $this->assertEqualsCanonicalizing(['work', 'power'], array_column(topic_map::occurring($places, 'tag'), 'name'));
        $this->assertSame(['Motion', 'Energy'], array_values(array_column(topic_map::occurring($places, 'category'), 'name')));
    }

    public function test_description_and_deleted_question_are_no_places(): void {
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $text = $questions->create_question('description', null, ['category' => $this->motion->id]);
        $this->place($text, 0, $this->quiz);
        $this->assertSame([], $this->places());
    }

    public function test_material_keeps_its_order(): void {
        $this->add_question($this->motion);
        $first = $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $second = $this->add_material($this->motion, $this->add_page('Braking'));
        $map = new topic_map((int) $this->quiz->id, settings::TOPICS_CATEGORY);
        $this->assertSame([$first, $second], array_keys(array_values($map->stored())[0]->materials));
        $map->move_up($second);
        $this->assertSame([$second, $first], array_keys(array_values($map->stored())[0]->materials));
        $map->move_up($second);
        $this->assertSame([$second, $first], array_keys(array_values($map->stored())[0]->materials));
        $map->delete_material($second);
        $this->assertSame([$first], array_keys(array_values($map->stored())[0]->materials));
    }

    public function test_values_are_cut_to_their_limits(): void {
        $this->add_question($this->motion);
        $id = $this->add_material($this->motion, 1, [
            'minutes' => 9999,
            'start' => -5,
            'question' => str_repeat('a', 900),
            'answers' => ['Friction', '', ' Gravity ', 'Air', 'too many'],
        ]);
        $saved = (new topic_map((int) $this->quiz->id, settings::TOPICS_CATEGORY))->require_material($id);
        $this->assertSame(material::MAX_MINUTES, $saved->minutes);
        $this->assertSame(0, $saved->start);
        $this->assertSame(material::MAX_TEXT, strlen($saved->question));
        $this->assertSame(['Friction', 'Gravity', 'Air'], $saved->answers);
    }

    public function test_answers_without_a_choice_are_dropped(): void {
        $this->add_question($this->motion);
        $id = $this->add_material($this->motion, 1, ['question' => 'Why?', 'answers' => ['Friction']]);
        $saved = (new topic_map((int) $this->quiz->id, settings::TOPICS_CATEGORY))->require_material($id);
        $this->assertSame('Why?', $saved->question);
        $this->assertSame([], $saved->answers);
    }

    public function test_rows_of_another_quiz_are_refused(): void {
        $this->add_question($this->motion);
        $material = $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $other = new topic_map((int) $this->create_quiz()->id, settings::TOPICS_CATEGORY);
        $calls = [
            fn() => $other->delete_material($material),
            fn() => $other->move_up($material),
            fn() => $other->delete_topic((int) array_key_first((new topic_map((int) $this->quiz->id, 'category'))->stored())),
            fn() => $other->ensure(0, (int) $this->motion->id, []),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('Another quiz was changed.');
            } catch (\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['error_nomaterial', 'error_notopic']);
            }
        }
        $this->assertCount(1, (new topic_map((int) $this->quiz->id, 'category'))->stored());
    }

    public function test_topic_by_hand_keeps_only_places_of_its_quiz(): void {
        $this->add_question($this->motion);
        $this->add_question($this->energy);
        $mine = array_keys($this->places());
        $other = $this->create_quiz();
        $this->add_question($this->motion, 1, $other);
        $foreign = array_key_first(places::of_quiz((int) $other->id, \context_module::instance($other->cmid)));
        $map = new topic_map((int) $this->quiz->id, settings::TOPICS_HAND);
        $id = $map->save_by_hand(0, ' Newton & friends ', [$mine[1], $foreign, $mine[1]]);
        $topic = $map->require_topic($id);
        $this->assertSame('Newton & friends', $topic->name);
        $this->assertSame([$mine[1]], $topic->slotids);
        // A topic that starts earlier in the quiz comes first, whenever it was made.
        $map->save_by_hand(0, 'Basics', [$mine[0]]);
        $this->assertSame(['Basics', 'Newton & friends'], array_column($map->in_quiz($this->places()), 'name'));
    }

    public function test_topic_whose_questions_left_is_unused_and_comes_back(): void {
        $question = $this->add_question($this->motion);
        $this->add_question($this->energy);
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        \mod_quiz\quiz_settings::create($this->quiz->id)->get_structure()->remove_slot(1);
        $map = new topic_map((int) $this->quiz->id, settings::TOPICS_CATEGORY);
        $topics = $map->in_quiz($this->places());
        $this->assertSame(['Energy'], array_column($topics, 'name'));
        $this->assertSame(['Motion'], array_column($map->unused($topics), 'name'));
        $this->place($question, 1, $this->quiz);
        $topics = $map->in_quiz($this->places());
        $this->assertSame(['Energy', 'Motion'], array_column($topics, 'name'));
        $this->assertCount(1, $topics[1]->materials);
        $this->assertSame([], $map->unused($topics));
    }

    public function test_deleting_the_quiz_leaves_nothing(): void {
        global $DB;
        $this->add_question($this->motion);
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        (new topic_map((int) $this->quiz->id, settings::TOPICS_HAND))->save_by_hand(0, 'Basics', array_keys($this->places()));
        $this->delete_activity($this->quiz->cmid);
        foreach (['', '_topic', '_slot', '_material'] as $table) {
            $this->assertSame(0, $DB->count_records('quizaccess_revise' . $table), $table);
        }
    }
}
