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

use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\tests\revise_testcase;

/**
 * Tests for taking topics over to another quiz.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(map_copier::class)]
#[CoversClass(copy_sources::class)]
final class map_copier_test extends revise_testcase {
    /**
     * A quiz as activity.
     *
     * @param \stdClass $quiz the quiz
     * @return \cm_info
     */
    private function cm(\stdClass $quiz): \cm_info {
        return get_fast_modinfo($quiz->course)->get_cm($quiz->cmid);
    }

    public function test_same_course_uses_the_same_activity(): void {
        $question = $this->add_question($this->motion);
        $page = $this->add_page('Sled on ice');
        $this->add_material($this->motion, $page, ['name' => 'Sled on ice', 'question' => 'Why?', 'minutes' => 7]);
        $other = $this->create_quiz();
        $this->place($question, 1, $other);
        $copier = new map_copier($this->cm($this->quiz), $this->cm($other), settings::TOPICS_CATEGORY);
        $copier->copy();
        $this->assertSame([1, 1, [], []], [$copier->topics, $copier->materials, $copier->missing, $copier->skipped]);
        $copier = new map_copier($this->cm($this->quiz), $this->cm($other), settings::TOPICS_CATEGORY);
        $copier->copy();
        $this->assertSame(0, $copier->materials);
        $stored = array_values((new topic_map((int) $other->id, settings::TOPICS_CATEGORY))->stored());
        $this->assertCount(1, $stored);
        $material = array_values($stored[0]->materials);
        $this->assertCount(1, $material);
        $this->assertSame([$page, 7, 'Why?'], [$material[0]->cmid, $material[0]->minutes, $material[0]->question]);
    }

    public function test_other_course_finds_by_name_and_lists_what_is_missing(): void {
        $this->add_question($this->motion);
        $this->add_question($this->energy);
        $this->add_material($this->motion, $this->add_page('Sled on ice'), ['name' => 'Sled on ice']);
        $this->add_material($this->motion, $this->add_page('Braking'), ['name' => 'Braking']);
        $this->add_material($this->energy, $this->add_page('Springs'), ['name' => 'Springs']);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Physics 2']);
        $page = $generator->create_module('page', ['course' => $course->id, 'name' => 'Sled on ice']);
        // The same name on another kind of activity is not the same material.
        $generator->create_module('url', ['course' => $course->id, 'name' => 'Braking', 'externalurl' => 'https://example.com']);
        $other = $this->create_quiz(['course' => $course->id]);
        $category = $generator->get_plugin_generator('core_question')->create_question_category([
            'contextid' => \context_module::instance($other->cmid)->id,
            'name' => 'Motion',
        ]);
        $this->add_question($category, 1, $other);
        $copier = new map_copier($this->cm($this->quiz), $this->cm($other), settings::TOPICS_CATEGORY);
        $copier->copy();
        $this->assertSame([1, 1], [$copier->topics, $copier->materials]);
        $this->assertSame(['Energy'], $copier->skipped);
        $this->assertSame(['Braking'], $copier->missing);
        $stored = array_values((new topic_map((int) $other->id, settings::TOPICS_CATEGORY))->stored());
        $this->assertSame([(int) $page->cmid, 0], array_values(array_column($stored[0]->materials, 'cmid')));
    }

    public function test_topics_by_hand_follow_their_questions(): void {
        $first = $this->add_question($this->motion);
        $second = $this->add_question($this->motion);
        $map = new topic_map((int) $this->quiz->id, settings::TOPICS_HAND);
        $map->save_by_hand(0, 'Friction', [array_keys($this->places())[1]]);
        $other = $this->create_quiz();
        $this->place($second, 1, $other);
        $this->place($first, 1, $other);
        (new map_copier($this->cm($this->quiz), $this->cm($other), settings::TOPICS_HAND))->copy();
        $places = places::of_quiz((int) $other->id, \context_module::instance($other->cmid));
        $stored = array_values((new topic_map((int) $other->id, settings::TOPICS_HAND))->stored());
        $this->assertSame('Friction', $stored[0]->name);
        $this->assertSame([array_keys($places)[0]], $stored[0]->slotids);
    }

    public function test_only_quizzes_the_person_may_change_are_offered(): void {
        $this->add_question($this->motion);
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $other = $this->create_quiz();
        $this->setUser($this->teacher);
        $this->assertSame([(int) $this->quiz->cmid], array_keys(copy_sources::for_quiz($this->cm($other))));
        $this->assertSame([], copy_sources::for_quiz($this->cm($this->quiz)));
        // A teacher of another course, and one who was suspended here but keeps the role.
        $elsewhere = $this->getDataGenerator()->create_course();
        $target = $this->create_quiz(['course' => $elsewhere->id]);
        $guest = $this->getDataGenerator()->create_and_enrol($elsewhere, 'editingteacher');
        $this->setUser($guest);
        $this->assertSame([], copy_sources::for_quiz($this->cm($target)));
        $this->getDataGenerator()
            ->enrol_user($guest->id, $this->course->id, 'editingteacher', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->assertSame([], copy_sources::for_quiz($this->cm($target)));
    }
}
