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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/backup_mod_quiz_access_subplugin.class.php');

/**
 * Puts settings, topics and material of a quiz into its backup, and with user data paths and exemptions as well.
 *
 * @package    quizaccess_revise
 * @category   backup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_quizaccess_revise_subplugin extends backup_mod_quiz_access_subplugin {
    /**
     * What belongs to the quiz itself.
     *
     * @return backup_subplugin_element
     */
    protected function define_quiz_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $settings = new backup_nested_element('quizaccess_revise_settings', null, ['enabled', 'settings']);
        $topics = new backup_nested_element('quizaccess_revise_topics');
        $topic = new backup_nested_element('quizaccess_revise_topic', ['id'], ['source', 'sourceid', 'name']);
        $slots = new backup_nested_element('quizaccess_revise_slots');
        $slot = new backup_nested_element('quizaccess_revise_slot', null, ['slotid']);
        $materials = new backup_nested_element('quizaccess_revise_materials');
        $material = new backup_nested_element('quizaccess_revise_material', ['id'], [
            'cmid', 'part', 'start', 'name', 'minutes', 'checktext', 'checkanswers', 'sortorder',
        ]);
        $exemptions = new backup_nested_element('quizaccess_revise_exemptions');
        $exemption = new backup_nested_element('quizaccess_revise_exemption', null, [
            'userid', 'groupid', 'kind', 'attemptid', 'stops', 'reason', 'usermodified', 'timecreated',
        ]);

        $subplugin->add_child($wrapper);
        $wrapper->add_child($settings);
        $wrapper->add_child($topics);
        $topics->add_child($topic);
        $topic->add_child($slots);
        $slots->add_child($slot);
        $topic->add_child($materials);
        $materials->add_child($material);
        $wrapper->add_child($exemptions);
        $exemptions->add_child($exemption);

        $settings->set_source_table('quizaccess_revise', ['quizid' => backup::VAR_ACTIVITYID]);
        $topic->set_source_table('quizaccess_revise_topic', ['quizid' => backup::VAR_ACTIVITYID], 'id');
        $slot->set_source_table('quizaccess_revise_slot', ['topicid' => backup::VAR_PARENTID], 'id');
        $material->set_source_table('quizaccess_revise_material', ['topicid' => backup::VAR_PARENTID], 'sortorder, id');
        if ($this->get_setting_value('userinfo')) {
            // A reason often names an illness or a person, so it stays out of an anonymous backup.
            $reason = $this->get_setting_value('anonymize') ? "''" : 'reason';
            $exemption->set_source_sql(
                "SELECT id, userid, groupid, kind, attemptid, stops, $reason AS reason, usermodified, timecreated
                   FROM {quizaccess_revise_exempt}
                  WHERE quizid = ?
               ORDER BY id",
                [backup::VAR_ACTIVITYID],
            );
            $exemption->annotate_ids('user', 'userid');
            $exemption->annotate_ids('user', 'usermodified');
            $exemption->annotate_ids('group', 'groupid');
        }
        return $subplugin;
    }

    /**
     * The path after an attempt.
     *
     * @return backup_subplugin_element
     */
    protected function define_attempt_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $path = new backup_nested_element('quizaccess_revise_path', ['id'], [
            'attemptid', 'state', 'basis', 'level', 'proof', 'timeopens', 'timecreated', 'timedone',
        ]);
        $stops = new backup_nested_element('quizaccess_revise_stops');
        $stop = new backup_nested_element('quizaccess_revise_stop', null, [
            'topicid', 'materialid', 'sortorder', 'timeopened', 'timedone', 'answer', 'better',
        ]);

        $subplugin->add_child($wrapper);
        $wrapper->add_child($path);
        $path->add_child($stops);
        $stops->add_child($stop);

        $path->set_source_table('quizaccess_revise_path', ['attemptid' => backup::VAR_PARENTID]);
        // What somebody wrote about the own mistake can name a person.
        $answer = $this->get_setting_value('anonymize') ? "''" : 'answer';
        $stop->set_source_sql(
            "SELECT id, topicid, materialid, sortorder, timeopened, timedone, $answer AS answer, better
               FROM {quizaccess_revise_stop}
              WHERE pathid = ?
           ORDER BY sortorder, id",
            [backup::VAR_PARENTID],
        );
        return $subplugin;
    }
}
