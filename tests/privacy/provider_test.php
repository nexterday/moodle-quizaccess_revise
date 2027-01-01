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

namespace quizaccess_revise\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\local\exemption;
use quizaccess_revise\local\exemptions;
use quizaccess_revise\local\paths;
use quizaccess_revise\local\settings;
use quizaccess_revise\tests\revise_testcase;

/**
 * What is stored about people, its export and its deletion.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_test extends revise_testcase {
    /** @var \context the quiz */
    private \context $context;
    /** @var \stdClass a student without an attempt */
    private \stdClass $jon;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->add_question($this->motion);
        $this->add_material($this->motion, $this->add_page('Sled on ice'), ['name' => 'Sled on ice']);
        $this->switch_on();
        $this->context = \context_module::instance($this->quiz->cmid);
        $this->jon = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->attempt([1 => 'False']);
        paths::done(array_values($this->decide()->path->stops)[0], 'I forgot friction.', 2000);
        $this->setUser($this->teacher);
        (new exemptions((int) $this->quiz->id, (int) $this->course->id))
            ->add(new exemption(0, (int) $this->jon->id, 0, exemption::FREE, 0, 0, 'Was ill'));
        $this->setAdminUser();
    }

    /**
     * What is exported for somebody.
     *
     * @param \stdClass $user the person
     * @return \stdClass
     */
    private function export(\stdClass $user): \stdClass {
        writer::reset();
        provider::export_user_data(new approved_contextlist($user, 'quizaccess_revise', [$this->context->id]));
        return (object) (array) writer::with_context($this->context)->get_data([get_string('pluginname', 'quizaccess_revise')]);
    }

    public function test_every_column_is_declared_or_known_to_be_technical(): void {
        global $CFG;
        $declared = [];
        foreach (provider::get_metadata(new collection('quizaccess_revise'))->get_collection() as $item) {
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'quizaccess_revise'));
            foreach ((array) $item->get_privacy_fields() as $column => $text) {
                $this->assertTrue(get_string_manager()->string_exists($text, 'quizaccess_revise'), $text);
                $declared[] = $item->get_name() . '.' . $column;
            }
        }
        $missing = [];
        $xml = simplexml_load_file($CFG->dirroot . '/mod/quiz/accessrule/revise/db/install.xml');
        foreach ($xml->TABLES->TABLE as $table) {
            $name = (string) $table['NAME'];
            foreach (preg_match('/_(path|stop|exempt)$/', $name) ? $table->FIELDS->FIELD : [] as $field) {
                $missing[] = $name . '.' . $field['NAME'];
            }
        }
        // Numbers of rows, the order, what a path was made from, and a group, which is no single person.
        $technical = ['_path.id', '_path.quizid', '_path.basis', '_stop.id', '_stop.pathid', '_stop.sortorder'];
        $technical = [...$technical, '_exempt.id', '_exempt.quizid', '_exempt.groupid'];
        $technical = array_map(fn($column) => 'quizaccess_revise' . $column, $technical);
        $this->assertEqualsCanonicalizing($missing, [...$declared, ...$technical]);
    }

    public function test_everybody_is_found(): void {
        foreach ([$this->mara, $this->jon, $this->teacher] as $user) {
            $this->assertEquals([$this->context->id], provider::get_contexts_for_userid((int) $user->id)->get_contextids());
        }
        $list = new userlist($this->context, 'quizaccess_revise');
        provider::get_users_in_context($list);
        $expected = [$this->mara->id, $this->jon->id, $this->teacher->id];
        $this->assertEqualsCanonicalizing($expected, $list->get_userids());
    }

    public function test_export(): void {
        $mara = $this->export($this->mara);
        $this->assertSame('Motion', $mara->paths[0]['topics'][0]['topic']);
        $this->assertSame('I forgot friction.', $mara->paths[0]['topics'][0]['answer']);
        $this->assertSame('Was ill', $this->export($this->jon)->exemptions[0]['reason']);
        $teacher = $this->export($this->teacher);
        $this->assertSame('Was ill', $teacher->decisions[0]['reason']);
        $this->assertStringNotContainsString(fullname($this->jon), json_encode($teacher));
    }

    public function test_export_keeps_hidden_results(): void {
        global $DB;
        $this->attempt([1 => 'True']);
        $DB->set_field('quizaccess_revise_stop', 'better', 1);
        $this->assertArrayHasKey('right_in_next_attempt', $this->export($this->mara)->paths[0]['topics'][0]);
        // A share of a topic is worked out from marks, so it needs the right to know them.
        $this->switch_on(settings::WORKFIRST, ['threshold' => settings::FROM_TOPIC]);
        $this->set_review(['reviewmarks' => 0]);
        $this->assertArrayNotHasKey('right_in_next_attempt', $this->export($this->mara)->paths[0]['topics'][0]);
        $this->switch_on();
        $this->assertArrayHasKey('right_in_next_attempt', $this->export($this->mara)->paths[0]['topics'][0]);
        $this->set_review(['reviewcorrectness' => 0, 'reviewmarks' => 0]);
        $this->assertArrayNotHasKey('right_in_next_attempt', $this->export($this->mara)->paths[0]['topics'][0]);
    }

    public function test_deletion(): void {
        global $DB;
        provider::delete_data_for_user(new approved_contextlist($this->teacher, 'quizaccess_revise', [$this->context->id]));
        $this->assertEquals(0, $DB->get_field('quizaccess_revise_exempt', 'usermodified', []));
        provider::delete_data_for_users(new approved_userlist($this->context, 'quizaccess_revise', [$this->jon->id]));
        $this->assertSame(0, $DB->count_records('quizaccess_revise_exempt'));
        $this->assertSame(1, $DB->count_records('quizaccess_revise_path'));
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertSame(0, $DB->count_records('quizaccess_revise_path') + $DB->count_records('quizaccess_revise_stop'));
    }
}
