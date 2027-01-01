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
use quizaccess_revise\local\access;
use quizaccess_revise\local\settings;

/**
 * Connects the plugin with the quiz. Everything it decides is worked out in classes/local.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_revise extends access_rule_base {
    #[\Override]
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        return empty($quizobj->get_quiz()->revise_enabled) ? null : new self($quizobj, $timenow);
    }

    #[\Override]
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        global $DB;
        // The fields stay visible for everybody who edits the quiz, but locked without the right to change them.
        $locked = !access::can_manage($quizform->get_context());

        $mform->addElement('advcheckbox', 'revise_enabled', get_string('enabled', 'quizaccess_revise'));
        $mform->addHelpButton('revise_enabled', 'enabled', 'quizaccess_revise');

        $options = [];
        foreach (settings::presets() as $name) {
            $options[$name] = get_string('preset_' . $name, 'quizaccess_revise');
        }
        $mform->addElement('select', 'revise_preset', get_string('preset', 'quizaccess_revise'), $options);
        $mform->addHelpButton('revise_preset', 'preset', 'quizaccess_revise');
        // Read here and not with the settings of every quiz page, because only this form needs it.
        $stored = $DB->get_field('quizaccess_revise', 'settings', ['quizid' => (int) $quizform->get_instance()]);
        $preset = $stored === false ? settings::WORKFIRST : settings::from_json($stored)->preset;
        $mform->setDefault('revise_preset', $preset);

        if ($locked) {
            $mform->hardFreeze(['revise_enabled', 'revise_preset']);
        } else {
            $mform->hideIf('revise_preset', 'revise_enabled', 'notchecked');
        }
    }

    #[\Override]
    public static function save_settings($quiz) {
        global $DB;
        // Web services and other plugins save quizzes without these fields. Missing never means "switch off".
        if (!isset($quiz->revise_enabled) || !access::can_manage(context_module::instance($quiz->coursemodule))) {
            return;
        }
        $old = $DB->get_record('quizaccess_revise', ['quizid' => $quiz->id]);
        if (!$old && empty($quiz->revise_enabled)) {
            return;
        }
        $preset = $quiz->revise_preset ?? ($old ? settings::from_json($old->settings)->preset : settings::WORKFIRST);
        $record = (object) [
            'quizid' => $quiz->id,
            'enabled' => empty($quiz->revise_enabled) ? 0 : 1,
            'settings' => settings::from_array(['preset' => $preset])->to_json(),
            'timemodified' => time(),
        ];
        if ($old) {
            $record->id = $old->id;
            $DB->update_record('quizaccess_revise', $record);
        } else {
            $DB->insert_record('quizaccess_revise', $record);
        }
    }

    #[\Override]
    public static function delete_settings($quiz) {
        global $DB;
        $DB->delete_records('quizaccess_revise', ['quizid' => $quiz->id]);
    }

    #[\Override]
    public static function get_settings_sql($quizid) {
        return [
            'revise.enabled AS revise_enabled, revise.settings AS revise_settings',
            'LEFT JOIN {quizaccess_revise} revise ON revise.quizid = quiz.id',
            [],
        ];
    }
}
