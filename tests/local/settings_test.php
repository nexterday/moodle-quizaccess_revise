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
use quizaccess_revise\tests\revise_testcase;

/**
 * Settings survive storing, and nothing out of range gets in.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(settings::class)]
final class settings_test extends revise_testcase {
    public function test_presets_differ_as_described(): void {
        $this->assertFalse(settings::from_preset('gentle')->gate);
        $work = settings::from_preset('workfirst');
        $this->assertTrue($work->gate);
        $this->assertSame(3, $work->opensafter);
        $mastery = settings::from_preset('mastery');
        $this->assertSame(settings::PROOF_CHECK, $mastery->proof);
        $this->assertSame(2, $mastery->tellstaff);
    }

    public function test_stored_settings_come_back(): void {
        $settings = settings::from_array(['preset' => 'mastery', 'maxstops' => '3', 'gate' => '0', 'opensafter' => 14]);
        $this->assertEquals($settings, settings::from_json($settings->to_json()));
        $this->assertSame(3, $settings->maxstops);
        $this->assertFalse($settings->gate);
    }

    public function test_values_nobody_checked_fall_back(): void {
        $settings = settings::from_array([
            'preset' => 'workfirst',
            'maxstops' => 500,
            'proof' => ['opened'],
            'threshold' => '<b>pass</b>',
            'opensafter' => -1,
            'startafter' => 'x',
            'gate' => null,
        ]);
        $this->assertEquals(settings::from_preset('workfirst'), $settings);
        $this->assertEquals(settings::from_preset('gentle'), settings::from_array(['preset' => ['mastery']]));
    }

    public function test_text_stays_as_typed(): void {
        $settings = settings::from_array(['preset' => settings::GENTLE, 'intro' => ' Keep v<c & p<0.05 in mind. ']);
        $this->assertSame('Keep v<c & p<0.05 in mind.', $settings->intro);
        $this->assertSame($settings->intro, settings::from_json($settings->to_json())->intro);
    }

    public function test_unreadable_text_locks_nobody_out(): void {
        foreach ([null, '', 'x', '[]', '"a"', '{"format":99,"preset":"mastery"}', '{"preset":"mastery"}'] as $text) {
            $this->assertFalse(settings::from_json($text)->gate, (string) $text);
        }
    }
}
