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

namespace quizaccess_revise\output;

use quizaccess_revise\local\decision;
use quizaccess_revise\local\student_page;

/**
 * What a student reads on the page of the quiz. The app shows the same text.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class notice {
    /**
     * Why the next attempt waits.
     *
     * @param decision $decision what the gate says
     * @param int $next number of the next attempt
     * @param int $cmid the quiz
     * @return string HTML
     */
    public static function waits(decision $decision, int $next, int $cmid): string {
        if ($decision->status === decision::MARKING) {
            return get_string('gate_marking', 'quizaccess_revise', $next);
        }
        $text = self::count('gate_revise', $decision->left, ['next' => $next]);
        if ($decision->opens) {
            $text .= ' ' . get_string('gate_opens', 'quizaccess_revise', ['next' => $next, 'date' => self::date($decision->opens)]);
        }
        return $text . ' ' . self::link($cmid);
    }

    /**
     * What there is to know when nothing waits.
     *
     * @param decision $decision what the gate says
     * @param int $cmid the quiz
     * @return string HTML, empty when there is nothing to say
     */
    public static function offer(decision $decision, int $cmid): string {
        return match ($decision->status) {
            decision::WAITING => get_string('waiting', 'quizaccess_revise'),
            decision::REVISE => self::count('offer', $decision->left) . ' ' . self::link($cmid),
            decision::DONE => get_string('offer_done', 'quizaccess_revise') . ' ' . self::link($cmid),
            default => '',
        };
    }

    /**
     * A text with a number of topics.
     *
     * @param string $name name of the text, without "_one" or "_many"
     * @param int $number how many
     * @param array $values more values for it
     * @return string
     */
    public static function count(string $name, int $number, array $values = []): string {
        return get_string($name . ($number === 1 ? '_one' : '_many'), 'quizaccess_revise', $values + ['number' => $number]);
    }

    /**
     * Day and time for a sentence.
     *
     * @param int $time the time
     * @return string
     */
    public static function date(int $time): string {
        return userdate($time, get_string('strftimedatetime', 'langconfig'));
    }

    /**
     * The way to the topics.
     *
     * @param int $cmid the quiz
     * @return string HTML
     */
    private static function link(int $cmid): string {
        return \html_writer::link(student_page::url($cmid), get_string('path_go', 'quizaccess_revise'));
    }
}
