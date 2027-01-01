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

use quizaccess_revise\local\access;
use quizaccess_revise\local\exemption;
use quizaccess_revise\local\exemptions;
use quizaccess_revise\local\report;
use quizaccess_revise\local\teacher_page;

/**
 * Data for the page that shows staff how students get on.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_view implements \renderable, \templatable {
    /** @var int People on one page. */
    public const PER_PAGE = 50;
    /** @var bool whether the reader may let people through */
    private readonly bool $canexempt;
    /** @var bool whether full names are always shown to the reader */
    private readonly bool $fullnames;
    /** @var exemptions exemptions of the quiz */
    private readonly exemptions $exemptions;

    /**
     * The page.
     *
     * @param teacher_page $page the opened page
     * @param int $number which page of the people, from 0
     * @param int $now the time
     */
    public function __construct(
        /** @var teacher_page the opened page */
        private readonly teacher_page $page,
        /** @var int which page of the people, from 0 */
        private readonly int $number,
        /** @var int the time */
        private readonly int $now,
    ) {
        $context = $page->cm->context;
        $this->canexempt = access::can_exempt($context);
        $this->fullnames = has_capability('moodle/site:viewfullnames', $context);
        $this->exemptions = new exemptions((int) $page->cm->instance, (int) $page->cm->course);
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $report = new report($this->page->cm);
        $people = $report->people($this->now);
        $shown = array_slice($people, $this->number * self::PER_PAGE, self::PER_PAGE, true);
        $names = $this->names(array_column($shown, 'userid'));
        $topics = array_values(array_map(fn($row) => [
            'name' => $row->name,
            'people' => (int) $row->people,
            'better' => self::share($row),
        ], $report->topics()));
        $materials = array_values(array_map($this->material(...), $report->materials()));
        $exemptions = $this->exemptions();
        $url = teacher_page::url((int) $this->page->cm->id, 'report');
        return [
            'people' => array_values(array_map(fn($row) => $this->person($row, $names[$row->userid] ?? ''), $shown)),
            'haspeople' => (bool) $people,
            'summary' => get_string('report_people', 'quizaccess_revise', [
                'all' => count($people),
                'stuck' => count(array_filter(array_column($people, 'stuck'))),
            ]),
            'paging' => $output->paging_bar(count($people), $this->number, self::PER_PAGE, $url),
            'topics' => $topics,
            'hastopics' => (bool) $topics,
            'hidden' => $report->has_hidden(),
            'materials' => $materials,
            'hasmaterials' => (bool) $materials,
            'exemptions' => $exemptions,
            'hasexemptions' => (bool) $exemptions,
            'add' => $this->canexempt ? teacher_page::url((int) $this->page->cm->id, 'exempt')->out(false) : '',
        ];
    }

    /**
     * One piece of material.
     *
     * @param \stdClass $row row of the report
     * @return array
     */
    private function material(\stdClass $row): array {
        $known = $row->cmid && $this->page->catalogue->describe((int) $row->cmid, (int) $row->part);
        return [
            'name' => $known ? $this->page->catalogue->title((int) $row->cmid, (int) $row->part) : $row->name,
            'topic' => $row->topic,
            'people' => (int) $row->people,
            'better' => self::share($row),
            'little' => report::helps_little($row),
        ];
    }

    /**
     * One person on a path.
     *
     * @param \stdClass $row row of the report
     * @param string $name the name, plain text
     * @return array
     */
    private function person(\stdClass $row, string $name): array {
        $opens = (int) $row->timeopens;
        $free = !$this->page->settings->gate || $this->exemptions->is_free((int) $row->userid, (int) $row->attemptid)
            || ($opens && $opens <= $this->now);
        $reasons = $row->again ? [get_string('stuck_again', 'quizaccess_revise', implode(', ', $row->again))] : [];
        if ($row->days >= report::STILL) {
            $reasons[] = get_string('stuck_still', 'quizaccess_revise', $row->days);
        }
        $date = $opens ? userdate($opens, get_string('strftimedatetime', 'langconfig')) : '';
        $ids = ['userid' => $row->userid, 'kind' => exemption::ONCE];
        return [
            'name' => $name,
            'done' => get_string('report_done', 'quizaccess_revise', ['x' => (int) $row->done, 'y' => (int) $row->stops]),
            'next' => get_string(
                match (true) {
                    $free => 'report_open',
                    (bool) $opens => 'report_date',
                    default => 'report_waits',
                },
                'quizaccess_revise',
                ['attempt' => $row->attempt + 1, 'date' => $date],
            ),
            'stuck' => implode(' ', $reasons),
            'let' => $this->canexempt && !$free
                ? teacher_page::url((int) $this->page->cm->id, 'exempt', $ids)->out(false) : '',
        ];
    }

    /**
     * Exemptions the reader may see.
     *
     * @return array
     */
    private function exemptions(): array {
        $groups = access::groups($this->page->cm);
        $rows = $this->exemptions->all();
        $seen = array_flip(access::visible($this->page->cm, array_column($rows, 'userid')));
        $rows = array_filter($rows, fn($row) => $row->userid
            ? isset($seen[$row->userid]) : isset($groups[$row->groupid]));
        $names = $this->names([...array_column($rows, 'userid'), ...array_column($rows, 'by')]);
        $context = ['context' => $this->page->cm->context, 'escape' => false];
        $list = [];
        foreach ($rows as $row) {
            $delete = ['delete' => $row->id];
            $list[] = [
                'who' => $row->userid ? $names[$row->userid] ?? '' : format_string($groups[$row->groupid]->name, true, $context),
                'what' => get_string('exempt_' . $row->kind, 'quizaccess_revise', $row->stops),
                'reason' => $row->reason,
                'by' => $names[$row->by] ?? '',
                'when' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                'delete' => $this->canexempt ? teacher_page::url((int) $this->page->cm->id, 'exempt', $delete)->out(false) : '',
            ];
        }
        return $list;
    }

    /**
     * Names of people.
     *
     * @param int[] $ids their ids
     * @return string[] id => name, plain text
     */
    private function names(array $ids): array {
        global $DB;
        $ids = array_unique(array_filter($ids));
        $users = $ids ? $DB->get_records_list('user', 'id', $ids) : [];
        return array_map(fn($user) => fullname($user, $this->fullnames), $users);
    }

    /**
     * How often a topic went well in the next attempt.
     *
     * @param \stdClass $row row with known and better
     * @return string
     */
    private static function share(\stdClass $row): string {
        return $row->known
            ? get_string('xofy', 'quizaccess_revise', ['x' => (int) $row->better, 'y' => (int) $row->known])
            : get_string('notyet', 'quizaccess_revise');
    }
}
