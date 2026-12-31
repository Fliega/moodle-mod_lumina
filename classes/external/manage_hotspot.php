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
use core_external\external_single_structure;
use core_external\external_value;
use mod_lumina\local\hotspots;

/**
 * Adds, changes or deletes a note, and returns the notes as they are afterwards.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manage_hotspot extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'itemid' => new external_value(PARAM_INT, 'Id of the picture'),
            'action' => new external_value(PARAM_ALPHA, 'add, reply, change or delete'),
            'id' => new external_value(PARAM_INT, 'Id of the note that is answered, changed or deleted', VALUE_DEFAULT, 0),
            'x' => new external_value(PARAM_FLOAT, 'Percent from the left', VALUE_DEFAULT, 0),
            'y' => new external_value(PARAM_FLOAT, 'Percent from the top', VALUE_DEFAULT, 0),
            'text' => new external_value(PARAM_RAW, 'Text of the note', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Saves the change.
     *
     * @param int $cmid
     * @param int $itemid
     * @param string $action
     * @param int $id
     * @param float $x
     * @param float $y
     * @param string $text
     * @return array
     */
    public static function execute(
        int $cmid,
        int $itemid,
        string $action,
        int $id = 0,
        float $x = 0,
        float $y = 0,
        string $text = ''
    ): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('cmid', 'itemid', 'action', 'id', 'x', 'y', 'text')
        );
        $gallery = self::open($params['cmid']);
        $item = $gallery->access()->require_item($params['itemid']);
        if ($params['action'] !== 'delete') {
            self::demand($gallery->access()->can_respond($item));
        }
        match ($params['action']) {
            'add' => hotspots::add($gallery, $item, $params['x'], $params['y'], $params['text']),
            'reply' => hotspots::add($gallery, $item, 0, 0, $params['text'], max(1, $params['id'])),
            'change' => hotspots::change($gallery, $item, $params['id'], $params['text']),
            'delete' => hotspots::delete($gallery, $item, $params['id']),
            default => throw new \invalid_parameter_exception('Unknown action.'),
        };
        return get_hotspots::read($gallery, $item);
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return get_hotspots::execute_returns();
    }
}
