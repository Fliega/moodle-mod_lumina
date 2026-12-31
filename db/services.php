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
 * Web services for the pages of the plugin.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_lumina_fetch_items' => [
        'classname' => 'mod_lumina\external\fetch_items',
        'description' => 'Lists the pictures of a gallery that the user may see.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/lumina:view',
    ],
    'mod_lumina_toggle_reaction' => [
        'classname' => 'mod_lumina\external\toggle_reaction',
        'description' => 'Sets or removes a like, or saves a review of a picture.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/lumina:critique',
    ],
    'mod_lumina_moderate_item' => [
        'classname' => 'mod_lumina\external\moderate_item',
        'description' => 'Approves or rejects a picture.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/lumina:moderate',
    ],
    'mod_lumina_delete_item' => [
        'classname' => 'mod_lumina\external\delete_item',
        'description' => 'Deletes a picture with its notes and reviews.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_lumina_get_hotspots' => [
        'classname' => 'mod_lumina\external\get_hotspots',
        'description' => 'Lists the notes pinned to a picture.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/lumina:view',
    ],
    'mod_lumina_manage_hotspot' => [
        'classname' => 'mod_lumina\external\manage_hotspot',
        'description' => 'Adds, changes or deletes a note pinned to a picture.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/lumina:critique',
    ],
    'mod_lumina_dismiss_suggestion' => [
        'classname' => 'mod_lumina\external\dismiss_suggestion',
        'description' => 'Discards the suggested tags and image description of a picture.',
        'type' => 'write',
        'ajax' => true,
    ],
];
