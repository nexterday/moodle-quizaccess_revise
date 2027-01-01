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
 * Topics of a quiz and the material for each of them.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_revise\local\material;
use quizaccess_revise\local\store;
use quizaccess_revise\local\teacher_page;
use quizaccess_revise\output\map_view;

require_once(__DIR__ . '/../../../../config.php');

[$course, $cm] = get_course_and_cm_from_cmid(required_param('cmid', PARAM_INT), 'quiz');
require_login($course, false, $cm);

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$page = teacher_page::open($cm, 'topics', 'topics');

if ($action === 'deletetopic' || $action === 'deletematerial') {
    // Asked first, because own check questions go with it.
    $what = $action === 'deletetopic' ? $page->map->require_topic($id)->name : $page->map->require_material($id)->name;
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        $yes = teacher_page::url((int) $page->cm->id, 'topics', ['action' => $action, 'id' => $id, 'confirm' => 1]);
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(get_string($action . '_sure', 'quizaccess_revise', s($what)), $yes, $page->home());
        echo $OUTPUT->footer();
        exit;
    }
    require_sesskey();
    $action === 'deletetopic' ? $page->map->delete_topic($id) : $page->map->delete_material($id);
    redirect($page->home(), get_string('deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action !== '') {
    require_sesskey();
    if ($action === 'source') {
        $source = required_param('source', PARAM_ALPHA);
        store::save((int) $page->cm->instance, $page->enabled, $page->settings->with(['topicsource' => $source]));
    } else if ($action === 'help') {
        $target = $page->catalogue->parse(required_param('help', PARAM_ALPHANUMEXT));
        store::save((int) $page->cm->instance, $page->enabled, $page->settings->with(['help' => $target[0] ?? 0]));
    } else if ($action === 'up') {
        $page->map->move_up($id);
    } else if ($action === 'add') {
        $target = $page->catalogue->parse(required_param('target', PARAM_ALPHANUMEXT))
            ?? throw new moodle_exception('error_nomaterial', 'quizaccess_revise');
        $topicid = $page->map->ensure(
            required_param('topicid', PARAM_INT),
            required_param('sourceid', PARAM_INT),
            $page->places(),
        );
        $title = $page->catalogue->title(...$target);
        $page->map->save_material(new material(0, $topicid, $target[0], $target[1], 0, $title, 5, '', []));
    }
    redirect($page->home());
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('topics', 'quizaccess_revise'));
echo $OUTPUT->render_from_template('quizaccess_revise/topics', (new map_view($page))->export_for_template($OUTPUT));
echo $OUTPUT->footer();
