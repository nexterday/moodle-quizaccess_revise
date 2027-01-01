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

`tests/classes/revise_testcase.php` creates these for the automatic tests.

## Automatic tests

```bash
php public/admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite quizaccess_revise_testsuite
vendor/bin/phpunit --filter verdict_test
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

## Tracing a fault

- `quizaccess_revise` holds one row for each quiz, with the settings as JSON. A text that cannot be read counts as "Gentle", which keeps nobody out.
- A bug report needs the versions of Moodle and the plugin, the review options of the quiz, and the state of the attempt in `quiz_attempts`.
