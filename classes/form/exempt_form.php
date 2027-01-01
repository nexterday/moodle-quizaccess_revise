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

use quizaccess_revise\local\access;
use quizaccess_revise\local\exemption;
use quizaccess_revise\local\gate;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Lets a person or a group through, with a reason.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class exempt_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $people = [0 => get_string('choosedots')] + $this->people();
        $groups = $this->groups();

        $mform->addElement('autocomplete', 'userid', get_string('exempt_person', 'quizaccess_revise'), $people);
        $mform->setType('userid', PARAM_INT);
        if ($groups) {
            $choices = [0 => get_string('choosedots')] + $groups;
            $mform->addElement('select', 'groupid', get_string('exempt_group', 'quizaccess_revise'), $choices);
            $mform->setType('groupid', PARAM_INT);
        }
        $mform->addElement('select', 'kind', get_string('exempt_kind', 'quizaccess_revise'), [
            exemption::ONCE => get_string('exempt_once', 'quizaccess_revise'),
            exemption::SHORT => get_string('exempt_short_choice', 'quizaccess_revise'),
            exemption::FREE => get_string('exempt_free', 'quizaccess_revise'),
        ]);
        $numbers = range(1, max(1, $this->_customdata['maxstops'] - 1));
        $mform->addElement('select', 'stops', get_string('exempt_stops', 'quizaccess_revise'), array_combine($numbers, $numbers));
        $mform->hideIf('stops', 'kind', 'neq', exemption::SHORT);
        $mform->addElement('text', 'reason', get_string('exempt_reason', 'quizaccess_revise'), ['size' => 50, 'maxlength' => 255]);
        $mform->setType('reason', PARAM_RAW_TRIMMED);
        $mform->addRule('reason', null, 'required', null, 'client');
        $mform->addRule('reason', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $cm = $this->_customdata['cm'];
        $userid = (int) ($data['userid'] ?? 0);
        $groupid = (int) ($data['groupid'] ?? 0);
        if ((bool) $userid === (bool) $groupid) {
            $errors['userid'] = get_string('error_who', 'quizaccess_revise');
        } else if ($userid ? !access::can_see_student($cm, $userid) : !access::can_see_group($cm, $groupid)) {
            $errors[$userid ? 'userid' : 'groupid'] = get_string('error_who', 'quizaccess_revise');
        } else if (($data['kind'] ?? '') === exemption::ONCE && $groupid) {
            $errors['kind'] = get_string('error_once_group', 'quizaccess_revise');
        } else if (($data['kind'] ?? '') === exemption::ONCE && !gate::last_attempt((int) $cm->instance, $userid)) {
            $errors['kind'] = get_string('error_once_attempt', 'quizaccess_revise');
        }
        if (trim((string) ($data['reason'] ?? '')) === '') {
            $errors['reason'] = get_string('required');
        }
        return $errors;
    }

    /**
     * Students to choose from.
     *
     * @return string[] id => name, HTML
     */
    private function people(): array {
        global $DB;
        $cm = $this->_customdata['cm'];
        [$sql, $params] = access::students_sql($cm, false);
        $fields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
        $users = $DB->get_records_select('user', "id IN ($sql)", $params, 'lastname, firstname, id', "id, $fields");
        $full = has_capability('moodle/site:viewfullnames', $cm->context);
        return array_map(fn($user) => s(fullname($user, $full)), $users);
    }

    /**
     * Groups to choose from.
     *
     * @return string[] id => name, HTML
     */
    private function groups(): array {
        $cm = $this->_customdata['cm'];
        return array_map(
            fn($group) => format_string($group->name, true, ['context' => $cm->context]),
            access::groups($cm),
        );
    }
}
