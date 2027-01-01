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

use mod_quiz\quiz_settings;
use quizaccess_revise\local\gate;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\store;

/**
 * A message about one attempt. Everything is looked up when it is sent, because settings, rights and results can change
 * between the event and the task.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class attempt_task extends \core\task\adhoc_task {
    /**
     * The task for an attempt.
     *
     * @param int $attemptid the attempt
     * @return static
     */
    public static function for_attempt(int $attemptid): static {
        $task = new static();
        $task->set_custom_data(['attemptid' => $attemptid]);
        return $task;
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $attempt = $DB->get_record('quiz_attempts', ['id' => $this->get_custom_data()->attemptid]);
        if (!$attempt || $attempt->preview) {
            return;
        }
        $last = gate::last_attempt((int) $attempt->quiz, (int) $attempt->userid);
        $student = \core_user::get_user($attempt->userid);
        // A newer attempt makes the message old news.
        if (!$last || $last->id !== $attempt->id || !$student || $student->deleted || $student->suspended) {
            return;
        }
        $quizobj = quiz_settings::create((int) $attempt->quiz, (int) $attempt->userid);
        $cm = get_fast_modinfo($quizobj->get_courseid(), $attempt->userid)->get_cm($quizobj->get_cmid());
        if (!$quizobj->get_quiz()->revise_enabled || !$cm->uservisible || !is_enrolled($cm->context, $student, '', true)) {
            return;
        }
        $settings = store::of_quiz($quizobj->get_quiz());
        $this->tell($attempt, $student, $cm, $settings, new gate($quizobj, $settings, (int) $attempt->userid));
    }

    /**
     * Sends the message if there is still a reason for it.
     *
     * @param \stdClass $attempt the attempt
     * @param \stdClass $student who made it
     * @param \cm_info $cm the quiz, as the student sees it
     * @param settings $settings settings of the quiz
     * @param gate $gate the gate for this student
     */
    abstract protected function tell(
        \stdClass $attempt,
        \stdClass $student,
        \cm_info $cm,
        settings $settings,
        gate $gate,
    ): void;

    /**
     * Sends one message in the language of the person who gets it.
     *
     * @param string $name "ready" or "stuck"
     * @param \stdClass $to who gets it
     * @param array $values values for its texts, plain text
     * @param \moodle_url $url where it leads
     * @param \cm_info $cm the quiz
     */
    protected static function send(string $name, \stdClass $to, array $values, \moodle_url $url, \cm_info $cm): void {
        $before = force_current_language($to->lang);
        try {
            $options = ['context' => $cm->context, 'escape' => false];
            $values += [
                'quiz' => format_string($cm->name, true, $options),
                'course' => format_string($cm->get_course()->fullname, true, $options),
            ];
            $message = new \core\message\message();
            $message->component = 'quizaccess_revise';
            $message->name = $name;
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $to;
            $message->courseid = $cm->course;
            $message->notification = 1;
            $message->subject = get_string('message_' . $name, 'quizaccess_revise', $values);
            $message->fullmessage = get_string('message_' . $name . '_text', 'quizaccess_revise', $values);
            $message->fullmessageformat = FORMAT_PLAIN;
            // Names may hold "<" or "&", and this part is read as HTML.
            $message->fullmessagehtml = text_to_html(s($message->fullmessage), false, false);
            $message->smallmessage = s($message->subject);
            $message->contexturl = $url->out(false);
            $message->contexturlname = $values['quiz'];
            message_send($message);
        } finally {
            force_current_language($before);
        }
    }
}
