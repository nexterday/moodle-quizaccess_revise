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
 * The same for scenarios: the following "quizaccess_revise > materials" exist.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_quizaccess_revise_generator extends behat_generator_base {
    #[\Override]
    protected function get_creatable_entities(): array {
        return [
            'rules' => [
                'singular' => 'rule',
                'datagenerator' => 'rule',
                'required' => ['quiz', 'preset'],
                'switchids' => ['quiz' => 'quizid'],
            ],
            'materials' => [
                'singular' => 'material',
                'datagenerator' => 'material',
                'required' => ['quiz', 'topic', 'activity'],
                'switchids' => ['quiz' => 'quizid', 'activity' => 'cmid'],
            ],
        ];
    }

    /**
     * Looks up a quiz.
     *
     * @param string $name its name
     * @return int
     */
    protected function get_quiz_id(string $name): int {
        global $DB;
        return (int) $DB->get_field('quiz', 'id', ['name' => $name], MUST_EXIST);
    }
}
