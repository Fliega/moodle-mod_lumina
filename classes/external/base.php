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

use core_external\external_api;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_lumina\local\gallery;

/**
 * Common parts of the web services: opening the gallery, and the shape of a picture.
 *
 * Texts written by people are PARAM_RAW. PARAM_TEXT would cut "n<30" and everything after it. The pages escape them.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends external_api {
    /**
     * Opens a gallery for the current user and checks the access to the activity.
     *
     * @param int $cmid
     * @return gallery
     */
    protected static function open(int $cmid): gallery {
        self::validate_context(\core\context\module::instance($cmid));
        $gallery = gallery::from_cmid($cmid);
        require_capability('mod/lumina:view', $gallery->context());
        return $gallery;
    }

    /**
     * Stops if something is not allowed.
     *
     * @param bool $allowed
     */
    protected static function demand(bool $allowed): void {
        if (!$allowed) {
            throw new \moodle_exception('error_notallowed', 'mod_lumina');
        }
    }

    /**
     * Shape of a person.
     *
     * @return external_single_structure
     */
    protected static function person(): external_single_structure {
        return new external_single_structure([
            'name' => new external_value(PARAM_RAW, 'Name, plain text'),
            'picture' => new external_value(PARAM_URL, 'Address of the user picture, or empty'),
            'initials' => new external_value(PARAM_RAW, 'Initials, or empty'),
            'profile' => new external_value(PARAM_URL, 'Address of the profile, or empty'),
            'anonymous' => new external_value(PARAM_BOOL, 'Whether the name is hidden'),
            'own' => new external_value(PARAM_BOOL, 'Whether it is the current user'),
        ]);
    }

    /**
     * Fields for the files of a picture.
     *
     * @return external_value[]
     */
    private static function files(): array {
        return [
            'thumb' => new external_value(PARAM_URL, 'Small file'),
            'stage' => new external_value(PARAM_URL, 'Large file'),
            'full' => new external_value(PARAM_URL, 'File in full size'),
            'srcset' => new external_value(PARAM_RAW, 'All sizes for an image element'),
            'width' => new external_value(PARAM_INT, 'Pixels'),
            'height' => new external_value(PARAM_INT, 'Pixels'),
            'title' => new external_value(PARAM_RAW, 'Title, plain text'),
            'alt' => new external_value(PARAM_RAW, 'Description for people who cannot see the picture, plain text'),
        ];
    }

    /**
     * Shape of a picture.
     *
     * @return external_single_structure
     */
    protected static function item(): external_single_structure {
        $flags = [
            'needsalt' => 'Whether the author should add a description',
            'own' => 'Whether it is a picture of the current user',
            'pending' => 'Whether it waits for approval',
            'rejected' => 'Whether it was rejected',
            'liked' => 'Whether the current user likes it',
            'canedit' => 'Whether the current user may change it',
            'canmoderate' => 'Whether the current user may approve it',
            'canrespond' => 'Whether the current user may like it and pin notes',
            'canreview' => 'Whether the current user may review it',
            'canseereviews' => 'Whether the current user may read its reviews',
            'reviewed' => 'Whether the current user has reviewed it',
        ];
        $fields = self::files() + [
            'id' => new external_value(PARAM_INT, 'Id'),
            'caption' => new external_value(PARAM_RAW, 'Caption, plain text'),
            'tags' => new external_multiple_structure(new external_value(PARAM_RAW, 'Tag')),
            'author' => self::person(),
            'moderationnote' => new external_value(PARAM_RAW, 'Reason of a rejection, plain text'),
            'likes' => new external_value(PARAM_INT, 'Number of likes'),
            'notes' => new external_value(PARAM_INT, 'Number of notes'),
            'reviews' => new external_value(PARAM_INT, 'Number of reviews, 0 for people who may not read them'),
            'myscore' => new external_value(PARAM_INT, 'Own stars'),
            'myfeedback' => new external_value(PARAM_RAW, 'Own review, plain text'),
            'exif' => new external_multiple_structure(new external_single_structure([
                'label' => new external_value(PARAM_RAW, 'Name of the setting'),
                'value' => new external_value(PARAM_RAW, 'Value'),
            ])),
            'suggestion' => new external_single_structure([
                'alt' => new external_value(PARAM_RAW, 'Suggested description'),
                'tags' => new external_value(PARAM_RAW, 'Suggested tags'),
            ], 'Suggestion for the author', VALUE_REQUIRED, null, NULL_ALLOWED),
            'before' => new external_single_structure(
                self::files(),
                'Picture shown as "before"',
                VALUE_REQUIRED,
                null,
                NULL_ALLOWED
            ),
        ];
        foreach ($flags as $name => $description) {
            $fields[$name] = new external_value(PARAM_BOOL, $description);
        }
        return new external_single_structure($fields);
    }
}
