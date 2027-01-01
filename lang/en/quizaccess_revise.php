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
 * English texts of Revise before retry.
 *
 * @package    quizaccess_revise
 * @category   string
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['check'] = 'Check';
$string['check_info'] = 'Used when each stop needs a check. Without an own question, students write in one sentence what they had wrong.';
$string['checkquestion'] = 'Own question';
$string['copy'] = 'Take over from another quiz';
$string['copy_do'] = 'Take over';
$string['copy_done'] = 'Topics taken over: {$a->topics}. Pieces of material taken over: {$a->materials}.';
$string['copy_from'] = 'Quiz';
$string['copy_info'] = 'Topics and material of another quiz are added here. What is already here stays. In another course, material is found by its kind and name.';
$string['copy_missing'] = 'This material is not in this course. It is marked, so that you can replace or delete it:';
$string['copy_nothing'] = 'There is no other quiz with topics that you may change.';
$string['copy_skipped'] = 'These topics do not occur in this quiz:';
$string['deletematerial_sure'] = 'Remove "{$a}" from this topic? The activity itself stays in the course.';
$string['deletetopic_sure'] = 'Delete the topic "{$a}" here, with its list of material and its checks? Questions, tags and activities stay.';
$string['enabled'] = 'Revise before retry';
$string['enabled_help'] = 'After an attempt that was not good enough, students see which topics to look at again and which material helps. This version stores the choice and the topics. The path itself follows with a later version.';
$string['error_minutes'] = 'Enter a number from 1 to {$a}.';
$string['error_nomaterial'] = 'Choose something from the list. Material that is hidden or was deleted cannot be chosen.';
$string['error_noquestion'] = 'Enter a question for these answers, or remove them.';
$string['error_noquiz'] = 'This quiz has no topics, or you may not change it.';
$string['error_norightanswer'] = 'Enter the right answer.';
$string['error_notopic'] = 'This topic is not in the quiz any more.';
$string['error_nowronganswer'] = 'Enter at least one wrong answer. For a written answer, leave all answers empty.';
$string['error_sameanswer'] = 'The right answer is also among the wrong ones.';
$string['error_start'] = 'Enter a time such as 3:25 or 1:02:05.';
$string['error_toomanytopics'] = 'A quiz can have {$a} topics made by hand.';
$string['error_toomuchmaterial'] = 'A topic can have {$a} pieces of material.';
$string['fortopic'] = 'Topic: {$a}';
$string['gap'] = 'No material yet. Students get no stop for this topic.';
$string['level'] = 'What students may know';
$string['level_0'] = 'Neither right and wrong nor marks';
$string['level_1'] = 'Right and wrong, no marks';
$string['level_2'] = 'Right and wrong, and marks';
$string['limit_hidden'] = 'Hidden. Students get no stop with this material.';
$string['limit_missing'] = 'Missing: it was deleted, or did not come along with a copy. Choose something else or delete it.';
$string['limit_restricted'] = 'Only for some people. Everybody else gets other material for this topic, or no stop.';
$string['material'] = 'Material';
$string['material_add'] = 'Add material';
$string['material_edit'] = 'Change material';
$string['material_help'] = 'An activity of this course, a chapter of a book, or an entry of a glossary. Students who cannot open it get the next material of the topic.';
$string['minutes'] = 'Rough time in minutes';
$string['minutes_short'] = '{$a} min';
$string['noplaces'] = 'In no question';
$string['noquestions'] = 'The quiz has no questions yet.';
$string['notopics_category'] = 'The questions are in no category that can be used.';
$string['notopics_hand'] = 'No topics yet. Add the first one and choose its questions.';
$string['notopics_tag'] = 'The questions have no tags yet. Add tags in the question bank, or take the topics from somewhere else.';
$string['place'] = 'Question {$a}';
$string['places'] = 'Questions {$a}';
$string['pluginname'] = 'Revise before retry';
$string['preset'] = 'How strict';
$string['preset_gentle'] = 'Gentle: the path is offered, the next attempt is open at once';
$string['preset_help'] = 'A starting point for everyday practice, for practice before an exam, or for basics that everybody has to know.';
$string['preset_mastery'] = 'Mastery: each stop needs its check, staff are told after two rounds';
$string['preset_workfirst'] = 'Work first: the path opens the next attempt, or three days do';
$string['privacy:metadata'] = 'Revise before retry stores only the settings of quizzes, no personal data.';
$string['revise:exempt'] = 'Let somebody start the next attempt without revising';
$string['revise:manage'] = 'Change topics, material and rules of Revise before retry';
$string['revise:viewreport'] = 'See who revises which topics';
$string['rightanswer'] = 'Right answer';
$string['source'] = 'Topics come from';
$string['source_category'] = 'question categories ({$a})';
$string['source_hand'] = 'my own list ({$a})';
$string['source_tag'] = 'question tags ({$a})';
$string['staff_nothing'] = 'Revise before retry: no topic has material yet, so students get no path.';
$string['staff_ready'] = 'Revise before retry: topics with material: {$a}.';
$string['start'] = 'Start of the film at';
$string['start_help'] = 'Only for a film: minutes and seconds, such as 3:25. Students are told where to start.';
$string['startsat'] = 'from {$a}';
$string['suggestion'] = 'Suggestion:';
$string['summary'] = 'Topics with material: {$a->ready} of {$a->all}.';
$string['switch'] = 'Switch';
$string['switchedoff'] = 'Revise before retry is switched off in this quiz. You can prepare the topics now and switch it on in the settings of the quiz.';
$string['topic_add'] = 'Add topic';
$string['topic_edit'] = 'Change topic';
$string['topicname'] = 'Name';
$string['topicplaces'] = 'Questions';
$string['topics'] = 'Topics and material';
$string['tryout'] = 'Try a path';
$string['tryout_gap'] = 'No stop for "{$a}": it has no material that students can open.';
$string['tryout_hidden'] = 'Students may not know which answers were wrong. So everybody gets the same topics, whatever they answered.';
$string['tryout_info'] = 'Choose wrong answers and see what a student gets. Nothing is saved.';
$string['tryout_nothing'] = 'No path: no topic of these answers has material that students can open.';
$string['tryout_result'] = 'The path';
$string['tryout_right'] = 'Answered right';
$string['tryout_show'] = 'Show path';
$string['tryout_wrong'] = 'Answered wrong';
$string['unused'] = 'No longer in this quiz';
$string['unused_info'] = 'These topics have material, but no question of the quiz belongs to them now. They are used again when such a question comes back.';
$string['use'] = 'Use';
$string['wronganswer'] = 'Wrong answer';
