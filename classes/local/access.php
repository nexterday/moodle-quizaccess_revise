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
    /** @var string Settings, topics and material. */
    public const MANAGE = 'quizaccess/revise:manage';
    /** @var string The page for staff. */
    public const VIEW = 'quizaccess/revise:viewreport';
    /** @var string Let somebody through. */
    public const EXEMPT = 'quizaccess/revise:exempt';

    /**
     * Whether the signed-in person may change settings, topics and material here.
     *
     * @param \context $context the quiz, or the course while a quiz is being added
     * @return bool
     */
    public static function can_manage(\context $context): bool {
        return self::allowed(self::MANAGE, $context);
    }

    /**
     * Whether the signed-in person may see how students are doing here.
     *
     * @param \context $context the quiz
     * @return bool
     */
    public static function can_view(\context $context): bool {
        return self::allowed(self::VIEW, $context);
    }

    /**
     * Whether the signed-in person may let somebody through here.
     *
     * @param \context $context the quiz
     * @return bool
     */
    public static function can_exempt(\context $context): bool {
        return self::allowed(self::EXEMPT, $context);
    }

    /**
     * Stops with "no permission" unless the signed-in person has a staff right here.
     *
     * @param string $capability one of the constants
     * @param \context $context the quiz
     */
    public static function require_right(string $capability, \context $context): void {
        if (!self::allowed($capability, $context)) {
            throw new \required_capability_exception($context, $capability, 'nopermissions', '');
        }
    }

    /**
     * Students the signed-in person may see: active in the course, and in the chosen group or the own ones.
     *
     * @param \cm_info $cm the quiz
     * @param bool $chosen whether the menu of groups on the page counts
     * @return array [SQL that gives the ids, named parameters]
     */
    public static function students_sql(\cm_info $cm, bool $chosen = true): array {
        global $DB;
        [$sql, $params] = get_enrolled_sql($cm->context, 'mod/quiz:attempt', 0, true);
        $group = $chosen ? (int) groups_get_activity_group($cm, true) : 0;
        if ($group) {
            $groups = [$group];
        } else if (self::sees_all_groups($cm)) {
            return [$sql, $params];
        } else {
            $groups = array_keys(groups_get_activity_allowed_groups($cm));
        }
        // In no group means nobody, never everybody.
        [$in, $ids] = $DB->get_in_or_equal($groups, SQL_PARAMS_NAMED, 'revisegroup', true, 0);
        $sql = "SELECT m.userid FROM {groups_members} m WHERE m.groupid $in AND m.userid IN ($sql)";
        return [$sql, $params + $ids];
    }

    /**
     * Whether the signed-in person may see one student.
     *
     * @param \cm_info $cm the quiz
     * @param int $userid the student
     * @return bool
     */
    public static function can_see_student(\cm_info $cm, int $userid): bool {
        return (bool) self::visible($cm, [$userid]);
    }

    /**
     * Those of some students the signed-in person may see.
     *
     * @param \cm_info $cm the quiz
     * @param int[] $userids the students
     * @return int[]
     */
    public static function visible(\cm_info $cm, array $userids): array {
        global $DB;
        [$sql, $params] = self::students_sql($cm, false);
        [$in, $ids] = $DB->get_in_or_equal(array_unique($userids), SQL_PARAMS_NAMED, 'revisestudent', true, 0);
        return array_map('intval', $DB->get_fieldset_select('user', 'id', "id $in AND id IN ($sql)", $params + $ids));
    }

    /**
     * Whether the signed-in person may decide something for a whole group.
     *
     * @param \cm_info $cm the quiz
     * @param int $groupid the group
     * @return bool
     */
    public static function can_see_group(\cm_info $cm, int $groupid): bool {
        return isset(self::groups($cm)[$groupid]);
    }

    /**
     * Groups the signed-in person may choose.
     *
     * @param \cm_info $cm the quiz
     * @return \stdClass[] id => group
     */
    public static function groups(\cm_info $cm): array {
        return self::sees_all_groups($cm)
            ? groups_get_all_groups($cm->course, 0, $cm->groupingid, 'g.*', false, true)
            : groups_get_activity_allowed_groups($cm);
    }

    /**
     * Whether no group hides anybody from the signed-in person.
     *
     * @param \cm_info $cm the quiz
     * @return bool
     */
    private static function sees_all_groups(\cm_info $cm): bool {
        return groups_get_activity_groupmode($cm) != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $cm->context);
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
