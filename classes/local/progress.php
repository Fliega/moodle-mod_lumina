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

/**
 * What a learner has done in a gallery, and the grade that follows from it.
 *
 * The own upload counts once it is approved. A review counts as long as its picture is not rejected. A grade exists from the
 * moment the upload and the required number of reviews are there. It is taken back if they no longer are, for example because
 * a teacher has rejected the picture.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /** @var int Own approved pictures */
    public readonly int $uploads;
    /** @var int Own pictures that wait for approval */
    public readonly int $waiting;
    /** @var int Reviews written */
    public readonly int $reviews;
    /** @var int Reviews required */
    public readonly int $quota;

    /**
     * Reads the state of a learner.
     *
     * @param \stdClass $settings Row of the table lumina
     * @param int $userid
     */
    public function __construct(
        /** @var \stdClass Row of the table lumina */
        private readonly \stdClass $settings,
        /** @var int The learner */
        private readonly int $userid,
    ) {
        global $DB;
        $key = ['luminaid' => $settings->id, 'userid' => $userid];
        $this->uploads = $DB->count_records('lumina_items', $key + ['status' => items::APPROVED]);
        $this->waiting = $DB->count_records('lumina_items', $key + ['status' => items::PENDING]);
        // A picture waits again after its author has changed a word. That must not take the work of its reviewers away.
        $sql = "SELECT COUNT(r.id)
                  FROM {lumina_reactions} r
                  JOIN {lumina_items} i ON i.id = r.itemid
                 WHERE i.luminaid = :gallery AND i.status <> :status AND i.userid <> :author
                       AND r.userid = :reviewer AND r.reactiontype = :type";
        $this->reviews = $DB->count_records_sql($sql, [
            'gallery' => $settings->id,
            'status' => items::REJECTED,
            'author' => $userid,
            'reviewer' => $userid,
            'type' => reactions::CRITIQUE,
        ]);
        $this->quota = $settings->mode === gallery::MODE_STANDARD ? 0 : (int) $settings->critiquequota;
    }

    /**
     * Whether the upload and all reviews are there.
     *
     * @return bool
     */
    public function is_complete(): bool {
        return $this->uploads > 0 && $this->reviews >= $this->quota;
    }

    /**
     * The grade.
     *
     * @return float|null Null while something is missing or nobody has reviewed the learner yet
     */
    public function grade(): ?float {
        global $DB;
        $max = (int) $this->settings->grade;
        if ($max === 0 || $this->settings->mode === gallery::MODE_STANDARD || !$this->is_complete()) {
            return null;
        }
        $share = 1.0;
        if ($this->settings->gradingmethod === gallery::GRADING_PEER) {
            $sql = "SELECT AVG(r.scorevalue)
                      FROM {lumina_reactions} r
                      JOIN {lumina_items} i ON i.id = r.itemid
                     WHERE i.luminaid = :gallery AND i.userid = :author AND i.status = :status AND r.reactiontype = :type";
            $average = $DB->get_field_sql($sql, [
                'gallery' => $this->settings->id,
                'author' => $this->userid,
                'status' => items::APPROVED,
                'type' => reactions::CRITIQUE,
            ]);
            if ($average === null || $average === false) {
                return null;
            }
            $share = (float) $average / reactions::MAX_SCORE;
        }
        if ($max > 0) {
            return round($share * $max, 5);
        }
        // A negative number names a scale, whose values count from 1.
        $scale = $DB->get_field('scale', 'scale', ['id' => -$max]);
        $steps = $scale ? count(explode(',', $scale)) : 0;
        return $steps ? (float) max(1, round($share * $steps)) : null;
    }

    /**
     * Updates the gradebook and the completion of a person after something has changed.
     *
     * @param gallery $gallery
     * @param int $userid
     */
    public static function changed(gallery $gallery, int $userid): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lumina/lib.php');
        require_once($CFG->libdir . '/completionlib.php');
        if ($userid <= 0) {
            return;
        }
        if ($gallery->has_reviews()) {
            lumina_update_grades($gallery->settings, $userid);
        }
        $completion = new \completion_info(get_course($gallery->cm->course));
        if ((int) $completion->is_enabled($gallery->cm) === COMPLETION_TRACKING_AUTOMATIC) {
            $completion->update_state($gallery->cm, COMPLETION_UNKNOWN, $userid);
        }
    }
}
