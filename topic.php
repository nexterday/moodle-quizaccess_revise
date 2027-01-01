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
 * Form for a topic made by hand.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_revise\form\topic;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\teacher_page;

require_once(__DIR__ . '/../../../../config.php');

[$course, $cm] = get_course_and_cm_from_cmid(required_param('cmid', PARAM_INT), 'quiz');
require_login($course, false, $cm);

$id = optional_param('topicid', 0, PARAM_INT);
$page = teacher_page::open($cm, 'topic', $id ? 'topic_edit' : 'topic_add', ['topicid' => $id]);
if ($page->settings->topicsource !== settings::TOPICS_HAND) {
    redirect($page->home());
}
$form = new topic($PAGE->url, ['places' => $page->places()]);
if ($id) {
    $topic = $page->map->require_topic($id);
    $form->set_data(['name' => $topic->name, 'slotids' => $topic->slotids]);
}
if ($form->is_cancelled()) {
    redirect($page->home());
}
if ($data = $form->get_data()) {
    $page->map->save_by_hand($id, $data->name, array_map('intval', $data->slotids ?? []));
    redirect($page->home(), get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'topic_edit' : 'topic_add', 'quizaccess_revise'));
$form->display();
echo $OUTPUT->footer();
