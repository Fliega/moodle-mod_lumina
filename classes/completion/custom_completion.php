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

namespace mod_lumina\completion;

use mod_lumina\local\progress;

/**
 * Conditions for completion: an approved picture, and enough reviews.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends \core_completion\activity_custom_completion {
    /**
     * State of a condition.
     *
     * @param string $rule
     * @return int
     */
    public function get_state(string $rule): int {
        global $DB;
        $this->validate_rule($rule);
        $settings = $DB->get_record('lumina', ['id' => $this->cm->instance], '*', MUST_EXIST);
        $progress = new progress($settings, (int) $this->userid);
        $done = match ($rule) {
            'completionupload' => $progress->uploads > 0,
            'completioncritique' => $progress->reviews >= $progress->quota,
        };
        return $done ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * Names of the conditions.
     *
     * @return string[]
     */
    public static function get_defined_custom_rules(): array {
        return ['completionupload', 'completioncritique'];
    }

    /**
     * What learners read about the conditions.
     *
     * @return string[]
     */
    public function get_custom_rule_descriptions(): array {
        $quota = $this->cm->customdata['critiquequota'] ?? 0;
        return [
            'completionupload' => get_string('completiondetail:upload', 'mod_lumina'),
            'completioncritique' => get_string('completiondetail:critique', 'mod_lumina', $quota),
        ];
    }

    /**
     * Order in which all conditions are shown.
     *
     * @return string[]
     */
    public function get_sort_order(): array {
        return ['completionview', 'completionupload', 'completioncritique', 'completionusegrade', 'completionpassgrade'];
    }
}
