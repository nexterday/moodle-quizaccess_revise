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
 * Events this plugin listens to.
 *
 * @package    quizaccess_revise
 * @category   event
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => \mod_quiz\event\attempt_regraded::class,
        'callback' => \quizaccess_revise\observers::class . '::attempt_regraded',
    ],
    [
        'eventname' => \core\event\group_deleted::class,
        'callback' => \quizaccess_revise\observers::class . '::group_deleted',
    ],
    [
        'eventname' => \mod_quiz\event\question_manually_graded::class,
        'callback' => \quizaccess_revise\observers::class . '::question_manually_graded',
    ],
    [
        'eventname' => \core\event\course_reset_ended::class,
        'callback' => \quizaccess_revise\observers::class . '::course_reset_ended',
    ],
];
