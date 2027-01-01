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
 * Lets the people of the trial course come back to the quiz at the same time, each in two windows, and measures it.
 *
 * Usage, from the root of Moodle, after seed.php and attempts.php --stay:
 * php mod/quiz/accessrule/revise/tests/trial/visit.php --password=... [--together=30] [--quiz="Motion and energy"]
 * It signs in with the accounts of seed.php only.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['password' => '', 'together' => 30, 'quiz' => 'Motion and energy', 'people' => 1000]);
$courseid = $DB->get_field('course', 'id', ['shortname' => 'PH1'], MUST_EXIST);
$quizid = $DB->get_field('quiz', 'id', ['course' => $courseid, 'name' => $options['quiz']], MUST_EXIST);
$cmid = get_coursemodule_from_instance('quiz', $quizid)->id;
$students = get_enrolled_users(context_course::instance($courseid), 'mod/quiz:attempt', 0, 'u.id, u.username');
$students = array_slice(array_values($students), 0, (int) $options['people']);
$folder = make_request_directory();

// Sends requests, a number of them at the same time, and prints how long they took. Each request is an address, a file
// for cookies and values to send. Returns the pages.
$send = function (string $label, array $requests, int $together): array {
    $multi = curl_multi_init();
    $pages = $times = $running = [];
    $failed = 0;
    $begin = microtime(true);
    $waiting = $requests;
    while ($waiting || $running) {
        while ($waiting && count($running) < $together) {
            $key = array_key_first($waiting);
            [$url, $cookies, $values] = array_shift($waiting) + [2 => []];
            $handle = curl_init($url);
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_COOKIEFILE => $cookies,
                CURLOPT_COOKIEJAR => $cookies,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (trial)',
            ]);
            if ($values) {
                curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($values, '', '&'));
            }
            $running[(int) $handle] = [$key, $handle];
            curl_multi_add_handle($multi, $handle);
        }
        curl_multi_exec($multi, $active);
        curl_multi_select($multi, 0.05);
        while ($info = curl_multi_info_read($multi)) {
            $handle = $info['handle'];
            [$key] = $running[(int) $handle];
            unset($running[(int) $handle]);
            $page = (string) curl_multi_getcontent($handle);
            $times[] = curl_getinfo($handle, CURLINFO_TOTAL_TIME);
            $wrong = preg_match('/data-rel="fatalerror"|debuggingmessage|phpdebugmessage/', $page, $found);
            if (curl_getinfo($handle, CURLINFO_RESPONSE_CODE) !== 200 || $wrong) {
                if (!$failed++) {
                    // One example says more than the number.
                    $from = $wrong ? strstr($page, $found[0]) : $page;
                    $about = trim(substr(preg_replace('/\s+/', ' ', strip_tags($from)), 0, 400));
                    cli_writeln("$label: " . curl_getinfo($handle, CURLINFO_RESPONSE_CODE) . ' ' . $about);
                }
            }
            $pages[] = $page;
            curl_multi_remove_handle($multi, $handle);
            curl_close($handle);
        }
    }
    sort($times);
    $at = fn(float $share) => round(1000 * $times[(int) floor($share * (count($times) - 1))]);
    cli_writeln(sprintf(
        '%-28s %4d requests, failed %d, half within %d ms, 95 %% within %d ms, slowest %d ms, all in %.1f s',
        $label,
        count($times),
        $failed,
        $at(0.5),
        $at(0.95),
        $at(1),
        microtime(true) - $begin,
    ));
    return $pages;
};

$together = (int) $options['together'];
$login = "$CFG->wwwroot/login/index.php";
$cookies = [];
foreach ($students as $student) {
    $cookies[$student->username] = "$folder/$student->username";
}
$tokens = [];
foreach ($students as $student) {
    // The token belongs to the cookie, so both are fetched one person at a time.
    $handle = curl_init($login);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookies[$student->username],
        CURLOPT_USERAGENT => 'Mozilla/5.0 (trial)',
    ]);
    preg_match('/name="logintoken" value="(\w+)"/', (string) curl_exec($handle), $found);
    $tokens[$student->username] = $found[1] ?? '';
    curl_close($handle);
}
$requests = [];
foreach ($students as $student) {
    $values = ['username' => $student->username, 'password' => $options['password']];
    $requests[] = [$login, $cookies[$student->username], $values + ['logintoken' => $tokens[$student->username]]];
}
$send('Sign in', $requests, $together);

$view = "$CFG->wwwroot/mod/quiz/view.php?id=$cmid";
$path = "$CFG->wwwroot/mod/quiz/accessrule/revise/path.php?cmid=$cmid";
$twice = [];
foreach ($cookies as $file) {
    array_push($twice, [$view, $file], [$view, $file]);
}
$pages = $send('Quiz, first time, 2 windows', $twice, $together);
$waits = count(array_filter($pages, fn($page) => str_contains($page, 'revise/path.php')));
$send('Quiz again', array_map(fn($file) => [$view, $file], $cookies), $together);
$send('Topics', array_map(fn($file) => [$path, $file], $cookies), $together);
$last = "SELECT MAX(id) FROM {quiz_attempts} WHERE quiz = ? GROUP BY userid";
$paths = $DB->count_records_select('quizaccess_revise_path', "attemptid IN ($last)", [$quizid]);
$double = $DB->count_records_sql(
    'SELECT COUNT(1) FROM (SELECT pathid, topicid FROM {quizaccess_revise_stop} GROUP BY pathid, topicid HAVING COUNT(1) > 1) d',
);
cli_writeln("Pages with a way to the topics: $waits. Paths after the last attempt: $paths. Topics twice in a path: $double.");
