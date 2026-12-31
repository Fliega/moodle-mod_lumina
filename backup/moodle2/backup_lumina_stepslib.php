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

use mod_lumina\local\media;

/**
 * What a backup of a gallery contains. All pictures belong to somebody, so without user data only the settings are kept.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_lumina_activity_structure_step extends backup_activity_structure_step {
    /**
     * Describes the file.
     *
     * @return backup_nested_element
     */
    protected function define_structure(): backup_nested_element {
        $lumina = new backup_nested_element('lumina', ['id'], [
            'name', 'intro', 'introformat', 'mode', 'requireapproval', 'maxitems', 'stripgps', 'keepsize', 'enableai',
            'enableexif', 'critiquequota', 'gradingmethod', 'blinduntil', 'grade', 'completionupload',
            'completioncritique', 'timecreated', 'timemodified',
        ]);
        $items = new backup_nested_element('items');
        $item = new backup_nested_element('item', ['id'], [
            'userid', 'foreveryone', 'title', 'caption', 'alttext', 'tags', 'exifjson', 'compareitemid', 'width',
            'height', 'status', 'moderationnote', 'blindcode', 'sortorder', 'timecreated', 'timemodified',
        ]);
        $hotspots = new backup_nested_element('hotspots');
        $hotspot = new backup_nested_element('hotspot', ['id'], [
            'userid', 'parentid', 'xpercent', 'ypercent', 'message', 'isinstructorpin', 'timecreated', 'timemodified',
        ]);
        $reactions = new backup_nested_element('reactions');
        $reaction = new backup_nested_element('reaction', ['id'], [
            'userid', 'reactiontype', 'scorevalue', 'feedbacktext', 'timecreated', 'timemodified',
        ]);
        $lumina->add_child($items);
        $items->add_child($item);
        $item->add_child($hotspots);
        $hotspots->add_child($hotspot);
        $item->add_child($reactions);
        $reactions->add_child($reaction);

        $lumina->set_source_table('lumina', ['id' => backup::VAR_ACTIVITYID]);
        if ($this->get_setting_value('userinfo')) {
            $item->set_source_table('lumina_items', ['luminaid' => backup::VAR_PARENTID], 'id ASC');
            // Answers have a higher id than their note, so the note is always restored first.
            $hotspot->set_source_table('lumina_hotspots', ['itemid' => backup::VAR_PARENTID], 'id ASC');
            $reaction->set_source_table('lumina_reactions', ['itemid' => backup::VAR_PARENTID], 'id ASC');
        }
        $lumina->annotate_ids('scale', 'grade');
        $item->annotate_ids('user', 'userid');
        $hotspot->annotate_ids('user', 'userid');
        $reaction->annotate_ids('user', 'userid');
        $lumina->annotate_files('mod_lumina', 'intro', null);
        foreach (media::AREAS as $area) {
            $item->annotate_files('mod_lumina', $area, 'id');
        }
        return $this->prepare_activity_structure($lumina);
    }
}
