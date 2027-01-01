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

/**
 * Lets every student of the trial course hand in one more attempt, with answers that are right by chance.
 *
 * Usage, from the root of Moodle: php mod/quiz/accessrule/revise/tests/trial/attempts.php [--right=50] [--only=mara]
 * The rule of this plugin is not asked, so a whole class can be prepared in one go.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

[$options] = cli_get_params(['right' => 50, 'only' => '']);
$courseid = $DB->get_field('course', 'id', ['shortname' => 'PH1'], MUST_EXIST);
$quiz = $DB->get_record('quiz', ['course' => $courseid, 'name' => 'Motion and energy'], '*', MUST_EXIST);
$students = get_enrolled_users(context_course::instance($courseid), 'mod/quiz:attempt');
// The same answers on every site, so that two runs can be compared.
mt_srand(2027);
$count = 0;
foreach ($students as $student) {
    if ($options['only'] !== '' && $student->username !== $options['only']) {
        continue;
    }
    \core\session\manager::set_user($student);
    $before = quiz_get_user_attempts($quiz->id, $student->id, 'all');
    $last = end($before);
    $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $student->id);
    $attempt = quiz_prepare_and_start_new_attempt($quizobj, $last ? $last->attempt + 1 : 1, $last ?: null);
    $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
    $answers = [];
    foreach ($attemptobj->get_slots() as $slot) {
        // At odd places "True" is right, at even ones "False".
        $right = mt_rand(1, 100) <= (int) $options['right'];
        $answers[$slot] = ['answer' => (int) (($slot % 2 === 1) === $right)];
    }
    $attemptobj->process_submitted_actions(time(), false, $answers);
    $attemptobj->process_submit(time(), false);
    $attemptobj->process_grade_submission(time());
    $count++;
}
cli_writeln("Attempts handed in: $count");
