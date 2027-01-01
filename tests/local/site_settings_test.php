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

namespace quizaccess_revise\local;

use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\form\quiz_fields;
use quizaccess_revise\tests\revise_testcase;

/**
 * Defaults of the site, fixed values, and the fields of the quiz form.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(site_settings::class)]
#[CoversClass(quiz_fields::class)]
#[CoversClass(settings::class)]
final class site_settings_test extends revise_testcase {
    public function test_preset_of_the_site(): void {
        set_config('preset', settings::SITE, 'quizaccess_revise');
        set_config('maxstops', 2, 'quizaccess_revise');
        set_config('threshold', 'nonsense', 'quizaccess_revise');
        [$enabled, $settings] = store::load(0);
        $this->assertFalse($enabled);
        $this->assertSame(settings::SITE, $settings->preset);
        $this->assertSame(2, $settings->maxstops);
        $this->assertSame(settings::FROM_PASS, $settings->threshold);
        $this->assertFalse($settings->is_changed());
    }

    public function test_fixed_value_holds_in_existing_quizzes(): void {
        $this->switch_on(settings::MASTERY, ['opensafter' => 0]);
        set_config('opensafter', 7, 'quizaccess_revise');
        set_config('opensafter_locked', 1, 'quizaccess_revise');
        $settings = store::load((int) $this->quiz->id)[1];
        $this->assertSame(7, $settings->opensafter);
        $this->assertSame(settings::PROOF_CHECK, $settings->proof);
        set_config('opensafter_locked', 0, 'quizaccess_revise');
        $this->assertSame(0, store::load((int) $this->quiz->id)[1]->opensafter);
    }

    public function test_fixed_preset_keeps_what_belongs_to_the_quiz(): void {
        $this->switch_on(settings::MASTERY, ['topicsource' => settings::TOPICS_TAG, 'intro' => 'Take your time.']);
        set_config('preset', settings::GENTLE, 'quizaccess_revise');
        set_config('preset_locked', 1, 'quizaccess_revise');
        $settings = store::load((int) $this->quiz->id)[1];
        $this->assertSame(settings::GENTLE, $settings->preset);
        $this->assertFalse($settings->gate);
        $this->assertSame(settings::TOPICS_TAG, $settings->topicsource);
        $this->assertSame('Take your time.', $settings->intro);
    }

    public function test_own_values_and_back_to_a_preset(): void {
        $old = settings::from_preset(settings::WORKFIRST)->with(['topicsource' => settings::TOPICS_TAG]);
        $data = (object) [
            'revise_preset' => quiz_fields::OWN,
            'revise_gate' => '1',
            'revise_maxstops' => '3',
            'revise_opensafter' => '5',
            'revise_proof' => 'check',
            'revise_intro' => 'Hello <b>all</b>',
        ];
        $own = quiz_fields::read($data, $old);
        $this->assertSame([3, 5, 'check', 'Hello <b>all</b>'], [$own->maxstops, $own->opensafter, $own->proof, $own->intro]);
        $this->assertTrue($own->is_changed());
        $this->assertSame(settings::TOPICS_TAG, $own->topicsource);
        $this->assertTrue($own->gate);

        $back = quiz_fields::read((object) ['revise_preset' => settings::WORKFIRST], $own);
        $this->assertFalse($back->is_changed());
        $this->assertSame(5, $back->maxstops);
        $this->assertSame(settings::TOPICS_TAG, $back->topicsource);
        $this->assertSame($own, quiz_fields::read(new \stdClass(), $own));
    }

    public function test_values_out_of_range_change_nothing(): void {
        $old = settings::from_preset(settings::WORKFIRST);
        $data = (object) ['revise_preset' => quiz_fields::OWN, 'revise_maxstops' => '50', 'revise_opensafter' => '-1'];
        $new = quiz_fields::read($data, $old);
        $this->assertSame([5, 3], [$new->maxstops, $new->opensafter]);
    }

    public function test_the_form_has_all_fields_and_locks_them(): void {
        global $CFG;
        require_once($CFG->libdir . '/formslib.php');
        $this->switch_on(settings::WORKFIRST, ['maxstops' => 4]);
        set_config('proof_locked', 1, 'quizaccess_revise');
        set_config('startafter_adv', 1, 'quizaccess_revise');
        $form = new \MoodleQuickForm('quiz', 'post', '#');
        $form->addElement('header', 'security', 'Extra restrictions');
        quiz_fields::add($form, (int) $this->quiz->id, true);
        $this->assertSame([quiz_fields::OWN], $form->getElementValue('revise_preset'));
        $this->assertEquals([4], $form->getElementValue('revise_maxstops'));
        $this->assertTrue($form->isElementFrozen('revise_proof'));
        $this->assertFalse($form->isElementFrozen('revise_gate'));

        $form = new \MoodleQuickForm('quiz', 'post', '#');
        quiz_fields::add($form, (int) $this->quiz->id, false);
        foreach (['enabled', 'preset', 'intro', ...site_settings::NAMES] as $name) {
            $this->assertTrue($form->isElementFrozen('revise_' . $name), $name);
        }
    }

    public function test_topic_counts_below_its_share(): void {
        $questions = [
            $this->question(1, answered_question::RIGHT, 0),
            $this->question(2, answered_question::WRONG, 1),
        ];
        $topic = new topic(1, 7, 'Motion', [], [new material(1, 1, 5, 0, 0, 'Page', 5, '', [])]);
        foreach ([50 => 0, 60 => 1] as $share => $expected) {
            $settings = settings::from_preset(settings::WORKFIRST)
                ->with(['threshold' => settings::FROM_TOPIC, 'topicshare' => $share]);
            $builder = new path_builder($settings, fn() => true);
            $this->assertCount($expected, $builder->stops([$topic], $questions, verdict::MARKS));
            $this->assertCount($expected, $builder->stops([$topic], $questions, verdict::CORRECTNESS));
        }
    }

    /**
     * A question of category 7.
     *
     * @param int $slot its number
     * @param string $outcome one of the constants of answered_question
     * @param float $lost marks that were lost
     * @return answered_question
     */
    private function question(int $slot, string $outcome, float $lost): answered_question {
        return new answered_question($slot, $slot, $slot, $slot, 7, $outcome, $lost, 1, []);
    }
}
