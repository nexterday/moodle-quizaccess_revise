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

use quizaccess_revise\local\material;
use quizaccess_revise\local\places;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\store;
use quizaccess_revise\local\topic_map;

/**
 * Creates rules and material for tests.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_revise_generator extends component_generator_base {
    /**
     * Switches the rule on.
     *
     * @param array $data quizid, preset, and single values of settings
     */
    public function create_rule(array $data): void {
        $settings = settings::from_preset($data['preset'] ?? settings::WORKFIRST)->with(array_diff_key($data, ['preset' => 1]));
        store::save((int) $data['quizid'], true, $settings);
    }

    /**
     * Gives a topic that comes from a question category some material.
     *
     * @param array $data quizid, topic (name of the category), cmid, minutes, question, answers separated by "|"
     */
    public function create_material(array $data): void {
        global $DB;
        $cm = get_coursemodule_from_instance('quiz', $data['quizid'], 0, false, MUST_EXIST);
        $context = context_module::instance($cm->id);
        $conditions = ['contextid' => $context->id, 'name' => $data['topic']];
        $category = (int) $DB->get_field('question_categories', 'id', $conditions, MUST_EXIST);
        $map = new topic_map((int) $data['quizid'], settings::TOPICS_CATEGORY);
        $topicid = $map->ensure(0, $category, places::of_quiz((int) $data['quizid'], $context));
        $map->save_material(new material(
            0,
            $topicid,
            (int) $data['cmid'],
            (int) ($data['part'] ?? 0),
            0,
            $data['topic'],
            (int) ($data['minutes'] ?? 1),
            $data['question'] ?? '',
            array_filter(explode('|', $data['answers'] ?? '')),
        ));
    }
}
