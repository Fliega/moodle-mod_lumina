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

namespace mod_lumina\local;

/**
 * Tests of pictures: texts, limits, pairs, approval and deletion.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_lumina\local\items
 * @covers \mod_lumina\local\gallery
 */
final class items_test extends \advanced_testcase {
    /** @var \stdClass Course */
    private \stdClass $course;
    /** @var \stdClass Learner */
    private \stdClass $student;
    /** @var \stdClass Teacher */
    private \stdClass $teacher;
    /** @var \mod_lumina_generator Generator */
    private \mod_lumina_generator $generator;

    /**
     * A course with two people.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
    }

    /**
     * Creates a gallery and opens it as the learner.
     *
     * @param array $settings
     * @return gallery
     */
    private function gallery(array $settings = []): gallery {
        $record = $this->generator->create_instance($settings + ['course' => $this->course->id]);
        return gallery::from_id((int) $record->id, (int) $this->student->id);
    }

    /**
     * Adds a picture of the learner.
     *
     * @param gallery $gallery
     * @param array $more
     * @return \stdClass
     */
    private function item(gallery $gallery, array $more = []): \stdClass {
        return $this->generator->create_item($more + ['luminaid' => $gallery->id, 'userid' => $this->student->id]);
    }

    /**
     * Texts are cut and freed from control characters. Signs of HTML stay: they are escaped on output.
     */
    public function test_clean(): void {
        $clean = items::clean([
            'title' => "  A & <b>B</b>\n\x07 ",
            'caption' => "One\r\nTwo" . str_repeat('x', 3000),
            'alttext' => "\xC3\x28 broken",
            'tags' => 'Sea, SEA,  New  York , <script>, C++, ' . str_repeat('l', 60) . ', a,b,c,d,e',
        ]);
        $this->assertSame('A & <b>B</b>', $clean['title']);
        $this->assertStringStartsWith("One\nTwoxxx", $clean['caption']);
        $this->assertSame(items::MAX_TEXT, \core_text::strlen($clean['caption']));
        $this->assertStringContainsString('broken', $clean['alttext']);
        $tags = items::unpack_tags($clean['tags']);
        $this->assertSame(['sea', 'new york', 'script', 'c++', str_repeat('l', items::MAX_TAG), 'a', 'b', 'c'], $tags);
        $this->assertSame('', items::pack_tags(' , ,'));
        $this->assertSame([], items::unpack_tags(null));
    }

    /**
     * The limit of the gallery holds for learners, not for teachers.
     */
    public function test_limit(): void {
        $gallery = $this->gallery(['maxitems' => 1]);
        $this->assertSame(1, items::places_left($gallery));
        $this->item($gallery);
        $this->assertSame(0, items::places_left($gallery));
        $teacher = gallery::from_id($gallery->id, (int) $this->teacher->id);
        $this->assertSame(items::HARD_LIMIT, items::places_left($teacher));
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_full', 'mod_lumina'));
        $this->item($gallery);
    }

    /**
     * A changed picture waits for approval again. Saving without a change does not count.
     */
    public function test_approval(): void {
        global $DB;
        $gallery = $this->gallery(['requireapproval' => 1]);
        $item = $this->item($gallery, ['title' => 'One', 'tags' => 'a, b']);
        $this->assertEquals(items::PENDING, $item->status);
        $teacher = gallery::from_id($gallery->id, (int) $this->teacher->id);
        $sink = $this->redirectEvents();
        items::moderate($teacher, $item, items::APPROVED);
        $this->assertInstanceOf(\mod_lumina\event\item_moderated::class, $sink->get_events()[0]);
        $item = $DB->get_record('lumina_items', ['id' => $item->id]);
        $same = items::update($gallery, $item, ['title' => 'One', 'tags' => 'a, b'], 0);
        $this->assertEquals(items::APPROVED, $same->status);
        $changed = items::update($gallery, $same, ['title' => 'Two', 'tags' => 'a, b'], 0);
        $this->assertEquals(items::PENDING, $changed->status);
        $rejected = items::moderate($teacher, $changed, items::REJECTED, ' Too dark ');
        $this->assertSame('Too dark', $rejected->moderationnote);
        $this->expectException(\coding_exception::class);
        items::moderate($teacher, $changed, items::PENDING);
    }

    /**
     * Only own pictures of the same gallery can be paired, and not in chains.
     */
    public function test_pairs(): void {
        $gallery = $this->gallery();
        $one = $this->item($gallery);
        $two = $this->item($gallery);
        $three = $this->item($gallery);
        $foreign = $this->generator->create_item(['luminaid' => $gallery->id, 'userid' => $this->teacher->id]);
        $elsewhere = $this->item($this->gallery());
        $this->assertTrue(items::may_pair($gallery, $two, (int) $one->id));
        foreach ([$two, $foreign, $elsewhere] as $wrong) {
            $this->assertFalse(items::may_pair($gallery, $two, (int) $wrong->id));
        }
        $two = items::update($gallery, $two, ['title' => 'Two'], (int) $one->id);
        $this->assertEquals($one->id, $two->compareitemid);
        $this->assertFalse(items::may_pair($gallery, $one, (int) $three->id));
        $this->assertFalse(items::may_pair($gallery, $three, (int) $one->id));
        $this->assertFalse(items::may_pair($gallery, $three, (int) $two->id));
    }

    /**
     * Deleting a picture removes everything that belongs to it, and only that.
     */
    public function test_delete(): void {
        global $DB;
        $gallery = $this->gallery();
        $before = $this->item($gallery);
        $after = $this->item($gallery, ['compareitemid' => $before->id]);
        $this->generator->create_hotspot(['itemid' => $before->id, 'userid' => $this->teacher->id, 'message' => 'x']);
        $this->generator->create_reaction(['itemid' => $before->id, 'userid' => $this->teacher->id]);
        items::delete($gallery, $before);
        $this->assertNull($DB->get_field('lumina_items', 'compareitemid', ['id' => $after->id]));
        $this->assertEquals(1, $DB->count_records('lumina_items'));
        $this->assertEquals(0, $DB->count_records('lumina_hotspots'));
        $this->assertEquals(0, $DB->count_records('lumina_reactions'));
        $fs = get_file_storage();
        foreach (media::AREAS as $area) {
            $this->assertTrue($fs->is_area_empty($gallery->context()->id, 'mod_lumina', $area, $before->id));
            $this->assertFalse($fs->is_area_empty($gallery->context()->id, 'mod_lumina', $area, $after->id));
        }
    }

    /**
     * Guests and people without a right cannot take part.
     */
    public function test_take_part(): void {
        global $CFG;
        $gallery = $this->gallery();
        $this->assertTrue($gallery->can_take_part('upload'));
        $this->assertFalse(gallery::from_id($gallery->id, (int) $CFG->siteguest)->can_take_part('upload'));
        assign_capability('mod/lumina:upload', CAP_PROHIBIT, $this->role('student'), $gallery->context()->id);
        $this->assertFalse($gallery->can_take_part('upload'));
        $item = $this->generator->create_item(['luminaid' => $gallery->id, 'userid' => $this->student->id]);
        $this->assertFalse($gallery->access()->can_edit($item));
    }

    /**
     * Id of a role.
     *
     * @param string $name
     * @return int
     */
    private function role(string $name): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => $name], MUST_EXIST);
    }
}
