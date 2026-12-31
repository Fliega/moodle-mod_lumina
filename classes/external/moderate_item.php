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
use mod_lumina\local\feed;
use mod_lumina\local\items;

/**
 * Approves or rejects a picture.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class moderate_item extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'itemid' => new external_value(PARAM_INT, 'Id of the picture'),
            'approve' => new external_value(PARAM_BOOL, 'True to approve, false to reject'),
            'note' => new external_value(PARAM_RAW, 'Reason of a rejection, shown to the author', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Saves the decision.
     *
     * @param int $cmid
     * @param int $itemid
     * @param bool $approve
     * @param string $note
     * @return array
     */
    public static function execute(int $cmid, int $itemid, bool $approve, string $note = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'itemid', 'approve', 'note'));
        $gallery = self::open($params['cmid']);
        require_capability('mod/lumina:moderate', $gallery->context());
        $item = $gallery->access()->require_item($params['itemid']);
        items::moderate($gallery, $item, $params['approve'] ? items::APPROVED : items::REJECTED, $params['note']);
        return ['pending' => (new feed($gallery))->count(feed::PENDING)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'pending' => new external_value(PARAM_INT, 'Pictures that still wait'),
        ]);
    }
}
