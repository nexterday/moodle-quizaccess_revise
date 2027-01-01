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

use mod_quiz\hook\attempt_state_changed;
use mod_quiz\quiz_attempt;
use quizaccess_revise\local\effect;
use quizaccess_revise\local\paths;

/**
 * Reacts to what happens in the quiz.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * A deleted attempt takes its path along, and a finished one shows later what the path before it did.
     *
     * The hook runs inside of the start and the end of every attempt, so nothing heavy is done here. A path is made when
     * the student comes back to the quiz.
     *
     * @param attempt_state_changed $hook the change
     */
    public static function attempt_state_changed(attempt_state_changed $hook): void {
        global $DB;
        $attempt = $hook->get_original_attempt();
        $new = $hook->get_updated_attempt();
        if ($attempt && !$new && empty($attempt->preview)) {
            effect::forget($attempt);
            paths::delete('attemptid = ?', [$attempt->id]);
            $DB->delete_records('quizaccess_revise_exempt', ['quizid' => $attempt->quiz, 'attemptid' => $attempt->id]);
        } else if ($new && empty($new->preview) && $new->state === quiz_attempt::FINISHED) {
            effect::measure_later((int) $new->quiz, (int) $new->userid, (int) $new->id);
        }
    }
}
