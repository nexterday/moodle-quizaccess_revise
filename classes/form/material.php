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

use quizaccess_revise\local\catalogue;
use quizaccess_revise\local\material as material_row;
use quizaccess_revise\output\map_view;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Material of a topic: what to open, how long it takes, and how the stop is checked.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class material extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $options = ['' => get_string('choosedots')];
        foreach ($this->_customdata['catalogue']->options() as $titles) {
            $options += array_map('s', $titles);
        }
        $mform->addElement('autocomplete', 'target', get_string('material', 'quizaccess_revise'), $options);
        $mform->addHelpButton('target', 'material', 'quizaccess_revise');
        $mform->addRule('target', null, 'required', null, 'client');

        $mform->addElement('text', 'minutes', get_string('minutes', 'quizaccess_revise'), ['size' => 4]);
        $mform->setType('minutes', PARAM_INT);
        $mform->setDefault('minutes', 5);

        $mform->addElement('text', 'start', get_string('start', 'quizaccess_revise'), ['size' => 8, 'placeholder' => '3:25']);
        $mform->setType('start', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('start', 'start', 'quizaccess_revise');

        $mform->addElement('header', 'checkheader', get_string('check', 'quizaccess_revise'));
        $mform->setExpanded('checkheader', !empty($this->_customdata['hascheck']));
        $mform->addElement('static', 'checkinfo', '', get_string('check_info', 'quizaccess_revise'));
        $mform->addElement('textarea', 'question', get_string('checkquestion', 'quizaccess_revise'), ['rows' => 2, 'cols' => 60]);
        $mform->setType('question', PARAM_RAW_TRIMMED);
        $mform->addRule(
            'question',
            get_string('maximumchars', '', material_row::MAX_TEXT),
            'maxlength',
            material_row::MAX_TEXT,
            'client',
        );
        for ($i = 0; $i < 4; $i++) {
            $label = get_string($i ? 'wronganswer' : 'rightanswer', 'quizaccess_revise');
            $mform->addElement('text', "answer$i", $label, ['size' => 50, 'maxlength' => material_row::MAX_ANSWER]);
            $mform->setType("answer$i", PARAM_RAW_TRIMMED);
        }
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!$this->_customdata['catalogue']->parse((string) ($data['target'] ?? ''))) {
            $errors['target'] = get_string('error_nomaterial', 'quizaccess_revise');
        }
        if ($data['minutes'] < 1 || $data['minutes'] > material_row::MAX_MINUTES) {
            $errors['minutes'] = get_string('error_minutes', 'quizaccess_revise', material_row::MAX_MINUTES);
        }
        if (map_view::seconds($data['start']) === null) {
            $errors['start'] = get_string('error_start', 'quizaccess_revise');
        }
        $answers = array_map(fn($i) => trim($data["answer$i"]), range(0, 3));
        $wrong = array_filter(array_slice($answers, 1), fn($answer) => $answer !== '');
        if (trim($data['question']) === '' && ($wrong || $answers[0] !== '')) {
            $errors['question'] = get_string('error_noquestion', 'quizaccess_revise');
        } else if ($wrong && $answers[0] === '') {
            $errors['answer0'] = get_string('error_norightanswer', 'quizaccess_revise');
        } else if ($answers[0] !== '' && !$wrong) {
            $errors['answer1'] = get_string('error_nowronganswer', 'quizaccess_revise');
        } else if (in_array($answers[0], $wrong, true)) {
            $errors['answer0'] = get_string('error_sameanswer', 'quizaccess_revise');
        }
        return $errors;
    }

    /**
     * The saved form as material.
     *
     * @param \stdClass $data values of the form
     * @param int $id the row, 0 for new material
     * @param int $topicid its topic
     * @param catalogue $catalogue the activities to choose from
     * @return material_row
     */
    public static function to_material(\stdClass $data, int $id, int $topicid, catalogue $catalogue): material_row {
        [$cmid, $part] = $catalogue->parse($data->target);
        return new material_row(
            $id,
            $topicid,
            $cmid,
            $part,
            map_view::seconds($data->start) ?? 0,
            $catalogue->title($cmid, $part),
            (int) $data->minutes,
            $data->question,
            [$data->answer0, $data->answer1, $data->answer2, $data->answer3],
        );
    }

    /**
     * Stored material as values of the form.
     *
     * @param material_row $material the material
     * @return array
     */
    public static function from_material(material_row $material): array {
        $values = [
            'target' => $material->cmid . '-' . $material->part,
            'minutes' => $material->minutes,
            'start' => $material->start ? map_view::clock($material->start) : '',
            'question' => $material->question,
        ];
        foreach ($material->answers as $i => $answer) {
            $values["answer$i"] = $answer;
        }
        return $values;
    }
}
