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

/**
 * Loads and saves the row of a quiz.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class store {
    /**
     * Whether the rule is switched on, and its settings. A quiz without a row has the usual preset and is switched off.
     *
     * @param int $quizid the quiz
     * @return array [bool, settings]
     */
    public static function load(int $quizid): array {
        global $DB;
        $row = $DB->get_record('quizaccess_revise', ['quizid' => $quizid]);
        return $row
            ? [(bool) $row->enabled, settings::from_json($row->settings)]
            : [false, settings::from_preset(settings::WORKFIRST)];
    }

    /**
     * Saves both.
     *
     * @param int $quizid the quiz
     * @param bool $enabled whether the rule is switched on
     * @param settings $settings the settings
     */
    public static function save(int $quizid, bool $enabled, settings $settings): void {
        global $DB;
        $record = (object) [
            'quizid' => $quizid,
            'enabled' => (int) $enabled,
            'settings' => $settings->to_json(),
            'timemodified' => time(),
        ];
        $record->id = $DB->get_field('quizaccess_revise', 'id', ['quizid' => $quizid]);
        if ($record->id) {
            $DB->update_record('quizaccess_revise', $record);
        } else {
            unset($record->id);
            $DB->insert_record('quizaccess_revise', $record);
        }
    }

    /**
     * Removes everything that belongs to a quiz.
     *
     * @param int $quizid the quiz
     */
    public static function delete(int $quizid): void {
        global $DB;
        $topics = 'topicid IN (SELECT id FROM {quizaccess_revise_topic} WHERE quizid = ?)';
        $DB->delete_records_select('quizaccess_revise_material', $topics, [$quizid]);
        $DB->delete_records_select('quizaccess_revise_slot', $topics, [$quizid]);
        $DB->delete_records('quizaccess_revise_topic', ['quizid' => $quizid]);
        $DB->delete_records('quizaccess_revise', ['quizid' => $quizid]);
    }
}
