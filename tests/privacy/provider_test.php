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

namespace mod_lumina\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Tests of the privacy functions.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_lumina\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass[] People by name */
    private array $people = [];
    /** @var \core\context\module Context of the gallery */
    private \core\context\module $context;

    /**
     * Ann has a picture, Ben a note, Cem a review and an answer, Dan nothing.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        foreach (['ann', 'ben', 'cem', 'dan'] as $name) {
            $this->people[$name] = $this->getDataGenerator()->create_and_enrol($course);
        }
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
        $gallery = $generator->create_instance(['course' => $course->id, 'mode' => 'critique']);
        $generator->create_instance(['course' => $course->id]);
        $this->context = \core\context\module::instance($gallery->cmid);
        $first = $generator->create_item(['luminaid' => $gallery->id, 'userid' => $this->people['ann']->id, 'title' => 'By Ann']);
        $pin = $generator->create_hotspot(['itemid' => $first->id, 'userid' => $this->people['ben']->id, 'message' => 'By Ben']);
        $generator->create_hotspot(
            ['itemid' => $first->id, 'userid' => $this->people['cem']->id, 'message' => 'By Cem', 'parentid' => $pin->id]
        );
        $generator->create_reaction(['itemid' => $first->id, 'userid' => $this->people['cem']->id, 'score' => 2]);
    }

    /**
     * Rows in the tables: pictures, notes and reactions.
     *
     * @return int[]
     */
    private function rows(): array {
        global $DB;
        return array_map(fn(string $table): int => $DB->count_records("lumina_$table"), ['items', 'hotspots', 'reactions']);
    }

    /**
     * Who has data where.
     */
    public function test_find(): void {
        foreach (['ann' => 1, 'ben' => 1, 'cem' => 1, 'dan' => 0] as $name => $count) {
            $contexts = provider::get_contexts_for_userid((int) $this->people[$name]->id)->get_contextids();
            $this->assertCount($count, $contexts, $name);
        }
        $list = new userlist($this->context, 'mod_lumina');
        provider::get_users_in_context($list);
        $this->assertCount(3, $list->get_userids());
    }

    /**
     * People get their own data and nothing of others.
     */
    public function test_export(): void {
        foreach (['ann' => ['By Ann'], 'ben' => ['By Ben'], 'cem' => ['By Cem', 'lines lead']] as $name => $words) {
            writer::reset();
            $this->export_context_data_for_user((int) $this->people[$name]->id, $this->context, 'mod_lumina');
            $writer = writer::with_context($this->context);
            $this->assertTrue($writer->has_any_data());
            $all = json_encode([
                $writer->get_data([get_string('privacy:notes', 'mod_lumina')]),
                $writer->get_data([get_string('privacy:reactions', 'mod_lumina')]),
                $writer->get_data([get_string('pictures', 'mod_lumina'), (string) $this->first_picture()]),
            ]);
            foreach ($words as $word) {
                $this->assertStringContainsString($word, $all);
            }
            if ($name === 'ann') {
                $this->assertStringNotContainsString('By Ben', $all);
                $this->assertCount(1, $writer->get_files([get_string('pictures', 'mod_lumina'), (string) $this->first_picture()]));
            }
        }
    }

    /**
     * Id of the only picture.
     *
     * @return int
     */
    private function first_picture(): int {
        global $DB;
        return (int) $DB->get_field('lumina_items', 'id', []);
    }

    /**
     * Data of one person.
     */
    public function test_delete_user(): void {
        $ben = $this->people['ben'];
        provider::delete_data_for_user(new approved_contextlist($ben, 'mod_lumina', [$this->context->id]));
        // The answer to the note goes with it.
        $this->assertSame([1, 0, 1], $this->rows());
        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_lumina', [(int) $this->people['ann']->id]));
        $this->assertSame([0, 0, 0], $this->rows());
    }

    /**
     * Data of everybody.
     */
    public function test_delete_all(): void {
        provider::delete_data_for_all_users_in_context(\core\context\system::instance());
        $this->assertSame([1, 2, 1], $this->rows());
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertSame([0, 0, 0], $this->rows());
    }
}
