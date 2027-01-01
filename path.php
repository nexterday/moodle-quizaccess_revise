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
 * Topics a student looks at again before the next attempt.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_revise\local\student_page;
use quizaccess_revise\output\path_view;

require_once(__DIR__ . '/../../../../config.php');

[$course, $cm] = get_course_and_cm_from_cmid(required_param('cmid', PARAM_INT), 'quiz');
require_login($course, false, $cm);

$stopid = optional_param('stop', 0, PARAM_INT);
$answer = '';
$missing = null;
$page = student_page::open($cm);

if (optional_param('done', 0, PARAM_BOOL)) {
    require_sesskey();
    // Kept as typed and escaped when shown: cleaning as text would cut "p<0.05" after the first letter.
    $answer = optional_param('answer', '', PARAM_RAW_TRIMMED);
    $stop = $page->current($stopid);
    // Another stop than the one that was sent means that the path has changed meanwhile. Then the page just shows it.
    $missing = $stop && $stop->id === $stopid ? $page->finish($stop, $answer) : null;
    if (!$missing) {
        redirect(student_page::url((int) $cm->id));
    }
}

$view = new path_view($page, $stopid, $missing, $answer);
$data = $view->export_for_template($OUTPUT);
echo $OUTPUT->header();
echo $OUTPUT->heading($data['heading'] ?? get_string('path', 'quizaccess_revise'));
echo $OUTPUT->render_from_template('quizaccess_revise/path', $data);
echo $OUTPUT->footer();
