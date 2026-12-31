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
use mod_lumina\local\progress;
use mod_lumina\local\reactions;

/**
 * Sets or removes a like, or saves a review.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class toggle_reaction extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'itemid' => new external_value(PARAM_INT, 'Id of the picture'),
            'type' => new external_value(PARAM_ALPHA, 'like or critique'),
            'score' => new external_value(PARAM_INT, 'Stars of a review, 1 to 5', VALUE_DEFAULT, 0),
            'feedback' => new external_value(PARAM_RAW, 'Text of a review', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Saves the reaction.
     *
     * @param int $cmid
     * @param int $itemid
     * @param string $type
     * @param int $score
     * @param string $feedback
     * @return array
     */
    public static function execute(int $cmid, int $itemid, string $type, int $score = 0, string $feedback = ''): array {
        global $DB;
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('cmid', 'itemid', 'type', 'score', 'feedback')
        );
        $gallery = self::open($params['cmid']);
        $access = $gallery->access();
        $item = $access->require_item($params['itemid']);
        if ($params['type'] === reactions::CRITIQUE) {
            self::demand($access->can_review($item));
            reactions::save_critique($gallery, $item, $params['score'], $params['feedback']);
        } else if ($params['type'] === reactions::LIKE) {
            self::demand($access->can_respond($item));
            reactions::toggle_like($gallery, $item);
        } else {
            throw new \invalid_parameter_exception('Unknown type of reaction.');
        }
        $key = ['itemid' => $item->id, 'reactiontype' => reactions::LIKE];
        $progress = new progress($gallery->settings, $gallery->userid);
        return [
            'likes' => $DB->count_records('lumina_reactions', $key),
            'liked' => $DB->record_exists('lumina_reactions', $key + ['userid' => $gallery->userid]),
            'reviewsdone' => $progress->reviews,
            'complete' => $progress->is_complete(),
        ];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'likes' => new external_value(PARAM_INT, 'Number of likes'),
            'liked' => new external_value(PARAM_BOOL, 'Whether the current user likes the picture'),
            'reviewsdone' => new external_value(PARAM_INT, 'Reviews the current user has written in this gallery'),
            'complete' => new external_value(PARAM_BOOL, 'Whether the current user has done everything'),
        ]);
    }
}
