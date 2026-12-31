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
 * The page of a gallery.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/completionlib.php');

use mod_lumina\local\feed;
use mod_lumina\local\gallery;

$id = required_param('id', PARAM_INT);
$filter = optional_param('filter', feed::ALL, PARAM_ALPHA);
$itemid = optional_param('item', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'lumina');
$PAGE->set_url('/mod/lumina/view.php', ['id' => $id]);
require_login($course, true, $cm);
$gallery = gallery::from_cmid($id);
require_capability('mod/lumina:view', $gallery->context());

$event = \mod_lumina\event\course_module_viewed::create(['context' => $gallery->context(), 'objectid' => $gallery->id]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('lumina', $gallery->settings);
$event->trigger();
(new completion_info($course))->set_module_viewed($cm);

$PAGE->set_title($course->shortname . ': ' . format_string($gallery->settings->name));
$PAGE->set_heading($course->fullname);
$PAGE->add_body_class('limitedwidth');

$page = new \mod_lumina\output\gallery_page($gallery, $filter, $itemid);
$output = $PAGE->get_renderer('mod_lumina');
echo $output->header();
echo $output->render($page);
echo $output->footer();
