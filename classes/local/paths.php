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
 * Loads and saves paths.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class paths {
    /**
     * The path after an attempt.
     *
     * @param int $attemptid the attempt
     * @return path|null
     */
    public static function find(int $attemptid): ?path {
        global $DB;
        $row = $DB->get_record('quizaccess_revise_path', ['attemptid' => $attemptid]);
        if (!$row) {
            return null;
        }
        $rows = $DB->get_records_sql(
            "SELECT s.id, s.pathid, s.topicid, s.timeopened, s.timedone, s.answer, t.name AS topic, m.id AS materialid,
                    m.cmid, m.part, m.start, m.name, m.minutes, m.checktext, m.checkanswers
               FROM {quizaccess_revise_stop} s
          LEFT JOIN {quizaccess_revise_topic} t ON t.id = s.topicid
          LEFT JOIN {quizaccess_revise_material} m ON m.id = s.materialid
              WHERE s.pathid = :pathid
           ORDER BY s.sortorder, s.id",
            ['pathid' => $row->id],
        );
        $stops = [];
        foreach ($rows as $stop) {
            $material = $stop->materialid ? material::from_row((object) (['id' => $stop->materialid] + (array) $stop)) : null;
            $stops[(int) $stop->id] = new stop(
                (int) $stop->id,
                (int) $stop->pathid,
                (int) $stop->topicid,
                (string) $stop->topic,
                $material,
                (int) $stop->timeopened,
                (int) $stop->timedone,
                (string) $stop->answer,
            );
        }
        return new path(
            (int) $row->id,
            (int) $row->attemptid,
            (int) $row->userid,
            $row->state,
            $row->basis,
            (int) $row->level,
            $row->proof,
            (int) $row->timeopens,
            $stops,
        );
    }

    /**
     * Makes a path, or brings an unfinished one up to date. What is done or was opened stays.
     *
     * @param path|null $old the present path
     * @param \stdClass $attempt the attempt it follows
     * @param array $values columns of the path
     * @param array $planned the stops: list of [topic, material]
     */
    public static function save(?path $old, \stdClass $attempt, array $values, array $planned): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        try {
            self::write($old, $attempt, $values, $planned);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            // The caller lets the student pass after an error, and must not inherit an open transaction.
            $transaction->rollback($e);
        }
    }

    /**
     * Writes the rows of a path, see save().
     *
     * @param path|null $old the present path
     * @param \stdClass $attempt the attempt it follows
     * @param array $values columns of the path
     * @param array $planned the stops: list of [topic, material]
     */
    private static function write(?path $old, \stdClass $attempt, array $values, array $planned): void {
        global $DB;
        if ($old) {
            $pathid = $old->id;
            $DB->update_record('quizaccess_revise_path', ['id' => $pathid] + $values);
        } else {
            $pathid = $DB->insert_record('quizaccess_revise_path', $values + [
                'quizid' => $attempt->quiz,
                'userid' => $attempt->userid,
                'attemptid' => $attempt->id,
                'timecreated' => time(),
                'timedone' => 0,
            ]);
        }
        $present = array_column($old->stops ?? [], null, 'topicid');
        $wanted = [];
        foreach ($planned as $order => [$topic, $material]) {
            $wanted[$topic->id] = true;
            if (isset($present[$topic->id])) {
                $DB->set_field('quizaccess_revise_stop', 'sortorder', $order + 1, ['id' => $present[$topic->id]->id]);
            } else {
                $DB->insert_record('quizaccess_revise_stop', [
                    'pathid' => $pathid,
                    'topicid' => $topic->id,
                    'materialid' => $material->id,
                    'sortorder' => $order + 1,
                    'timeopened' => 0,
                    'timedone' => 0,
                ]);
            }
        }
        foreach ($present as $topicid => $stop) {
            if (!isset($wanted[$topicid]) && !$stop->timedone) {
                $DB->delete_records('quizaccess_revise_stop', ['id' => $stop->id]);
            }
        }
    }

    /**
     * Notes that the material of a stop was opened. Only the first time counts.
     *
     * @param stop $stop the stop
     * @param int $now the time
     * @return bool whether this was the first time
     */
    public static function opened(stop $stop, int $now): bool {
        global $DB;
        if ($stop->timeopened) {
            return false;
        }
        $DB->set_field_select('quizaccess_revise_stop', 'timeopened', $now, 'id = ? AND timeopened = 0', [$stop->id]);
        return true;
    }

    /**
     * Marks a stop as done.
     *
     * @param stop $stop the stop
     * @param string $answer sentence or chosen answer
     * @param int $now the time
     */
    public static function done(stop $stop, string $answer, int $now): void {
        global $DB;
        // A second click or a second window changes nothing, because the first answer stays.
        $DB->execute(
            "UPDATE {quizaccess_revise_stop} SET timedone = :now, answer = :answer WHERE id = :id AND timedone = 0",
            ['now' => $now, 'answer' => $answer, 'id' => $stop->id],
        );
    }

    /**
     * Closes a path.
     *
     * @param path $path the path
     * @param string $state DONE or LIFTED
     * @param int $now the time
     */
    public static function close(path $path, string $state, int $now): void {
        global $DB;
        $DB->update_record('quizaccess_revise_path', ['id' => $path->id, 'state' => $state, 'timedone' => $now]);
    }

    /**
     * How many people are in the middle of a path, of those the signed-in person may see.
     *
     * @param \cm_info $cm the quiz
     * @return int
     */
    public static function count_open(\cm_info $cm): int {
        global $DB;
        [$students, $params] = access::students_sql($cm, false);
        $params += ['revisequiz' => $cm->instance, 'revisestate' => path::OPEN];
        // Somebody who went on to a newer attempt has left the old path behind, also when it was never finished.
        return $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {quizaccess_revise_path} p
              WHERE p.quizid = :revisequiz AND p.state = :revisestate AND p.userid IN ($students)
                    AND NOT EXISTS (SELECT 1
                                      FROM {quiz_attempts} n
                                     WHERE n.quiz = p.quizid AND n.userid = p.userid AND n.preview = 0 AND n.id > p.attemptid)",
            $params,
        );
    }

    /**
     * What this person had before in this quiz.
     *
     * @param \stdClass $attempt the attempt the new path follows
     * @param bool $missed only topics that were missed, without paths that gave everybody the same
     * @return array [number of paths, topic id => how often it was a stop]
     */
    public static function before(\stdClass $attempt, bool $missed = false): array {
        global $DB;
        $params = ['quizid' => $attempt->quiz, 'userid' => $attempt->userid, 'attemptid' => $attempt->id];
        $where = 'p.quizid = :quizid AND p.userid = :userid AND p.attemptid < :attemptid' . ($missed ? ' AND p.level > 0' : '');
        $count = $DB->count_records_sql("SELECT COUNT(1) FROM {quizaccess_revise_path} p WHERE $where", $params);
        $topics = $count ? $DB->get_records_sql_menu(
            "SELECT s.topicid, COUNT(1)
               FROM {quizaccess_revise_stop} s
               JOIN {quizaccess_revise_path} p ON p.id = s.pathid
              WHERE $where
           GROUP BY s.topicid",
            $params,
        ) : [];
        return [$count, array_map('intval', $topics)];
    }

    /**
     * Deletes paths with their stops.
     *
     * @param string $where condition for the table of paths, with question marks
     * @param array $params values for it
     */
    public static function delete(string $where, array $params): void {
        global $DB;
        $paths = "SELECT id FROM {quizaccess_revise_path} WHERE $where";
        $DB->delete_records_select('quizaccess_revise_stop', "pathid IN ($paths)", $params);
        $DB->delete_records_select('quizaccess_revise_path', $where, $params);
    }
}
