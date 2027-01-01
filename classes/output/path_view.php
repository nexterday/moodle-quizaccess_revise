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
use quizaccess_revise\local\paths;
use quizaccess_revise\local\reader;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\stop;
use quizaccess_revise\local\stop_check;
use quizaccess_revise\local\student_page;
use quizaccess_revise\local\verdict;

/**
 * Data for the page with the path of one student.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class path_view implements \renderable, \templatable {
    /**
     * The page.
     *
     * @param student_page $page where the student stands
     * @param int $stopid the stop that was asked for, 0 for the next one
     * @param array|null $missing what was missing at the last try, see stop_check::missing()
     * @param string $answer what was typed or chosen then
     */
    public function __construct(
        /** @var student_page where the student stands */
        private readonly student_page $page,
        /** @var int the stop that was asked for, 0 for the next one */
        private readonly int $stopid,
        /** @var array|null what was missing at the last try */
        private readonly ?array $missing = null,
        /** @var string what was typed or chosen then */
        private readonly string $answer = '',
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $page = $this->page;
        $cmid = (int) $page->cm->id;
        $stops = $page->stops();
        $next = $page->next_attempt();
        $context = [
            'quizurl' => (new \moodle_url('/mod/quiz/view.php', ['id' => $cmid]))->out(false),
            'hasstops' => (bool) $stops,
        ];
        if (!$stops) {
            return $context + ['message' => $this->message($next)];
        }
        $current = $page->current($this->stopid);
        $number = 0;
        foreach ($stops as $stop) {
            $context['stops'][] = $this->stop($stop, ++$number, $stop->id === $current?->id);
        }
        $open = !$page->decision->blocks;
        return $context + [
            'heading' => notice::count('path_heading', count($stops)),
            'lines' => $this->lines($stops, $next),
            'next' => $next ? [
                'number' => $number + 1,
                'name' => get_string('attempt', 'quiz', $next),
                'open' => $open,
                'about' => get_string($open ? 'next_open' : 'next_waits', 'quizaccess_revise'),
            ] : null,
        ];
    }

    /**
     * What stands in place of a path.
     *
     * @param int $next number of the next attempt, 0 for none
     * @return string
     */
    private function message(int $next): string {
        $status = $this->page->decision->status;
        return match (true) {
            !$this->page->attempt => get_string('path_noattempt', 'quizaccess_revise'),
            $status === decision::MARKING => get_string('gate_marking', 'quizaccess_revise', $next),
            $status === decision::WAITING => get_string('waiting', 'quizaccess_revise'),
            default => get_string('path_nothing', 'quizaccess_revise'),
        };
    }

    /**
     * The sentences above the path.
     *
     * @param stop[] $stops all stops to show
     * @param int $next number of the next attempt, 0 for none
     * @return string[]
     */
    private function lines(array $stops, int $next): array {
        $settings = $this->page->settings;
        $decision = $this->page->decision;
        $hidden = $decision->path->level === verdict::NOTHING;
        $lines = [$hidden ? $settings->hiddenintro ?: get_string('path_hidden', 'quizaccess_revise') : $settings->intro];
        $minutes = array_sum(array_map(fn($stop) => $stop->timedone ? 0 : $stop->material->minutes, $stops));
        $name = $minutes ? 'path_minutes' : 'path_done';
        $sentences = [get_string($name, 'quizaccess_revise', $minutes)];
        if ($next && $decision->blocks) {
            $sentences[] = get_string('path_then', 'quizaccess_revise', $next);
            if ($decision->opens) {
                $when = ['next' => $next, 'date' => notice::date($decision->opens)];
                $sentences[] = get_string('gate_opens', 'quizaccess_revise', $when);
            }
        } else if ($next) {
            $sentences[] = get_string('path_free', 'quizaccess_revise', $next);
        } else if ($this->page->is_over()) {
            $sentences[] = get_string('path_over', 'quizaccess_revise');
        }
        $lines[] = implode(' ', $sentences);
        return array_values(array_filter($lines, fn($line) => $line !== ''));
    }

    /**
     * One stop.
     *
     * @param stop $stop the stop
     * @param int $number its number
     * @param bool $current whether it is open on the page
     * @return array
     */
    private function stop(stop $stop, int $number, bool $current): array {
        $page = $this->page;
        $usable = $page->is_usable($stop);
        $material = $usable ? $stop->material : null;
        return [
            'number' => $number,
            'topic' => $stop->topic !== '' ? $stop->topic : get_string('topic_gone', 'quizaccess_revise'),
            'title' => $material ? $page->gate->catalogue->title($material->cmid, $material->part) : '',
            'minutes' => $material ? get_string('minutes_short', 'quizaccess_revise', $material->minutes) : '',
            'start' => $material && $material->start
                ? get_string('startsat', 'quizaccess_revise', map_view::clock($material->start)) : '',
            'done' => (bool) $stop->timedone,
            'current' => $current,
            'url' => $usable && !$current ? student_page::url((int) $page->cm->id, $stop->id)->out(false) : '',
            'panel' => $current ? $this->panel($stop) : null,
        ];
    }

    /**
     * The open stop: its material and its check.
     *
     * @param stop $stop the stop
     * @return array
     */
    private function panel(stop $stop): array {
        $page = $this->page;
        $material = $stop->material;
        $cm = $page->cm->get_modinfo()->get_cm($material->cmid);
        try {
            $content = reader::content($material, $cm);
        } catch (\Throwable $e) {
            // An address or a filter that fails must not close the way to the next attempt. The link to the activity is left.
            debugging('Revise before retry could not show material: ' . $e->getMessage(), DEBUG_NORMAL, $e->getTrace());
            $content = null;
        }
        if ($content !== null) {
            // It stands on the page now, so the time starts.
            paths::opened($stop, $page->now);
        }
        return [
            'content' => $content,
            'openurl' => student_page::url((int) $page->cm->id, $stop->id, 'open')->out(false),
            'check' => $stop->timedone ? null : $this->check($stop),
            'answer' => $stop->answer,
            'hasanswer' => $stop->answer !== '',
            'help' => $this->help($stop),
        ];
    }

    /**
     * The button for somebody who meets the same topic again.
     *
     * @param stop $stop the stop
     * @return array|null
     */
    private function help(stop $stop): ?array {
        $cm = $this->page->help($stop);
        return $cm ? [
            'action' => (new \moodle_url('/mod/quiz/accessrule/revise/help.php'))->out(false),
            'cmid' => (int) $this->page->cm->id,
            'stop' => $stop->id,
            'name' => $cm->get_formatted_name(['escape' => false]),
            'prefill' => student_page::can_prefill($cm),
        ] : null;
    }

    /**
     * The form at the end of a stop.
     *
     * @param stop $stop the stop
     * @return array
     */
    private function check(stop $stop): array {
        $check = $this->page->check($stop);
        $proof = $check->proof();
        $options = [];
        if ($proof === settings::PROOF_CHECK) {
            foreach ($check->answers() as $value => $text) {
                $options[] = ['value' => $value, 'text' => $text, 'chosen' => $this->answer === (string) $value];
            }
        }
        $question = $stop->material->question;
        $last = $this->page->decision->left === 1;
        return [
            'cmid' => (int) $this->page->cm->id,
            'stop' => $stop->id,
            'sesskey' => sesskey(),
            'action' => student_page::url((int) $this->page->cm->id)->out_omit_querystring(),
            'asks' => $proof === settings::PROOF_CHECK,
            'question' => $question !== '' ? $question : get_string('check_sentence', 'quizaccess_revise'),
            'options' => $options,
            'hasoptions' => (bool) $options,
            'maxlength' => stop_check::MAX_LETTERS,
            'typed' => $options ? '' : $this->answer,
            'draft' => 'quizaccess_revise-' . $this->page->userid . '-' . $stop->id,
            'about' => match ($proof) {
                settings::PROOF_OPENED => get_string('proof_opened_about', 'quizaccess_revise', format_time($check->seconds())),
                settings::PROOF_COMPLETION => get_string('proof_completion_about', 'quizaccess_revise'),
                default => '',
            },
            'error' => $this->missing ? get_string($this->missing[0], 'quizaccess_revise', $this->missing[1]) : '',
            'button' => get_string($last ? 'stop_last' : 'stop_done', 'quizaccess_revise'),
        ];
    }
}
