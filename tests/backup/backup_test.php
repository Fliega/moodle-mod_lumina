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

namespace mod_lumina\backup;

use mod_lumina\local\embed_decode_rule;
use mod_lumina\local\media;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/phpunit/classes/restore_date_testcase.php');

/**
 * Tests of backup, restore and duplicate.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \backup_lumina_activity_structure_step
 * @covers \restore_lumina_activity_structure_step
 * @covers \restore_lumina_activity_task
 * @covers \mod_lumina\local\embed_decode_rule
 */
final class backup_test extends \restore_date_testcase {
    /**
     * A course comes back with pictures, pairs, notes, answers and reviews.
     */
    public function test_course(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $gallery] = $this->create_course_and_module('lumina', ['mode' => 'blind', 'blinduntil' => 100, 'grade' => 10]);
        $ann = $this->getDataGenerator()->create_and_enrol($course);
        $ben = $this->getDataGenerator()->create_and_enrol($course);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
        $before = $generator->create_item(['luminaid' => $gallery->id, 'userid' => $ann->id, 'title' => 'Before']);
        $after = $generator->create_item([
            'luminaid' => $gallery->id,
            'userid' => $ann->id,
            'title' => 'After <b>',
            'tags' => 'a, b',
            'exif' => ['camera' => 'C'],
            'compareitemid' => $before->id,
        ]);
        $pin = $generator->create_hotspot(['itemid' => $after->id, 'userid' => $ben->id, 'message' => 'Pin', 'x' => 12.5]);
        $generator->create_hotspot(['itemid' => $after->id, 'userid' => $ann->id, 'message' => 'Re', 'parentid' => $pin->id]);
        $generator->create_reaction(['itemid' => $after->id, 'userid' => $ben->id, 'score' => 5]);
        $generator->create_reaction(['itemid' => $after->id, 'userid' => $ben->id]);
        $copy = $this->backup_and_restore($course);
        $new = $DB->get_record('lumina', ['course' => $copy], '*', MUST_EXIST);
        $this->assertEquals(100 + $this->get_course_offset($course->id, $copy), $new->blinduntil);
        $items = $DB->get_records_menu('lumina_items', ['luminaid' => $new->id], 'id', 'title, id');
        $item = $DB->get_record('lumina_items', ['id' => $items['After <b>']]);
        $this->assertEquals($items['Before'], $item->compareitemid);
        $this->assertSame([',a,b,', '{"camera":"C"}'], [$item->tags, $item->exifjson]);
        $notes = $DB->get_records('lumina_hotspots', ['itemid' => $item->id], 'id');
        [$first, $second] = array_values($notes);
        $this->assertSame(['Pin', 'Re', 12.5], [$first->message, $second->message, (float) $first->xpercent]);
        $this->assertEquals($first->id, $second->parentid);
        $this->assertEquals(2, $DB->count_records('lumina_reactions', ['itemid' => $item->id]));
        $context = \core\context\module::instance(get_coursemodule_from_instance('lumina', $new->id)->id);
        foreach (media::AREAS as $area) {
            $this->assertFalse(get_file_storage()->is_area_empty($context->id, 'mod_lumina', $area, $item->id));
        }
    }

    /**
     * Difference between the start dates of two courses.
     *
     * @param int $old
     * @param int $new
     * @return int
     */
    private function get_course_offset(int $old, int $new): int {
        return (int) get_course($new)->startdate - (int) get_course($old)->startdate;
    }

    /**
     * A duplicate of the activity keeps the settings but takes no pictures along.
     */
    public function test_duplicate(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
        $gallery = $generator->create_instance(['course' => $course->id, 'mode' => 'critique', 'maxitems' => 7]);
        $generator->create_item(['luminaid' => $gallery->id, 'userid' => $user->id]);
        if (method_exists(\core_courseformat\local\cmactions::class, 'duplicate')) {
            $cm = \core_courseformat\formatactions::cm($course)->duplicate($gallery->cmid);
        } else {
            $cm = duplicate_module($course, get_fast_modinfo($course)->get_cm($gallery->cmid));
        }
        $copy = $DB->get_record('lumina', ['id' => $cm->instance]);
        $this->assertSame(['critique', 7], [$copy->mode, (int) $copy->maxitems]);
        $this->assertEquals(0, $DB->count_records('lumina_items', ['luminaid' => $copy->id]));
    }

    /**
     * Codes in texts point to the copies afterwards. Numbers from elsewhere stay.
     */
    public function test_codes(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $gallery] = $this->create_course_and_module('lumina');
        $folder = $this->getDataGenerator()->create_module('folder', ['course' => $course->id]);
        $text = '<p>[lumina activity="' . $gallery->cmid . '" sort="likes"] [lumina layout=&quot;coverflow&quot; folder=&quot;'
            . $folder->cmid . '&quot;] [lumina activity=987654] activity="' . $gallery->cmid . '"</p>';
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'content' => $text]);
        $copy = $this->backup_and_restore($course);
        $modinfo = get_fast_modinfo($copy);
        $newgallery = current($modinfo->get_instances_of('lumina'))->id;
        $newfolder = current($modinfo->get_instances_of('folder'))->id;
        $this->assertNotEquals($gallery->cmid, $newgallery);
        $this->assertSame(
            '<p>[lumina activity="' . $newgallery . '" sort="likes"] [lumina layout=&quot;coverflow&quot; folder=&quot;'
                . $newfolder . '&quot;] [lumina activity=987654] activity="' . $gallery->cmid . '"</p>',
            $DB->get_field('page', 'content', ['course' => $copy])
        );
    }

    /**
     * Only codes are marked.
     */
    public function test_encode(): void {
        $this->assertSame('activity="5"', embed_decode_rule::encode('activity="5"'));
        $this->assertSame("[lumina\u{A0}x", embed_decode_rule::encode("[lumina\u{A0}x"));
        $this->assertSame(
            "[lumina folder=\u{201D}$@LUMINAEMBED*18@$\u{201D}]",
            embed_decode_rule::encode("[lumina folder=\u{201D}18\u{201D}]")
        );
    }
}
