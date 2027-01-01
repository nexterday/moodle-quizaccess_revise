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

use quizaccess_revise\hook\material_wanted;
use quizaccess_revise\local\catalogue;
use quizaccess_revise\local\material;
use quizaccess_revise\local\place;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\suggestions;
use quizaccess_revise\local\teacher_page;
use quizaccess_revise\local\topic;
use quizaccess_revise\local\topic_map;

/**
 * Data for the page with all topics and their material.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class map_view implements \renderable, \templatable {
    /** @var int Offers of other plugins for one topic. */
    private const MAX_OFFERS = 3;

    /** @var suggestions|null made only when a topic has no material yet */
    private ?suggestions $suggestions = null;

    /**
     * The page of one quiz.
     *
     * @param teacher_page $page the opened page
     */
    public function __construct(
        /** @var teacher_page the opened page */
        private readonly teacher_page $page,
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $page = $this->page;
        $cmid = (int) $page->cm->id;
        $topics = $page->map->in_quiz($page->places());
        $ready = count(array_filter($topics, fn($topic) => (bool) $topic->materials));
        $byhand = $page->settings->topicsource === settings::TOPICS_HAND;
        return [
            'cmid' => $cmid,
            'sesskey' => sesskey(),
            'action' => $page->home()->out(false),
            'switchedoff' => !$page->enabled,
            'sources' => $this->sources(),
            'byhand' => $byhand,
            'summary' => get_string('summary', 'quizaccess_revise', ['ready' => $ready, 'all' => count($topics)]),
            'topics' => array_map(fn($topic) => $this->topic($topic), $topics),
            'hastopics' => (bool) $topics,
            'nothing' => get_string(
                $page->places() ? 'notopics_' . $page->settings->topicsource : 'noquestions',
                'quizaccess_revise',
            ),
            'unused' => array_map(fn($topic) => $this->topic($topic, true), $byhand ? [] : $page->map->unused($topics)),
            'hasunused' => !$byhand && $page->map->unused($topics),
            'addtopic' => $byhand ? teacher_page::url($cmid, 'topic')->out(false) : '',
            'help' => $this->help(),
            'tryout' => $ready ? teacher_page::url($cmid, 'tryout')->out(false) : '',
            'copy' => teacher_page::url($cmid, 'copy')->out(false),
        ];
    }

    /**
     * The choice where topics come from, with the number of topics each way gives.
     *
     * @return array
     */
    private function sources(): array {
        $sources = [];
        foreach (settings::topic_sources() as $source) {
            $count = $source === settings::TOPICS_HAND
                ? count((new topic_map($this->page->map->quizid, $source))->stored())
                : count(topic_map::occurring($this->page->places(), $source));
            $sources[] = [
                'value' => $source,
                'label' => get_string('source_' . $source, 'quizaccess_revise', $count),
                'chosen' => $source === $this->page->settings->topicsource,
            ];
        }
        return $sources;
    }

    /**
     * Activities to choose from for "Ask for help", grouped by section.
     *
     * @return array
     */
    private function help(): array {
        $sections = [];
        foreach ($this->page->catalogue->options() as $name => $options) {
            $activities = [];
            foreach ($options as $value => $title) {
                // Chapters and entries are no places to ask.
                if (str_ends_with($value, '-0')) {
                    $chosen = $value === $this->page->settings->help . '-0';
                    $activities[] = ['value' => $value, 'title' => $title, 'chosen' => $chosen];
                }
            }
            $sections[] = ['name' => $name, 'activities' => $activities];
        }
        return $sections;
    }

    /**
     * One topic.
     *
     * @param topic $topic the topic
     * @param bool $unused whether no question of the quiz belongs to it
     * @return array
     */
    private function topic(topic $topic, bool $unused = false): array {
        $cmid = (int) $this->page->cm->id;
        $numbers = array_map(
            fn(place $place) => $place->number,
            array_intersect_key($this->page->places(), array_flip($topic->slotids)),
        );
        $ids = ['topicid' => $topic->id, 'sourceid' => $topic->sourceid];
        $suggestions = [];
        if (!$topic->materials) {
            $this->suggestions ??= new suggestions($this->page->catalogue);
            foreach ($this->offers($topic) + $this->suggestions->for_topic($topic) as $value => $title) {
                $suggestions[] = $ids + ['value' => $value, 'title' => $title];
            }
        }
        $byhand = !$topic->sourceid;
        return $ids + [
            'name' => $topic->name,
            'places' => $numbers
                ? get_string(count($numbers) === 1 ? 'place' : 'places', 'quizaccess_revise', implode(', ', $numbers))
                : get_string('noplaces', 'quizaccess_revise'),
            'materials' => array_values(array_map(fn($item) => $this->material($item, $topic), $topic->materials)),
            'hasmaterials' => (bool) $topic->materials,
            'suggestions' => $suggestions,
            'full' => count($topic->materials) >= topic_map::MAX_MATERIAL,
            'add' => teacher_page::url($cmid, 'material', $ids)->out(false),
            'edit' => $byhand ? teacher_page::url($cmid, 'topic', ['topicid' => $topic->id])->out(false) : '',
            // A tag or category comes back as long as a question has it, so there is nothing to delete.
            'delete' => $byhand || $unused
                ? teacher_page::url($cmid, 'topics', ['action' => 'deletetopic', 'id' => $topic->id])->out(false) : '',
        ];
    }

    /**
     * What other plugins offer for a topic. Only what this teacher could choose by hand is taken.
     *
     * @param topic $topic the topic
     * @return string[] value to choose => title as plain text
     */
    private function offers(topic $topic): array {
        $cm = $this->page->cm;
        $hook = new material_wanted(
            (int) $cm->course,
            (int) $cm->id,
            $topic->name,
            $this->page->settings->topicsource,
            $topic->sourceid,
        );
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        $offers = [];
        foreach ($hook->get_offers() as $value) {
            $target = count($offers) < self::MAX_OFFERS ? $this->page->catalogue->parse($value) : null;
            if ($target) {
                $offers[$value] = $this->page->catalogue->title(...$target);
            }
        }
        return $offers;
    }

    /**
     * One piece of material.
     *
     * @param material $material the material
     * @param topic $topic its topic
     * @return array
     */
    private function material(material $material, topic $topic): array {
        $cmid = (int) $this->page->cm->id;
        $about = $this->page->catalogue->describe($material->cmid, $material->part);
        $limits = $about ? $this->page->catalogue->limits($material->cmid, $material->part) : 'missing';
        $visible = $about && $this->page->catalogue->state($material->cmid, $material->part) === catalogue::OPEN;
        return [
            'id' => $material->id,
            'title' => $about->title ?? $material->name,
            'kind' => $about->kind ?? '',
            'url' => $visible ? $about->url->out(false) : '',
            'minutes' => get_string('minutes_short', 'quizaccess_revise', $material->minutes),
            'start' => $material->start ? get_string('startsat', 'quizaccess_revise', self::clock($material->start)) : '',
            'check' => $material->question,
            'warning' => $limits ? get_string('limit_' . $limits, 'quizaccess_revise') : '',
            'first' => array_key_first($topic->materials) === $material->id,
            'edit' => teacher_page::url($cmid, 'material', ['id' => $material->id])->out(false),
            'delete' => teacher_page::url($cmid, 'topics', ['action' => 'deletematerial', 'id' => $material->id])->out(false),
        ];
    }

    /**
     * Seconds as on a film player, such as 3:25 or 1:02:05.
     *
     * @param int $seconds the seconds
     * @return string
     */
    public static function clock(int $seconds): string {
        return $seconds >= HOURSECS
            ? sprintf('%d:%02d:%02d', intdiv($seconds, HOURSECS), intdiv($seconds % HOURSECS, 60), $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /**
     * The opposite of clock().
     *
     * @param string $text such as 3:25, 1:02:05 or 90
     * @return int|null seconds, or nothing when it is no such time
     */
    public static function seconds(string $text): ?int {
        $text = trim($text);
        if ($text === '') {
            return 0;
        }
        if (!preg_match('/^(?:(?:(\d{1,2}):)?([0-5]?\d):)?([0-5]\d|\d)$/', $text, $match)) {
            return preg_match('/^\d{1,5}$/', $text) && (int) $text <= DAYSECS ? (int) $text : null;
        }
        return (int) $match[1] * HOURSECS + (int) $match[2] * 60 + (int) $match[3];
    }
}
