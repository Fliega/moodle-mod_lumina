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
use mod_lumina\local\feed;

/**
 * Lists the pictures of a gallery, or reads a single one.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fetch_items extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'filter' => new external_value(PARAM_ALPHA, 'all, mine, toreview, pending or rejected', VALUE_DEFAULT, feed::ALL),
            'tag' => new external_value(PARAM_RAW, 'Only pictures with this tag', VALUE_DEFAULT, ''),
            'search' => new external_value(PARAM_RAW, 'Only pictures with this text', VALUE_DEFAULT, ''),
            'sort' => new external_value(PARAM_ALPHA, 'newest, oldest, likes or title', VALUE_DEFAULT, 'newest'),
            'groupid' => new external_value(PARAM_INT, 'Only authors of this group', VALUE_DEFAULT, 0),
            'offset' => new external_value(PARAM_INT, 'Pictures to skip', VALUE_DEFAULT, 0),
            'limit' => new external_value(PARAM_INT, 'Most pictures to return', VALUE_DEFAULT, feed::PAGE_SIZE),
            'itemid' => new external_value(PARAM_INT, 'Only this picture. The other filters are then ignored', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Reads the pictures.
     *
     * @param int $cmid
     * @param string $filter
     * @param string $tag
     * @param string $search
     * @param string $sort
     * @param int $groupid
     * @param int $offset
     * @param int $limit
     * @param int $itemid
     * @return array
     */
    public static function execute(
        int $cmid,
        string $filter = feed::ALL,
        string $tag = '',
        string $search = '',
        string $sort = 'newest',
        int $groupid = 0,
        int $offset = 0,
        int $limit = feed::PAGE_SIZE,
        int $itemid = 0
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), compact(
            'cmid',
            'filter',
            'tag',
            'search',
            'sort',
            'groupid',
            'offset',
            'limit',
            'itemid'
        ));
        $feed = new feed(self::open($params['cmid']));
        if ($params['itemid']) {
            $item = $feed->single($params['itemid']);
            return ['items' => $item ? [$item] : [], 'total' => $item ? 1 : 0, 'hasmore' => false];
        }
        return $feed->page($params);
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'items' => new external_multiple_structure(self::item()),
            'total' => new external_value(PARAM_INT, 'Number of pictures that match'),
            'hasmore' => new external_value(PARAM_BOOL, 'Whether more pictures follow'),
        ]);
    }
}
