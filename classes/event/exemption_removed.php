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

namespace quizaccess_revise\event;

/**
 * Staff took back that a student or a group was let through.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class exemption_removed extends \core\event\base {
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'quizaccess_revise_exempt';
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('event_exemption_removed', 'quizaccess_revise');
    }

    #[\Override]
    public function get_description(): string {
        $who = $this->relateduserid ? "user with id '$this->relateduserid'" : "group with id '{$this->other['groupid']}'";
        return "The user with id '$this->userid' no longer lets the $who through ('{$this->other['kind']}').";
    }

    #[\Override]
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/quiz/view.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    public static function get_objectid_mapping(): array {
        return ['db' => 'quizaccess_revise_exempt', 'restore' => \core\event\base::NOT_MAPPED];
    }

    #[\Override]
    public static function get_other_mapping(): array {
        return ['groupid' => ['db' => 'groups', 'restore' => 'group']];
    }
}
