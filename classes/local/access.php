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
     * Staff who may know how one student is doing: not suspended, and with separate groups only from the same group.
     *
     * @param \cm_info $cm the quiz
     * @param int $userid the student
     * @return \stdClass[] users
     */
    public static function staff_of(\cm_info $cm, int $userid): array {
        $staff = get_enrolled_users($cm->context, 'quizaccess/revise:viewreport', 0, 'u.*', null, 0, 0, true);
        unset($staff[$userid]);
        if (groups_get_activity_groupmode($cm) != SEPARATEGROUPS) {
            return $staff;
        }
        $groups = fn($id) => groups_get_all_groups($cm->course, $id, $cm->groupingid, 'g.id', false, true);
        $own = $groups($userid);
        // Somebody in no group shares none, so only staff who see all groups are left.
        return array_filter($staff, fn($user) => has_capability('moodle/site:accessallgroups', $cm->context, $user)
            || array_intersect_key($own, $groups($user->id)));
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
