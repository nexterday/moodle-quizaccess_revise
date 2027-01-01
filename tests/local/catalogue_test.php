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
 * Tests for activities as material.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(catalogue::class)]
#[CoversClass(suggestions::class)]
final class catalogue_test extends revise_testcase {
    /**
     * The course as somebody sees it.
     *
     * @param \stdClass $user the person
     * @return catalogue
     */
    private function catalogue_of(\stdClass $user): catalogue {
        return new catalogue(get_fast_modinfo($this->course->id, $user->id), (int) $this->quiz->cmid);
    }

    /**
     * A book with an open chapter, and a hidden one with a chapter below it.
     *
     * @return array [course module id, ids of the chapters]
     */
    private function add_book(): array {
        $book = $this->getDataGenerator()->create_module('book', ['course' => $this->course->id, 'name' => 'Forces']);
        $books = $this->getDataGenerator()->get_plugin_generator('mod_book');
        $chapters = [
            ['title' => 'Friction & drag', 'pagenum' => 1],
            ['title' => 'Draft', 'pagenum' => 2, 'hidden' => 1],
            ['title' => 'Below the draft', 'pagenum' => 3, 'subchapter' => 1],
        ];
        $ids = array_map(fn($chapter) => (int) $books->create_chapter(['bookid' => $book->id] + $chapter)->id, $chapters);
        return [(int) $book->cmid, $ids];
    }

    public function test_list_holds_chapters_but_not_the_quiz_or_labels(): void {
        [$book, $chapters] = $this->add_book();
        $this->getDataGenerator()->create_module('label', ['course' => $this->course->id]);
        $this->setUser($this->teacher);
        $options = array_merge(...array_values($this->catalogue_of($this->teacher)->options()));
        $this->assertSame(['Forces', 'Forces > Friction & drag'], array_values($options));
        $this->assertArrayHasKey("$book-{$chapters[0]}", $options);
    }

    public function test_what_has_no_page_is_missing(): void {
        $label = $this->getDataGenerator()->create_module('label', ['course' => $this->course->id]);
        $catalogue = $this->catalogue_of($this->mara);
        $this->assertSame(catalogue::MISSING, $catalogue->state((int) $label->cmid, 0));
        $this->assertSame(catalogue::MISSING, $catalogue->state((int) $this->quiz->cmid, 0));
    }

    public function test_hidden_things_are_closed_for_students(): void {
        [$book, $chapters] = $this->add_book();
        $page = $this->add_page('Sled on ice', ['visible' => 0]);
        $mara = $this->catalogue_of($this->mara);
        $this->assertSame(catalogue::OPEN, $mara->state($book, $chapters[0]));
        $this->assertSame(catalogue::CLOSED, $mara->state($book, $chapters[1]));
        $this->assertSame(catalogue::CLOSED, $mara->state($book, $chapters[2]));
        $this->assertSame(catalogue::CLOSED, $mara->state($page, 0));
        $this->assertSame(catalogue::MISSING, $mara->state($book, 999999));
        $this->assertSame(catalogue::MISSING, $mara->state(999999, 0));
        $this->assertSame(catalogue::OPEN, $this->catalogue_of($this->teacher)->state($page, 0));
        $this->assertSame('hidden', $this->catalogue_of($this->teacher)->limits($page, 0));
    }

    public function test_restricted_to_a_group(): void {
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $rule = json_encode(\core_availability\tree::get_root_json([\availability_group\condition::get_json($group->id)]));
        $page = $this->add_page('Sled on ice', ['availability' => $rule]);
        $this->assertSame(catalogue::CLOSED, $this->catalogue_of($this->mara)->state($page, 0));
        $this->assertSame('restricted', $this->catalogue_of($this->teacher)->limits($page, 0));
        groups_add_member($group->id, $this->mara->id);
        get_fast_modinfo(0, 0, true);
        $this->assertSame(catalogue::OPEN, $this->catalogue_of($this->mara)->state($page, 0));
    }

    public function test_glossary_entry_nobody_approved(): void {
        $glossary = $this->getDataGenerator()->create_module('glossary', ['course' => $this->course->id, 'name' => 'Words']);
        $glossaries = $this->getDataGenerator()->get_plugin_generator('mod_glossary');
        $good = (int) $glossaries->create_content($glossary, ['concept' => 'Inertia', 'approved' => 1])->id;
        $open = (int) $glossaries->create_content($glossary, ['concept' => 'Impulse', 'approved' => 0])->id;
        $mara = $this->catalogue_of($this->mara);
        $this->assertSame(catalogue::OPEN, $mara->state($glossary->cmid, $good));
        $this->assertSame(catalogue::CLOSED, $mara->state($glossary->cmid, $open));
        $this->assertStringContainsString('eid=' . $good, $mara->describe($glossary->cmid, $good)->url->out(false));
        $this->assertSame('Words > Inertia', $mara->title($glossary->cmid, $good));
    }

    public function test_choice_from_the_browser_is_checked(): void {
        $page = $this->add_page('Sled on ice');
        $elsewhere = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_module('page', ['course' => $elsewhere->id])->cmid;
        $catalogue = $this->catalogue_of($this->teacher);
        $this->assertSame([$page, 0], $catalogue->parse("$page-0"));
        foreach (["$foreign-0", "{$this->quiz->cmid}-0", "$page-77", "$page", '', "$page-0 OR 1=1"] as $value) {
            $this->assertNull($catalogue->parse($value), $value);
        }
    }

    public function test_suggestions_by_words_and_tags(): void {
        $this->add_page('How energy is stored');
        $this->add_page('The weather');
        $tagged = $this->add_page('Springs', ['tags' => ['Energy']]);
        $suggestions = new suggestions($this->catalogue_of($this->teacher));
        $found = $suggestions->for_topic(new topic(0, 1, 'Energy', [], []));
        $this->assertSame(['Springs', 'How energy is stored'], array_values($found));
        $this->assertSame("$tagged-0", array_key_first($found));
        $this->assertSame([], $suggestions->for_topic(new topic(0, 2, 'Optics', [], [])));
        // Short words alone are no reason.
        $this->assertSame([], $suggestions->for_topic(new topic(0, 3, 'The', [], [])));
    }
}
