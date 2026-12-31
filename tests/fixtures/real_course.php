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

/**
 * Creates a course of realistic size for trials: four galleries, a teacher, a tutor and learners.
 *
 * For test sites only. The pictures are drawn by the script. The test plan in docs/TEST_PLAN.md uses this course.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// Moodle 5.1 and later keep the plugin below "public". The configuration is always four folders up.
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/user/lib.php');

use mod_lumina\local\feed;
use mod_lumina\local\gallery;
use mod_lumina\local\hotspots;
use mod_lumina\local\items;
use mod_lumina\local\media_processor;
use mod_lumina\local\reactions;

[$options, $unknown] = cli_get_params(
    ['help' => false, 'learners' => 60, 'pictures' => 320, 'password' => ''],
    ['h' => 'help']
);
if ($unknown || $options['help'] || $options['password'] === '') {
    cli_writeln('Creates a course with four galleries, a teacher, a tutor and learners. For test sites only.

--learners=60      Number of learners, in six groups
--pictures=320     Number of pictures in the large gallery
--password=...     Password of all new accounts (required)');
    exit($options['help'] ? 0 : 1);
}

\core\session\manager::set_user(get_admin());
set_config('enablecompletion', 1);
$number = $DB->count_records_select('course', $DB->sql_like('shortname', '?'), ['LUMINA%']) + 1;
$generator = new testing_data_generator();

// The names contain what often breaks pages: signs of HTML, an apostrophe, other scripts.
$firstnames = ['Lena', 'Jonas', 'Amara', 'Mateo', 'Priya', 'Elif', 'Noah', 'Chloé', 'Kwame', '<b>Ann</b>', 'لينا', '小龍'];
$lastnames = ['Berg', 'Keller', 'Osei', 'Vargas', 'Nair', 'Demir', "O'Neil & Sons", 'Rossi', 'Mensah', 'Eriksen', 'Haddad'];

$course = create_course((object) [
    'fullname' => "Photography & visual work $number",
    'shortname' => "LUMINA$number",
    'category' => 1,
    'format' => core_component::get_plugin_directory('format', 'lumina') ? 'lumina' : 'topics',
    'numsections' => 6,
    'enablecompletion' => 1,
    'summary' => 'Learn to see, to compose and to talk about pictures.',
]);

// No welcome messages: the site may be able to send e-mails.
$DB->set_field('enrol', 'customint1', 0, ['courseid' => $course->id, 'enrol' => 'manual']);

$person = function (string $name, string $role) use ($course, $generator, $options, $firstnames, $lastnames): int {
    static $count = 0;
    $id = $generator->create_user([
        'username' => $name,
        'firstname' => $firstnames[$count % count($firstnames)],
        'lastname' => $lastnames[$count++ % count($lastnames)],
        'email' => "$name@example.com",
        'password' => $options['password'],
        'auth' => 'manual',
        'confirmed' => 1,
    ])->id;
    $generator->enrol_user($id, $course->id, $role);
    return (int) $id;
};
$prefix = "lumina$number";
$teacher = $person("{$prefix}teacher", 'editingteacher');
$tutor = $person("{$prefix}tutor", 'teacher');
$learners = [];
for ($i = 1; $i <= $options['learners']; $i++) {
    $learners[] = $person($prefix . 'learner' . $i, 'student');
}
foreach (range(1, 6) as $i) {
    $group = groups_create_group((object) ['courseid' => $course->id, 'name' => "Group $i & friends"]);
    foreach ($learners as $index => $learner) {
        if ($index % 6 === $i - 1) {
            groups_add_member($group, $learner);
        }
    }
    if ($i === 1) {
        groups_add_member($group, $tutor);
    }
}
cli_writeln('Accounts: ' . (count($learners) + 2));

$module = $DB->get_field('modules', 'id', ['name' => 'lumina'], MUST_EXIST);
$add = fn(int $section, array $settings): int => (int) add_moduleinfo((object) ($settings + [
    'modulename' => 'lumina',
    'module' => $module,
    'section' => $section,
    'visible' => 1,
    'visibleoncoursepage' => 1,
    'cmidnumber' => '',
    'groupmode' => NOGROUPS,
    'groupingid' => 0,
    'intro' => '',
    'introformat' => FORMAT_HTML,
    'mode' => gallery::MODE_STANDARD,
    'requireapproval' => 0,
    'maxitems' => 0,
    'stripgps' => 1,
    'keepsize' => 0,
    'enableai' => 0,
    'enableexif' => 1,
    'critiquequota' => 3,
    'gradingmethod' => gallery::GRADING_PARTICIPATION,
    'blinduntil' => 0,
    'grade' => 0,
    'completion' => COMPLETION_TRACKING_AUTOMATIC,
    'completionupload' => 1,
    'completioncritique' => 0,
]), $course)->coursemodule;
$reviews = ['grade' => 100, 'completioncritique' => 1];
$wall = $add(1, ['name' => 'Light and shadow']);
$critique = $add(2, ['name' => 'Peer reviews', 'mode' => gallery::MODE_CRITIQUE, 'requireapproval' => 1] + $reviews);
$blind = $add(3, [
    'name' => 'Blind exhibition',
    'mode' => gallery::MODE_BLIND,
    'gradingmethod' => gallery::GRADING_PEER,
    'blinduntil' => time() + 20 * DAYSECS,
] + $reviews);
$archive = $add(4, ['name' => 'Archive <2026>', 'groupmode' => SEPARATEGROUPS]);

// Gradients in several formats. The first one is as large as a photo of a phone.
$sizes = [[4000, 3000], [1200, 1600], [1600, 900], [900, 1600], [2400, 800], [640, 480]];
$processor = new media_processor(true, false);
$media = [];
foreach ($sizes as $index => [$width, $height]) {
    $canvas = imagecreatetruecolor($width, $height);
    for ($y = 0; $y < $height; $y++) {
        $part = $y / $height;
        $color = imagecolorallocate($canvas, 40 + $index * 30, (int) (90 + 120 * $part), (int) (220 - 160 * $part));
        imageline($canvas, 0, $y, $width, $y, $color);
    }
    imagefilledellipse($canvas, intdiv($width, 3), intdiv($height, 3), intdiv($height, 4), intdiv($height, 4), 0xFFF3C4);
    $path = make_request_directory() . "/$index.jpg";
    imagejpeg($canvas, $path, 88);
    $media[] = $path;
}
$camera = [
    'camera' => 'Example Camera & Co',
    'lens' => '35 mm',
    'aperture' => 'f/2.8',
    'shutter' => '1/250 s',
    'iso' => 'ISO 200',
];
$titles = [
    'Harbour',
    'n<30 frames',
    'A & B "test"',
    '<b>Bold</b> move',
    'x onfocus=alert(1) autofocus',
    '漢字 und Ölfarbe',
    str_repeat('long ', 30),
];
$upload = function (int $cmid, int $user, int $index) use ($media, $camera, $processor, $titles): stdClass {
    $picture = $processor->process($media[$index % count($media)]);
    $picture->exif = $camera;
    return items::add(gallery::from_cmid($cmid, $user), $picture, [
        'title' => $titles[$index % count($titles)] . ' ' . ($index + 1),
        'caption' => $index % 3 ? '' : 'Seen on a walk, p<0.05 & "quoted".',
        'alttext' => $index % 4 ? 'A pale circle on a colour gradient' : '',
        'tags' => 'set ' . ($index % 9) . ($index % 2 ? ', night' : ', day'),
    ]);
};
$words = 'The bright circle leads the eye to the upper third. A tighter crop would help the lower part.';

$shared = array_map(fn(int $i): stdClass => $upload($wall, $learners[$i % count($learners)], $i), range(0, 29));
foreach ($shared as $index => $item) {
    foreach (array_slice($learners, $index, 12) as $learner) {
        reactions::toggle_like(gallery::from_cmid($wall, $learner), $item);
    }
}
$own = gallery::from_cmid($wall, $teacher);
foreach (range(1, 12) as $i) {
    $pin = hotspots::add($own, $shared[0], $i * 7, 100 - $i * 7, "Note $i: look at <this> & that.");
    hotspots::add(gallery::from_cmid($wall, $learners[0]), $shared[0], 0, 0, 'Thank you.', $pin);
}

foreach ([$critique, $blind] as $cmid) {
    foreach ($learners as $index => $learner) {
        $item = $upload($cmid, $learner, $index);
        // Some pictures wait, one is rejected.
        if ($cmid === $critique && $index % 10 !== 9) {
            items::moderate(
                gallery::from_cmid($cmid, $teacher),
                $item,
                $index === 7 ? items::REJECTED : items::APPROVED,
                $index === 7 ? 'Please upload your own work & say where it was taken.' : ''
            );
        }
    }
    foreach (array_slice($learners, 0, intdiv(count($learners), 2)) as $index => $learner) {
        $gallery = gallery::from_cmid($cmid, $learner);
        foreach (array_slice((new feed($gallery))->page(['filter' => feed::TO_REVIEW])['items'], 0, 3) as $row) {
            $item = $gallery->access()->require_item((int) $row['id']);
            reactions::save_critique($gallery, $item, 1 + ($index + $item->id) % 5, $words);
        }
    }
}
for ($i = 0; $i < $options['pictures']; $i++) {
    $upload($archive, $learners[$i % count($learners)], $i);
}

cli_writeln('Pictures: ' . $DB->count_records_sql(
    'SELECT COUNT(1) FROM {lumina_items} i JOIN {lumina} l ON l.id = i.luminaid WHERE l.course = ?',
    [$course->id]
));
cli_writeln("Teacher: {$prefix}teacher, tutor in Group 1: {$prefix}tutor, learners: {$prefix}learner1 to {$prefix}learner"
    . count($learners));
cli_writeln("Course: $CFG->wwwroot/course/view.php?id=$course->id");
foreach (['Shared gallery' => $wall, 'Reviews' => $critique, 'Blind' => $blind, 'Large' => $archive] as $name => $cmid) {
    cli_writeln("$name: $CFG->wwwroot/mod/lumina/view.php?id=$cmid");
}
