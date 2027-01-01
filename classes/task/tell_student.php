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

use quizaccess_revise\local\decision;
use quizaccess_revise\local\gate;
use quizaccess_revise\local\paths;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\student_page;
use quizaccess_revise\local\verdict;

/**
 * Tells a student that the last answer was marked and there are topics to look at again.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tell_student extends attempt_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task_student', 'quizaccess_revise');
    }

    #[\Override]
    protected function tell(
        \stdClass $attempt,
        \stdClass $student,
        \cm_info $cm,
        settings $settings,
        gate $gate,
    ): void {
        // A path that exists was seen by the student already. A hidden result must not be told by a message.
        if (paths::find((int) $attempt->id) || verdict::of_attempt($attempt) === verdict::NOTHING) {
            return;
        }
        if ($gate->decide($attempt, time())->status === decision::REVISE) {
            self::send('ready', $student, [], student_page::url((int) $cm->id), $cm);
        }
    }
}
