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
 * Receives one picture from the upload panel and answers with JSON.
 *
 * Moodle's web services take no files, and the file picker would store the untouched photo, with its place, in the
 * draft area. Here the photo is cleaned while it is still a temporary file of PHP.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require(__DIR__ . '/../../config.php');

use mod_lumina\local\exif_parser;
use mod_lumina\local\feed;
use mod_lumina\local\gallery;
use mod_lumina\local\items;
use mod_lumina\local\media_processor;
use mod_lumina\output\gallery_page;

$id = required_param('id', PARAM_INT);
$title = optional_param('title', '', PARAM_RAW);
$caption = optional_param('caption', '', PARAM_RAW);
$alttext = optional_param('alttext', '', PARAM_RAW);
$tags = optional_param('tags', '', PARAM_RAW);
$exif = optional_param('exif', '', PARAM_RAW);
$before = optional_param('before', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'lumina');
$PAGE->set_url('/mod/lumina/upload.php', ['id' => $id]);
require_login($course, false, $cm, false, true);
require_sesskey();
$gallery = gallery::from_cmid($id);
require_capability('mod/lumina:view', $gallery->context());
require_capability('mod/lumina:upload', $gallery->context());
if (!$gallery->can_take_part('upload')) {
    throw new moodle_exception('error_notallowed', 'mod_lumina');
}
if (items::places_left($gallery) < 1) {
    throw new moodle_exception('error_full', 'mod_lumina');
}

$upload = $_FILES['picture'] ?? null;
if (!is_array($upload) || !is_string($upload['tmp_name'] ?? null)) {
    throw new moodle_exception('error_nofile', 'mod_lumina');
}
$limit = gallery_page::max_bytes($gallery);
if (in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $upload['size'] > $limit) {
    throw new moodle_exception('error_size', 'mod_lumina', '', display_size($limit));
}
if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
    throw new moodle_exception('error_nofile', 'mod_lumina');
}
\core\antivirus\manager::scan_file($upload['tmp_name'], clean_param($upload['name'], PARAM_FILE), true);

// The session stays open: an upload can complete the activity, and Moodle notes that in the session for the course index.
core_php_time_limit::raise(120);

$processor = new media_processor((bool) $gallery->settings->stripgps, (bool) $gallery->settings->keepsize);
$media = $processor->process($upload['tmp_name']);
if (!$media->exif && strlen($exif) < 2000) {
    // The browser has made the photo smaller, which removes the camera settings, and sends them separately.
    $media->exif = exif_parser::clean(json_decode($exif, true));
}
$item = items::add($gallery, $media, compact('title', 'caption', 'alttext', 'tags'));
if ($before) {
    $item = items::update($gallery, $item, (array) $item, $before);
}

echo json_encode([
    'item' => (new feed($gallery))->single((int) $item->id),
    'placesleft' => items::places_left($gallery),
], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
