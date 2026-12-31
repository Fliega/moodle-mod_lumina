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

namespace mod_lumina\task;

use mod_lumina\local\ai_tagger;
use mod_lumina\local\gallery;

/**
 * Asks for tags and an image description of a new picture.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class suggest_metadata extends \core\task\adhoc_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_suggest', 'mod_lumina');
    }

    /**
     * Runs the task as the author of the picture. Rights are checked again, since they can have changed by now.
     */
    public function execute(): void {
        global $DB;
        $item = $DB->get_record('lumina_items', ['id' => (int) ($this->get_custom_data()->itemid ?? 0)]);
        if (!$item) {
            return;
        }
        $gallery = gallery::from_id((int) $item->luminaid, (int) $item->userid);
        if (!$gallery->cm->uservisible || !$gallery->can_take_part('upload')) {
            return;
        }
        mtrace(ai_tagger::suggest($gallery, $item) ? 'Suggestion stored.' : 'No suggestion.');
    }

    /**
     * One try is enough: a suggestion is a help, and a service that is down should not be asked again and again.
     *
     * @return bool
     */
    public function retry_until_success(): bool {
        return false;
    }
}
