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
 * The access rule Revise before retry.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\local\access_rule_base;
use mod_quiz\quiz_settings;
use quizaccess_revise\form\quiz_fields;
use quizaccess_revise\local\access;
use quizaccess_revise\local\decision;
use quizaccess_revise\local\gate;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\store;
use quizaccess_revise\local\teacher_page;
use quizaccess_revise\local\topic_map;
use quizaccess_revise\output\notice;

/**
 * Connects the plugin with the quiz. Everything it decides is worked out in classes/local.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_revise extends access_rule_base {
    /** @var decision[] what was decided on this page: attempt and its last change => decision */
    private array $decisions = [];

    #[\Override]
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        return empty($quizobj->get_quiz()->revise_enabled) ? null : new self($quizobj, $timenow);
    }

    #[\Override]
    public function prevent_new_attempt($numprevattempts, $lastattempt) {
        $allowed = (int) $this->quiz->attempts;
        if (!$lastattempt || ($allowed && $numprevattempts >= $allowed)) {
            return false;
        }
        $decision = $this->decide($lastattempt);
        return $decision->blocks
            ? notice::waits($decision, (int) $lastattempt->attempt + 1, (int) $this->quizobj->get_cmid())
            : false;
    }

    #[\Override]
    public function description() {
        $context = $this->quizobj->get_context();
        $report = access::can_view($context)
            ? html_writer::link($this->page('report'), get_string('report', 'quizaccess_revise')) : '';
        if (!access::can_manage($context)) {
            return $report ?: $this->offer();
        }
        // Only for staff: the way to the topics, and whether there is anything for students yet.
        $settings = store::of_quiz($this->quiz);
        $stored = (new topic_map((int) $this->quiz->id, $settings->topicsource))->stored();
        $ready = count(array_filter($stored, fn($topic) => (bool) $topic->materials));
        $topics = html_writer::link($this->page('topics'), get_string('topics', 'quizaccess_revise'));
        $state = get_string($ready ? 'staff_ready' : 'staff_nothing', 'quizaccess_revise', $ready);
        return "$state $topics" . ($report ? " | $report" : '');
    }

    /**
     * Address of a page for staff.
     *
     * @param string $script its name
     * @return moodle_url
     */
    private function page(string $script): moodle_url {
        return teacher_page::url((int) $this->quizobj->get_cmid(), $script);
    }

    #[\Override]
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        quiz_fields::add($mform, (int) $quizform->get_instance(), access::can_manage($quizform->get_context()));
    }

    #[\Override]
    public static function save_settings($quiz) {
        // Web services and other plugins save quizzes without these fields. Missing never means "switch off".
        if (!isset($quiz->revise_enabled) || !access::can_manage(context_module::instance($quiz->coursemodule))) {
            return;
        }
        [$wason, $old] = store::load((int) $quiz->id);
        if (!$wason && empty($quiz->revise_enabled)) {
            return;
        }
        $settings = quiz_fields::read($quiz, $old);
        store::save((int) $quiz->id, !empty($quiz->revise_enabled), $settings);
    }

    #[\Override]
    public static function delete_settings($quiz) {
        store::delete((int) $quiz->id);
    }

    #[\Override]
    public static function get_settings_sql($quizid) {
        return [
            'revise.enabled AS revise_enabled, revise.settings AS revise_settings',
            'LEFT JOIN {quizaccess_revise} revise ON revise.quizid = quiz.id',
            [],
        ];
    }

    /**
     * What a student reads when the next attempt does not wait: an offer, or that an answer still has to be marked.
     *
     * @return string HTML
     */
    private function offer(): string {
        global $USER;
        $quizid = (int) $this->quiz->id;
        $userid = (int) $USER->id;
        $attempt = gate::last_attempt($quizid, $userid);
        if (!$attempt || quiz_get_user_attempt_unfinished($quizid, $userid)) {
            return '';
        }
        $decision = $this->decide($attempt);
        $allowed = (int) $this->quiz->attempts;
        $waits = $decision->blocks && (!$allowed || $attempt->attempt < $allowed);
        // While it waits, the reason stands at the place of the button already.
        return $waits ? '' : notice::offer($decision, (int) $this->quizobj->get_cmid());
    }

    /**
     * Decides about an attempt. The quiz page asks twice, for the button and for the text above it.
     *
     * @param stdClass $attempt the last attempt
     * @return decision
     */
    private function decide(stdClass $attempt): decision {
        $key = "$attempt->id-$attempt->state-$attempt->timemodified";
        if (!isset($this->decisions[$key])) {
            $gate = new gate($this->quizobj, store::of_quiz($this->quiz), (int) $attempt->userid);
            $this->decisions[$key] = $gate->decide_safely($attempt, $this->timenow);
        }
        return $this->decisions[$key];
    }
}
