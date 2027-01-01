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

namespace quizaccess_revise\local;

use mod_quiz\quiz_settings;

/**
 * Opens a page for staff: same checks, same frame for all of them.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teacher_page {
    /** @var settings settings of the quiz */
    public readonly settings $settings;

    /** @var bool whether the rule is switched on */
    public readonly bool $enabled;

    /** @var topic_map topics of the quiz */
    public readonly topic_map $map;

    /** @var catalogue activities as the signed-in person sees them */
    public readonly catalogue $catalogue;

    /** @var place[]|null all places of the quiz, once a page has asked for them */
    private ?array $places = null;

    /**
     * Reads what all pages need.
     *
     * @param \cm_info $cm the quiz
     */
    private function __construct(
        /** @var \cm_info the quiz */
        public readonly \cm_info $cm,
    ) {
        [$this->enabled, $this->settings] = store::load((int) $cm->instance);
        $this->map = new topic_map((int) $cm->instance, $this->settings->topicsource);
        $this->catalogue = new catalogue($cm->get_modinfo(), (int) $cm->id);
    }

    /**
     * All places of the quiz. Not every page needs them, and a quiz can have hundreds.
     *
     * @return place[]
     */
    public function places(): array {
        return $this->places ??= places::of_quiz((int) $this->cm->instance, $this->cm->context);
    }

    /**
     * Checks the right and prepares the page. The login is checked by the page itself before.
     *
     * @param \cm_info $cm the quiz
     * @param string $script name of the page without ".php"
     * @param string $title identifier of its title
     * @param array $params further parameters of its address
     * @param string $right the right it needs, one of the constants of access
     * @return self
     */
    public static function open(
        \cm_info $cm,
        string $script,
        string $title,
        array $params = [],
        string $right = access::MANAGE,
    ): self {
        global $PAGE;
        access::require_right($right, $cm->context);
        $PAGE->set_url(self::url((int) $cm->id, $script, $params));
        $PAGE->set_pagelayout('incourse');
        $PAGE->add_body_class('limitedwidth');
        $PAGE->activityheader->disable();
        $PAGE->set_title(implode(\moodle_page::TITLE_SEPARATOR, [
            get_string($title, 'quizaccess_revise'),
            $cm->get_formatted_name(['escape' => false]),
        ]));
        $PAGE->set_heading($cm->get_course()->fullname);
        return new self($cm);
    }

    /**
     * Address of one of the pages.
     *
     * @param int $cmid the quiz
     * @param string $script name of the page without ".php"
     * @param array $params further parameters
     * @return \moodle_url
     */
    public static function url(int $cmid, string $script, array $params = []): \moodle_url {
        return new \moodle_url("/mod/quiz/accessrule/revise/$script.php", ['cmid' => $cmid] + $params);
    }

    /**
     * Address of the page with all topics.
     *
     * @return \moodle_url
     */
    public function home(): \moodle_url {
        return self::url((int) $this->cm->id, 'topics');
    }
}
