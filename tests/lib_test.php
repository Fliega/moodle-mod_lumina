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

use mod_lumina\local\gallery;

/**
 * Tests of the functions that Moodle calls.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers ::lumina_supports
 * @covers ::lumina_add_instance
 * @covers ::lumina_update_instance
 * @covers ::lumina_delete_instance
 * @covers ::lumina_reset_userdata
 * @covers ::lumina_get_coursemodule_info
 * @covers ::lumina_scale_used_anywhere
 * @covers ::lumina_pluginfile
 */
final class lib_test extends \advanced_testcase {
    /**
     * Loads the library.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lumina/lib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        parent::setUpBeforeClass();
    }

    /**
     * A gallery with a picture, a note and a review.
     *
     * @param array $settings
     * @return array Gallery, author, reviewer and picture
     */
    private function filled(array $settings = []): array {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['startdate' => 1700000000, 'enablecompletion' => 1]);
        $author = $this->getDataGenerator()->create_and_enrol($course);
        $reviewer = $this->getDataGenerator()->create_and_enrol($course);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
        $settings += ['course' => $course->id, 'mode' => 'critique', 'grade' => 10, 'critiquequota' => 0];
        $gallery = $generator->create_instance($settings);
        $item = $generator->create_item(['luminaid' => $gallery->id, 'userid' => $author->id]);
        $generator->create_hotspot(['itemid' => $item->id, 'userid' => $reviewer->id, 'message' => 'x']);
        $generator->create_reaction(['itemid' => $item->id, 'userid' => $reviewer->id, 'score' => 4]);
        return [$gallery, $author, $reviewer, $item];
    }

    /**
     * Number of rows in all tables with content of people.
     *
     * @return int
     */
    private function rows(): int {
        global $DB;
        return $DB->count_records('lumina_items') + $DB->count_records('lumina_hotspots') + $DB->count_records('lumina_reactions');
    }

    /**
     * Deleting the activity leaves nothing behind.
     */
    public function test_delete(): void {
        global $DB;
        [$gallery] = $this->filled();
        $context = \core\context\module::instance($gallery->cmid);
        $this->assertSame(3, $this->rows());
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($gallery->course)->delete($gallery->cmid);
        } else {
            course_delete_module($gallery->cmid);
        }
        $this->assertSame(0, $this->rows());
        $this->assertEquals(0, $DB->count_records('lumina'));
        $this->assertEquals(0, $DB->count_records('files', ['contextid' => $context->id]));
        $this->assertFalse(lumina_delete_instance(999999));
    }

    /**
     * A course reset removes pictures and grades and moves the date of the names.
     */
    public function test_reset(): void {
        global $DB;
        [$gallery, $author] = $this->filled(['mode' => 'blind', 'blinduntil' => 1700000000]);
        $data = (object) ['courseid' => $gallery->course, 'reset_lumina' => 1, 'timeshift' => WEEKSECS];
        $status = lumina_reset_userdata($data);
        $this->assertFalse($status[0]['error']);
        $this->assertSame(0, $this->rows());
        $this->assertEquals(1700000000 + WEEKSECS, $DB->get_field('lumina', 'blinduntil', ['id' => $gallery->id]));
        $grades = grade_get_grades($gallery->course, 'mod', 'lumina', $gallery->id, $author->id);
        $this->assertNull($grades->items[0]->grades[$author->id]->grade);
        $this->assertSame([], lumina_reset_userdata((object) ['courseid' => $gallery->course]));
    }

    /**
     * A changed mode changes the grades too.
     */
    public function test_update(): void {
        global $DB;
        [$gallery, $author] = $this->filled();
        $points = fn() => grade_get_grades($gallery->course, 'mod', 'lumina', $gallery->id, $author->id)->items;
        $this->assertEquals(10, $points()[0]->grades[$author->id]->grade);
        $data = $DB->get_record('lumina', ['id' => $gallery->id]);
        $data->instance = $gallery->id;
        $data->coursemodule = $gallery->cmid;
        $data->gradingmethod = gallery::GRADING_PEER;
        lumina_update_instance(clone $data);
        $this->assertEquals(8, $points()[0]->grades[$author->id]->grade);
        $data->mode = gallery::MODE_STANDARD;
        lumina_update_instance(clone $data);
        $item = \grade_item::fetch(['itemmodule' => 'lumina', 'iteminstance' => $gallery->id]);
        $this->assertEquals(GRADE_TYPE_NONE, $item->gradetype);
    }

    /**
     * Files need more than the address: the picture has to be visible to the person.
     */
    public function test_pluginfile(): void {
        global $DB;
        [$gallery, $author, $reviewer, $item] = $this->filled();
        $context = \core\context\module::instance($gallery->cmid);
        $DB->set_field('lumina_items', 'status', \mod_lumina\local\items::PENDING, ['id' => $item->id]);
        $this->setUser($reviewer);
        [$course, $cm] = get_course_and_cm_from_cmid($gallery->cmid, 'lumina');
        $this->assertFalse(lumina_pluginfile($course, $cm, $context, 'image', [$item->id, 'picture.jpg'], false));
        $this->setUser($author);
        [$course, $cm] = get_course_and_cm_from_cmid($gallery->cmid, 'lumina');
        $this->assertFalse(lumina_pluginfile($course, $cm, $context, 'image', [$item->id, 'other.jpg'], false));
        $this->assertFalse(lumina_pluginfile($course, $cm, $context, 'backup', [$item->id, 'picture.jpg'], false));
        $this->assertFalse(lumina_pluginfile($course, $cm, $context, 'image', ['picture.jpg'], false));
    }

    /**
     * The number of a picture from another gallery opens nothing here, and a hidden gallery opens nothing at all.
     */
    public function test_pluginfile_elsewhere(): void {
        [$gallery, , $reviewer, $item] = $this->filled();
        [, , , $foreign] = $this->filled();
        $context = \core\context\module::instance($gallery->cmid);
        $this->setUser($reviewer);
        [$course, $cm] = get_course_and_cm_from_cmid($gallery->cmid, 'lumina');
        foreach (\mod_lumina\local\media::AREAS as $area) {
            $this->assertFalse(lumina_pluginfile($course, $cm, $context, $area, [$foreign->id, 'picture.jpg'], false));
        }
        set_coursemodule_visible($gallery->cmid, 0);
        [$course, $cm] = get_course_and_cm_from_cmid($gallery->cmid, 'lumina');
        $this->expectException(\moodle_exception::class);
        lumina_pluginfile($course, $cm, $context, 'image', [$item->id, 'picture.jpg'], false);
    }

    /**
     * Small facts about the activity.
     */
    public function test_facts(): void {
        [$gallery] = $this->filled(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionupload' => 1]);
        $this->assertTrue(lumina_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertNull(lumina_supports('unknown'));
        $this->assertFalse(lumina_scale_used_anywhere(1));
        $info = lumina_get_coursemodule_info(get_coursemodule_from_id('lumina', $gallery->cmid, 0, false, MUST_EXIST));
        $this->assertSame(1, $info->customdata['customcompletionrules']['completionupload']);
    }
}
