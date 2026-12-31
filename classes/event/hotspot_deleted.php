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
 * A note on a picture was deleted.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hotspot_deleted extends \core\event\base {
    /**
     * Basic data of the event.
     */
    protected function init() {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'lumina_hotspots';
    }

    /**
     * Makes the event.
     *
     * @param gallery $gallery
     * @param \stdClass $item Row of the table lumina_items
     * @param \stdClass $note Row of the table lumina_hotspots
     * @return self
     */
    public static function create_from_note(gallery $gallery, \stdClass $item, \stdClass $note): self {
        $event = self::create([
            'context' => $gallery->context(),
            'objectid' => $note->id,
            'relateduserid' => $note->userid,
            'other' => ['itemid' => (int) $item->id, 'reply' => $note->parentid !== null],
        ]);
        $event->add_record_snapshot('lumina_hotspots', $note);
        return $event;
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_hotspot_deleted', 'mod_lumina');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' deleted the note with id '$this->objectid' on the picture with id "
            . "'{$this->other['itemid']}' in the gallery with course module id '$this->contextinstanceid'.";
    }

    /**
     * Address of the picture.
     *
     * @return \core\url
     */
    public function get_url() {
        return new \core\url('/mod/lumina/view.php', ['id' => $this->contextinstanceid, 'item' => $this->other['itemid']]);
    }

    /**
     * Where the id points to after a restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'lumina_hotspots', 'restore' => 'lumina_hotspot'];
    }

    /**
     * Where the other ids point to after a restore.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['itemid' => ['db' => 'lumina_items', 'restore' => 'lumina_item']];
    }
}
