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
use quizaccess_revise\local\paths;

/**
 * Reacts to events of Moodle.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observers {
    /**
     * A reset deletes the attempts of a quiz in one go, without a word about single ones. Their paths go too.
     *
     * @param course_reset_ended $event the event
     */
    public static function course_reset_ended(course_reset_ended $event): void {
        paths::delete(
            'quizid IN (SELECT id FROM {quiz} WHERE course = ?) AND attemptid NOT IN (SELECT id FROM {quiz_attempts})',
            [$event->courseid],
        );
    }
}
