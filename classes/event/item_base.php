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

namespace mod_lumina\event;

use mod_lumina\local\gallery;

/**
 * Common parts of the events about a picture.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class item_base extends \core\event\base {
    /**
     * Makes the event.
     *
     * @param gallery $gallery
     * @param \stdClass $item Row of the table lumina_items
     * @param int $relateduserid Person concerned, 0 for the author of the picture
     * @return static
     */
    public static function create_from_item(gallery $gallery, \stdClass $item, int $relateduserid = 0): static {
        $event = static::create([
            'context' => $gallery->context(),
            'objectid' => $item->id,
            'relateduserid' => $relateduserid ?: $item->userid,
            'other' => ['status' => (int) $item->status],
        ]);
        $event->add_record_snapshot('lumina_items', $item);
        return $event;
    }

    /**
     * Address of the gallery.
     *
     * @return \core\url
     */
    public function get_url() {
        return new \core\url('/mod/lumina/view.php', ['id' => $this->contextinstanceid, 'item' => $this->objectid]);
    }

    /**
     * Where the id points to after a restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'lumina_items', 'restore' => 'lumina_item'];
    }

    /**
     * The other values hold no ids.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
