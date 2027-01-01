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

namespace quizaccess_revise;

use core\event\course_reset_ended;
use core\event\group_deleted;
use mod_quiz\event\attempt_regraded;
use mod_quiz\event\question_manually_graded;
use quizaccess_revise\local\effect;
use quizaccess_revise\local\paths;
use quizaccess_revise\task\tell_student;

/**
 * Reacts to events of Moodle.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observers {
    /** @var int Seconds to wait, because somebody who marks an attempt usually goes on with its next question. */
    private const PAUSE = 10 * MINSECS;

    /**
     * An answer was marked by a person. If it was the last one that waited, the student hears that there are topics.
     *
     * @param question_manually_graded $event the event
     */
    public static function question_manually_graded(question_manually_graded $event): void {
        global $DB;
        // Most quizzes do not use the rule, and marking must not get slower for them.
        if (!$DB->record_exists('quizaccess_revise', ['quizid' => $event->other['quizid'], 'enabled' => 1])) {
            return;
        }
        $task = tell_student::for_attempt((int) $event->other['attemptid']);
        $task->set_next_run_time(time() + self::PAUSE);
        \core\task\manager::queue_adhoc_task($task, true);
        $userid = (int) $DB->get_field('quiz_attempts', 'userid', ['id' => $event->other['attemptid']]);
        effect::measure_later((int) $event->other['quizid'], $userid, (int) $event->other['attemptid']);
    }

    /**
     * New marks can change how the topics of the last path went.
     *
     * @param attempt_regraded $event the event
     */
    public static function attempt_regraded(attempt_regraded $event): void {
        effect::measure_later((int) $event->other['quizid'], (int) $event->relateduserid, (int) $event->objectid);
    }

    /**
     * A deleted group takes its exemptions along.
     *
     * @param group_deleted $event the event
     */
    public static function group_deleted(group_deleted $event): void {
        global $DB;
        $DB->delete_records('quizaccess_revise_exempt', ['groupid' => $event->objectid]);
    }

    /**
     * A reset deletes the attempts of a quiz in one go, without a word about single ones. Their paths go too.
     *
     * @param course_reset_ended $event the event
     */
    public static function course_reset_ended(course_reset_ended $event): void {
        global $DB;
        paths::delete(
            'quizid IN (SELECT id FROM {quiz} WHERE course = ?) AND attemptid NOT IN (SELECT id FROM {quiz_attempts})',
            [$event->courseid],
        );
        $DB->delete_records_select(
            'quizaccess_revise_exempt',
            'attemptid > 0 AND quizid IN (SELECT id FROM {quiz} WHERE course = ?)
                AND attemptid NOT IN (SELECT id FROM {quiz_attempts})',
            [$event->courseid],
        );
    }
}
