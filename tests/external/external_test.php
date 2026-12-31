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

namespace mod_lumina\external;

use core_external\external_api;
use mod_lumina\local\items;

/**
 * Tests of the web services: what they return and who may use them.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_lumina\external\base
 * @covers \mod_lumina\external\fetch_items
 * @covers \mod_lumina\external\toggle_reaction
 * @covers \mod_lumina\external\moderate_item
 * @covers \mod_lumina\external\delete_item
 * @covers \mod_lumina\external\get_hotspots
 * @covers \mod_lumina\external\manage_hotspot
 * @covers \mod_lumina\external\dismiss_suggestion
 */
final class external_test extends \advanced_testcase {
    /** @var \stdClass Gallery with reviews */
    private \stdClass $gallery;
    /** @var \stdClass[] People by name */
    private array $people = [];
    /** @var \stdClass Picture of Ann */
    private \stdClass $item;

    /**
     * A gallery with one picture.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        foreach (['teacher' => 'editingteacher', 'ann' => 'student', 'ben' => 'student'] as $name => $role) {
            $this->people[$name] = $this->getDataGenerator()->create_and_enrol($course, $role);
        }
        $this->people['stranger'] = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
        $this->gallery = $generator->create_instance(['course' => $course->id, 'mode' => 'critique', 'critiquequota' => 1]);
        $this->item = $generator->create_item([
            'luminaid' => $this->gallery->id,
            'userid' => $this->people['ann']->id,
            'title' => 'A & <b>B</b>',
            'exif' => ['camera' => 'Test <5>'],
            'suggestion' => '{"alt":"Boats","tags":["sea"]}',
        ]);
    }

    /**
     * Calls a service like the page does, with checked return values.
     *
     * @param string $person
     * @param string $service
     * @param mixed ...$arguments Without the course module id
     * @return array
     */
    private function call(string $person, string $service, ...$arguments): array {
        $this->setUser($this->people[$person]);
        $class = "\\mod_lumina\\external\\$service";
        $result = $class::execute((int) $this->gallery->cmid, ...$arguments);
        return external_api::clean_returnvalue($class::execute_returns(), $result);
    }

    /**
     * Expects a refusal.
     *
     * @param string $person
     * @param string $service
     * @param mixed ...$arguments
     */
    private function assert_refused(string $person, string $service, ...$arguments): void {
        try {
            $this->call($person, $service, ...$arguments);
        } catch (\moodle_exception $e) {
            $this->assertContains($e->errorcode, [
                'error_notallowed', 'error_noitem', 'nopermissions', 'requireloginerror', 'invalidparameter',
            ]);
            return;
        }
        $this->fail("$person could use $service.");
    }

    /**
     * Pictures with everything the page needs. The suggestion is for the author only.
     */
    public function test_fetch(): void {
        $page = $this->call('ann', 'fetch_items');
        $this->assertSame([1, false], [$page['total'], $page['hasmore']]);
        $this->assertSame('A & <b>B</b>', $page['items'][0]['title']);
        $this->assertSame('Test <5>', $page['items'][0]['exif'][0]['value']);
        $this->assertSame('Boats', $page['items'][0]['suggestion']['alt']);
        $this->assertNotSame('', $page['items'][0]['thumb']);
        $single = $this->call('ben', 'fetch_items', 'all', '', '', 'newest', 0, 0, 24, (int) $this->item->id);
        $this->assertNull($single['items'][0]['suggestion']);
        $this->assertTrue($single['items'][0]['canreview']);
        $this->assertSame([], $this->call('ben', 'fetch_items', 'all', '', '', 'newest', 0, 0, 24, 999999)['items']);
        $this->assert_refused('stranger', 'fetch_items');
    }

    /**
     * Likes and reviews.
     */
    public function test_react(): void {
        $id = (int) $this->item->id;
        $this->assertSame([1, true], array_values(array_slice($this->call('ben', 'toggle_reaction', $id, 'like'), 0, 2)));
        $answer = $this->call('ben', 'toggle_reaction', $id, 'critique', 4, 'The light leads to the boat.');
        $this->assertSame(1, $answer['reviewsdone']);
        // The own picture cannot be reviewed.
        $this->assert_refused('ann', 'toggle_reaction', $id, 'critique', 5, 'The light leads to the boat.');
        $this->assert_refused('stranger', 'toggle_reaction', $id, 'like');
        $this->assert_refused('ben', 'toggle_reaction', $id, 'love');
        // Reviews are for the author and for teachers.
        $this->assertCount(1, $this->call('ann', 'get_hotspots', $id)['reviews']);
        $this->assertCount(1, $this->call('teacher', 'get_hotspots', $id)['reviews']);
        $this->assertCount(0, $this->call('ben', 'get_hotspots', $id)['reviews']);
    }

    /**
     * Notes.
     */
    public function test_notes(): void {
        $id = (int) $this->item->id;
        $pins = $this->call('ben', 'manage_hotspot', $id, 'add', 0, 10.5, 20.25, 'Look')['pins'];
        $this->assertSame([10.5, 20.25, 'Look'], [$pins[0]['x'], $pins[0]['y'], $pins[0]['text']]);
        $pins = $this->call('ann', 'manage_hotspot', $id, 'reply', $pins[0]['id'], 0, 0, 'Yes')['pins'];
        $this->assertSame('Yes', $pins[0]['replies'][0]['text']);
        $this->assert_refused('ann', 'manage_hotspot', $id, 'change', $pins[0]['id'], 0, 0, 'Hacked');
        $this->assert_refused('ann', 'manage_hotspot', $id, 'delete', $pins[0]['id']);
        $this->assert_refused('ann', 'manage_hotspot', $id, 'explode', $pins[0]['id']);
        $this->assertSame([], $this->call('ben', 'manage_hotspot', $id, 'delete', $pins[0]['id'])['pins']);
    }

    /**
     * Approval is for teachers. Learners cannot respond to a rejected picture.
     */
    public function test_moderate(): void {
        $id = (int) $this->item->id;
        $this->assert_refused('ben', 'moderate_item', $id, true);
        $this->assert_refused('ann', 'moderate_item', $id, true);
        $this->assertSame(0, $this->call('teacher', 'moderate_item', $id, false, 'Too dark')['pending']);
        $this->assert_refused('ben', 'toggle_reaction', $id, 'like');
        $this->assert_refused('ben', 'get_hotspots', $id);
        $item = $this->call('ann', 'fetch_items', 'mine')['items'][0];
        $this->assertSame([true, 'Too dark'], [$item['rejected'], $item['moderationnote']]);
    }

    /**
     * A teacher of one gallery cannot reach the pictures of another one through it.
     */
    public function test_foreign_gallery(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $author = $generator->create_and_enrol($course);
        $other = $generator->get_plugin_generator('mod_lumina')->create_instance(['course' => $course->id]);
        $item = $generator->get_plugin_generator('mod_lumina')->create_item(['luminaid' => $other->id, 'userid' => $author->id]);
        $calls = ['delete_item' => [], 'moderate_item' => [false], 'get_hotspots' => [], 'dismiss_suggestion' => []];
        foreach ($calls as $name => $more) {
            $this->assert_refused('teacher', $name, (int) $item->id, ...$more);
        }
        $this->assertEquals(items::APPROVED, $DB->get_field('lumina_items', 'status', ['id' => $item->id]));
    }

    /**
     * Authors delete their pictures and suggestions, others do not.
     */
    public function test_delete(): void {
        global $DB;
        $id = (int) $this->item->id;
        $this->assert_refused('ben', 'delete_item', $id);
        $this->assert_refused('ben', 'dismiss_suggestion', $id);
        $this->assert_refused('teacher', 'dismiss_suggestion', $id);
        $this->assertTrue($this->call('ann', 'dismiss_suggestion', $id)['done']);
        $this->assertNull($DB->get_field('lumina_items', 'suggestion', ['id' => $id]));
        $this->assertSame(20, $this->call('ann', 'delete_item', $id)['placesleft']);
        $this->assertFalse($DB->record_exists('lumina_items', ['id' => $id]));
    }
}
