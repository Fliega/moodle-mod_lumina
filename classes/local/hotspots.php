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

use mod_lumina\event\hotspot_created;
use mod_lumina\event\hotspot_deleted;

/**
 * Notes pinned to a point of a picture, and the answers to them.
 *
 * A pin stores its place in percent of the picture, so it stays right at every size. An answer has no place of its own:
 * it belongs to a pin through parentid. Answers to answers are attached to the same pin.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hotspots {
    /** @var int Longest text */
    public const MAX_TEXT = 1500;
    /** @var int Most notes and answers of one person on one picture */
    public const MAX_PER_PERSON = 40;

    /**
     * Notes of a picture for the person of a gallery, with their answers.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     * @return array
     */
    public static function list(gallery $gallery, \stdClass $item): array {
        global $DB;
        [$where, $params] = $gallery->access()->hotspots_sql();
        $sql = "SELECT h.* FROM {lumina_hotspots} h WHERE h.itemid = :itemid AND $where ORDER BY h.timecreated, h.id";
        $rows = $DB->get_records_sql($sql, $params + ['itemid' => $item->id]);
        $people = new people($gallery, array_column($rows, 'userid'));
        $pins = [];
        foreach ($rows as $row) {
            $note = self::export($gallery, $item, $row, $people);
            if ($row->parentid === null) {
                $pins[(int) $row->id] = $note + ['number' => count($pins) + 1, 'replies' => []];
            } else if (isset($pins[(int) $row->parentid])) {
                // An answer to a note that this person does not see is left out with it.
                $pins[(int) $row->parentid]['replies'][] = $note;
            }
        }
        return array_values($pins);
    }

    /**
     * One note for the page.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     * @param \stdClass $row
     * @param people $people
     * @return array
     */
    private static function export(gallery $gallery, \stdClass $item, \stdClass $row, people $people): array {
        $isauthor = (int) $row->userid === (int) $item->userid;
        return [
            'id' => (int) $row->id,
            'x' => (float) $row->xpercent,
            'y' => (float) $row->ypercent,
            'text' => (string) $row->message,
            'time' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'instructor' => (bool) $row->isinstructorpin,
            'byauthor' => $isauthor,
            'author' => $people->export(
                (int) $row->userid,
                $isauthor ? (int) $item->blindcode : 0,
                (bool) $row->isinstructorpin
            ),
            'canedit' => self::can_change($gallery, $row),
            'candelete' => self::can_change($gallery, $row) || $gallery->access()->moderator,
        ];
    }

    /**
     * Whether the text of a note may be changed: by its writer, as long as they may write notes at all.
     *
     * @param gallery $gallery
     * @param \stdClass $row
     * @return bool
     */
    private static function can_change(gallery $gallery, \stdClass $row): bool {
        return (int) $row->userid === $gallery->userid && $gallery->can_take_part('critique');
    }

    /**
     * Pins a note to a picture, or answers one.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     * @param float $x Percent from the left
     * @param float $y Percent from the top
     * @param string $text
     * @param int $parentid Note that is answered, 0 for a new pin
     * @return int Id
     */
    public static function add(gallery $gallery, \stdClass $item, float $x, float $y, string $text, int $parentid = 0): int {
        global $DB;
        $text = self::clean($text);
        $own = $DB->count_records('lumina_hotspots', ['itemid' => $item->id, 'userid' => $gallery->userid]);
        if ($own >= self::MAX_PER_PERSON) {
            throw new \moodle_exception('error_toomanynotes', 'mod_lumina', '', self::MAX_PER_PERSON);
        }
        if ($parentid) {
            $parent = self::require_note($gallery, $item, $parentid);
            $parentid = (int) ($parent->parentid ?? $parent->id);
        }
        $row = (object) [
            'itemid' => $item->id,
            'userid' => $gallery->userid,
            'parentid' => $parentid ?: null,
            'xpercent' => $parentid ? 0 : round(min(100, max(0, $x)), 2),
            'ypercent' => $parentid ? 0 : round(min(100, max(0, $y)), 2),
            'message' => $text,
            'isinstructorpin' => (int) $gallery->access()->moderator,
            'timecreated' => gallery::now(),
            'timemodified' => gallery::now(),
        ];
        $row->id = $DB->insert_record('lumina_hotspots', $row);
        hotspot_created::create_from_note($gallery, $item, $row)->trigger();
        return (int) $row->id;
    }

    /**
     * Changes the text of a note.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     * @param int $id
     * @param string $text
     */
    public static function change(gallery $gallery, \stdClass $item, int $id, string $text): void {
        global $DB;
        $row = self::require_note($gallery, $item, $id);
        if (!self::can_change($gallery, $row)) {
            throw new \moodle_exception('error_notallowed', 'mod_lumina');
        }
        $DB->update_record('lumina_hotspots', (object) [
            'id' => $row->id,
            'message' => self::clean($text),
            'timemodified' => gallery::now(),
        ]);
    }

    /**
     * Deletes a note with its answers.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     * @param int $id
     */
    public static function delete(gallery $gallery, \stdClass $item, int $id): void {
        global $DB;
        $row = self::require_note($gallery, $item, $id);
        if (!self::can_change($gallery, $row) && !$gallery->access()->moderator) {
            throw new \moodle_exception('error_notallowed', 'mod_lumina');
        }
        $DB->delete_records_select('lumina_hotspots', 'id = :id OR parentid = :parent', ['id' => $id, 'parent' => $id]);
        hotspot_deleted::create_from_note($gallery, $item, $row)->trigger();
    }

    /**
     * Reads a note of this picture that the person sees.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     * @param int $id
     * @return \stdClass
     */
    private static function require_note(gallery $gallery, \stdClass $item, int $id): \stdClass {
        global $DB;
        [$where, $params] = $gallery->access()->hotspots_sql();
        $params += ['id' => $id, 'itemid' => $item->id];
        $sql = "SELECT h.* FROM {lumina_hotspots} h WHERE h.id = :id AND h.itemid = :itemid AND $where";
        $row = $DB->get_record_sql($sql, $params);
        return $row ?: throw new \moodle_exception('error_nonote', 'mod_lumina');
    }

    /**
     * Checks a text.
     *
     * @param string $text
     * @return string
     */
    private static function clean(string $text): string {
        $text = trim(str_replace("\r\n", "\n", fix_utf8($text)));
        if ($text === '') {
            throw new \moodle_exception('error_empty', 'mod_lumina');
        }
        return \core_text::substr($text, 0, self::MAX_TEXT);
    }
}
