# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [1.0.0] - 2027-01-01

First release, for Moodle 5.0 to 5.3.

### Added
- Settings of a quiz: one switch and three starting points (gentle, work first, mastery).
- After an attempt, students get a path: the topics they missed, most lost marks first, with material beside it and a short check for each.
- The next attempt waits until the path is done, or opens anyway after some days. Three presets, a preset of the site, own values for a quiz, and fixed values for the whole site.
- When the review options hide right and wrong, everybody gets the same topics.
- After the last attempt the path stays as a list for revising.
- A message to students when the last answer was marked by a person and there are topics now, and one to staff when somebody gets the same topic again and again.
- "Ask for help": a button to an activity the teacher chose, from the second time with the same topic. In a forum the topic is filled in only if the student ticks the box.
- A page for staff: who is on a path and who is stuck, which topics send students back, how often the topic went right in the next attempt, and material that hardly helps.
- Staff can let a student through once, give a student or a group fewer topics, or free them from waiting, with a reason.
- Topics of a quiz from question categories, question tags or an own list, with the questions that belong to each.
- Material for each topic: any activity of the course, a chapter of a book, or an entry of a glossary, with rough time, start of a film and an own check question. Gaps are marked, and material with the same tag or words is suggested.
- "Try a path": a teacher picks wrong answers and sees what a student would get.
- Taking topics and material over to another quiz or course. What is missing there is listed.
- Reading an attempt: which places were missed, by how much, with category and tags of the question, also for places that draw at random and for questions that were tried again.
- What a student may know about the result at this moment, from the review options and the gradebook.
- Backup, restore and copies: material points to the activities of the new course, and what did not come along is marked as missing.
- Export and deletion of personal data, for students and for staff who let somebody through.
- Three events for the log, and a hook with which other plugins can offer material for a topic.
- Guides for teachers and administrators.
- Three rights: change the rules, see who revises, let somebody through.
