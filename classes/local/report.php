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
 * Counts for the page for staff: what sends people back, whether it went better afterwards, and who does not get on.
 *
 * Everything goes through access::students_sql(), so counts never include people the reader may not see.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report {
    /** @var int Days without any progress after which somebody counts as stuck. */
    public const STILL = 7;
    /** @var int As many times with the same topic count as stuck. */
    public const ROUNDS = 3;
    /** @var int People with a known result that are needed before anything is said about material. */
    public const ENOUGH = 5;

    /** @var string SQL with the ids of the students */
    private readonly string $students;
    /** @var array its parameters */
    private readonly array $params;

    /**
     * The report for the signed-in person.
     *
     * @param \cm_info $cm the quiz
     */
    public function __construct(\cm_info $cm) {
        [$this->students, $params] = access::students_sql($cm);
        $this->params = $params + ['quizid' => (int) $cm->instance];
    }

    /**
     * Topics, those that sent most people back first.
     *
     * @return \stdClass[] with id, name, people, known, better
     */
    public function topics(): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT t.id, t.name, COUNT(DISTINCT p.userid) AS people, COUNT(s.better) AS known, SUM(s.better) AS better
               FROM {quizaccess_revise_path} p
               JOIN {quizaccess_revise_stop} s ON s.pathid = p.id
               JOIN {quizaccess_revise_topic} t ON t.id = s.topicid
              WHERE {$this->counted()}
           GROUP BY t.id, t.name
           ORDER BY people DESC, t.name, t.id",
            $this->params,
        );
    }

    /**
     * Material that was opened.
     *
     * @return \stdClass[] with id, cmid, part, name, topic, people, known, better
     */
    public function materials(): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT m.id, m.cmid, m.part, m.name, t.name AS topic, COUNT(DISTINCT p.userid) AS people,
                    COUNT(s.better) AS known, SUM(s.better) AS better
               FROM {quizaccess_revise_path} p
               JOIN {quizaccess_revise_stop} s ON s.pathid = p.id
               JOIN {quizaccess_revise_material} m ON m.id = s.materialid
               JOIN {quizaccess_revise_topic} t ON t.id = m.topicid
              WHERE {$this->counted()} AND s.timeopened > 0
           GROUP BY m.id, m.cmid, m.part, m.name, t.name
           ORDER BY people DESC, m.name, m.id",
            $this->params,
        );
    }

    /**
     * Whether many opened a piece of material and the topic stayed wrong for most of them.
     *
     * @param \stdClass $row row of materials()
     * @return bool
     */
    public static function helps_little(\stdClass $row): bool {
        return $row->known >= self::ENOUGH && $row->better * 3 <= $row->known;
    }

    /**
     * Whether there are paths that were made while results were hidden. They say nothing about a topic.
     *
     * @return bool
     */
    public function has_hidden(): bool {
        global $DB;
        return $DB->record_exists_select(
            'quizaccess_revise_path',
            "quizid = :quizid AND level = 0 AND userid IN ({$this->students})",
            $this->params,
        );
    }

    /**
     * Everybody with an unfinished path and no newer attempt, those who are stuck first, then by waiting time.
     *
     * @param int $now the time
     * @return \stdClass[] path id => userid, attemptid, attempt, timeopens, timecreated, stops, done, last, again, stuck
     */
    public function people(int $now): array {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT p.id, p.userid, p.attemptid, a.attempt, p.timeopens, p.timecreated, COUNT(s.id) AS stops,
                    SUM(CASE WHEN s.timedone > 0 THEN 1 ELSE 0 END) AS done, MAX(s.timedone) AS last
               FROM {quizaccess_revise_path} p
               JOIN {quiz_attempts} a ON a.id = p.attemptid
               JOIN {quizaccess_revise_stop} s ON s.pathid = p.id
              WHERE p.quizid = :quizid AND p.state = :open AND p.userid IN ({$this->students})
                    AND NOT EXISTS (SELECT 1
                                      FROM {quiz_attempts} n
                                     WHERE n.quiz = a.quiz AND n.userid = a.userid AND n.preview = 0
                                           AND n.attempt > a.attempt)
           GROUP BY p.id, p.userid, p.attemptid, a.attempt, p.timeopens, p.timecreated",
            $this->params + ['open' => path::OPEN],
        );
        $again = $this->again();
        foreach ($rows as $row) {
            $row->again = $again[$row->userid] ?? [];
            $row->days = intdiv($now - max($row->timecreated, $row->last), DAYSECS);
            $row->stuck = $row->again || $row->days >= self::STILL;
        }
        uasort($rows, fn($a, $b) => [$b->stuck, $a->timecreated, $a->id] <=> [$a->stuck, $b->timecreated, $b->id]);
        return $rows;
    }

    /**
     * Topics of unfinished paths that somebody had too often.
     *
     * @return array user id => names of topics
     */
    private function again(): array {
        global $DB;
        $rows = $DB->get_recordset_sql(
            "SELECT p.userid, t.id, t.name
               FROM {quizaccess_revise_path} p
               JOIN {quizaccess_revise_stop} s ON s.pathid = p.id
               JOIN {quizaccess_revise_topic} t ON t.id = s.topicid
              WHERE {$this->counted()}
           GROUP BY p.userid, t.id, t.name
             HAVING COUNT(1) >= :rounds AND MAX(CASE WHEN p.state = :open AND s.timedone = 0 THEN 1 ELSE 0 END) = 1
           ORDER BY t.name, t.id",
            $this->params + ['rounds' => self::ROUNDS, 'open' => path::OPEN],
        );
        $again = [];
        foreach ($rows as $row) {
            $again[$row->userid][] = $row->name;
        }
        $rows->close();
        return $again;
    }

    /**
     * Condition for paths that tell something about a topic.
     *
     * @return string SQL
     */
    private function counted(): string {
        return "p.quizid = :quizid AND p.level > 0 AND p.userid IN ({$this->students})";
    }
}
