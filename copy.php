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
 * Takes over the topics and material of another quiz.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_revise\local\copy_sources;
use quizaccess_revise\local\map_copier;
use quizaccess_revise\local\store;
use quizaccess_revise\local\teacher_page;

require_once(__DIR__ . '/../../../../config.php');

[$course, $cm] = get_course_and_cm_from_cmid(required_param('cmid', PARAM_INT), 'quiz');
require_login($course, false, $cm);

$page = teacher_page::open($cm, 'copy', 'copy');
$from = optional_param('from', 0, PARAM_INT);
$sources = copy_sources::for_quiz($page->cm);

$report = null;
if ($from) {
    require_sesskey();
    $source = $sources[$from] ?? throw new moodle_exception('error_noquiz', 'quizaccess_revise', $page->home());
    $topicsource = store::load((int) $source->instance)[1]->topicsource;
    $copier = new map_copier($source, $page->cm, $topicsource);
    $copier->copy();
    store::save((int) $page->cm->instance, $page->enabled, $page->settings->with(['topicsource' => $topicsource]));
    $report = [
        'done' => get_string('copy_done', 'quizaccess_revise', ['topics' => $copier->topics, 'materials' => $copier->materials]),
        'skipped' => $copier->skipped,
        'hasskipped' => (bool) $copier->skipped,
        'missing' => $copier->missing,
        'hasmissing' => (bool) $copier->missing,
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('copy', 'quizaccess_revise'));
echo $OUTPUT->render_from_template('quizaccess_revise/copy', [
    'cmid' => (int) $page->cm->id,
    'sesskey' => sesskey(),
    'action' => $PAGE->url->out_omit_querystring(),
    'back' => $page->home()->out(false),
    'report' => $report,
    'quizzes' => array_values(array_map(fn($cm) => [
        'id' => (int) $cm->id,
        'name' => $cm->get_formatted_name(['escape' => false]),
        'course' => format_string($cm->get_course()->fullname, true, ['context' => $cm->context, 'escape' => false]),
    ], $sources)),
    'hasquizzes' => (bool) $sources,
]);
echo $OUTPUT->footer();
