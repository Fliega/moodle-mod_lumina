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

use mod_lumina\event\critique_submitted;

/**
 * Likes and reviews. Each person has at most one of each per picture.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reactions {
    /** @var string A like */
    public const LIKE = 'like';
    /** @var string A review with one to five stars and a comment */
    public const CRITIQUE = 'critique';

    /** @var int Most stars */
    public const MAX_SCORE = 5;
    /** @var int Shortest comment of a review, counted in letters and digits */
    public const MIN_FEEDBACK = 15;
    /** @var int Longest comment of a review */
    public const MAX_FEEDBACK = 4000;

    /**
     * Sets a like, or removes it if there is one.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     * @return bool Whether the person likes the picture now
     */
    public static function toggle_like(gallery $gallery, \stdClass $item): bool {
        global $DB;
        $key = ['itemid' => $item->id, 'userid' => $gallery->userid, 'reactiontype' => self::LIKE];
        if ($DB->record_exists('lumina_reactions', $key)) {
            $DB->delete_records('lumina_reactions', $key);
            return false;
        }
        self::insert($key + ['scorevalue' => null, 'feedbacktext' => null]);
        return true;
    }

    /**
     * Saves a review. A second one of the same person replaces the first.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     * @param int $score 1 to 5
     * @param string $feedback
     */
    public static function save_critique(gallery $gallery, \stdClass $item, int $score, string $feedback): void {
        global $DB;
        $feedback = trim(str_replace("\r\n", "\n", fix_utf8($feedback)));
        if ($score < 1 || $score > self::MAX_SCORE) {
            throw new \moodle_exception('error_score', 'mod_lumina');
        }
        // Only letters and digits count, else a row of dots would pass as a review.
        if (preg_match_all('/[\p{L}\p{N}]/u', $feedback) < self::MIN_FEEDBACK) {
            throw new \moodle_exception('error_feedback', 'mod_lumina', '', self::MIN_FEEDBACK);
        }
        $feedback = \core_text::substr($feedback, 0, self::MAX_FEEDBACK);
        $key = ['itemid' => $item->id, 'userid' => $gallery->userid, 'reactiontype' => self::CRITIQUE];
        $values = ['scorevalue' => $score, 'feedbacktext' => $feedback];
        $id = $DB->get_field('lumina_reactions', 'id', $key);
        if ($id) {
            $DB->update_record('lumina_reactions', (object) ($values + ['id' => $id, 'timemodified' => gallery::now()]));
        } else {
            self::insert($key + $values);
        }
        critique_submitted::create_from_item($gallery, $item, (int) $item->userid)->trigger();
        progress::changed($gallery, $gallery->userid);
        progress::changed($gallery, (int) $item->userid);
    }

    /**
     * Adds a row. A double click sends two requests, and the unique index then refuses the second one.
     *
     * @param array $row
     */
    private static function insert(array $row): void {
        global $DB;
        $row += ['timecreated' => gallery::now(), 'timemodified' => gallery::now()];
        try {
            $DB->insert_record('lumina_reactions', (object) $row);
        } catch (\dml_write_exception $e) {
            unset($row['scorevalue'], $row['feedbacktext'], $row['timecreated'], $row['timemodified']);
            if (!$DB->record_exists('lumina_reactions', $row)) {
                throw $e;
            }
        }
    }

    /**
     * People who have reviewed a picture.
     *
     * @param int $itemid
     * @return int[]
     */
    public static function reviewers_of(int $itemid): array {
        global $DB;
        $ids = $DB->get_fieldset('lumina_reactions', 'userid', ['itemid' => $itemid, 'reactiontype' => self::CRITIQUE]);
        return array_map('intval', $ids);
    }

    /**
     * Reviews of a picture for its author and for moderators.
     *
     * @param gallery $gallery
     * @param int $itemid
     * @return array Each with score, feedback, time and author
     */
    public static function reviews_of(gallery $gallery, int $itemid): array {
        global $DB;
        $rows = $DB->get_records('lumina_reactions', ['itemid' => $itemid, 'reactiontype' => self::CRITIQUE], 'timecreated, id');
        $people = new people($gallery, array_column($rows, 'userid'));
        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'score' => (int) $row->scorevalue,
                'feedback' => (string) $row->feedbacktext,
                'time' => userdate($row->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
                'author' => $people->export((int) $row->userid),
            ];
        }
        return $result;
    }
}
