# Revise before retry

> [!NOTE]
> A waiting time between two attempts says "try again tomorrow", but not what to do until then. This plugin fills the gap with a short list of what to look at again. There is no confirmed science behind it: nobody has shown that this path leads to better results. It is made for fun.

This quiz rule for Moodle shows a student what to look at again after a weak attempt, and opens the next attempt when that is done.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="Without the plugin, a student with 4 of 12 marks waits three days and then starts attempt 2 without knowing what to look at again. With it, the student has a short list: free fall with a film, friction with a chapter of the book, energy with a page, and then attempt 2."></picture>

Teachers connect the topics of a quiz with material of the course once. Students find their list on the page of the quiz. All names and marks in the pictures are examples.

## What happens when ...

### ... somebody has missed two topics?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-1-dark.svg"><img src="docs/images/scene-1-light.svg" width="100%" alt="Three steps. A student lost two marks in free fall and one in friction, none in energy. The list has free fall first, then friction, then attempt 2. When both are done, attempt 2 is open."></picture>

**Student:** looks at two topics. **Teacher:** nothing to do. Depending on the setting, the next attempt opens at once, after the topics, or after some days in any case.

### ... the quiz does not show results yet?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-2-dark.svg"><img src="docs/images/scene-2-light.svg" width="100%" alt="Three steps. The quiz does not show results yet, neither for Mara nor for Jon. Both get the same list with energy and inertia, whatever they answered. The page says that the topics do not depend on the answers."></picture>

**Nobody** has to do anything. A list made from the answers would give the result away, so the rule follows the review options of the quiz and the gradebook.

### ... the material is hidden or deleted?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-3-dark.svg"><img src="docs/images/scene-3-light.svg" width="100%" alt="Three steps. A list has inertia and friction. The teacher hides the page about inertia. If inertia has more material, the next piece takes its place. If not, the topic leaves the list, and attempt 2 waits for friction only."></picture>

**Teacher:** sees the gap on the page with topics and material. Students go on without that topic. If all of it is gone, the next attempt is open.

### ... the same topic comes back again and again?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-4-dark.svg"><img src="docs/images/scene-4-light.svg" width="100%" alt="Three steps. In the first round friction leads to a chapter of the book. In the second round it leads to another piece of material, a page, and there is a button to ask for help. In the third round staff see the student on their page as stuck."></picture>

**Teacher:** chooses once where "Ask for help" leads, for example to a forum. Nothing is posted until the student sends it.

### ... somebody cannot wait?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-5-dark.svg"><img src="docs/images/scene-5-light.svg" width="100%" alt="Three steps. Two topics are open and attempt 2 waits. A teacher chooses to open the next attempt this once and writes the reason: was ill. Attempt 2 is open, and the topics stay in the list."></picture>

**Teacher:** lets one student through, makes the list shorter, or frees a whole group. The reason is kept.

## What it cannot do

- It does not know whether somebody has learned something. "Done" means that material was open for a while, an activity was completed, or a question was answered.
- It does not write questions or material, and it does not read the sentence a student writes. No answer leaves the site.
- It needs topics. They come from question categories, question tags, or a list made by hand.
- It works between attempts. A quiz with one attempt only gets a list for revising at the end.
- A fault in the rule lets students pass. That is on purpose, so do not use it to keep people out.

## Set it up

1. Copy the folder to `mod/quiz/accessrule/revise` (from Moodle 5.1: `public/mod/quiz/accessrule/revise`) and open the notifications page of the site administration.
2. In the settings of a quiz, under "Extra restrictions on attempts", tick **Revise before retry** and choose how strict it is.
3. On the page of the quiz, open **Topics and material** and give each topic something to look at.
4. Open **Try a path**, choose wrong answers, and see what a student would get.

It needs Moodle 5.0 to 5.3 and PHP 8.2 to 8.4, no other plugin and no outside service.

| You want to | Page |
|:--|:--|
| Use it in a quiz | [For teachers](docs/TEACHERS.md) |
| Set it up for a site, or connect another plugin | [For administrators](docs/ADMINISTRATORS.md) |
| Repeat the tests or trace a fault | [Test plan](docs/TEST_PLAN.md) |
| Report a fault or ask something | [Support](SUPPORT.md) |
| Change the code | [Contributing](CONTRIBUTING.md) |

## Evidence

Version 1.0.0 passes 165 unit tests with 560 checks on Moodle 5.0, 5.1, 5.2 and 5.3, each with PostgreSQL and MariaDB, and 10 browser scenarios with 210 steps on 5.0 and 5.3.

In a trial, 300 students came back to a quiz with two windows each, 12 visits at the same time. None of 600 requests failed, and half of the pages were there within 323 ms on a laptop. A quiz with 200 questions in 60 topics was as quick. [How to repeat it](docs/TEST_PLAN.md#real-test)

Not tried: a real class, the Moodle app on a phone, and playing a film on YouTube to the end. The figures come from test sites and do not replace a trial on your own.

## Colophon

| | |
|:--|:--|
| Checks | [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-quizaccess_revise/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-quizaccess_revise/actions/workflows/ci.yml) |
| Release | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-quizaccess_revise?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-quizaccess_revise/releases), [changes](CHANGELOG.md), [updating](UPGRADING.md) |
| Moodle | 5.0 to 5.3 |
| Licence | [GPL-3.0-or-later](LICENSE), use at your own risk |
| Security | [Report a problem](SECURITY.md) |
