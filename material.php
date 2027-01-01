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
 * Form for the material of a topic.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_revise\form\material;
use quizaccess_revise\local\teacher_page;

require_once(__DIR__ . '/../../../../config.php');

[$course, $cm] = get_course_and_cm_from_cmid(required_param('cmid', PARAM_INT), 'quiz');
require_login($course, false, $cm);

$id = optional_param('id', 0, PARAM_INT);
$topicid = optional_param('topicid', 0, PARAM_INT);
$sourceid = optional_param('sourceid', 0, PARAM_INT);
$params = $id ? ['id' => $id] : ['topicid' => $topicid, 'sourceid' => $sourceid];
$page = teacher_page::open($cm, 'material', $id ? 'material_edit' : 'material_add', $params);

$old = $id ? $page->map->require_material($id) : null;
$topicid = $old->topicid ?? $topicid;
$name = '';
$topics = $page->map->in_quiz($page->places());
// A topic that has left the quiz keeps its material, and that can still be changed.
foreach ([...$topics, ...$page->map->unused($topics)] as $topic) {
    if ($topicid ? $topic->id === $topicid : !$topic->id && $topic->sourceid === $sourceid) {
        $name = $topic->name;
    }
}
if ($name === '') {
    throw new moodle_exception('error_notopic', 'quizaccess_revise', $page->home());
}

$form = new material($PAGE->url, ['catalogue' => $page->catalogue, 'hascheck' => (bool) ($old->question ?? '')]);
if ($old) {
    $form->set_data(material::from_material($old));
}
if ($form->is_cancelled()) {
    redirect($page->home());
}
if ($data = $form->get_data()) {
    $topicid = $page->map->ensure($topicid, $sourceid, $page->places());
    $page->map->save_material(material::to_material($data, $id, $topicid, $page->catalogue));
    redirect($page->home(), get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'material_edit' : 'material_add', 'quizaccess_revise'));
echo html_writer::tag('p', get_string('fortopic', 'quizaccess_revise', s($name)));
$form->display();
echo $OUTPUT->footer();
