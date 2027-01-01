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
 * The way from a topic to the activity where a student can ask for help.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_revise\local\student_page;

require_once(__DIR__ . '/../../../../config.php');

[$course, $cm] = get_course_and_cm_from_cmid(required_param('cmid', PARAM_INT), 'quiz');
require_login($course, false, $cm);

$stopid = required_param('stop', PARAM_INT);
$page = student_page::open($cm);
$stop = $page->current($stopid);
$help = $stop && $stop->id === $stopid ? $page->help($stop) : null;
if (!$help) {
    redirect(student_page::url((int) $cm->id));
}
// The topic tells others what somebody got wrong. So it goes along only when the student has ticked the box.
if (optional_param('tell', 0, PARAM_BOOL) && student_page::can_prefill($help)) {
    $names = ['topic' => $stop->topic, 'quiz' => $cm->get_formatted_name(['escape' => false])];
    redirect(new moodle_url('/mod/forum/post.php', [
        'forum' => $help->instance,
        'post' => get_string('help_text', 'quizaccess_revise', $names),
    ]));
}
redirect($help->url);
