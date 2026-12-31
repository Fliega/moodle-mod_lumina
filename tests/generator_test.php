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

namespace mod_lumina;

/**
 * Tests of the test data.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_lumina_generator
 */
final class generator_test extends \advanced_testcase {
    /**
     * A gallery with a picture, a note and reactions.
     */
    public function test_create(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $author = $this->getDataGenerator()->create_and_enrol($course);
        $other = $this->getDataGenerator()->create_and_enrol($course);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
        $gallery = $generator->create_instance(['course' => $course->id, 'mode' => 'critique']);
        $item = $generator->create_item(['luminaid' => $gallery->id, 'userid' => $author->id, 'title' => 'One']);
        $note = $generator->create_hotspot(['itemid' => $item->id, 'userid' => $other->id, 'message' => 'Hello']);
        $generator->create_reaction(['itemid' => $item->id, 'userid' => $other->id]);
        $generator->create_reaction(['itemid' => $item->id, 'userid' => $other->id, 'score' => 4]);
        $this->assertSame('One', $item->title);
        $this->assertSame('Hello', $note->message);
        $this->assertEquals(2, $DB->count_records('lumina_reactions', ['itemid' => $item->id]));
    }
}
