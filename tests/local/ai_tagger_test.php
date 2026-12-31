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

use mod_lumina\hook\describe_picture;

/**
 * Tests of suggestions for descriptions and tags. No test asks a real AI service.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_lumina\local\ai_tagger
 * @covers \mod_lumina\hook\describe_picture
 * @covers \mod_lumina\task\suggest_metadata
 */
final class ai_tagger_test extends \advanced_testcase {
    /**
     * Answers of a model.
     *
     * @return array
     */
    public static function answers(): array {
        return [
            'clean' => ['{"alt":"A boat","tags":["Sea","Boat"]}', ['alt' => 'A boat', 'tags' => ['sea', 'boat']]],
            'with chatter' => ["Sure!\n\x60\x60\x60json\n{\"alt\":\"A boat\",\"tags\":[]}\n\x60\x60\x60", ['alt' => 'A boat']],
            'wrong types' => ['{"alt":["x"],"tags":"sea"}', []],
            'nested tags' => ['{"alt":"","tags":[["a"],{"b":1},"c"]}', ['tags' => ['c']]],
            'no JSON' => ['I cannot do that.', []],
            'cut off' => ['{"alt":"A boat","tags":["se', []],
            'known tag' => ['{"alt":"","tags":["old","new"]}', ['tags' => ['new']]],
        ];
    }

    /**
     * Whatever a model writes, only a description and tags come out.
     *
     * @dataProvider answers
     * @param string $answer
     * @param array $expected
     */
    public function test_read_answer(string $answer, array $expected): void {
        $this->assertSame($expected, ai_tagger::read_answer($answer, (object) ['alttext' => '', 'tags' => ',old,']));
    }

    /**
     * The words of the author are never replaced.
     */
    public function test_own_description(): void {
        $item = (object) ['alttext' => 'My words', 'tags' => ''];
        $this->assertArrayNotHasKey('alt', ai_tagger::read_answer('{"alt":"Other","tags":["a"]}', $item));
    }

    /**
     * The task runs only where it is allowed, and its result is stored for the author.
     */
    public function test_task(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $author = $this->getDataGenerator()->create_and_enrol($course);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
        $gallery = $generator->create_instance(['course' => $course->id, 'enableai' => 1]);
        $generator->create_item(['luminaid' => $gallery->id, 'userid' => $author->id]);
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(\mod_lumina\task\suggest_metadata::class));
        set_config('allowai', 1, 'mod_lumina');
        $item = $generator->create_item(['luminaid' => $gallery->id, 'userid' => $author->id, 'title' => 'Harbour']);
        $calls = 0;
        $this->redirectHook(describe_picture::class, function (describe_picture $hook) use (&$calls, $item): void {
            $calls++;
            $this->assertSame((int) $item->id, (int) $hook->item->id);
            $this->assertNotNull($hook->file);
            $hook->set_answer('A harbour', ['sea']);
            $hook->set_answer('Ignored');
        });
        $this->expectOutputRegex('/Suggestion stored/');
        $this->runAdhocTasks(\mod_lumina\task\suggest_metadata::class);
        $this->assertSame(1, $calls);
        $stored = json_decode($DB->get_field('lumina_items', 'suggestion', ['id' => $item->id]), true);
        $this->assertSame(['alt' => 'A harbour', 'tags' => ['sea']], $stored);
    }

    /**
     * A person who has left the course gets no suggestion, although the task was queued before.
     */
    public function test_task_without_access(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('allowai', 1, 'mod_lumina');
        $course = $this->getDataGenerator()->create_course();
        $author = $this->getDataGenerator()->create_and_enrol($course);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
        $gallery = $generator->create_instance(['course' => $course->id, 'enableai' => 1]);
        $generator->create_item(['luminaid' => $gallery->id, 'userid' => $author->id, 'title' => 'Harbour']);
        enrol_get_plugin('manual')->unenrol_user(
            $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST),
            $author->id
        );
        $this->redirectHook(describe_picture::class, fn() => $this->fail('Asked.'));
        $this->runAdhocTasks(\mod_lumina\task\suggest_metadata::class);
        $this->assertFalse($DB->record_exists_select('lumina_items', 'suggestion IS NOT NULL'));
    }
}
