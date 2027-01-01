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
 * Tests of what each person sees.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_lumina\local\feed
 * @covers \mod_lumina\local\access
 * @covers \mod_lumina\local\people
 * @covers \mod_lumina\local\urls
 */
final class feed_test extends \advanced_testcase {
    /** @var \stdClass Course */
    private \stdClass $course;
    /** @var \stdClass[] People by name */
    private array $people = [];

    /**
     * A course with a teacher and three learners.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $roles = ['teacher' => 'editingteacher', 'ann' => 'student', 'ben' => 'student', 'cem' => 'student'];
        foreach ($roles as $name => $role) {
            $user = ['firstname' => ucfirst($name), 'lastname' => 'Sample'];
            $this->people[$name] = $this->getDataGenerator()->create_and_enrol($this->course, $role, $user);
        }
    }

    /**
     * Creates a gallery.
     *
     * @param array $settings
     * @return \stdClass
     */
    private function gallery(array $settings = []): \stdClass {
        return $this->generator()->create_instance($settings + ['course' => $this->course->id]);
    }

    /**
     * The generator of the plugin.
     *
     * @return \mod_lumina_generator
     */
    private function generator(): \mod_lumina_generator {
        return $this->getDataGenerator()->get_plugin_generator('mod_lumina');
    }

    /**
     * Adds a picture.
     *
     * @param \stdClass $gallery
     * @param string $author
     * @param string $title
     * @param array $more
     * @return \stdClass
     */
    private function item(\stdClass $gallery, string $author, string $title, array $more = []): \stdClass {
        $record = ['luminaid' => $gallery->id, 'userid' => $this->people[$author]->id, 'title' => $title];
        return $this->generator()->create_item($more + $record);
    }

    /**
     * Titles that a person sees, sorted by name.
     *
     * @param \stdClass $gallery
     * @param string $person
     * @param array $options
     * @return string[]
     */
    private function titles(\stdClass $gallery, string $person, array $options = []): array {
        $titles = array_column($this->page($gallery, $person, $options)['items'], 'title');
        sort($titles);
        return $titles;
    }

    /**
     * The page of a person.
     *
     * @param \stdClass $gallery
     * @param string $person
     * @param array $options
     * @return array
     */
    private function page(\stdClass $gallery, string $person, array $options = []): array {
        $user = $this->people[$person];
        $this->setUser($user);
        return (new feed(gallery::from_id((int) $gallery->id, (int) $user->id)))->page($options);
    }

    /**
     * Waiting and rejected pictures are for their author and teachers.
     */
    public function test_status(): void {
        $gallery = $this->gallery(['requireapproval' => 1]);
        $this->item($gallery, 'ann', 'Waiting');
        $this->item($gallery, 'ann', 'Approved', ['status' => items::APPROVED]);
        $this->item($gallery, 'ben', 'Rejected', ['status' => items::REJECTED]);
        $this->item($gallery, 'teacher', 'From the teacher');
        $this->assertSame(['Approved', 'From the teacher'], $this->titles($gallery, 'cem'));
        $this->assertSame([], $this->titles($gallery, 'cem', ['filter' => feed::PENDING]));
        $this->assertSame([], $this->titles($gallery, 'cem', ['filter' => feed::REJECTED]));
        $this->assertSame(['Approved', 'Waiting'], $this->titles($gallery, 'ann', ['filter' => feed::MINE]));
        $this->assertSame(['Rejected'], $this->titles($gallery, 'ben', ['filter' => feed::MINE]));
        $this->assertSame(['Waiting'], $this->titles($gallery, 'teacher', ['filter' => feed::PENDING]));
        $this->assertSame(['Rejected'], $this->titles($gallery, 'teacher', ['filter' => feed::REJECTED]));
    }

    /**
     * With separate groups only pictures of the own group appear, and those of teachers.
     */
    public function test_separate_groups(): void {
        $gallery = $this->gallery(['groupmode' => SEPARATEGROUPS]);
        $first = $this->getDataGenerator()->create_group(['courseid' => $this->course->id])->id;
        $second = $this->getDataGenerator()->create_group(['courseid' => $this->course->id])->id;
        groups_add_member($first, $this->people['ann']);
        groups_add_member($second, $this->people['ben']);
        $a = $this->item($gallery, 'ann', 'A', ['tags' => 'secret']);
        $this->item($gallery, 'ben', 'B');
        $this->item($gallery, 'cem', 'C');
        $this->item($gallery, 'teacher', 'T');
        $this->assertSame(['A', 'T'], $this->titles($gallery, 'ann'));
        $this->assertSame(['B', 'T'], $this->titles($gallery, 'ben'));
        // Nobody else, although the person is in no group.
        $this->assertSame(['C', 'T'], $this->titles($gallery, 'cem'));
        $this->assertSame(['A', 'B', 'C', 'T'], $this->titles($gallery, 'teacher'));
        $this->assertSame(['A'], $this->titles($gallery, 'teacher', ['groupid' => $first]));
        // The page always chooses the group of a learner. Pictures of teachers and own ones stay in the list.
        $this->assertSame(['A', 'T'], $this->titles($gallery, 'ann', ['groupid' => $first]));
        $this->assertSame(['T'], $this->titles($gallery, 'teacher', ['groupid' => $first, 'filter' => feed::MINE]));
        // Asking for a foreign group brings nothing more.
        $this->assertNotContains('A', $this->titles($gallery, 'ben', ['groupid' => $first]));
        $ben = gallery::from_id((int) $gallery->id, (int) $this->people['ben']->id);
        $this->assertNull((new feed($ben))->single((int) $a->id));
        $this->assertSame([], (new feed($ben))->tags());
        $this->assertNull($ben->access()->find_item((int) $a->id));
    }

    /**
     * Blind exhibitions show no name, camera, order of arrival or group to learners, until the date.
     */
    public function test_blind(): void {
        $clock = $this->mock_clock_with_frozen(1800000000);
        $gallery = $this->gallery(['mode' => gallery::MODE_BLIND, 'blinduntil' => 1800000000 + HOURSECS]);
        $exif = ['camera' => 'Rare 3000'];
        $this->item($gallery, 'ann', 'First', ['blindcode' => 900, 'exif' => $exif]);
        $this->item($gallery, 'ben', 'Second', ['blindcode' => 100, 'exif' => $exif]);
        $items = $this->page($gallery, 'cem')['items'];
        $this->assertSame(['Second', 'First'], array_column($items, 'title'));
        $text = json_encode($items);
        foreach (['Ann', 'Ben', 'Sample', 'Rare', 'user\/view'] as $word) {
            $this->assertStringNotContainsString($word, $text);
        }
        $this->assertStringContainsString('900', $items[1]['author']['name']);
        $this->assertTrue($items[0]['author']['anonymous']);
        // Authors see their own name and camera, teachers see all names.
        $own = $this->page($gallery, 'ann', ['filter' => feed::MINE])['items'][0];
        $this->assertSame('Ann Sample', $own['author']['name']);
        $this->assertSame('Rare 3000', $own['exif'][0]['value']);
        $this->assertStringContainsString('Ben Sample', json_encode($this->page($gallery, 'teacher')['items']));
        $clock->bump(HOURSECS);
        $this->assertStringContainsString('Ann Sample', json_encode($this->page($gallery, 'cem')['items']));
    }

    /**
     * Pictures to review: others' pictures without an own review, those with the fewest reviews first.
     */
    public function test_to_review(): void {
        $gallery = $this->gallery(['mode' => gallery::MODE_CRITIQUE]);
        $this->item($gallery, 'ann', 'A');
        $b = $this->item($gallery, 'ben', 'B');
        $c = $this->item($gallery, 'cem', 'C');
        $this->generator()->create_reaction(['itemid' => $b->id, 'userid' => $this->people['cem']->id, 'score' => 3]);
        $items = $this->page($gallery, 'ann', ['filter' => feed::TO_REVIEW])['items'];
        $this->assertSame(['C', 'B'], array_column($items, 'title'));
        // The number of reviews of others stays hidden.
        $this->assertSame([0, 0], array_column($items, 'reviews'));
        $this->generator()->create_reaction(['itemid' => $c->id, 'userid' => $this->people['ann']->id, 'score' => 3]);
        $this->assertSame(['B'], $this->titles($gallery, 'ann', ['filter' => feed::TO_REVIEW]));
        $this->assertSame(1, $this->page($gallery, 'ben', ['filter' => feed::MINE])['items'][0]['reviews']);
    }

    /**
     * Search, tags, order and pages.
     */
    public function test_find(): void {
        $gallery = $this->gallery();
        $first = $this->item($gallery, 'ann', 'Harbour 100%', ['tags' => 'sea, evening', 'caption' => 'Boats & <b>ropes</b>']);
        $this->item($gallery, 'ben', 'Zebra', ['tags' => 'seaside']);
        $this->item($gallery, 'ben', 'Apple');
        $this->generator()->create_reaction(['itemid' => $first->id, 'userid' => $this->people['cem']->id]);
        $this->assertSame(['Harbour 100%'], $this->titles($gallery, 'cem', ['search' => '100%']));
        $this->assertSame(['Harbour 100%'], $this->titles($gallery, 'cem', ['search' => 'boats &']));
        $this->assertSame([], $this->titles($gallery, 'cem', ['search' => '%_%']));
        // A tag is matched as a whole, a search anywhere.
        $this->assertSame(['Harbour 100%'], $this->titles($gallery, 'cem', ['tag' => 'Sea']));
        $this->assertSame(['Harbour 100%', 'Zebra'], $this->titles($gallery, 'cem', ['search' => 'sea']));
        $order = fn(string $sort): array => array_column($this->page($gallery, 'cem', ['sort' => $sort])['items'], 'title');
        $this->assertSame(['Apple', 'Zebra', 'Harbour 100%'], $order('newest'));
        $this->assertSame(['Harbour 100%', 'Zebra', 'Apple'], $order('oldest'));
        $this->assertSame(['Harbour 100%', 'Apple', 'Zebra'], $order('likes'));
        $this->assertSame(['Apple', 'Harbour 100%', 'Zebra'], $order('title'));
        $page = $this->page($gallery, 'cem', ['limit' => 2, 'offset' => 2]);
        $this->assertCount(1, $page['items']);
        $this->assertSame([3, false], [$page['total'], $page['hasmore']]);
        $this->assertTrue($this->page($gallery, 'cem', ['limit' => 2])['hasmore']);
    }

    /**
     * The first picture of a pair is shown inside of the second one.
     */
    public function test_pair(): void {
        $gallery = $this->gallery();
        $before = $this->item($gallery, 'ann', 'Before');
        $this->item($gallery, 'ann', 'After', ['compareitemid' => $before->id]);
        $items = $this->page($gallery, 'cem')['items'];
        $this->assertSame(['After'], array_column($items, 'title'));
        $this->assertSame('Before', $items[0]['before']['title']);
        $this->assertSame(['After', 'Before'], $this->titles($gallery, 'ann', ['filter' => feed::MINE]));
    }

    /**
     * Deleted people lose their name but not their pictures.
     */
    public function test_deleted_person(): void {
        $gallery = $this->gallery();
        $this->item($gallery, 'ann', 'A');
        delete_user($this->people['ann']);
        $author = $this->page($gallery, 'cem')['items'][0]['author'];
        $this->assertSame(get_string('formerparticipant', 'mod_lumina'), $author['name']);
        $this->assertSame('', $author['profile']);
    }

    /**
     * The number of queries does not grow with the number of pictures.
     */
    public function test_queries(): void {
        global $DB;
        $gallery = $this->gallery();
        $this->item($gallery, 'ann', 'A');
        $this->page($gallery, 'cem');
        $start = $DB->perf_get_reads();
        $this->page($gallery, 'cem');
        $few = $DB->perf_get_reads() - $start;
        for ($i = 0; $i < 12; $i++) {
            $this->item($gallery, $i % 2 ? 'ann' : 'ben', "P$i");
        }
        $this->page($gallery, 'cem');
        $start = $DB->perf_get_reads();
        $this->assertCount(13, $this->page($gallery, 'cem')['items']);
        $this->assertLessThanOrEqual($few + 1, $DB->perf_get_reads() - $start);
    }

    /**
     * A group can only be chosen where the menu offers it. Else the list would tell who is in a hidden group.
     */
    public function test_chosen_group(): void {
        $generator = $this->getDataGenerator();
        $make = function (string $name, string $member, array $more = []) use ($generator): int {
            $group = $generator->create_group($more + ['courseid' => $this->course->id, 'name' => $name]);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $this->people[$member]->id]);
            return (int) $group->id;
        };
        $open = $make('Monday', 'ann');
        $hidden = $make('Extra time', 'ben', ['visibility' => GROUPS_VISIBILITY_NONE]);
        $mail = $make('Mailing list', 'ben', ['participation' => 0]);
        foreach ([NOGROUPS => ['Ann 1', 'Ben 1'], VISIBLEGROUPS => ['Ann 1']] as $mode => $expected) {
            $gallery = $this->gallery(['groupmode' => $mode]);
            $this->item($gallery, 'ann', 'Ann 1');
            $this->item($gallery, 'ben', 'Ben 1');
            $this->assertSame($expected, $this->titles($gallery, 'cem', ['groupid' => $open]), "Mode $mode");
            foreach ([$hidden, $mail, 999999] as $wrong) {
                $this->assertSame(['Ann 1', 'Ben 1'], $this->titles($gallery, 'cem', ['groupid' => $wrong]), "Mode $mode");
            }
        }
    }

    /**
     * Pictures of people who have left the course stay with their name, for everybody in an open gallery. With separate
     * groups they are seen by teachers only, since the person is in no group any more.
     */
    public function test_person_who_left(): void {
        $open = $this->gallery();
        $separate = $this->gallery(['groupmode' => SEPARATEGROUPS]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        foreach (['ann', 'ben'] as $name) {
            groups_add_member($group->id, $this->people[$name]->id);
        }
        $this->item($open, 'ann', 'Open');
        $this->item($separate, 'ann', 'Separate');
        $this->assertSame(['Separate'], $this->titles($separate, 'ben'));
        $enrol = enrol_get_plugin('manual');
        $instances = enrol_get_instances($this->course->id, true);
        $enrol->unenrol_user(reset($instances), $this->people['ann']->id);
        $this->assertSame('Ann Sample', $this->page($open, 'ben')['items'][0]['author']['name']);
        $this->assertSame([], $this->titles($separate, 'ben'));
        $this->assertSame(['Separate'], $this->titles($separate, 'teacher'));
    }
}
