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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the choice and order of the stops.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(path_builder::class)]
final class path_builder_test extends \basic_testcase {
    /**
     * A topic by category with pieces of material.
     *
     * @param int $id its number, also used as the category
     * @param int[] $materials ids of its material
     * @return topic
     */
    private function topic(int $id, array $materials): topic {
        $made = [];
        foreach ($materials as $material) {
            $made[$material] = new material($material, $id, $material, 0, 0, "Material $material", 5, '', []);
        }
        return new topic($id, $id, "Topic $id", [], $made);
    }

    /**
     * An answered question.
     *
     * @param int $slot its place
     * @param int $category its category
     * @param float $lost marks that were lost, 0 for a right answer
     * @return answered_question
     */
    private function question(int $slot, int $category, float $lost): answered_question {
        $outcome = $lost > 0 ? answered_question::WRONG : answered_question::RIGHT;
        return new answered_question($slot, $slot, $slot, $slot, $category, $outcome, $lost, max(1.0, $lost), []);
    }

    /**
     * Ids of the topics and material of the stops.
     *
     * @param array $stops the stops
     * @return array [[topic id, material id], ...]
     */
    private function ids(array $stops): array {
        return array_map(fn($stop) => [$stop[0]->id, $stop[1]->id], $stops);
    }

    /**
     * Four wrong answers: topic 1 lost one mark, topic 2 lost two single marks, topic 3 lost five at once.
     *
     * @return answered_question[]
     */
    private function answers(): array {
        return [
            $this->question(1, 1, 1),
            $this->question(2, 2, 1),
            $this->question(3, 2, 1),
            $this->question(4, 3, 5),
            $this->question(5, 4, 0),
        ];
    }

    /**
     * What may be known, and the order that follows.
     *
     * @return array
     */
    public static function level_provider(): array {
        return [
            'marks: most lost marks first' => [verdict::MARKS, [3, 2, 1]],
            'right and wrong: most wrong answers first' => [verdict::CORRECTNESS, [2, 1, 3]],
            'nothing: every topic in the order of the quiz' => [verdict::NOTHING, [1, 2, 3, 4]],
        ];
    }

    /**
     * The order uses only what the student may know.
     *
     * @dataProvider level_provider
     * @param int $level what may be known
     * @param int[] $expected topics in their order
     */
    #[DataProvider('level_provider')]
    public function test_order(int $level, array $expected): void {
        $topics = array_map(fn($id) => $this->topic($id, [$id * 10]), [1, 2, 3, 4]);
        $builder = new path_builder(settings::from_preset(settings::WORKFIRST), fn() => true);
        $this->assertSame($expected, array_column($this->ids($builder->stops($topics, $this->answers(), $level)), 0));
    }

    public function test_hidden_verdict_gives_everybody_the_same_path(): void {
        $topics = array_map(fn($id) => $this->topic($id, [$id * 10]), range(1, 12));
        $builder = new path_builder(settings::from_preset(settings::WORKFIRST), fn() => true);
        $allright = [$this->question(1, 1, 0)];
        $paths = [];
        for ($round = 0; $round < 3; $round++) {
            $paths[] = $mine = $this->ids($builder->stops($topics, $this->answers(), verdict::NOTHING, $round));
            $this->assertSame($mine, $this->ids($builder->stops($topics, $allright, verdict::NOTHING, $round)));
            $this->assertCount(5, $mine);
        }
        // After three attempts every topic came up at least once.
        $this->assertCount(12, array_unique(array_column(array_merge(...$paths), 0)));
    }

    public function test_material_that_cannot_be_opened_is_left_out(): void {
        $topics = [$this->topic(1, [10]), $this->topic(2, [20, 21]), $this->topic(3, [30])];
        $closed = [10, 20];
        $usable = fn(material $material) => !in_array($material->id, $closed, true);
        $builder = new path_builder(settings::from_preset(settings::WORKFIRST)->with(['maxstops' => 2]), $usable);
        $this->assertSame([[3, 30], [2, 21]], $this->ids($builder->stops($topics, $this->answers(), verdict::MARKS)));
        $builder = new path_builder(settings::from_preset(settings::WORKFIRST), fn() => false);
        $this->assertSame([], $builder->stops($topics, $this->answers(), verdict::MARKS));
        $this->assertSame([], $builder->stops($topics, $this->answers(), verdict::NOTHING));
    }

    public function test_coming_back_to_a_topic_gives_the_next_material(): void {
        $topics = [$this->topic(3, [30, 31])];
        $builder = new path_builder(settings::from_preset(settings::WORKFIRST), fn() => true);
        $material = fn($before) => $this->ids($builder->stops($topics, $this->answers(), verdict::MARKS, 0, [3 => $before]))[0][1];
        $this->assertSame([30, 31, 30], array_map($material, [0, 1, 2]));
    }
}
