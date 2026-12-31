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
use mod_lumina\local\items;

/**
 * Deletes a picture.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_item extends base {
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
     * Deletes the picture.
     *
     * @param int $cmid
     * @param int $itemid
     * @return array
     */
    public static function execute(int $cmid, int $itemid): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'itemid'));
        $gallery = self::open($params['cmid']);
        $item = $gallery->access()->require_item($params['itemid']);
        self::demand($gallery->access()->can_edit($item));
        items::delete($gallery, $item);
        return ['placesleft' => items::places_left($gallery)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'placesleft' => new external_value(PARAM_INT, 'Pictures the current user may still add'),
        ]);
    }
}
