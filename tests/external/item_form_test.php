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

use mod_lumina\form\item_form;
use mod_lumina\form\reject_form;

/**
 * Tests of the forms in a window.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_lumina\form\item_form
 * @covers \mod_lumina\form\reject_form
 */
final class item_form_test extends \advanced_testcase {
    /**
     * Sends a form like the page does.
     *
     * @param string $class
     * @param array $data
     * @return array
     */
    private function submit(string $class, array $data): array {
        return (new $class(null, null, 'post', '', [], true, $class::mock_ajax_submit($data), true))->process_dynamic_submission();
    }

    /**
     * Authors change their texts, and nobody else can open the form.
     */
    public function test_forms(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $author = $this->getDataGenerator()->create_and_enrol($course);
        $other = $this->getDataGenerator()->create_and_enrol($course);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
        $gallery = $generator->create_instance(['course' => $course->id]);
        $item = $generator->create_item(['luminaid' => $gallery->id, 'userid' => $author->id, 'title' => 'Old']);
        $ids = ['cmid' => $gallery->cmid, 'itemid' => $item->id];
        $this->setUser($author);
        $this->submit(item_form::class, $ids + ['title' => 'p<0.05 & more', 'caption' => 'C', 'alttext' => 'D', 'tags' => 'x, y']);
        $this->assertSame('p<0.05 & more', $DB->get_field('lumina_items', 'title', ['id' => $item->id]));
        $this->setUser($teacher);
        $this->submit(reject_form::class, $ids + ['note' => 'Say "why" & how']);
        $this->assertSame('Say "why" & how', $DB->get_field('lumina_items', 'moderationnote', ['id' => $item->id]));
        $this->setUser($other);
        $this->expectException(\moodle_exception::class);
        $form = new item_form(null, null, 'post', '', [], true, $ids, true);
        $form->process_dynamic_submission();
    }
}
