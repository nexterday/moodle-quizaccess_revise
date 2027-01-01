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
 * Takes the topics and material of one quiz over to another one, also in another course.
 *
 * Material in the same course is the same activity. In another course it is looked for by kind and name. What is not there
 * is kept as a missing entry with its name, so the teacher sees what to replace.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class map_copier {
    /** @var string[] names of topics that do not occur in the other quiz */
    public array $skipped = [];

    /** @var string[] names of material that is missing in the other course */
    public array $missing = [];

    /** @var int number of topics that were taken over */
    public int $topics = 0;

    /** @var int number of pieces of material that were taken over */
    public int $materials = 0;

    /** @var place[]|null places of the old quiz, read once for all topics */
    private ?array $oldplaces = null;

    /**
     * Prepares a copy between two quizzes. Rights on both are checked by the caller.
     *
     * @param \cm_info $from the quiz to copy from
     * @param \cm_info $to the quiz to copy to
     * @param string $source where the topics come from, the same for both
     */
    public function __construct(
        /** @var \cm_info the quiz to copy from */
        private readonly \cm_info $from,
        /** @var \cm_info the quiz to copy to */
        private readonly \cm_info $to,
        /** @var string where the topics come from, the same for both */
        private readonly string $source,
    ) {
    }

    /**
     * Copies. Topics and material that are already there stay as they are.
     */
    public function copy(): void {
        global $DB;
        $oldmap = new topic_map((int) $this->from->instance, $this->source);
        $newmap = new topic_map((int) $this->to->instance, $this->source);
        $places = places::of_quiz((int) $this->to->instance, $this->to->context);
        $transaction = $DB->start_delegated_transaction();
        foreach ($oldmap->stored() as $topic) {
            $newid = $this->source === settings::TOPICS_HAND
                ? $this->topic_by_hand($topic, $newmap, $places)
                : $this->found_topic($topic, $newmap, $places);
            if (!$newid) {
                $this->skipped[] = $topic->name;
                continue;
            }
            $this->topics++;
            foreach ($topic->materials as $material) {
                $this->copy_material($material, $newmap, $newid);
            }
        }
        $transaction->allow_commit();
    }

    /**
     * The topic with the same tag or category, or a category with the same name.
     *
     * @param topic $topic the old topic
     * @param topic_map $newmap the new map
     * @param place[] $places places of the new quiz
     * @return int id of the new topic, 0 when it does not occur there
     */
    private function found_topic(topic $topic, topic_map $newmap, array $places): int {
        $found = topic_map::occurring($places, $this->source);
        $sourceid = isset($found[$topic->sourceid]) ? $topic->sourceid
            : array_search($topic->name, array_map(fn($entry) => $entry->name, $found), true);
        return $sourceid ? $newmap->ensure(0, (int) $sourceid, $places) : 0;
    }

    /**
     * The topic with the same name, or a new one with the places that hold the same questions.
     *
     * @param topic $topic the old topic
     * @param topic_map $newmap the new map
     * @param place[] $places places of the new quiz
     * @return int id of the new topic
     */
    private function topic_by_hand(topic $topic, topic_map $newmap, array $places): int {
        foreach ($newmap->stored() as $existing) {
            if ($existing->name === $topic->name) {
                return $existing->id;
            }
        }
        $entries = [];
        $this->oldplaces ??= places::of_quiz((int) $this->from->instance, $this->from->context);
        foreach ($this->oldplaces as $place) {
            if (!$place->random && in_array($place->slotid, $topic->slotids, true)) {
                $entries = [...$entries, ...array_column($place->questions, 'entryid')];
            }
        }
        $same = fn(place $place) => !$place->random && array_intersect(array_column($place->questions, 'entryid'), $entries);
        return $newmap->save_by_hand(0, $topic->name, array_keys(array_filter($places, $same)));
    }

    /**
     * One piece of material.
     *
     * @param material $old the old one
     * @param topic_map $newmap the new map
     * @param int $topicid the new topic
     */
    private function copy_material(material $old, topic_map $newmap, int $topicid): void {
        [$cmid, $part] = $this->same_activity($old);
        foreach ($newmap->require_topic($topicid)->materials as $existing) {
            $same = $cmid ? [$existing->cmid, $existing->part] === [$cmid, $part] : $existing->name === $old->name;
            if ($same) {
                return;
            }
        }
        if (count($newmap->require_topic($topicid)->materials) >= topic_map::MAX_MATERIAL) {
            $this->missing[] = $old->name;
            return;
        }
        if ($cmid) {
            $this->materials++;
        } else {
            $this->missing[] = $old->name;
        }
        $newmap->save_material(new material(
            0,
            $topicid,
            $cmid,
            $part,
            $old->start,
            $old->name,
            $old->minutes,
            $old->question,
            $old->answers,
        ));
    }

    /**
     * The activity in the new course.
     *
     * @param material $old the old material
     * @return int[] [activity, part], both 0 when there is none
     */
    private function same_activity(material $old): array {
        $oldmodinfo = $this->from->get_modinfo();
        $newmodinfo = $this->to->get_modinfo();
        $oldcm = $oldmodinfo->cms[$old->cmid] ?? null;
        if (!$oldcm || (int) $oldcm->id === (int) $this->to->id) {
            return [0, 0];
        }
        if ((int) $this->from->course === (int) $this->to->course) {
            return [$old->cmid, $old->part];
        }
        // Chosen values are compared by title, which holds the name of the chapter or entry as well.
        $wanted = (new catalogue($oldmodinfo, (int) $this->from->id))->title($old->cmid, $old->part);
        $catalogue = new catalogue($newmodinfo, (int) $this->to->id);
        foreach ($catalogue->options() as $options) {
            foreach (array_keys($options, $wanted, true) as $value) {
                [$cmid, $part] = array_map('intval', explode('-', $value));
                if ($newmodinfo->get_cm($cmid)->modname === $oldcm->modname && (bool) $part === (bool) $old->part) {
                    return [$cmid, $part];
                }
            }
        }
        return [0, 0];
    }
}
