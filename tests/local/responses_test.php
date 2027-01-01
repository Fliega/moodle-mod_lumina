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
 * Tests of notes, likes, reviews and what they mean for grades and completion.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_lumina\local\hotspots
 * @covers \mod_lumina\local\reactions
 * @covers \mod_lumina\local\progress
 * @covers \mod_lumina\completion\custom_completion
 */
final class responses_test extends \advanced_testcase {
    /** @var \stdClass Course */
    private \stdClass $course;
    /** @var \stdClass[] People by name */
    private array $people = [];
    /** @var \mod_lumina_generator Generator */
    private \mod_lumina_generator $generator;

    /**
     * A course with completion, a teacher and three learners.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        foreach (['teacher' => 'editingteacher', 'ann' => 'student', 'ben' => 'student', 'cem' => 'student'] as $name => $role) {
            $this->people[$name] = $this->getDataGenerator()->create_and_enrol($this->course, $role);
        }
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_lumina');
    }

    /**
     * Opens a gallery as a person.
     *
     * @param \stdClass $record
     * @param string $person
     * @return gallery
     */
    private function open(\stdClass $record, string $person): gallery {
        $this->setUser($this->people[$person]);
        return gallery::from_id((int) $record->id, (int) $this->people[$person]->id);
    }

    /**
     * Adds a picture.
     *
     * @param \stdClass $gallery
     * @param string $author
     * @return \stdClass
     */
    private function item(\stdClass $gallery, string $author): \stdClass {
        return $this->generator->create_item(['luminaid' => $gallery->id, 'userid' => $this->people[$author]->id]);
    }

    /**
     * Reviews a picture.
     *
     * @param \stdClass $item
     * @param string $reviewer
     * @param int $score
     */
    private function review(\stdClass $item, string $reviewer, int $score = 4): void {
        $this->generator->create_reaction(['itemid' => $item->id, 'userid' => $this->people[$reviewer]->id, 'score' => $score]);
    }

    /**
     * Notes with answers. Positions stay inside the picture, and answers to answers belong to the first note.
     */
    public function test_notes(): void {
        $record = $this->generator->create_instance(['course' => $this->course->id]);
        $item = $this->item($record, 'ann');
        $ben = $this->open($record, 'ben');
        $pin = hotspots::add($ben, $item, -5, 140.123, "  A & <b>B</b>\r\nTwo ");
        $answer = hotspots::add($this->open($record, 'ann'), $item, 0, 0, 'Thanks', $pin);
        hotspots::add($this->open($record, 'teacher'), $item, 0, 0, 'Look here', $answer);
        $notes = hotspots::list($this->open($record, 'ben'), $item);
        $this->assertCount(1, $notes);
        $this->assertSame([0.0, 100.0], [$notes[0]['x'], $notes[0]['y']]);
        $this->assertSame("A & <b>B</b>\nTwo", $notes[0]['text']);
        $this->assertSame(['Thanks', 'Look here'], array_column($notes[0]['replies'], 'text'));
        $this->assertTrue($notes[0]['replies'][0]['byauthor']);
        $this->assertTrue($notes[0]['replies'][1]['instructor']);
        $this->assertTrue($notes[0]['canedit']);
        $this->assertFalse($notes[0]['replies'][0]['candelete']);
        hotspots::change($this->open($record, 'ben'), $item, $pin, 'New');
        hotspots::delete($this->open($record, 'teacher'), $item, $pin);
        $this->assertSame([], hotspots::list($this->open($record, 'ben'), $item));
    }

    /**
     * Nobody changes the note of somebody else.
     */
    public function test_foreign_note(): void {
        $record = $this->generator->create_instance(['course' => $this->course->id]);
        $item = $this->item($record, 'ann');
        $pin = hotspots::add($this->open($record, 'ben'), $item, 1, 1, 'Mine');
        foreach (['change', 'delete'] as $action) {
            try {
                hotspots::$action(...array_merge([$this->open($record, 'cem'), $item, $pin], $action === 'change' ? ['x'] : []));
                $this->fail('Allowed.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_notallowed', $e->errorcode);
            }
        }
        // A note is only found together with its own picture.
        $other = $this->item($record, 'ann');
        $this->expectExceptionMessage(get_string('error_nonote', 'mod_lumina'));
        hotspots::delete($this->open($record, 'teacher'), $other, $pin);
    }

    /**
     * Notes of other groups stay hidden, notes of teachers do not.
     */
    public function test_notes_in_groups(): void {
        $record = $this->generator->create_instance(['course' => $this->course->id, 'groupmode' => SEPARATEGROUPS]);
        $item = $this->item($record, 'teacher');
        hotspots::add($this->open($record, 'ann'), $item, 1, 1, 'From Ann');
        hotspots::add($this->open($record, 'teacher'), $item, 1, 1, 'From the teacher');
        $notes = hotspots::list($this->open($record, 'ben'), $item);
        $this->assertSame(['From the teacher'], array_column($notes, 'text'));
        $this->assertSame(1, (new feed($this->open($record, 'ben')))->single((int) $item->id)['notes']);
    }

    /**
     * Likes can be taken back, and a review can be changed but not doubled.
     */
    public function test_reactions(): void {
        global $DB;
        $record = $this->generator->create_instance(['course' => $this->course->id, 'mode' => 'critique']);
        $item = $this->item($record, 'ann');
        $ben = $this->open($record, 'ben');
        $this->assertTrue(reactions::toggle_like($ben, $item));
        $this->assertFalse(reactions::toggle_like($ben, $item));
        $this->review($item, 'ben', 2);
        $this->review($item, 'ben', 5);
        $this->assertEquals(5, $DB->get_field('lumina_reactions', 'scorevalue', ['itemid' => $item->id]));
        $this->assertFalse($this->open($record, 'ann')->access()->can_review($item));
        $this->assertCount(1, reactions::reviews_of($this->open($record, 'ann'), (int) $item->id));
    }

    /**
     * Bad reviews.
     *
     * @return array
     */
    public static function bad_reviews(): array {
        return [
            'no stars' => [0, 'A long and helpful text about light.', 'error_score'],
            'six stars' => [6, 'A long and helpful text about light.', 'error_score'],
            'too short' => [3, 'Nice!', 'error_feedback'],
            'only dots' => [3, str_repeat('. ', 60), 'error_feedback'],
        ];
    }

    /**
     * Reviews need stars and a real text.
     *
     * @dataProvider bad_reviews
     * @param int $score
     * @param string $text
     * @param string $error
     */
    public function test_bad_review(int $score, string $text, string $error): void {
        $record = $this->generator->create_instance(['course' => $this->course->id, 'mode' => 'critique']);
        $item = $this->item($record, 'ann');
        try {
            reactions::save_critique($this->open($record, 'ben'), $item, $score, $text);
            $this->fail('Saved.');
        } catch (\moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
    }

    /**
     * Grade of a person in the gradebook.
     *
     * @param \stdClass $gallery
     * @param string $person
     * @return float|null
     */
    private function grade(\stdClass $gallery, string $person): ?float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $id = $this->people[$person]->id;
        $grade = grade_get_grades($this->course->id, 'mod', 'lumina', $gallery->id, $id)->items[0]->grades[$id]->grade;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * Taking part brings full points as soon as everything is done, and loses them when a review stops counting.
     */
    public function test_grade_participation(): void {
        $record = $this->generator->create_instance(
            ['course' => $this->course->id, 'mode' => 'critique', 'grade' => 10, 'critiquequota' => 2]
        );
        [$a, $b, $c] = [$this->item($record, 'ann'), $this->item($record, 'ben'), $this->item($record, 'cem')];
        $this->review($b, 'ann');
        $this->assertNull($this->grade($record, 'ann'));
        $this->review($c, 'ann');
        $this->assertSame(10.0, $this->grade($record, 'ann'));
        items::moderate($this->open($record, 'teacher'), $c, items::REJECTED);
        $this->assertNull($this->grade($record, 'ann'));
        items::moderate($this->open($record, 'teacher'), $c, items::APPROVED);
        $this->assertSame(10.0, $this->grade($record, 'ann'));
        items::delete($this->open($record, 'ann'), $a);
        $this->assertNull($this->grade($record, 'ann'));
    }

    /**
     * The mean of the stars becomes the grade.
     */
    public function test_grade_peer(): void {
        $record = $this->generator->create_instance([
            'course' => $this->course->id,
            'mode' => 'critique',
            'grade' => 100,
            'critiquequota' => 1,
            'gradingmethod' => gallery::GRADING_PEER,
        ]);
        [$a, $b] = [$this->item($record, 'ann'), $this->item($record, 'ben')];
        $this->review($a, 'ben', 4);
        $this->review($a, 'cem', 5);
        // The own review is still missing.
        $this->assertNull($this->grade($record, 'ann'));
        $this->review($b, 'ann', 3);
        $this->assertSame(90.0, $this->grade($record, 'ann'));
        $this->assertSame(60.0, $this->grade($record, 'ben'));
        $this->assertNull($this->grade($record, 'cem'));
    }

    /**
     * Scales.
     */
    public function test_grade_scale(): void {
        $scale = $this->getDataGenerator()->create_scale(['scale' => 'Poor,Fair,Good,Great']);
        $record = $this->generator->create_instance([
            'course' => $this->course->id,
            'mode' => 'critique',
            'grade' => -$scale->id,
            'critiquequota' => 0,
            'gradingmethod' => gallery::GRADING_PEER,
        ]);
        $this->review($this->item($record, 'ann'), 'ben', 4);
        $this->assertSame(3.0, $this->grade($record, 'ann'));
    }

    /**
     * Own rules for the completion of the activity.
     */
    public function test_completion(): void {
        $record = $this->generator->create_instance([
            'course' => $this->course->id,
            'mode' => 'critique',
            'critiquequota' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionupload' => 1,
            'completioncritique' => 1,
        ]);
        $completion = new \completion_info($this->course);
        $cm = get_coursemodule_from_instance('lumina', $record->id);
        $state = fn(): int => (int) $completion->get_data($cm, false, $this->people['ann']->id)->completionstate;
        $this->item($record, 'ann');
        $b = $this->item($record, 'ben');
        $this->assertSame(COMPLETION_INCOMPLETE, $state());
        $this->review($b, 'ann');
        $this->assertSame(COMPLETION_COMPLETE, $state());
        items::delete($this->open($record, 'ben'), $b);
        $this->assertSame(COMPLETION_INCOMPLETE, $state());
        $info = get_fast_modinfo($this->course)->get_cm($cm->id);
        $rules = (new \mod_lumina\completion\custom_completion($info, (int) $this->people['ann']->id));
        $this->assertCount(2, $rules->get_custom_rule_descriptions());
        $this->assertSame(['completionupload', 'completioncritique'], $rules->get_available_custom_rules());
    }

    /**
     * The answer of a teacher to a note of another group is neither shown nor counted, and cannot be answered.
     */
    public function test_answer_to_another_group(): void {
        $record = $this->generator->create_instance(['course' => $this->course->id, 'groupmode' => SEPARATEGROUPS]);
        $item = $this->item($record, 'teacher');
        $question = hotspots::add($this->open($record, 'ann'), $item, 20, 30, 'Why is the left side so dark?');
        $answer = hotspots::add($this->open($record, 'teacher'), $item, 0, 0, 'Ann, look at the window.', $question);
        $count = fn(string $person): int => (new feed($this->open($record, $person)))->single((int) $item->id)['notes'];
        $this->assertSame([2, 2, 0], array_map($count, ['ann', 'teacher', 'ben']));
        $this->assertSame([], hotspots::list($this->open($record, 'ben'), $item));
        $this->expectExceptionMessage(get_string('error_nonote', 'mod_lumina'));
        hotspots::add($this->open($record, 'ben'), $item, 0, 0, 'What did Ann ask?', $answer);
    }

    /**
     * An author who corrects a word sends the picture back to approval. The reviews written for it still count.
     */
    public function test_review_of_a_changed_picture(): void {
        $record = $this->generator->create_instance([
            'course' => $this->course->id, 'mode' => 'critique', 'grade' => 10, 'critiquequota' => 1, 'requireapproval' => 1,
        ]);
        foreach (['ann', 'ben'] as $name) {
            $items[$name] = items::moderate($this->open($record, 'teacher'), $this->item($record, $name), items::APPROVED);
        }
        $this->review($items['ben'], 'ann');
        $this->assertSame(10.0, $this->grade($record, 'ann'));
        $changed = items::update($this->open($record, 'ben'), $items['ben'], ['title' => 'Harbour at dusk'], 0);
        $this->assertEquals(items::PENDING, $changed->status);
        // Anything that Ann does next calculates the grade anew.
        lumina_update_grades($this->open($record, 'ann')->settings, $this->people['ann']->id);
        $this->assertSame(10.0, $this->grade($record, 'ann'));
        items::moderate($this->open($record, 'teacher'), $changed, items::REJECTED, 'Not your photo');
        $this->assertNull($this->grade($record, 'ann'));
    }

    /**
     * What people who have left wrote stays readable, without a name once the account is deleted.
     */
    public function test_notes_of_people_who_left(): void {
        global $DB;
        $record = $this->generator->create_instance(['course' => $this->course->id, 'mode' => 'critique']);
        $item = $this->item($record, 'ann');
        $pin = hotspots::add($this->open($record, 'ben'), $item, 5, 5, 'p<0.05 & more');
        hotspots::add($this->open($record, 'cem'), $item, 0, 0, 'I agree', $pin);
        $this->review($item, 'ben');
        delete_user($DB->get_record('user', ['id' => $this->people['ben']->id]));
        [$note] = hotspots::list($this->open($record, 'ann'), $item);
        $former = get_string('formerparticipant', 'mod_lumina');
        $this->assertSame(['p<0.05 & more', $former, ''], [$note['text'], $note['author']['name'], $note['author']['profile']]);
        $this->assertSame('I agree', $note['replies'][0]['text']);
        [$review] = \mod_lumina\local\reactions::reviews_of($this->open($record, 'ann'), (int) $item->id);
        $this->assertSame($former, $review['author']['name']);
    }
}
