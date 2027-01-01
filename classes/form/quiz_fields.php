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

namespace quizaccess_revise\form;

use quizaccess_revise\local\paths;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\site_settings;
use quizaccess_revise\local\store;

/**
 * The part of this plugin in the settings form of a quiz: a switch, a preset, and single values for those who want them.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz_fields {
    /** @var string Choice in the list of presets that shows the single values. */
    public const OWN = 'own';

    /**
     * Adds the fields.
     *
     * @param \MoodleQuickForm $mform the form
     * @param int $quizid the quiz, 0 for a new one
     * @param bool $allowed whether the signed-in person may change them
     */
    public static function add(\MoodleQuickForm $mform, int $quizid, bool $allowed): void {
        // Read here and not with the settings of every quiz page, because only this form needs it.
        [$enabled, $settings] = store::load($quizid);

        $mform->addElement('advcheckbox', 'revise_enabled', get_string('enabled', 'quizaccess_revise'));
        $mform->addHelpButton('revise_enabled', 'enabled', 'quizaccess_revise');

        $presets = self::texts('preset', settings::presets());
        if (!site_settings::is_locked('preset')) {
            $presets[self::OWN] = get_string('preset_own', 'quizaccess_revise');
        }
        $mform->addElement('select', 'revise_preset', get_string('preset', 'quizaccess_revise'), $presets);
        $mform->addHelpButton('revise_preset', 'preset', 'quizaccess_revise');
        $mform->setDefault('revise_preset', $settings->is_changed() ? self::OWN : $settings->preset);

        foreach (self::choices() as $name => $options) {
            $field = 'revise_' . $name;
            $value = is_bool($settings->$name) ? (int) $settings->$name : $settings->$name;
            // A value from a copy or from the site that is not in the list must not change by opening the form.
            $options += [$value => $value];
            $mform->addElement('select', $field, get_string($name, 'quizaccess_revise'), $options);
            $mform->setDefault($field, $value);
            self::hide($mform, $field);
        }
        $mform->hideIf('revise_topicshare', 'revise_threshold', 'neq', settings::FROM_TOPIC);
        $mform->hideIf('revise_opensafter', 'revise_gate', 'eq', 0);
        foreach (['intro', 'hiddenintro'] as $name) {
            $field = 'revise_' . $name;
            $attributes = ['rows' => 2, 'cols' => 60, 'maxlength' => settings::MAX_TEXT];
            $mform->addElement('textarea', $field, get_string($name, 'quizaccess_revise'), $attributes);
            $mform->setType($field, PARAM_RAW_TRIMMED);
            $mform->addHelpButton($field, $name, 'quizaccess_revise');
            $mform->setDefault($field, $settings->$name);
            self::hide($mform, $field);
        }
        $mform->hideIf('revise_preset', 'revise_enabled', 'notchecked');

        $cm = $enabled && $allowed ? get_coursemodule_from_instance('quiz', $quizid) : null;
        $busy = $cm ? paths::count_open(\cm_info::create($cm)) : 0;
        if ($busy) {
            $text = get_string('busy', 'quizaccess_revise', $busy);
            $mform->addElement('static', 'revise_busy', '', $text);
            $mform->hideIf('revise_busy', 'revise_enabled', 'notchecked');
        }
        self::restrict($mform, $allowed);
    }

    /**
     * The settings somebody chose.
     *
     * @param \stdClass $data what the form or a web service sent
     * @param settings $old the settings before
     * @return settings
     */
    public static function read(\stdClass $data, settings $old): settings {
        $preset = $data->revise_preset ?? null;
        if ($preset === null) {
            return $old;
        }
        if ($preset !== self::OWN) {
            // A preset brings its own values. What was chosen on the page of the topics stays.
            return $preset === $old->preset && !$old->is_changed()
                ? $old
                : settings::from_preset($preset)->with($old->of_quiz());
        }
        $changes = [];
        foreach ([...array_keys(self::choices()), 'intro', 'hiddenintro'] as $name) {
            if (isset($data->{'revise_' . $name})) {
                $changes[$name] = $data->{'revise_' . $name};
            }
        }
        return $old->with($changes);
    }

    /**
     * The values to choose from, in the order of the form. The page with the settings of the site uses them too.
     *
     * @return array name of the setting => [value => text]
     */
    public static function choices(): array {
        $days = [0 => get_string('never')];
        foreach ([1, 2, 3, 4, 5, 7, 10, 14, 21, 28] as $number) {
            $days[$number] = get_string('numdays', '', $number);
        }
        $percent = array_combine(range(10, 100, 10), array_map(fn($share) => $share . ' %', range(10, 100, 10)));
        $rounds = [0 => get_string('never')];
        foreach (range(1, 5) as $number) {
            $rounds[$number] = get_string('rounds', 'quizaccess_revise', $number);
        }
        return [
            'gate' => self::texts('gate', [1, 0]),
            'opensafter' => $days,
            'threshold' => self::texts('threshold', settings::thresholds()),
            'topicshare' => $percent,
            'maxstops' => array_combine(range(1, settings::MAX_STOPS), range(1, settings::MAX_STOPS)),
            'proof' => self::texts('proof', settings::proofs()),
            'startafter' => array_combine(range(1, 10), range(1, 10)),
            'tellstaff' => $rounds,
        ];
    }

    /**
     * Texts of several values.
     *
     * @param string $name start of the name of each text
     * @param array $values the values
     * @return array value => text
     */
    public static function texts(string $name, array $values): array {
        return array_combine($values, array_map(fn($value) => get_string($name . '_' . $value, 'quizaccess_revise'), $values));
    }

    /**
     * Shows a field only with the rule switched on and own values chosen.
     *
     * @param \MoodleQuickForm $mform the form
     * @param string $field the field
     */
    private static function hide(\MoodleQuickForm $mform, string $field): void {
        $mform->hideIf($field, 'revise_enabled', 'notchecked');
        $mform->hideIf($field, 'revise_preset', 'neq', self::OWN);
    }

    /**
     * Locks what the site has fixed, or everything for people without the right.
     *
     * @param \MoodleQuickForm $mform the form
     * @param bool $allowed whether the signed-in person may change the fields
     */
    private static function restrict(\MoodleQuickForm $mform, bool $allowed): void {
        $names = ['preset', ...site_settings::NAMES];
        foreach ($names as $name) {
            if ($allowed && site_settings::is_locked($name)) {
                $mform->hardFreeze(['revise_' . $name]);
            }
            if (site_settings::is_advanced($name)) {
                $mform->setAdvanced('revise_' . $name);
            }
        }
        if (!$allowed) {
            $mform->hardFreeze(array_map(fn($name) => 'revise_' . $name, ['enabled', 'intro', 'hiddenintro', ...$names]));
        }
    }
}
