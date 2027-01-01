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
 * Fills an empty test site with a physics course for the trial described in docs/TEST_PLAN.md.
 *
 * Usage, from the root of Moodle: php mod/quiz/accessrule/revise/tests/trial/seed.php --password=... [--people=30] [--large]
 * Never run it on a site with real people: everybody it creates has the same password.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_revise\local\material;
use quizaccess_revise\local\places;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\store;
use quizaccess_revise\local\topic_map;

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
if (is_readable($CFG->dirroot . '/vendor/autoload.php')) {
    // Moodle 5.0 needs the classes of PHPUnit for its generators.
    require_once($CFG->dirroot . '/vendor/autoload.php');
}
if (!class_exists(\core\test\phpunit\phpunit_util::class)) {
    require_once($CFG->libdir . '/phpunit/classes/util.php');
}
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

[$options] = cli_get_params(['password' => '', 'people' => 30, 'large' => false]);
if ($options['password'] === '') {
    cli_error('Give a password for the test people with --password=...');
}
if ($DB->record_exists('course', ['shortname' => 'PH1'])) {
    cli_error('There is a course PH1 already. Use an empty site.');
}
\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$course = $generator->create_course([
    'fullname' => 'Physics 1',
    'shortname' => 'PH1',
    'enablecompletion' => 1,
    'groupmode' => SEPARATEGROUPS,
    'groupmodeforce' => 1,
    'numsections' => 3,
]);

$staff = [
    ['tomas', 'Tomas', 'Brandl', 'editingteacher'],
    ['ines', 'Ines', 'Okafor', 'teacher'],
];
$students = [['mara', 'Mara', 'Lindqvist', 'student'], ['ann', '<b>Ann</b>', "O'Neill & Sons", 'student']];
for ($i = count($students) + 1; $i <= (int) $options['people']; $i++) {
    $students[] = ["student$i", 'Student', sprintf('%03d', $i), 'student'];
}
$groups = [];
foreach (['Group A', 'Group B'] as $name) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => $name])->id;
}
foreach ([...$staff, ...$students] as $i => [$username, $first, $last, $role]) {
    $user = $generator->create_user([
        'username' => $username,
        'password' => $options['password'],
        'firstname' => $first,
        'lastname' => $last,
        'email' => "$username@example.com",
    ]);
    $generator->enrol_user($user->id, $course->id, $role);
    if ($role !== 'editingteacher') {
        groups_add_member($groups[$i % 2], $user->id);
    }
}

// Material: a book with chapters, pages, words, and a film.
$book = $generator->create_module('book', ['course' => $course->id, 'name' => 'Forces', 'section' => 1, 'completion' => 1]);
$chapters = [];
$texts = [
    'Inertia' => 'A body keeps its speed and direction as long as no force acts on it. The sled needs no push to go on.',
    'Friction' => 'Friction acts against the motion. Twice the weight gives twice the friction, a larger area does not.',
    'Free fall' => 'Without air, all bodies fall with the same acceleration, 9.81 metres per second squared.',
];
foreach ($texts as $title => $text) {
    $chapters[$title] = $generator->get_plugin_generator('mod_book')->create_chapter([
        'bookid' => $book->id,
        'title' => $title,
        'content' => "<p>$text</p>",
        'pagenum' => count($chapters) + 1,
    ])->id;
}
$page = fn($name, $text, $section = 1) => $generator->create_module('page', [
    'course' => $course->id,
    'name' => $name,
    'section' => $section,
    'content' => "<p>$text</p>",
    'contentformat' => FORMAT_HTML,
]);
$springs = $page('Energy of a spring', 'A spring that is pressed twice as far stores four times the energy.', 2);
$sled = $page('Sled on ice', 'Draw all forces that act on the sled. Which of them cancel each other?');
$film = $generator->create_module('url', [
    'course' => $course->id,
    'name' => 'Film: the falling feather',
    'section' => 2,
    'externalurl' => 'https://example.com/feather.mp4',
]);
$generator->create_module('forum', ['course' => $course->id, 'name' => 'Questions about physics', 'section' => 1]);
$words = $generator->create_module('glossary', ['course' => $course->id, 'name' => 'Words of physics', 'section' => 3]);
$work = $generator->get_plugin_generator('mod_glossary')
    ->create_content($words, ['concept' => 'Work', 'definition' => 'Force times distance, measured in joules.', 'approved' => 1]);

// Questions: three for each topic, one of them drawn at random.
$questions = $generator->get_plugin_generator('core_question');
$quiz = $generator->create_module('quiz', [
    'course' => $course->id,
    'name' => 'Motion and energy',
    'section' => 1,
    'grade' => 10,
    'gradepass' => 6,
    'questionsperpage' => 5,
    'preferredbehaviour' => 'deferredfeedback',
    'completion' => 1,
]);
$context = context_module::instance($quiz->cmid);
$bank = [
    'Inertia' => ['A sled on ice without friction keeps its speed.', 'A body at rest has no inertia.'],
    'Friction' => ['Friction acts against the motion.', 'A larger contact area doubles the friction.'],
    'Free fall' => ['In a vacuum, a feather falls as fast as a hammer.', 'Heavy bodies fall faster in a vacuum.'],
    'Energy' => ['A spring pressed twice as far stores four times the energy.', 'Energy can be destroyed.'],
    'Work & power' => ['Power is work divided by time.', 'Carrying a box on level ground does work on it.'],
    'Momentum' => ['Momentum is conserved in a collision.', 'Momentum has no direction.'],
];
foreach ($bank as $topic => $texts) {
    $category = $questions->create_question_category(['contextid' => $context->id, 'name' => $topic]);
    $right = true;
    foreach ($texts as $text) {
        $question = $questions->create_question('truefalse', null, [
            'category' => $category->id,
            'name' => $text,
            'questiontext' => ['text' => "<p>$text</p>", 'format' => FORMAT_HTML],
            'correctanswer' => (int) $right,
        ]);
        quiz_add_quiz_question($question->id, $quiz, 0, 1);
        $right = false;
    }
}
\mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();

$settings = settings::from_preset(settings::WORKFIRST);
store::save($quiz->id, true, $settings);
rebuild_course_cache($course->id, true);
$map = new topic_map($quiz->id, $settings->topicsource);
$places = places::of_quiz($quiz->id, $context);
$give = function (
    string $topic,
    $module,
    int $part = 0,
    int $minutes = 5,
    int $start = 0,
    $question = '',
    $answers = [],
) use (
    $map,
    $places,
    $DB,
    $context,
) {
    $category = $DB->get_field('question_categories', 'id', ['contextid' => $context->id, 'name' => $topic]);
    $name = $part ? "$module->name > $topic" : $module->name;
    $topicid = $map->ensure(0, (int) $category, $places);
    $map->save_material(new material(0, $topicid, $module->cmid, $part, $start, $name, $minutes, $question, $answers));
};
$give('Inertia', $book, $chapters['Inertia'], 4);
$give('Inertia', $sled, 0, 10);
$answers = ['The weight', 'The contact area', 'The colour'];
$give('Friction', $book, $chapters['Friction'], 5, 0, 'What does friction depend on?', $answers);
$give('Free fall', $film, 0, 3, 205);
$give('Energy', $springs, 0, 6);
$give('Work & power', $words, $work->id, 2);
cli_writeln("Quiz: $quiz->cmid  course: $course->id  students: " . count($students));

if ($options['large']) {
    // A whole year of questions: the slowest case for reading an attempt.
    $large = $generator->create_module('quiz', [
        'course' => $course->id,
        'name' => 'All of physics',
        'section' => 3,
        'grade' => 10,
        'questionsperpage' => 20,
        'preferredbehaviour' => 'deferredfeedback',
    ]);
    $context = context_module::instance($large->cmid);
    $categories = [];
    for ($i = 1; $i <= 60; $i++) {
        $categories[$i] = $questions->create_question_category(['contextid' => $context->id, 'name' => "Chapter $i"])->id;
    }
    for ($i = 0; $i < 200; $i++) {
        $question = $questions->create_question('truefalse', null, [
            'category' => $categories[$i % 60 + 1],
            'name' => 'Statement ' . ($i + 1),
            'correctanswer' => (int) ($i % 2 === 0),
        ]);
        quiz_add_quiz_question($question->id, $large, 0, 1);
    }
    \mod_quiz\quiz_settings::create($large->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    store::save($large->id, true, $settings);
    rebuild_course_cache($course->id, true);
    $map = new topic_map($large->id, $settings->topicsource);
    $places = places::of_quiz($large->id, $context);
    foreach ($categories as $i => $category) {
        $topicid = $map->ensure(0, (int) $category, $places);
        $map->save_material(new material(0, $topicid, $springs->cmid, 0, 0, $springs->name, 5, '', []));
    }
    cli_writeln("Large quiz: $large->cmid");
}
