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

namespace quizaccess_revise\task;

use quizaccess_revise\local\access;
use quizaccess_revise\local\decision;
use quizaccess_revise\local\gate;
use quizaccess_revise\local\settings;

/**
 * Tells staff that somebody comes back to the same topic again and again.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tell_staff extends attempt_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task_staff', 'quizaccess_revise');
    }

    #[\Override]
    protected function tell(
        \stdClass $attempt,
        \stdClass $student,
        \cm_info $cm,
        settings $settings,
        gate $gate,
    ): void {
        $decision = $gate->decide($attempt, time());
        if (!$settings->tellstaff || $decision->status !== decision::REVISE) {
            return;
        }
        $repeated = gate::repeated($attempt, $settings->tellstaff);
        $topics = [];
        foreach ($decision->path->stops as $stop) {
            if (isset($repeated[$stop->topicid])) {
                $topics[] = $stop->topic;
            }
        }
        if (!$topics) {
            return;
        }
        $url = new \moodle_url('/mod/quiz/view.php', ['id' => $cm->id]);
        foreach (access::staff_of($cm, (int) $student->id) as $user) {
            $name = fullname($student, has_capability('moodle/site:viewfullnames', $cm->context, $user));
            self::send('stuck', $user, ['student' => $name, 'topics' => implode(', ', $topics)], $url, $cm);
        }
    }
}
