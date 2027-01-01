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
 * The only place that answers questions about rights.
 *
 * A suspended teacher keeps the role, so has_capability() alone still says yes. Every check of a staff right therefore also
 * asks whether the person really belongs to the course at the moment, or works above it without being enrolled.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class access {
    /**
     * Whether the signed-in person may change settings, topics and material here.
     *
     * @param \context $context the quiz, or the course while a quiz is being added
     * @return bool
     */
    public static function can_manage(\context $context): bool {
        return self::allowed('quizaccess/revise:manage', $context);
    }

    /**
     * Stops with "no permission" unless the signed-in person may change topics and material here.
     *
     * @param \context $context the quiz
     */
    public static function require_manage(\context $context): void {
        if (!self::can_manage($context)) {
            throw new \required_capability_exception($context, 'quizaccess/revise:manage', 'nopermissions', '');
        }
    }

    /**
     * Stops with "no permission" unless the signed-in person takes part in this quiz.
     *
     * @param \context $context the quiz
     */
    public static function require_attempt(\context $context): void {
        require_capability('mod/quiz:attempt', $context);
    }

    /**
     * A staff right of somebody who is not suspended in the course.
     *
     * @param string $capability the right
     * @param \context $context where
     * @return bool
     */
    private static function allowed(string $capability, \context $context): bool {
        if (!has_capability($capability, $context)) {
            return false;
        }
        $course = $context->get_course_context(false);
        if (!$course) {
            return true;
        }
        return is_enrolled($course, null, '', true) || !is_enrolled($course) || is_viewing($course);
    }
}
