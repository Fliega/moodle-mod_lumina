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

namespace mod_lumina\external;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_lumina\local\gallery;
use mod_lumina\local\hotspots;
use mod_lumina\local\reactions;

/**
 * Lists the notes on a picture, and its reviews for people who may read them.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_hotspots extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'itemid' => new external_value(PARAM_INT, 'Id of the picture'),
        ]);
    }

    /**
     * Reads the notes.
     *
     * @param int $cmid
     * @param int $itemid
     * @return array
     */
    public static function execute(int $cmid, int $itemid): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'itemid'));
        $gallery = self::open($params['cmid']);
        return self::read($gallery, $gallery->access()->require_item($params['itemid']));
    }

    /**
     * Notes and reviews of a picture.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     * @return array
     */
    public static function read(gallery $gallery, \stdClass $item): array {
        $access = $gallery->access();
        $insider = $gallery->has_reviews() && ($access->moderator || $access->is_own($item));
        return [
            'pins' => hotspots::list($gallery, $item),
            'reviews' => $insider ? reactions::reviews_of($gallery, (int) $item->id) : [],
        ];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $note = [
            'id' => new external_value(PARAM_INT, 'Id'),
            'x' => new external_value(PARAM_FLOAT, 'Percent from the left'),
            'y' => new external_value(PARAM_FLOAT, 'Percent from the top'),
            'text' => new external_value(PARAM_RAW, 'Plain text'),
            'time' => new external_value(PARAM_RAW, 'Date and time as text'),
            'instructor' => new external_value(PARAM_BOOL, 'Whether a teacher has written it'),
            'byauthor' => new external_value(PARAM_BOOL, 'Whether the author of the picture has written it'),
            'author' => self::person(),
            'canedit' => new external_value(PARAM_BOOL, 'Whether the current user may change it'),
            'candelete' => new external_value(PARAM_BOOL, 'Whether the current user may delete it'),
        ];
        return new external_single_structure([
            'pins' => new external_multiple_structure(new external_single_structure($note + [
                'number' => new external_value(PARAM_INT, 'Number shown on the pin'),
                'replies' => new external_multiple_structure(new external_single_structure($note)),
            ])),
            'reviews' => new external_multiple_structure(new external_single_structure([
                'score' => new external_value(PARAM_INT, 'Stars'),
                'feedback' => new external_value(PARAM_RAW, 'Plain text'),
                'time' => new external_value(PARAM_RAW, 'Date and time as text'),
                'author' => self::person(),
            ])),
        ]);
    }
}
