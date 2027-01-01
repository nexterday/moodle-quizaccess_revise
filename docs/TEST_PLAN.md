# Test plan

How to repeat the tests of Revise before retry, by machine and by hand.

Tester: ____ Date: ____ Version: ____ Moodle: ____ Browser: ____

## Setup

- Unit tests: Moodle 5.0, 5.1, 5.2 and 5.3, each on PostgreSQL and MariaDB. Browser tests and the cases below: 5.0 and 5.3. PHP 8.2 for 5.0, PHP 8.4 for 5.3.
- Developer debugging on, so that notices are seen.
- The plugin in `mod/quiz/accessrule/revise` (`public/mod/quiz/accessrule/revise` from 5.1).

### Test data

| What | Values |
|:--|:--|
| Course | Physics 1 |
| Quiz | Motion and energy, grade 10 |
| Question categories | Motion, Energy |
| Student | Mara Lindqvist |
| Editing teacher | Tomas Brandl |

`tests/classes/revise_testcase.php` creates these for the automatic tests. For trying things by hand, the script `tests/trial/seed.php` fills an empty test site: course Physics 1, 30 students in two groups, a quiz with 12 questions in six categories, and a book, pages, a film and a glossary as material for five of the six topics. "Momentum" has none on purpose. One student is called `<b>Ann</b> O'Neill & Sons`.

```bash
php public/mod/quiz/accessrule/revise/tests/trial/seed.php --password=... --people=30
```

## First look

About 15 minutes, with the test data above and two browser windows. When one of these fails, stop and report it.

- [ ] Tomas switches the rule on with "Work first" (TP-01).
- [ ] "Topics and material" shows six topics and marks "Momentum" as a gap (TP-10).
- [ ] Material can be added and moved, and is still in that order after a reload (TP-11).
- [ ] "Try a path" puts friction before free fall (TP-16).
- [ ] Mara hands in a weak attempt and has no button for a new one (TP-20).
- [ ] "Done, next topic" at once is refused (TP-22).
- [ ] After the last topic attempt 2 can be started (TP-26).
- [ ] With "Whether correct" switched off, a good and a weak attempt give the same topics (TP-28).
- [ ] Mara opens `topics.php` and `report.php` and is refused both times (TP-18, TP-59).
- [ ] Tomas sees Mara on "How students get on" and lets her through once (TP-48, TP-54).
- [ ] The course is backed up and restored, and its material opens in the copy (TP-61).
- [ ] A phone with 390 pixels shows the quiz page and the path without scrolling sideways.

## Automatic tests

```bash
php public/admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite quizaccess_revise_testsuite
vendor/bin/phpunit --filter verdict_test
```

Browser tests, after `php public/admin/tool/behat/cli/init.php`:

```bash
vendor/bin/behat --config <behat.yml> --tags=@quizaccess_revise
```

Without `public/` on Moodle 5.0. A pass ends with `OK` and shows no skipped or risky test.

## Cases

### Settings of a quiz

- [ ] **TP-01 Switch on.** As Tomas, open the settings of the quiz, tick "Revise before retry", choose "Work first", save, open the settings again. Both values are as chosen.
- [ ] **TP-02 Without the right.** Take `quizaccess/revise:manage` from the role of Tomas. The fields are shown but locked. Save another setting: the values of the plugin stay. Automatic: `rule_test`.
- [ ] **TP-03 Quiz saved by something else.** Change the name of the quiz on the course page. The plugin stays switched on. Automatic: `rule_test`.
- [ ] **TP-04 Quiz deleted.** Delete the quiz. No row of it is left in `quizaccess_revise`. Automatic: `rule_test`.

### What a student may know

- [ ] **TP-05 Review options.** With "Whether correct" off in the review options, nothing about single topics may be known. With marks off but "Whether correct" on, topics may be known, but not where most marks were lost. Automatic: `verdict_test`.
- [ ] **TP-06 Grade hidden by hand.** Hide the grade of Mara in the gradebook. Nothing may be known, although the review options allow it. Automatic: `verdict_test`.
- [ ] **TP-07 Essay not marked yet.** An essay waits for marking. It counts neither as right nor as missed. Automatic: `attempt_reader_test`.

### Reading an attempt

- [ ] **TP-08 Random question.** A place draws from "Energy". The category and tags of the question that came are used. Automatic: `attempt_reader_test`.
- [ ] **TP-09 Tag added later.** Add the tag "A & B" to a question after the attempt. It counts. Automatic: `attempt_reader_test`.

### Topics and material

- [ ] **TP-10 Gaps and suggestions.** As Tomas, open the quiz and follow "Topics and material". Six topics in the order of the questions, "Topics with material: 5 of 6", and "Momentum" is marked as a gap. Automatic: `topics.feature`.
- [ ] **TP-11 Add, move, remove.** Give "Momentum" the page "Sled on ice" with 8 minutes, add a second piece, move it up, remove the first. The order is kept after a reload. Automatic: `topics.feature`, `topic_map_test`.
- [ ] **TP-12 Own check question.** Enter a question and only the right answer: refused. Add a wrong answer: saved and shown below the material.
- [ ] **TP-13 Hidden and deleted.** Hide the page "Energy of a spring", delete the film. The page is marked as hidden, the film as missing with its name. Automatic: `views_test`.
- [ ] **TP-14 Topics by hand.** Switch to "my own list", add "Newton & friends" with two questions. The name is shown as typed. Switch back to categories: the old material is still there. Automatic: `topics.feature`.
- [ ] **TP-15 Question removed from the quiz.** Remove both questions about inertia. "Inertia" moves to "No longer in this quiz" with its material. Put one back: the topic is in use again. Automatic: `topic_map_test`.
- [ ] **TP-16 Try a path.** Tick both questions about friction, the first about free fall and one about momentum. Two stops, friction first, and a note that momentum has no material. Choose "Neither right and wrong nor marks": the stops no longer depend on the ticks. Automatic: `views_test`, `path_builder_test`.
- [ ] **TP-17 Another course.** In a second course with a page "Sled on ice" and a category "Inertia", take the topics over. The page is found by its name, everything else is listed as missing or not occurring. Automatic: `map_copier_test`.
- [ ] **TP-18 Nobody else gets in.** As Mara, open the address of "Topics and material". "No permission", not an empty page. The same for a teacher who was suspended in the course. Automatic: `views_test`, `map_copier_test`.

### The path of a student

- [ ] **TP-20 Work first.** As Mara, answer one question about friction and both about free fall wrong, and hand in. The quiz page says "Before attempt 2, look at 2 topics again", with the day on which it opens anyway, and has no button for a new attempt. Automatic: `path.feature`, `gate_test`.
- [ ] **TP-21 Order.** "Free fall" comes before "Friction", because two marks were lost there. Automatic: `gate_test`.
- [ ] **TP-22 Least time.** Press "Done, next topic" at once. "Look at the material a little longer". Changing the clock of the computer does not help. After the time the next topic opens. Automatic: `student_page_test`.
- [ ] **TP-23 Written check.** Preset Mastery. Enter "No": refused, and the word is still in the field. Write a sentence, leave the page without sending it and come back: it is still there. Automatic: `path.feature`.
- [ ] **TP-24 Own question.** Choose a wrong answer: "That is not right". The answers keep their order after a reload, and the page source does not tell the right one. Automatic: `student_page_test`.
- [ ] **TP-25 Done when complete.** Choose "the activity is complete". A page with manual completion needs the tick. A page that was complete long before only needs the time. Automatic: `student_page_test`.
- [ ] **TP-26 Last topic.** "All done", and attempt 2 is a link. The button on the quiz page is back. Automatic: `path.feature`.
- [ ] **TP-27 Opens anyway.** Set "It opens anyway after" to 1 day and the time of handing in to two days ago. The button is there, and the topics are still offered. Automatic: `gate_test`.
- [ ] **TP-28 Right and wrong hidden.** Switch off "Whether correct" in the review options. A perfect and a poor attempt give the same topics in the same order, and the page says why. Automatic: `gate_test`.
- [ ] **TP-29 Passing grade.** Passing grade 6: an attempt with 6.67 has no path, one with 3.33 has. With hidden marks every wrong answer counts. Automatic: `gate_test`.
- [ ] **TP-30 An essay waits for its marks.** No path, no waiting, and the quiz page says so. After marking the path is there. Automatic: `gate_test`.
- [ ] **TP-31 Material disappears.** Hide the material of an open topic: the topic leaves the path. Delete all of it: attempt 2 is open. Automatic: `gate_test`.
- [ ] **TP-32 Regrade.** From fail to pass: the path is gone. Back again: it is there, and what was done stays done. Automatic: `gate_test`.
- [ ] **TP-33 Two windows.** Open the same topic twice, send both. The first answer stays, nothing breaks. Automatic: `student_page_test`.
- [ ] **TP-34 Setting changed in the middle.** Change "Work first" to "Mastery" while Mara is on her path. She keeps her date and her kind of check. "Gentle" frees her at once. The form tells how many students are in the middle. Automatic: `gate_test`.
- [ ] **TP-35 Fixed for the site.** As administrator, lock "It opens anyway after" at 7 days. Every quiz follows, and the field cannot be changed. Automatic: `site_settings_test`.
- [ ] **TP-36 The Moodle app.** Start attempt 2 in the app: it shows the same reason with a link. Automatic for the web service: `gate_test`.
- [ ] **TP-37 Foreign stop.** Change `stop=` in the address to a number of somebody else. The own path appears. Automatic: `student_page_test`.
- [ ] **TP-38 Film.** A film that starts at 3:25 plays from there, as an uploaded MP4 file and on YouTube. A WebM file starts at the beginning, and the time stands beside the topic.

### Help, messages and the last attempt

- [ ] **TP-39 No attempt left.** One attempt allowed. After it the path says that no further attempt follows, and the topics can still be opened. The same after the quiz has closed. Automatic: `help_test`.
- [ ] **TP-40 Ask for help.** As Tomas, choose a forum under "Ask for help". Mara misses friction once: no button. She misses it again: the button is there. Automatic: `path.feature`, `help_test`.
- [ ] **TP-41 The topic is told only on request.** Without the tick the forum opens empty. With it the new discussion names topic and quiz, and nothing is posted before Mara sends it. Automatic: `path.feature`.
- [ ] **TP-42 Help cannot be opened.** Hide the forum, or restrict it. The button is gone. Automatic: `help_test`.
- [ ] **TP-43 After marking.** Mara's essay is marked. Ten minutes later and after cron she has one message with a link to her path, also when three answers were marked one after the other. Automatic: `help_test`.
- [ ] **TP-44 Marked, but results are hidden.** No message. Automatic: `help_test`.
- [ ] **TP-45 Same topic again and again.** With "Tell staff after" at 2 rounds, the third path with friction sends one message to the teachers, not more. A name such as `<b>Ann</b>` appears as typed. Automatic: `help_test`.
- [ ] **TP-46 Tutors of other groups.** Separate groups: only tutors of Mara's group and staff who see all groups get the message. Without a group only the latter. A suspended tutor gets none. Automatic: `help_test`.
- [ ] **TP-47 Results are hidden for everybody.** Four attempts in a row: no message to staff and no button for help, because the topics say nothing about the person. Automatic: `help_test`.

### Staff

- [ ] **TP-48 How students get on.** As Tomas, open "How students get on" from the quiz page. Students with open topics are listed, those who are stuck first. Somebody who has started a newer attempt is not listed. Automatic: `report_test`.
- [ ] **TP-49 Stuck.** Mara gets friction for the third time: "Again and again: Friction". Somebody without progress for 7 days: "No progress for 7 days". Automatic: `report_test`.
- [ ] **TP-50 Effect of a path.** Mara misses friction and free fall, then only free fall. After cron the page shows 1 of 1 for friction and 0 of 1 for free fall. Automatic: `report_test`.
- [ ] **TP-51 New marks.** Regrade the second attempt so that free fall is right. After cron it is 1 of 1. Delete the attempt: "not known yet". Automatic: `report_test`.
- [ ] **TP-52 Material that hardly helps.** Five students open the same page, four miss the topic again. The page is marked. With four students nothing is said. Automatic: `report_test`.
- [ ] **TP-53 Hidden results.** Paths of a quiz that hides right and wrong are not counted, and the page says so. Automatic: `report_test`.
- [ ] **TP-54 Let through once.** With "Mastery", let Mara through. Her button is back at once, after the next attempt she waits again. Automatic: `report_test`, `path.feature`.
- [ ] **TP-55 Fewer topics.** Mara has five topics and has done none. Give her at most two: her path has two. Automatic: `report_test`.
- [ ] **TP-56 A group never waits.** Free a group. Somebody who joins later is free too, somebody who leaves is not. Delete the group: the exemption is gone. Automatic: `report_test`.
- [ ] **TP-57 The form refuses.** Nobody chosen, a student and a group at once, "this once" for a group or without any attempt, a reason of blanks. Automatic: `report_test`.
- [ ] **TP-58 Separate groups.** A tutor sees only students of the own groups, in the list, in all counts, in the form and among the exemptions. A tutor in no group sees nobody. Changing `userid` or `delete` in the address leads nowhere. Automatic: `report_test`.
- [ ] **TP-59 No permission.** A student who opens `report.php` or `exempt.php` is refused, a suspended teacher as well. Automatic: `report_test`.
- [ ] **TP-60 Names as typed.** A student `<b>Ann</b>`, a topic "Work & power", a reason "p<0.05 & more", an introduction and a written check with "v<c" appear exactly so, nothing after "<" is lost. Automatic: `settings_test`, `backup_test`, `path.feature`.

### Copies, backups and personal data

- [ ] **TP-61 Whole course.** Back up the course with users and restore it as a new one. Every topic has its material, and the material opens in the new course, also the chapter and the glossary entry. A student in the middle of a path finds the same topics done as before. Automatic: `backup_test`.
- [ ] **TP-62 Copy in the course.** Duplicate the quiz. Topics, material, the help button and all settings are the same, and nobody has a path in the copy. Automatic: `backup_test`.
- [ ] **TP-63 Quiz alone.** Restore only the quiz into an empty course. All material is marked as missing with its old name, students get no path, and nothing points to the old course. Automatic: `backup_test`.
- [ ] **TP-64 Questions elsewhere.** Topics from tags: restore where the tag has another number. The topic is found by its name. Automatic: `backup_test`.
- [ ] **TP-65 Edited file.** Change values in `quiz.xml` of a backup: 9999 topics, an unknown preset, an exemption for nobody. Unknown values are replaced or left out, every page opens. Automatic: `backup_test`.
- [ ] **TP-66 Without the right.** Restore as a teacher without "Change topics, material and rules". The quiz arrives with the rule switched off. Automatic: `backup_test`.
- [ ] **TP-67 Without names.** Back up with anonymised users. No sentence of a check and no reason is in the file. Automatic: `backup_test`.
- [ ] **TP-68 Command line.** `admin/cli/backup.php`, then `admin/cli/restore_backup.php`: same result as TP-61.
- [ ] **TP-69 Data request.** Export a student, somebody who was only let through, and the teacher who decided. Each file holds the own data and no other name. With hidden results, the student is not told how a topic went. Automatic: `provider_test`.
- [ ] **TP-70 Deletion request.** Delete the teacher: the exemption stays without the name. Delete the student: path and exemption are gone. Automatic: `provider_test`.
- [ ] **TP-71 Log.** Finish a path, let somebody through, take it back: three entries in the log, none with a reason. Automatic: `event_test`.
- [ ] **TP-72 Offer of another plugin.** A plugin offers a page of the course and one of another course. Only the first appears as a suggestion. Automatic: `event_test`.

### Found in the last review

- [ ] **TP-74 Braces in a name.** Call a category without material `{{#stops}}{{{topic}}}{{/stops}}` and open "Try a path" with a wrong answer there. The name appears as typed, nothing else. Most important on Moodle 5.0 and 5.1. Automatic: `views_test`.
- [ ] **TP-75 Address nobody can read.** Give a topic the address `https://example.com:99999/film.mp4`. The path still opens, with the link to the activity and the button to go on. Automatic: `student_page_test`.
- [ ] **TP-76 Passing grade lowered.** Mara waits with 6.67 of 10 and a passing grade of 8. Lower it to 6: her button is back. Automatic: `gate_test`.
- [ ] **TP-77 Free while answers are being marked.** Somebody who never waits can start the next attempt at once, also before cron has marked the last one. Automatic: `gate_test`.
- [ ] **TP-78 Results shown later.** Three rounds, the third with hidden results: no message. Show the results: staff get one. Topics that everybody got do not count as missed again. Automatic: `help_test`.
- [ ] **TP-79 Topic that left the quiz.** Under "No longer in this quiz", add material and change it. Both forms open with the name of the topic.
- [ ] **TP-80 Number in the settings.** An editing teacher with separate groups and no group sees no students counted under "Students in the middle of a path". With 300 students and several rounds the number is never above 300. Automatic: `report_test`.

### Large quizzes

- [ ] **TP-73 200 questions in 60 topics.** Open "Topics and material" and the quiz page of "All of physics" (see below). Both open without a noticeable wait, and a path has no more topics than the setting allows. Automatic for the path: `gate_test`.

## Real test

A full lecture hall comes back to the quiz in the same minutes. Use a test site without real people, cron switched on.

| What | Size |
|:--|:--|
| Students | 300 in two groups, five rounds of attempts |
| Quiz "Motion and energy" | 12 questions, six topics |
| Quiz "All of physics" | 200 questions, 60 topics |
| Staff | Tomas (editing teacher), Ines (tutor of Group B, separate groups) |

1. Fill the site, then hand in attempts. `--revise=70` lets 70 of 100 students finish their path before, `--stay` leaves the last round without a path, so that the visits below have to make them.

   ```bash
   cd public/mod/quiz/accessrule/revise/tests/trial
   php seed.php --password=... --people=300 --large
   php attempts.php --right=40 --revise=70
   php attempts.php --right=55 --stay
   ```

2. Let everybody visit the quiz, each in two windows at the same time.

   ```bash
   php visit.php --password=... --together=12
   php visit.php --password=... --together=12 --quiz="All of physics" --people=100
   ```

3. Run cron. No task fails.
4. As Tomas, page through "How students get on". As Ines, compare: only students of Group B, in the list and in all counts.
5. Open every page of the plugin with developer debugging. No notice, and the number of queries does not grow with the number of students.
6. Back up the course with users on the command line, restore it, and count topics, material, paths and stops in both.

Passed when no request fails, nobody has two paths for one attempt or a topic twice, and half of the visits with the rule take at most a quarter longer than without it.

### Figures

Version 1.0.0, 1 January 2027, Moodle 5.3, PHP 8.4, PostgreSQL, everything on one laptop with other work running, 12 visits at the same time. Times are for one request.

| Visit | Requests | Failed | Half within | 95 of 100 within |
|:--|--:|--:|--:|--:|
| Quiz page, first time, two windows | 600 | 0 | 323 ms | 729 ms |
| Quiz page again | 300 | 0 | 289 ms | 582 ms |
| Page with the topics | 300 | 0 | 276 ms | 505 ms |
| Large quiz, first time, 100 students | 200 | 0 | 354 ms | 743 ms |
| Large quiz, page with the topics | 100 | 0 | 221 ms | 388 ms |

239 students got a path for the last attempt, none of them two. The 610 waiting tasks after it ran without a failure. In an earlier round with 150 students, half of the quiz pages took up to 398 ms with the rule and 363 ms without it. Pages for staff needed between 40 and 59 queries with 300 students.

## Tracing a fault

- `quizaccess_revise` holds one row for each quiz, with the settings as JSON. A text that cannot be read counts as "Gentle", which keeps nobody out.
- A bug report needs the versions of Moodle and the plugin, the review options of the quiz, and the state of the attempt in `quiz_attempts`.
