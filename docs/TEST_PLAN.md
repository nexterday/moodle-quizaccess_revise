# Test plan

How to repeat the tests of Revise before retry, by machine and by hand.

Tester: ____ Date: ____ Version: ____ Moodle: ____ Browser: ____

## Setup

- Moodle 5.0 and 5.3, each on PostgreSQL and MariaDB. PHP 8.2 for 5.0, PHP 8.4 for 5.3.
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

## Tracing a fault

- `quizaccess_revise` holds one row for each quiz, with the settings as JSON. A text that cannot be read counts as "Gentle", which keeps nobody out.
- A bug report needs the versions of Moodle and the plugin, the review options of the quiz, and the state of the attempt in `quiz_attempts`.
