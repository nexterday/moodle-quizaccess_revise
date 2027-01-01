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

use quizaccess_revise\local\effect;

/**
 * Works out after an attempt how the topics of the path before it went.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class measure_effect extends \core\task\adhoc_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task_effect', 'quizaccess_revise');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $attempt = $DB->get_record('quiz_attempts', ['id' => $this->get_custom_data()->attemptid]);
        if ($attempt && !$attempt->preview) {
            effect::measure($attempt);
        }
    }
}
