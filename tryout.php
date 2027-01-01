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
 * A teacher picks wrong answers and sees the path a student would get.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_revise\local\teacher_page;
use quizaccess_revise\output\tryout_view;

require_once(__DIR__ . '/../../../../config.php');

[$course, $cm] = get_course_and_cm_from_cmid(required_param('cmid', PARAM_INT), 'quiz');
require_login($course, false, $cm);

$page = teacher_page::open($cm, 'tryout', 'tryout');
// Nothing is stored, so the choice may stand in the address and be sent to a colleague.
$wrong = optional_param_array('wrong', [], PARAM_INT);
$level = optional_param('level', -1, PARAM_INT);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('tryout', 'quizaccess_revise'));
$view = new tryout_view($page, $wrong, $level);
echo $OUTPUT->render_from_template('quizaccess_revise/tryout', $view->export_for_template($OUTPUT));
echo $OUTPUT->footer();
