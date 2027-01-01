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

use quizaccess_revise\event\exemption_added;
use quizaccess_revise\event\exemption_removed;

/**
 * All exemptions of one quiz.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class exemptions {
    /** @var exemption[]|null id => exemption, read when it is needed */
    private ?array $rows = null;

    /**
     * Exemptions of a quiz.
     *
     * @param int $quizid the quiz
     * @param int $courseid its course
     */
    public function __construct(
        /** @var int the quiz */
        private readonly int $quizid,
        /** @var int its course */
        private readonly int $courseid,
    ) {
    }

    /**
     * All of them, the newest first.
     *
     * @return exemption[] id => exemption
     */
    public function all(): array {
        global $DB;
        if ($this->rows === null) {
            $this->rows = [];
            $rows = $DB->get_records('quizaccess_revise_exempt', ['quizid' => $this->quizid], 'timecreated DESC, id DESC');
            foreach ($rows as $row) {
                $this->rows[(int) $row->id] = new exemption(
                    (int) $row->id,
                    (int) $row->userid,
                    (int) $row->groupid,
                    $row->kind,
                    (int) $row->attemptid,
                    (int) $row->stops,
                    $row->reason,
                    (int) $row->usermodified,
                    (int) $row->timecreated,
                );
            }
        }
        return $this->rows;
    }

    /**
     * Whether the next attempt of somebody does not wait.
     *
     * @param int $userid the student
     * @param int $attemptid the last attempt
     * @return bool
     */
    public function is_free(int $userid, int $attemptid): bool {
        return (bool) array_filter(
            $this->of($userid),
            fn($row) => $row->kind === exemption::FREE || ($row->kind === exemption::ONCE && $row->attemptid === $attemptid),
        );
    }

    /**
     * The number of topics somebody gets at most.
     *
     * @param int $userid the student
     * @param int $usual the number for everybody
     * @return int
     */
    public function max_stops(int $userid, int $usual): int {
        $short = array_filter($this->of($userid), fn($row) => $row->kind === exemption::SHORT);
        return min([$usual, ...array_column($short, 'stops')]);
    }

    /**
     * Adds one. A newer decision about the same person or group takes the place of the older one.
     *
     * @param exemption $new the new one
     */
    public function add(exemption $new): void {
        global $DB, $USER;
        $who = ['quizid' => $this->quizid, 'userid' => $new->userid, 'groupid' => $new->groupid];
        $transaction = $DB->start_delegated_transaction();
        foreach ($this->all() as $old) {
            $same = $old->userid === $new->userid && $old->groupid === $new->groupid;
            if ($same && ($old->kind === exemption::ONCE) === ($new->kind === exemption::ONCE)) {
                $DB->delete_records('quizaccess_revise_exempt', ['id' => $old->id]);
            }
        }
        $id = $DB->insert_record('quizaccess_revise_exempt', $who + [
            'kind' => $new->kind,
            'attemptid' => $new->attemptid,
            'stops' => $new->stops,
            'reason' => \core_text::substr($new->reason, 0, 255),
            'usermodified' => $USER->id,
            'timecreated' => time(),
        ]);
        $transaction->allow_commit();
        $this->rows = null;
        exemption_added::create($this->event($this->all()[$id]))->trigger();
    }

    /**
     * Takes one back.
     *
     * @param int $id the row
     */
    public function delete(int $id): void {
        global $DB;
        $old = $this->all()[$id] ?? null;
        if ($old) {
            $DB->delete_records('quizaccess_revise_exempt', ['id' => $id]);
            $this->rows = null;
            exemption_removed::create($this->event($old))->trigger();
        }
    }

    /**
     * Values of an event.
     *
     * @param exemption $row what it is about
     * @return array
     */
    private function event(exemption $row): array {
        $cm = get_coursemodule_from_instance('quiz', $this->quizid, $this->courseid, false, MUST_EXIST);
        return [
            'objectid' => $row->id,
            'context' => \context_module::instance($cm->id),
            'relateduserid' => $row->userid ?: null,
            'other' => ['groupid' => $row->groupid, 'kind' => $row->kind],
        ];
    }

    /**
     * Exemptions that hold for a person, by name or by a group.
     *
     * @param int $userid the student
     * @return exemption[]
     */
    private function of(int $userid): array {
        $rows = $this->all();
        if (!$rows) {
            return [];
        }
        // Groups with hidden members count as well: the exemption works, and nobody sees the group here.
        $groups = array_flip(groups_get_user_groups($this->courseid, $userid, true)[0]);
        return array_filter(
            $rows,
            fn($row) => $row->userid ? $row->userid === $userid : isset($groups[$row->groupid]),
        );
    }
}
