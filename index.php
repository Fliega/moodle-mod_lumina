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
 * List of the galleries of a course.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$course = get_course($id);
$PAGE->set_url('/mod/lumina/index.php', ['id' => $id]);

// Moodle 5.0 and later have one overview page for all activities.
if (class_exists(\core_courseformat\activityoverviewbase::class)) {
    \core_courseformat\activityoverviewbase::redirect_to_overview_page($id, 'lumina');
}

require_course_login($course);
$PAGE->set_pagelayout('incourse');
$context = \core\context\course::instance($course->id);
\mod_lumina\event\course_module_instance_list_viewed::create(['context' => $context])->trigger();

$title = get_string('modulenameplural', 'mod_lumina');
$PAGE->set_title($course->shortname . ': ' . $title);
$PAGE->set_heading($course->fullname);
echo $OUTPUT->header();
echo $OUTPUT->heading($title);

$table = new \core_table\output\html_table();
$table->head = [get_string('name'), get_string('description')];
foreach (get_fast_modinfo($course)->get_instances_of('lumina') as $cm) {
    if ($cm->uservisible) {
        $settings = $DB->get_record('lumina', ['id' => $cm->instance], '*', MUST_EXIST);
        $link = \core\output\html_writer::link($cm->url, $cm->get_formatted_name());
        $table->data[] = [$link, format_module_intro('lumina', $settings, $cm->id)];
    }
}
if ($table->data) {
    echo \core\output\html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('nogalleries', 'mod_lumina'), \core\output\notification::NOTIFY_INFO);
}
echo $OUTPUT->footer();
