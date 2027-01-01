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

$string['busy'] = 'Students in the middle of a path: {$a}. They keep their stops and how a stop is done. A later date of opening does not reach them, an earlier one does.';
$string['check'] = 'Check';
$string['check_info'] = 'Used when each stop needs a check. Without an own question, students write in one sentence what they had wrong.';
$string['check_sentence'] = 'In one sentence: what did you have wrong?';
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
$string['enabled_help'] = 'After an attempt that was not good enough, students get a short list of topics to look at again, with the material you chose. Depending on the preset, the next attempt waits for it.

Save the quiz first. Then connect its topics with material: the link stands on the page of the quiz.';
$string['error_minutes'] = 'Enter a number from 1 to {$a}.';
$string['error_nomaterial'] = 'Choose something from the list. Material that is hidden or was deleted cannot be chosen.';
$string['error_noquestion'] = 'Enter a question for these answers, or remove them.';
$string['error_noquiz'] = 'This quiz has no topics, or you may not change it.';
$string['error_norightanswer'] = 'Enter the right answer.';
$string['error_notopic'] = 'This topic is not in the quiz any more.';
$string['error_nowronganswer'] = 'Enter at least one wrong answer. For a written answer, leave all answers empty.';
$string['error_once_attempt'] = 'There is no finished attempt yet, so nothing waits.';
$string['error_once_group'] = 'This works for one student only.';
$string['error_sameanswer'] = 'The right answer is also among the wrong ones.';
$string['error_start'] = 'Enter a time such as 3:25 or 1:02:05.';
$string['error_toomanytopics'] = 'A quiz can have {$a} topics made by hand.';
$string['error_toomuchmaterial'] = 'A topic can have {$a} pieces of material.';
$string['error_who'] = 'Choose one student or one group.';
$string['event_exemption_added'] = 'Somebody was let through';
$string['event_exemption_removed'] = 'Somebody is no longer let through';
$string['event_path_done'] = 'Topics before the next attempt finished';
$string['exempt_add'] = 'Let somebody through';
$string['exempt_delete_sure'] = 'Take this back? The next attempt may wait again.';
$string['exempt_free'] = 'Never waits, topics are still offered';
$string['exempt_group'] = 'or a group';
$string['exempt_kind'] = 'What changes';
$string['exempt_once'] = 'The next attempt opens now, this once';
$string['exempt_person'] = 'Student';
$string['exempt_reason'] = 'Reason';
$string['exempt_short'] = 'At most {$a} topics after each attempt';
$string['exempt_short_choice'] = 'Fewer topics after each attempt';
$string['exempt_stops'] = 'Topics at most';
$string['exemptions'] = 'Let through by staff';
$string['exemptions_none'] = 'Nobody so far.';
$string['fortopic'] = 'Topic: {$a}';
$string['gap'] = 'No material yet. Students get no stop for this topic.';
$string['gate'] = 'The next attempt';
$string['gate_0'] = 'is open at once';
$string['gate_1'] = 'waits until the topics are done';
$string['gate_desc'] = 'Whether students have to work on their topics before the next attempt.';
$string['gate_marking'] = 'Your answers are being marked. Load this page again in a minute to see whether attempt {$a} can start.';
$string['gate_opens'] = 'Attempt {$a->next} opens anyway on {$a->date}.';
$string['gate_revise_many'] = 'Before attempt {$a->next}, look at {$a->number} topics again.';
$string['gate_revise_one'] = 'Before attempt {$a->next}, look at one topic again.';
$string['help_again'] = 'This topic came up before. You can ask for help here:';
$string['help_ask'] = 'Ask for help';
$string['help_info'] = 'Students who get the same topic a second time see a button that leads to this activity, for example a forum or a place to book an appointment.';
$string['help_tell'] = 'Write the topic into my question';
$string['help_text'] = 'I am working on the topic "{$a->topic}" from the quiz "{$a->quiz}" and do not get on with it.';
$string['help_where'] = 'The button leads to';
$string['hiddenintro'] = 'Text when results are hidden';
$string['hiddenintro_help'] = 'Shown above the topics when the review options do not tell students which answers were right. Everybody gets the same topics then. Leave it empty for the usual text.';
$string['intro'] = 'Text above the topics';
$string['intro_help'] = 'For example: "Take your time, the exam is in March." Leave it empty for none.';
$string['let_through'] = 'Let through';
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
$string['maxstops'] = 'Topics at most';
$string['maxstops_desc'] = 'The longest list a student gets after one attempt.';
$string['message_ready'] = 'Topics to look at again: {$a->quiz}';
$string['message_ready_text'] = 'Your answers in "{$a->quiz}" ({$a->course}) are all marked now. There is a list of topics to look at again.';
$string['message_stuck'] = '{$a->student} comes back to the same topic: {$a->quiz}';
$string['message_stuck_text'] = '{$a->student} was sent to the same topic again after another attempt at "{$a->quiz}" ({$a->course}): {$a->topics}. A short talk may help more than another round.';
$string['messageprovider:ready'] = 'Topics to look at again after marking';
$string['messageprovider:stuck'] = 'Somebody comes back to the same topic';
$string['minutes'] = 'Rough time in minutes';
$string['minutes_short'] = '{$a} min';
$string['next_open'] = 'You can start it now';
$string['next_waits'] = 'Opens after the last topic';
$string['noplaces'] = 'In no question';
$string['noquestions'] = 'The quiz has no questions yet.';
$string['notopics_category'] = 'The questions are in no category that can be used.';
$string['notopics_hand'] = 'No topics yet. Add the first one and choose its questions.';
$string['notopics_tag'] = 'The questions have no tags yet. Add tags in the question bank, or take the topics from somewhere else.';
$string['notyet'] = 'not known yet';
$string['offer_done'] = 'You have looked at all topics of your last attempt.';
$string['offer_many'] = 'After your last attempt there are {$a->number} topics to look at again.';
$string['offer_one'] = 'After your last attempt there is one topic to look at again.';
$string['open_course'] = 'Open in the course (new tab)';
$string['open_info'] = 'This material opens in a new tab. Come back here afterwards.';
$string['open_material'] = 'Open material';
$string['opensafter'] = 'It opens anyway after';
$string['opensafter_desc'] = 'Counted from handing in, so that nobody is locked out for good.';
$string['path'] = 'Topics to look at again';
$string['path_back'] = 'Back to the quiz';
$string['path_done'] = 'All done.';
$string['path_free'] = 'You can start attempt {$a} at any time.';
$string['path_go'] = 'Go to the topics';
$string['path_heading_many'] = '{$a->number} topics to look at again';
$string['path_heading_one'] = 'One topic to look at again';
$string['path_hidden'] = 'This quiz does not show which answers were right. So these topics do not depend on your answers, everybody gets them.';
$string['path_minutes'] = 'About {$a} minutes.';
$string['path_noattempt'] = 'Topics appear here after your first attempt.';
$string['path_nothing'] = 'There is nothing to look at again.';
$string['path_over'] = 'There is no further attempt. The list stays here for revising.';
$string['path_then'] = 'Then you can start attempt {$a}.';
$string['place'] = 'Question {$a}';
$string['places'] = 'Questions {$a}';
$string['pluginname'] = 'Revise before retry';
$string['preset'] = 'How strict';
$string['preset_desc'] = 'The choice for quizzes where nobody has chosen yet. Fixed, it holds for all quizzes.';
$string['preset_gentle'] = 'Gentle: the path is offered, the next attempt is open at once';
$string['preset_help'] = 'A starting point for everyday practice, for practice before an exam, or for basics that everybody has to know. "Own values" shows each setting, filled with what is set now.';
$string['preset_mastery'] = 'Mastery: each stop needs its check, staff are told after two rounds';
$string['preset_own'] = 'Own values';
$string['preset_site'] = 'As set for the whole site';
$string['preset_workfirst'] = 'Work first: the path opens the next attempt, or three days do';
$string['privacy:metadata:core_message'] = 'Students get a message when there are topics after marking, and staff get one with the name of a student who comes back to the same topic again and again.';
$string['privacy:metadata:exempt'] = 'Students and groups who were let through by staff.';
$string['privacy:metadata:exempt:attemptid'] = 'The attempt after which the next one opens.';
$string['privacy:metadata:exempt:kind'] = 'What changes for the student.';
$string['privacy:metadata:exempt:reason'] = 'The reason staff wrote down.';
$string['privacy:metadata:exempt:stops'] = 'The number of topics at most.';
$string['privacy:metadata:exempt:timecreated'] = 'When it was decided.';
$string['privacy:metadata:exempt:userid'] = 'The student.';
$string['privacy:metadata:exempt:usermodified'] = 'Who decided it.';
$string['privacy:metadata:path'] = 'The topics a student looks at again after an attempt.';
$string['privacy:metadata:path:attemptid'] = 'The attempt it follows.';
$string['privacy:metadata:path:level'] = 'How much of the result the student could see then.';
$string['privacy:metadata:path:proof'] = 'How a topic is finished.';
$string['privacy:metadata:path:state'] = 'Whether it is open, done or no longer needed.';
$string['privacy:metadata:path:timecreated'] = 'When it was made.';
$string['privacy:metadata:path:timedone'] = 'When it was finished.';
$string['privacy:metadata:path:timeopens'] = 'When the next attempt opens anyway.';
$string['privacy:metadata:path:userid'] = 'The student.';
$string['privacy:metadata:stop'] = 'One topic of such a list.';
$string['privacy:metadata:stop:answer'] = 'The sentence or the chosen answer of the check.';
$string['privacy:metadata:stop:better'] = 'Whether the topic went right in the next attempt.';
$string['privacy:metadata:stop:materialid'] = 'The material.';
$string['privacy:metadata:stop:timedone'] = 'When the topic was finished.';
$string['privacy:metadata:stop:timeopened'] = 'When the material was opened first.';
$string['privacy:metadata:stop:topicid'] = 'The topic.';
$string['proof'] = 'A topic is done when';
$string['proof_check'] = 'a short check is answered';
$string['proof_completion'] = 'the activity is complete';
$string['proof_completion_about'] = 'This topic is done when Moodle counts the activity as complete.';
$string['proof_desc'] = 'Material was opened, an activity was completed, or a question was answered. None of them proves that somebody has learned something.';
$string['proof_opened'] = 'the material was open for a while';
$string['proof_opened_about'] = 'Keep it open for at least {$a}, then go on.';
$string['report'] = 'How students get on';
$string['report_better'] = 'Times right in the next attempt';
$string['report_date'] = 'Attempt {$a->attempt} opens on {$a->date}.';
$string['report_done'] = 'Done: {$a->x} of {$a->y} topics.';
$string['report_hidden'] = 'Some paths were made while results were hidden from students. They hold the same topics for everybody and are not counted here.';
$string['report_little'] = 'The topic stayed wrong for most who opened it.';
$string['report_nobody'] = 'Nobody has open topics at the moment. Students appear here when they come back to the quiz after an attempt.';
$string['report_notopics'] = 'No topic has sent anybody back yet.';
$string['report_now'] = 'On a path now';
$string['report_open'] = 'Attempt {$a->attempt} is open.';
$string['report_opened'] = 'Opened by';
$string['report_people'] = 'Students with open topics: {$a->all}. Stuck: {$a->stuck}.';
$string['report_sent'] = 'Students sent back';
$string['report_topics'] = 'Topics that send students back';
$string['report_topics_info'] = 'The last column shows what happened, not why: students may have revised elsewhere too.';
$string['report_waits'] = 'Attempt {$a->attempt} waits for the topics.';
$string['revise:exempt'] = 'Let somebody start the next attempt without revising';
$string['revise:manage'] = 'Change topics, material and rules of Revise before retry';
$string['revise:viewreport'] = 'See who revises which topics';
$string['rightanswer'] = 'Right answer';
$string['rounds'] = '{$a} rounds on the same topic';
$string['site_info'] = 'These values are the preset "As set for the whole site". A teacher can choose it or another one. What you lock holds in all quizzes at once, also in those that exist.';
$string['source'] = 'Topics come from';
$string['source_category'] = 'question categories ({$a})';
$string['source_hand'] = 'my own list ({$a})';
$string['source_tag'] = 'question tags ({$a})';
$string['staff_nothing'] = 'Revise before retry: no topic has material yet, so students get no path.';
$string['staff_ready'] = 'Revise before retry: topics with material: {$a}.';
$string['start'] = 'Start of the film at';
$string['start_help'] = 'Only for a film: minutes and seconds, such as 3:25. Students are told where to start.';
$string['startafter'] = 'First after attempt';
$string['startafter_desc'] = 'A number above 1 lets the first attempts go without topics.';
$string['startsat'] = 'from {$a}';
$string['stop_answer'] = 'Your answer:';
$string['stop_choose'] = 'Choose an answer.';
$string['stop_complete'] = 'Moodle does not count this activity as complete yet. Open it and finish it, then come back.';
$string['stop_done'] = 'Done, next topic';
$string['stop_isdone'] = 'Done';
$string['stop_last'] = 'Done';
$string['stop_longer'] = 'Look at the material a little longer: {$a} to go.';
$string['stop_open'] = 'Open the material first.';
$string['stop_sentence'] = 'Write a whole sentence, at least a few words.';
$string['stop_toolong'] = 'Write at most {$a} characters.';
$string['stop_wrong'] = 'That is not right. Look at the material again and choose another answer.';
$string['stuck_again'] = 'Again and again: {$a}.';
$string['stuck_still'] = 'No progress for {$a} days.';
$string['suggestion'] = 'Suggestion:';
$string['summary'] = 'Topics with material: {$a->ready} of {$a->all}.';
$string['switch'] = 'Switch';
$string['switchedoff'] = 'Revise before retry is switched off in this quiz. You can prepare the topics now and switch it on in the settings of the quiz.';
$string['task_effect'] = 'Look how topics went in the next attempt';
$string['task_staff'] = 'Tell staff about a topic that comes up again';
$string['task_student'] = 'Tell a student about topics after marking';
$string['tellstaff'] = 'Staff are told after';
$string['tellstaff_desc'] = 'When somebody gets the same topic again and again.';
$string['threshold'] = 'There are topics after';
$string['threshold_desc'] = 'From which result on students get topics.';
$string['threshold_loss'] = 'any wrong answer';
$string['threshold_pass'] = 'a grade below the passing grade (any wrong answer if there is none)';
$string['threshold_topic'] = 'too few marks in a topic';
$string['topic'] = 'Topic';
$string['topic_add'] = 'Add topic';
$string['topic_edit'] = 'Change topic';
$string['topic_gone'] = 'A topic that no longer exists';
$string['topicname'] = 'Name';
$string['topicplaces'] = 'Questions';
$string['topics'] = 'Topics and material';
$string['topicshare'] = 'Enough marks in a topic';
$string['topicshare_desc'] = 'Used with "too few marks in a topic".';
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
$string['waiting'] = 'One of your answers still has to be marked by a person. After that you see here which topics to look at again.';
$string['wronganswer'] = 'Wrong answer';
$string['xofy'] = '{$a->x} of {$a->y}';
