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
 * Defaults for all quizzes, and which of them are fixed.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_revise\form\quiz_fields;
use quizaccess_revise\local\settings;

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig && $ADMIN->fulltree) {
    $info = new lang_string('site_info', 'quizaccess_revise');
    $settings->add(new admin_setting_heading('quizaccess_revise/info', '', $info));

    $workfirst = settings::from_preset(settings::WORKFIRST);
    $fields = ['preset' => quiz_fields::texts('preset', settings::presets())] + quiz_fields::choices();
    foreach ($fields as $name => $options) {
        $field = new admin_setting_configselect(
            'quizaccess_revise/' . $name,
            new lang_string($name, 'quizaccess_revise'),
            new lang_string($name . '_desc', 'quizaccess_revise'),
            is_bool($workfirst->$name) ? (int) $workfirst->$name : $workfirst->$name,
            $options,
        );
        $field->set_advanced_flag_options(admin_setting_flag::ENABLED, false);
        $field->set_locked_flag_options(admin_setting_flag::ENABLED, false);
        $settings->add($field);
    }
}
