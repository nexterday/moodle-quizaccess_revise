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
 * Quizzes whose topics the signed-in person may take over.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class copy_sources {
    /** @var int The newest maps that are looked at. */
    private const MAX = 200;

    /**
     * Quizzes with material, in courses where the person may change it. Those of the same course come first.
     *
     * @param \cm_info $target the quiz to copy to
     * @return \cm_info[] course module id => quiz
     */
    public static function for_quiz(\cm_info $target): array {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT q.id, q.course, MAX(t.timemodified) AS changed
               FROM {quizaccess_revise_topic} t
               JOIN {quiz} q ON q.id = t.quizid
              WHERE q.id <> :self
           GROUP BY q.id, q.course
           ORDER BY MAX(t.timemodified) DESC, q.id DESC",
            ['self' => $target->instance],
            0,
            self::MAX,
        );
        $found = [];
        foreach ($rows as $row) {
            $context = \context_course::instance($row->course, IGNORE_MISSING);
            // The course is asked first: reading all activities of 200 courses would take long.
            if (!$context || !(is_viewing($context) || is_enrolled($context, null, '', true))) {
                continue;
            }
            $cm = get_fast_modinfo($row->course)->instances['quiz'][$row->id] ?? null;
            if ($cm && $cm->uservisible && !$cm->deletioninprogress && access::can_manage($cm->context)) {
                $found[(int) $cm->id] = $cm;
            }
        }
        uasort($found, fn($a, $b) => (int) ($b->course == $target->course) <=> (int) ($a->course == $target->course));
        return $found;
    }
}
