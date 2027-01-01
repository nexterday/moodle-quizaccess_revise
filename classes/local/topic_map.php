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

/**
 * The topics of one quiz and the material that belongs to them.
 *
 * Topics from tags and categories exist as soon as a question has them. A row is made for such a topic only when it gets
 * material, so opening the page changes nothing. Topics by hand always have a row, and their places are stored.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class topic_map {
    /** @var int Topics made by hand in one quiz. */
    public const MAX_TOPICS = 100;

    /** @var int Material of one topic. */
    public const MAX_MATERIAL = 10;

    /** @var topic[]|null rows of this source, read once */
    private ?array $stored = null;

    /**
     * The map of a quiz for one source of topics. What was entered for another source is kept, but not used.
     *
     * @param int $quizid the quiz
     * @param string $source one of the TOPICS constants of settings
     */
    public function __construct(
        /** @var int the quiz */
        public readonly int $quizid,
        /** @var string one of the TOPICS constants of settings */
        public readonly string $source,
    ) {
    }

    /**
     * Topics that have a row, the oldest first.
     *
     * @return topic[] id => topic
     */
    public function stored(): array {
        global $DB;
        if ($this->stored !== null) {
            return $this->stored;
        }
        $mine = ['quizid' => $this->quizid, 'source' => $this->source];
        $rows = $DB->get_records('quizaccess_revise_topic', $mine, 'id');
        $slots = $DB->get_records_sql(
            "SELECT s.id, s.topicid, s.slotid
               FROM {quizaccess_revise_slot} s
               JOIN {quizaccess_revise_topic} t ON t.id = s.topicid
               JOIN {quiz_slots} place ON place.id = s.slotid AND place.quizid = t.quizid
              WHERE t.quizid = :quizid AND t.source = :source
           ORDER BY place.slot",
            $mine,
        );
        $materials = $DB->get_records_sql(
            "SELECT m.*
               FROM {quizaccess_revise_material} m
               JOIN {quizaccess_revise_topic} t ON t.id = m.topicid
              WHERE t.quizid = :quizid AND t.source = :source
           ORDER BY m.sortorder, m.id",
            $mine,
        );
        $this->stored = [];
        foreach ($rows as $row) {
            $this->stored[(int) $row->id] = new topic(
                (int) $row->id,
                (int) $row->sourceid,
                $row->name,
                array_values(array_map(fn($slot) => (int) $slot->slotid, self::of_topic($slots, $row->id))),
                array_map(fn($material) => material::from_row($material), self::of_topic($materials, $row->id)),
            );
        }
        return $this->stored;
    }

    /**
     * Every topic of the quiz in the order in which it comes up, also those without material yet.
     *
     * @param place[] $places all places of the quiz
     * @return topic[]
     */
    public function in_quiz(array $places): array {
        $rows = [];
        foreach ($this->stored() as $topic) {
            $rows[$topic->sourceid ?: 'row' . $topic->id] = $topic;
        }
        $topics = [];
        foreach (self::occurring($places, $this->source) as $sourceid => $found) {
            $row = $rows[$sourceid] ?? null;
            $topics[] = new topic($row->id ?? 0, $sourceid, $found->name, $found->slotids, $row->materials ?? []);
        }
        if ($this->source === settings::TOPICS_HAND) {
            $order = array_flip(array_keys($places));
            $topics = array_values($this->stored());
            $first = fn(topic $topic) => $topic->slotids ? $order[$topic->slotids[0]] ?? PHP_INT_MAX : PHP_INT_MAX;
            usort($topics, fn($a, $b) => [$first($a), $a->id] <=> [$first($b), $b->id]);
        }
        return $topics;
    }

    /**
     * Topics with material whose tag or category is no longer in the quiz.
     *
     * @param topic[] $inquiz result of in_quiz()
     * @return topic[]
     */
    public function unused(array $inquiz): array {
        $used = array_column($inquiz, 'id');
        return array_values(array_filter($this->stored(), fn($topic) => !in_array($topic->id, $used, true)));
    }

    /**
     * Tags or categories of the questions of a quiz.
     *
     * @param place[] $places all places
     * @param string $source tag or category; nothing occurs by itself for topics by hand
     * @return \stdClass[] id of the tag or category => object with name and slotids
     */
    public static function occurring(array $places, string $source): array {
        global $DB;
        $found = [];
        if ($source === settings::TOPICS_HAND) {
            return $found;
        }
        foreach ($places as $place) {
            foreach ($place->questions as $question) {
                $ids = $source === settings::TOPICS_TAG ? $question->tags : [$question->categoryid => ''];
                foreach ($ids as $id => $name) {
                    $found[$id] ??= (object) ['name' => $name, 'slotids' => []];
                    $found[$id]->slotids[$place->slotid] = $place->slotid;
                }
            }
        }
        $names = $source === settings::TOPICS_CATEGORY
            ? $DB->get_records_list('question_categories', 'id', array_keys($found), '', 'id, name') : [];
        foreach ($found as $id => $topic) {
            $topic->slotids = array_values($topic->slotids);
            if ($names) {
                $topic->name = (string) $names[$id]->name;
            }
        }
        return $found;
    }

    /**
     * The row of a topic, made now if it was only found in the quiz so far.
     *
     * @param int $topicid the row, or 0
     * @param int $sourceid tag or category when there is no row
     * @param place[] $places all places of the quiz
     * @return int id of the row
     */
    public function ensure(int $topicid, int $sourceid, array $places): int {
        global $DB;
        if ($topicid) {
            return $this->require_topic($topicid)->id;
        }
        $found = self::occurring($places, $this->source)[$sourceid] ?? null;
        if (!$found) {
            throw new \moodle_exception('error_notopic', 'quizaccess_revise');
        }
        $key = ['quizid' => $this->quizid, 'source' => $this->source, 'sourceid' => $sourceid];
        // Two teachers who add the first material at the same moment must not make the topic twice.
        $factory = \core\lock\lock_config::get_lock_factory('quizaccess_revise');
        $lock = $factory->get_lock('topic' . implode('-', $key), 5) ?: throw new \moodle_exception('locktimeout');
        try {
            $id = $DB->get_field('quizaccess_revise_topic', 'id', $key, IGNORE_MULTIPLE);
            if (!$id) {
                $name = \core_text::substr($found->name, 0, 255);
                $id = $DB->insert_record('quizaccess_revise_topic', $key + ['name' => $name, 'timemodified' => time()]);
            }
        } finally {
            $lock->release();
        }
        $this->stored = null;
        return (int) $id;
    }

    /**
     * Saves a topic made by hand with its places.
     *
     * @param int $topicid the row, 0 for a new one
     * @param string $name its name
     * @param int[] $slotids places that belong to it
     * @return int id of the row
     */
    public function save_by_hand(int $topicid, string $name, array $slotids): int {
        global $DB;
        $record = [
            'quizid' => $this->quizid,
            'source' => settings::TOPICS_HAND,
            'sourceid' => 0,
            'name' => \core_text::substr(trim($name), 0, 255),
            'timemodified' => time(),
        ];
        if (!$topicid && count($this->stored()) >= self::MAX_TOPICS) {
            throw new \moodle_exception('error_toomanytopics', 'quizaccess_revise', '', self::MAX_TOPICS);
        }
        $transaction = $DB->start_delegated_transaction();
        if ($topicid) {
            $this->require_topic($topicid);
            $DB->update_record('quizaccess_revise_topic', ['id' => $topicid] + $record);
        } else {
            $topicid = (int) $DB->insert_record('quizaccess_revise_topic', $record);
        }
        $DB->delete_records('quizaccess_revise_slot', ['topicid' => $topicid]);
        $mine = $DB->get_records_menu('quiz_slots', ['quizid' => $this->quizid], '', 'id, slot');
        foreach (array_unique($slotids) as $slotid) {
            if (isset($mine[$slotid])) {
                $DB->insert_record('quizaccess_revise_slot', ['topicid' => $topicid, 'slotid' => $slotid]);
            }
        }
        $transaction->allow_commit();
        $this->stored = null;
        return $topicid;
    }

    /**
     * Deletes a topic with its material.
     *
     * @param int $topicid the row
     */
    public function delete_topic(int $topicid): void {
        global $DB;
        $this->require_topic($topicid);
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('quizaccess_revise_material', ['topicid' => $topicid]);
        $DB->delete_records('quizaccess_revise_slot', ['topicid' => $topicid]);
        $DB->delete_records('quizaccess_revise_topic', ['id' => $topicid]);
        $transaction->allow_commit();
        $this->stored = null;
    }

    /**
     * Saves material, new material at the end of its topic.
     *
     * @param material $material the values
     * @return int id of the row
     */
    public function save_material(material $material): int {
        global $DB;
        $topic = $this->require_topic($material->topicid);
        $record = ['topicid' => $topic->id, 'timemodified' => time()] + $material->to_columns();
        $this->stored = null;
        if ($material->id) {
            $this->require_material($material->id);
            $DB->update_record('quizaccess_revise_material', ['id' => $material->id] + $record);
            return $material->id;
        }
        if (count($topic->materials) >= self::MAX_MATERIAL) {
            throw new \moodle_exception('error_toomuchmaterial', 'quizaccess_revise', '', self::MAX_MATERIAL);
        }
        $last = $DB->get_field('quizaccess_revise_material', 'MAX(sortorder)', ['topicid' => $topic->id]);
        return (int) $DB->insert_record('quizaccess_revise_material', $record + ['sortorder' => (int) $last + 1]);
    }

    /**
     * Deletes material.
     *
     * @param int $materialid the row
     */
    public function delete_material(int $materialid): void {
        global $DB;
        $this->require_material($materialid);
        $DB->delete_records('quizaccess_revise_material', ['id' => $materialid]);
        $this->stored = null;
    }

    /**
     * Moves material one place up, so that it comes earlier.
     *
     * @param int $materialid the row
     */
    public function move_up(int $materialid): void {
        global $DB;
        $topic = $this->require_topic($this->require_material($materialid)->topicid);
        $ids = array_keys($topic->materials);
        $position = array_search($materialid, $ids, true);
        if ($position > 0) {
            [$ids[$position - 1], $ids[$position]] = [$ids[$position], $ids[$position - 1]];
        }
        foreach ($ids as $order => $id) {
            $DB->set_field('quizaccess_revise_material', 'sortorder', $order + 1, ['id' => $id]);
        }
        $this->stored = null;
    }

    /**
     * A topic of this quiz and this source. Ids come from the browser, so another quiz is refused here.
     *
     * @param int $topicid the row
     * @return topic
     */
    public function require_topic(int $topicid): topic {
        return $this->stored()[$topicid] ?? throw new \moodle_exception('error_notopic', 'quizaccess_revise');
    }

    /**
     * Material of this quiz and this source.
     *
     * @param int $materialid the row
     * @return material
     */
    public function require_material(int $materialid): material {
        foreach ($this->stored() as $topic) {
            if (isset($topic->materials[$materialid])) {
                return $topic->materials[$materialid];
            }
        }
        throw new \moodle_exception('error_nomaterial', 'quizaccess_revise');
    }

    /**
     * Rows that belong to one topic.
     *
     * @param \stdClass[] $rows rows with topicid
     * @param int|string $topicid the topic
     * @return \stdClass[]
     */
    private static function of_topic(array $rows, int|string $topicid): array {
        return array_filter($rows, fn($row) => (int) $row->topicid === (int) $topicid);
    }
}
