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

use quizaccess_revise\local\access;
use quizaccess_revise\local\exemption;
use quizaccess_revise\local\material;
use quizaccess_revise\local\path;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\store;
use quizaccess_revise\local\topic_map;
use quizaccess_revise\local\verdict;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/restore_mod_quiz_access_subplugin.class.php');

/**
 * Brings settings, topics, material, paths and exemptions back.
 *
 * A backup is a file that anybody can edit, so every value goes through the same checks as on the pages. Ids of other
 * activities, tags and categories are replaced at the very end, when everything else of the course is there.
 *
 * @package    quizaccess_revise
 * @category   backup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_quizaccess_revise_subplugin extends restore_mod_quiz_access_subplugin {
    /** @var bool|null whether the person who restores may set up this rule, unknown at first */
    private ?bool $allowed = null;

    /**
     * Elements of the quiz.
     *
     * @return restore_path_element[]
     */
    protected function define_quiz_subplugin_structure() {
        $topic = '/quizaccess_revise_topics/quizaccess_revise_topic';
        $paths = [
            'settings' => '/quizaccess_revise_settings',
            'topic' => $topic,
            'slot' => "$topic/quizaccess_revise_slots/quizaccess_revise_slot",
            'material' => "$topic/quizaccess_revise_materials/quizaccess_revise_material",
        ];
        if ($this->get_setting_value('userinfo')) {
            $paths['exemption'] = '/quizaccess_revise_exemptions/quizaccess_revise_exemption';
        }
        return $this->elements($paths);
    }

    /**
     * Elements of an attempt.
     *
     * @return restore_path_element[]
     */
    protected function define_attempt_subplugin_structure() {
        $path = '/quizaccess_revise_path';
        return $this->elements(['path' => $path, 'stop' => "$path/quizaccess_revise_stops/quizaccess_revise_stop"]);
    }

    /**
     * Settings of the quiz.
     *
     * @param array $data the values
     */
    public function process_quizaccess_revise_settings($data) {
        if ($this->is_allowed()) {
            store::save($this->quizid(), !empty($data['enabled']), settings::from_json((string) ($data['settings'] ?? '')));
        }
    }

    /**
     * One topic.
     *
     * @param array $data the values
     */
    public function process_quizaccess_revise_topic($data) {
        global $DB;
        $known = in_array($data['source'], settings::topic_sources(), true);
        $full = $DB->count_records('quizaccess_revise_topic', ['quizid' => $this->quizid()]) >= 3 * topic_map::MAX_TOPICS;
        if (!$this->is_allowed() || !$known || $full) {
            return;
        }
        $id = $DB->insert_record('quizaccess_revise_topic', [
            'quizid' => $this->quizid(),
            'source' => $data['source'],
            'sourceid' => $data['source'] === settings::TOPICS_HAND ? 0 : (int) $data['sourceid'],
            'name' => core_text::substr(clean_param($data['name'], PARAM_RAW_TRIMMED), 0, 255),
            'timemodified' => time(),
        ]);
        $this->set_mapping('quizaccess_revise_topic', $data['id'], $id);
    }

    /**
     * One place of a topic made by hand. Places are restored later, so the old number stays until the end.
     *
     * @param array $data the values
     */
    public function process_quizaccess_revise_slot($data) {
        global $DB;
        $topicid = $this->get_new_parentid('quizaccess_revise_topic');
        if ($topicid) {
            $DB->insert_record('quizaccess_revise_slot', ['topicid' => $topicid, 'slotid' => (int) $data['slotid']]);
        }
    }

    /**
     * One piece of material. Its activity may be restored later, so the old number stays until the end.
     *
     * @param array $data the values
     */
    public function process_quizaccess_revise_material($data) {
        global $DB;
        $topicid = $this->get_new_parentid('quizaccess_revise_topic');
        $order = $topicid ? $DB->count_records('quizaccess_revise_material', ['topicid' => $topicid]) + 1 : 0;
        if (!$order || $order > topic_map::MAX_MATERIAL) {
            return;
        }
        $row = ['topicid' => $topicid] + $data;
        $row['name'] = clean_param($data['name'], PARAM_RAW_TRIMMED);
        $row['checktext'] = clean_param((string) $data['checktext'], PARAM_RAW_TRIMMED);
        $id = $DB->insert_record('quizaccess_revise_material', material::from_row((object) $row)->to_columns() + [
            'topicid' => $topicid,
            'sortorder' => $order,
            'timemodified' => time(),
        ]);
        $this->set_mapping('quizaccess_revise_material', $data['id'], $id);
    }

    /**
     * One exemption. Attempts are restored later, so the old number stays until the end.
     *
     * @param array $data the values
     */
    public function process_quizaccess_revise_exemption($data) {
        global $DB;
        $userid = $data['userid'] ? (int) $this->get_mappingid('user', $data['userid'], 0) : 0;
        $groupid = $data['groupid'] ? (int) $this->get_mappingid('group', $data['groupid'], 0) : 0;
        $known = in_array($data['kind'], exemption::kinds(), true);
        // Somebody or a group that did not come along must not turn into an exemption for nobody.
        if (!$this->is_allowed() || !$known || (bool) $userid === (bool) $groupid) {
            return;
        }
        $DB->insert_record('quizaccess_revise_exempt', [
            'quizid' => $this->quizid(),
            'userid' => $userid,
            'groupid' => $groupid,
            'kind' => $data['kind'],
            'attemptid' => $data['kind'] === exemption::ONCE ? (int) $data['attemptid'] : 0,
            'stops' => $data['kind'] === exemption::SHORT ? max(1, min(settings::MAX_STOPS, (int) $data['stops'])) : 0,
            'reason' => core_text::substr(clean_param((string) $data['reason'], PARAM_RAW_TRIMMED), 0, 255),
            'usermodified' => (int) $this->get_mappingid('user', $data['usermodified'], 0),
            'timecreated' => (int) $data['timecreated'],
        ]);
    }

    /**
     * The path after an attempt.
     *
     * @param array $data the values
     */
    public function process_quizaccess_revise_path($data) {
        global $DB;
        $attemptid = (int) $this->get_mappingid('quiz_attempt', $data['attemptid'], 0);
        $attempt = $attemptid ? $DB->get_record('quiz_attempts', ['id' => $attemptid], 'id, quiz, userid') : null;
        $known = in_array($data['state'], [path::OPEN, path::DONE, path::LIFTED], true)
            && in_array($data['proof'], settings::proofs(), true)
            && in_array((int) $data['level'], [verdict::NOTHING, verdict::CORRECTNESS, verdict::MARKS], true);
        if (!$attempt || !$known || $DB->record_exists('quizaccess_revise_path', ['attemptid' => $attemptid])) {
            return;
        }
        $id = $DB->insert_record('quizaccess_revise_path', [
            'quizid' => $attempt->quiz,
            'userid' => $attempt->userid,
            'attemptid' => $attemptid,
            'state' => $data['state'],
            'basis' => core_text::substr(clean_param($data['basis'], PARAM_ALPHANUMEXT), 0, 40),
            'level' => (int) $data['level'],
            'proof' => $data['proof'],
            'timeopens' => (int) $data['timeopens'],
            'timecreated' => (int) $data['timecreated'],
            'timedone' => (int) $data['timedone'],
        ]);
        $this->set_mapping('quizaccess_revise_path', $data['id'], $id);
    }

    /**
     * One stop of a path.
     *
     * @param array $data the values
     */
    public function process_quizaccess_revise_stop($data) {
        global $DB;
        $pathid = $this->get_new_parentid('quizaccess_revise_path');
        $topicid = $this->get_mappingid('quizaccess_revise_topic', $data['topicid'], 0);
        if (!$pathid || !$topicid) {
            return;
        }
        $DB->insert_record('quizaccess_revise_stop', [
            'pathid' => $pathid,
            'topicid' => $topicid,
            'materialid' => $this->get_mappingid('quizaccess_revise_material', $data['materialid'], 0),
            'sortorder' => max(0, min(99, (int) $data['sortorder'])),
            'timeopened' => (int) $data['timeopened'],
            'timedone' => (int) $data['timedone'],
            'answer' => core_text::substr(clean_param((string) $data['answer'], PARAM_RAW_TRIMMED), 0, 1000),
            'better' => in_array((string) $data['better'], ['0', '1'], true) ? (int) $data['better'] : null,
        ]);
    }

    /**
     * Replaces the old numbers, now that the whole course is there.
     */
    public function after_restore_quiz() {
        global $DB;
        $quizid = $this->quizid();
        foreach ($DB->get_records('quizaccess_revise_exempt', ['quizid' => $quizid, 'kind' => exemption::ONCE]) as $row) {
            $attemptid = $this->get_mappingid('quiz_attempt', $row->attemptid, 0);
            $attemptid
                ? $DB->set_field('quizaccess_revise_exempt', 'attemptid', $attemptid, ['id' => $row->id])
                : $DB->delete_records('quizaccess_revise_exempt', ['id' => $row->id]);
        }
        [$enabled, $settings] = store::load($quizid);
        if ($settings->help) {
            store::save($quizid, $enabled, $settings->with(['help' => $this->activity($settings->help)]));
        }
        foreach ($DB->get_records('quizaccess_revise_topic', ['quizid' => $quizid]) as $topic) {
            $this->finish_topic($topic);
        }
    }

    /**
     * Connects one topic with its tag, category or places, and its material with the activities.
     *
     * @param stdClass $topic the row
     */
    private function finish_topic(stdClass $topic): void {
        global $DB;
        foreach ($DB->get_records('quizaccess_revise_slot', ['topicid' => $topic->id]) as $slot) {
            $slotid = $this->get_mappingid('quiz_question_instance', $slot->slotid, 0);
            $slotid
                ? $DB->set_field('quizaccess_revise_slot', 'slotid', $slotid, ['id' => $slot->id])
                : $DB->delete_records('quizaccess_revise_slot', ['id' => $slot->id]);
        }
        foreach ($DB->get_records('quizaccess_revise_material', ['topicid' => $topic->id]) as $row) {
            $cmid = $this->activity((int) $row->cmid);
            $part = $cmid && $row->part ? $this->part((int) $row->cmid, $cmid, (int) $row->part) : 0;
            // A chapter that did not come along is missing. The whole book instead would send people to the wrong place.
            $found = $cmid && (!$row->part || $part) ? ['cmid' => $cmid, 'part' => $part] : ['cmid' => 0, 'part' => 0];
            $DB->update_record('quizaccess_revise_material', ['id' => $row->id] + $found);
        }
        $sourceid = match ($topic->source) {
            settings::TOPICS_TAG => $this->tag($topic),
            settings::TOPICS_CATEGORY => $this->category($topic),
            default => 0,
        };
        if ($sourceid || $topic->source === settings::TOPICS_HAND) {
            $DB->set_field('quizaccess_revise_topic', 'sourceid', $sourceid, ['id' => $topic->id]);
            return;
        }
        // Without its tag or category no question can lead to the topic.
        $this->log("quizaccess_revise: topic without tag or category left out: $topic->name", backup::LOG_WARNING);
        $DB->delete_records('quizaccess_revise_stop', ['topicid' => $topic->id]);
        $DB->delete_records('quizaccess_revise_material', ['topicid' => $topic->id]);
        $DB->delete_records('quizaccess_revise_topic', ['id' => $topic->id]);
    }

    /**
     * The activity in this course.
     *
     * @param int $old its number in the backup
     * @return int 0 when it did not come along
     */
    private function activity(int $old): int {
        global $DB;
        $new = (int) $this->get_mappingid('course_module', $old, 0);
        if (!$new && $old && $this->is_same_course()) {
            // A copy inside of the course goes on with the same material.
            $new = $DB->record_exists('course_modules', ['id' => $old, 'course' => $this->task->get_courseid()]) ? $old : 0;
        }
        return $new;
    }

    /**
     * Chapter or entry in this course.
     *
     * @param int $oldcmid number of the activity in the backup
     * @param int $cmid the activity in this course
     * @param int $old number of the part in the backup
     * @return int 0 when it did not come along
     */
    private function part(int $oldcmid, int $cmid, int $old): int {
        if ($oldcmid === $cmid && !$this->get_mappingid('course_module', $oldcmid, 0)) {
            return $old;
        }
        // A chapter and an entry can have the same number, so the kind of activity decides.
        $item = ['book' => 'book_chapter', 'glossary' => 'glossary_entry'];
        $kind = $item[get_coursemodule_from_id('', $cmid)->modname ?? ''] ?? '';
        return $kind ? (int) $this->get_mappingid($kind, $old, 0) : 0;
    }

    /**
     * The tag of a topic. On another site, the tag with the same name.
     *
     * @param stdClass $topic the row
     * @return int 0 for none
     */
    private function tag(stdClass $topic): int {
        global $DB;
        if ($this->task->is_samesite() && $DB->record_exists('tag', ['id' => $topic->sourceid])) {
            return (int) $topic->sourceid;
        }
        $collection = core_tag_area::get_collection('core_question', 'question');
        return (int) (core_tag_tag::get_by_name($collection, core_text::strtolower($topic->name))->id ?? 0);
    }

    /**
     * The question category of a topic.
     *
     * @param stdClass $topic the row
     * @return int 0 for none
     */
    private function category(stdClass $topic): int {
        global $DB;
        $new = (int) $this->get_mappingid('question_category', $topic->sourceid, 0);
        if (!$new && $this->task->is_samesite() && $DB->record_exists('question_categories', ['id' => $topic->sourceid])) {
            // Questions of a shared question bank do not travel with the quiz.
            $new = (int) $topic->sourceid;
        }
        return $new;
    }

    /**
     * Whether the quiz goes back into the course it comes from.
     *
     * @return bool
     */
    private function is_same_course(): bool {
        return $this->task->is_samesite()
            && (int) $this->task->get_info()->original_course_id === (int) $this->task->get_courseid();
    }

    /**
     * Whether the person who restores may set up this rule here.
     *
     * @return bool
     */
    private function is_allowed(): bool {
        if ($this->allowed === null) {
            $context = context_module::instance($this->task->get_moduleid());
            $this->allowed = has_capability(access::MANAGE, $context, $this->task->get_userid());
            if (!$this->allowed) {
                $this->log('quizaccess_revise: settings left out, no permission to set up the rule', backup::LOG_WARNING);
            }
        }
        return $this->allowed;
    }

    /**
     * The new quiz.
     *
     * @return int
     */
    private function quizid(): int {
        return (int) $this->task->get_activityid();
    }

    /**
     * Elements with their full names.
     *
     * @param string[] $paths short name => path below the element of this plugin
     * @return restore_path_element[]
     */
    private function elements(array $paths): array {
        $elements = [];
        foreach ($paths as $name => $path) {
            $elements[] = new restore_path_element("quizaccess_revise_$name", $this->get_pathfor($path));
        }
        return $elements;
    }
}
