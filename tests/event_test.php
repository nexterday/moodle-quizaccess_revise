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

namespace quizaccess_revise;

use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_revise\hook\material_wanted;
use quizaccess_revise\local\exemption;
use quizaccess_revise\local\exemptions;
use quizaccess_revise\local\settings;
use quizaccess_revise\local\teacher_page;
use quizaccess_revise\output\map_view;
use quizaccess_revise\tests\revise_testcase;

/**
 * Events, and the hook for other plugins.
 *
 * @package    quizaccess_revise
 * @category   test
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(event\path_done::class)]
#[CoversClass(event\exemption_added::class)]
#[CoversClass(event\exemption_removed::class)]
#[CoversClass(material_wanted::class)]
#[CoversClass(map_view::class)]
final class event_test extends revise_testcase {
    /**
     * Events of this plugin.
     *
     * @param \Closure $action what is done
     * @return \core\event\base[]
     */
    private function events(\Closure $action): array {
        $sink = $this->redirectEvents();
        $action();
        $events = array_filter($sink->get_events(), fn($event) => $event->component === 'quizaccess_revise');
        $sink->close();
        return array_values($events);
    }

    public function test_finished_path(): void {
        global $DB;
        $this->add_question($this->motion);
        $this->add_material($this->motion, $this->add_page('Sled on ice'));
        $this->switch_on(settings::WORKFIRST);
        $attempt = $this->attempt([1 => 'False']);
        $this->decide();
        $DB->set_field('quizaccess_revise_stop', 'timeopened', time() - HOURSECS);
        $page = $this->student_page();
        $events = $this->events(fn() => $page->finish($page->current(0), ''));
        $this->assertCount(1, $events);
        $this->assertInstanceOf(event\path_done::class, $events[0]);
        $this->assertEquals([$this->mara->id, $attempt->id], [$events[0]->userid, $events[0]->other['attemptid']]);
        $this->assertStringContainsString((string) $attempt->id, $events[0]->get_description());
    }

    public function test_exemptions(): void {
        $exemptions = new exemptions((int) $this->quiz->id, (int) $this->course->id);
        $mara = (int) $this->mara->id;
        $events = $this->events(fn() => $exemptions->add(new exemption(0, $mara, 0, exemption::FREE, 0, 0, 'Was ill')));
        $this->assertInstanceOf(event\exemption_added::class, $events[0]);
        $this->assertEquals($mara, $events[0]->relateduserid);
        $this->assertArrayNotHasKey('reason', $events[0]->other);
        $events = $this->events(fn() => $exemptions->delete(array_key_first($exemptions->all())));
        $this->assertInstanceOf(event\exemption_removed::class, $events[0]);
        $this->assertSame([], $this->events(fn() => $exemptions->delete(99999)));
    }

    public function test_every_event_is_ready_for_logs(): void {
        foreach (array_keys(\core_component::get_component_classes_in_namespace('quizaccess_revise', 'event')) as $class) {
            $this->assertNotEmpty($class::get_name());
            $this->assertSame(\core\event\base::NOT_MAPPED, $class::get_objectid_mapping()['restore']);
            foreach ($class::get_other_mapping() as $mapping) {
                $this->assertArrayHasKey('restore', $mapping);
            }
        }
    }

    public function test_other_plugins_offer_material(): void {
        global $OUTPUT, $PAGE;
        $this->add_question($this->motion);
        $this->switch_on();
        $page = $this->add_page('Sled on ice');
        $elsewhere = $this->getDataGenerator()->create_module('page', [
            'course' => $this->getDataGenerator()->create_course()->id,
        ])->cmid;
        $asked = [];
        $this->redirectHook(material_wanted::class, function (material_wanted $hook) use (&$asked, $page, $elsewhere): void {
            $asked[] = [$hook->topic, $hook->source, $hook->sourceid];
            $hook->offer((int) $elsewhere);
            $hook->offer($page);
            $hook->offer($page);
        });
        $this->setUser($this->teacher);
        $cm = get_fast_modinfo($this->course->id)->get_cm($this->quiz->cmid);
        $PAGE = new \moodle_page();
        $PAGE->set_cm($cm);
        $data = (new map_view(teacher_page::open($cm, 'topics', 'topics')))->export_for_template($OUTPUT);
        $this->assertSame(['Sled on ice'], array_column($data['topics'][0]['suggestions'], 'title'));
        $this->assertSame([['Motion', settings::TOPICS_CATEGORY, (int) $this->motion->id]], $asked);
    }
}
