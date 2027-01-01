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
 * Lets a student or a group through, or takes that back.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_revise\form\exempt_form;
use quizaccess_revise\local\access;
use quizaccess_revise\local\exemption;
use quizaccess_revise\local\exemptions;
use quizaccess_revise\local\gate;
use quizaccess_revise\local\teacher_page;

require_once(__DIR__ . '/../../../../config.php');

[$course, $cm] = get_course_and_cm_from_cmid(required_param('cmid', PARAM_INT), 'quiz');
require_login($course, false, $cm);

$delete = optional_param('delete', 0, PARAM_INT);
$page = teacher_page::open($cm, 'exempt', 'exempt_add', [], access::EXEMPT);
$exemptions = new exemptions((int) $cm->instance, (int) $course->id);
// Somebody may let people through without the right to see the page for staff.
$back = access::can_view($cm->context) ? teacher_page::url((int) $cm->id, 'report') : $cm->url;

if ($delete) {
    $old = $exemptions->all()[$delete] ?? null;
    if (!$old || !($old->userid ? access::can_see_student($cm, $old->userid) : access::can_see_group($cm, $old->groupid))) {
        redirect($back);
    }
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        $yes = teacher_page::url((int) $cm->id, 'exempt', ['delete' => $delete, 'confirm' => 1]);
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(get_string('exempt_delete_sure', 'quizaccess_revise'), $yes, $back);
        echo $OUTPUT->footer();
        exit;
    }
    require_sesskey();
    $exemptions->delete($delete);
    redirect($back, get_string('deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$form = new exempt_form($PAGE->url, ['cm' => $cm, 'maxstops' => $page->settings->maxstops]);
$form->set_data([
    'userid' => optional_param('userid', 0, PARAM_INT),
    'kind' => optional_param('kind', exemption::ONCE, PARAM_ALPHA),
]);
if ($form->is_cancelled()) {
    redirect($back);
}
if ($data = $form->get_data()) {
    $once = $data->kind === exemption::ONCE;
    $exemptions->add(new exemption(
        0,
        (int) $data->userid,
        (int) ($data->groupid ?? 0),
        $data->kind,
        $once ? (int) gate::last_attempt((int) $cm->instance, (int) $data->userid)->id : 0,
        $data->kind === exemption::SHORT ? (int) $data->stops : 0,
        trim($data->reason),
    ));
    redirect($back, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('exempt_add', 'quizaccess_revise'));
$form->display();
echo $OUTPUT->footer();
