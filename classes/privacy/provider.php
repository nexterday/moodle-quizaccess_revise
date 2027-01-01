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

namespace quizaccess_revise\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use quizaccess_revise\local\paths;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\store;
use quizaccess_revise\local\verdict;

/**
 * Tells what is stored about people, exports and deletes it.
 *
 * The quiz hands these tasks on to its rules, but only for people with an attempt. Somebody who was only let through, or who
 * let others through, would be missed there, so this provider works on its own.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[][] columns with personal data, table without prefix => columns */
    private const COLUMNS = [
        'path' => ['userid', 'attemptid', 'state', 'level', 'proof', 'timeopens', 'timecreated', 'timedone'],
        'stop' => ['topicid', 'materialid', 'timeopened', 'timedone', 'answer', 'better'],
        'exempt' => ['userid', 'kind', 'attemptid', 'stops', 'reason', 'usermodified', 'timecreated'],
    ];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        foreach (self::COLUMNS as $table => $columns) {
            $texts = array_map(fn($column) => "privacy:metadata:$table:$column", $columns);
            $name = "quizaccess_revise_$table";
            $collection->add_database_table($name, array_combine($columns, $texts), "privacy:metadata:$table");
        }
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (['path' => ['userid'], 'exempt' => ['userid', 'usermodified']] as $table => $columns) {
            foreach ($columns as $column) {
                $list->add_from_sql(
                    "SELECT c.id
                       FROM {quizaccess_revise_$table} r
                       JOIN {course_modules} cm ON cm.instance = r.quizid
                       JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                       JOIN {context} c ON c.instanceid = cm.id AND c.contextlevel = :level
                      WHERE r.$column = :userid",
                    ['level' => CONTEXT_MODULE, 'userid' => $userid],
                );
            }
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $quizid = self::quiz_of($userlist->get_context());
        foreach (['path' => ['userid'], 'exempt' => ['userid', 'usermodified']] as $table => $columns) {
            foreach ($columns as $column) {
                $sql = "SELECT $column FROM {quizaccess_revise_$table} WHERE quizid = ? AND $column > 0";
                $userlist->add_from_sql($column, $sql, [$quizid]);
            }
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $quizid = self::quiz_of($context);
            $data = array_filter([
                'paths' => $quizid ? self::paths($quizid, $userid) : [],
                'exemptions' => $quizid ? self::exemptions('userid', $quizid, $userid) : [],
                'decisions' => $quizid ? self::exemptions('usermodified', $quizid, $userid) : [],
            ]);
            if ($data) {
                writer::with_context($context)->export_data([get_string('pluginname', 'quizaccess_revise')], (object) $data);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        $quizid = self::quiz_of($context);
        if ($quizid) {
            paths::delete('quizid = ?', [$quizid]);
            $DB->delete_records('quizaccess_revise_exempt', ['quizid' => $quizid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete(self::quiz_of($context), [(int) $contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete(self::quiz_of($userlist->get_context()), $userlist->get_userids());
    }

    /**
     * Deletes what belongs to people in one quiz. What they decided about others stays, without their name.
     *
     * @param int $quizid the quiz
     * @param int[] $userids the people
     */
    private static function delete(int $quizid, array $userids): void {
        global $DB;
        if (!$quizid || !$userids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($userids);
        $params = [$quizid, ...$params];
        paths::delete("quizid = ? AND userid $in", $params);
        $DB->delete_records_select('quizaccess_revise_exempt', "quizid = ? AND userid $in", $params);
        $DB->set_field_select('quizaccess_revise_exempt', 'usermodified', 0, "quizid = ? AND usermodified $in", $params);
    }

    /**
     * Paths of somebody.
     *
     * @param int $quizid the quiz
     * @param int $userid the student
     * @return array
     */
    private static function paths(int $quizid, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        // How a topic went in the next attempt is a result of that attempt, and the quiz may hide it.
        $needed = store::load($quizid)[1]->threshold === settings::FROM_TOPIC ? verdict::MARKS : verdict::CORRECTNESS;
        $attempts = quiz_get_user_attempts($quizid, $userid, 'finished');
        $paths = [];
        $rows = $DB->get_records('quizaccess_revise_path', ['quizid' => $quizid, 'userid' => $userid], 'id', 'id, attemptid');
        foreach ($rows as $row) {
            $path = paths::find((int) $row->attemptid);
            $later = array_filter($attempts, fn($attempt) => $attempt->id > $row->attemptid);
            $known = $later && verdict::of_attempt(reset($later)) >= $needed;
            $better = $DB->get_records_menu('quizaccess_revise_stop', ['pathid' => $row->id], '', 'id, better');
            $stops = [];
            foreach ($path->stops as $stop) {
                $stops[] = array_filter([
                    'topic' => $stop->topic,
                    'material' => $stop->material->name ?? '',
                    'opened' => $stop->timeopened ? transform::datetime($stop->timeopened) : '',
                    'done' => $stop->timedone ? transform::datetime($stop->timedone) : '',
                    'answer' => $stop->answer,
                    'right_in_next_attempt' => $known && $better[$stop->id] !== null ? transform::yesno($better[$stop->id]) : '',
                ], fn($value) => $value !== '');
            }
            $paths[] = [
                'state' => $path->state,
                'next_attempt_opens' => $path->timeopens ? transform::datetime($path->timeopens) : '',
                'topics' => $stops,
            ];
        }
        return $paths;
    }

    /**
     * Exemptions of somebody, or those somebody decided. Names of others are left out.
     *
     * @param string $column userid or usermodified
     * @param int $quizid the quiz
     * @param int $userid the person
     * @return array
     */
    private static function exemptions(string $column, int $quizid, int $userid): array {
        global $DB;
        $rows = $DB->get_records('quizaccess_revise_exempt', ['quizid' => $quizid, $column => $userid], 'id');
        return array_values(array_map(fn($row) => [
            'what' => get_string("exempt_$row->kind", 'quizaccess_revise', $row->stops),
            'reason' => $row->reason,
            'time' => transform::datetime($row->timecreated),
        ], $rows));
    }

    /**
     * The quiz of a context.
     *
     * @param \context $context the context
     * @return int 0 when it is none
     */
    private static function quiz_of(\context $context): int {
        $cm = $context instanceof \context_module ? get_coursemodule_from_id('quiz', $context->instanceid) : null;
        return $cm ? (int) $cm->instance : 0;
    }
}
