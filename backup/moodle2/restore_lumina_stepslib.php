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

use mod_lumina\local\exif_parser;
use mod_lumina\local\gallery;
use mod_lumina\local\hotspots;
use mod_lumina\local\items;
use mod_lumina\local\media;
use mod_lumina\local\reactions;

/**
 * Restore of a gallery. A backup file can be edited, so all values are checked as in the forms.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_lumina_activity_structure_step extends restore_activity_structure_step {
    /**
     * What is read.
     *
     * @return restore_path_element[]
     */
    protected function define_structure(): array {
        $paths = [new restore_path_element('lumina', '/activity/lumina')];
        if ($this->get_setting_value('userinfo')) {
            $item = '/activity/lumina/items/item';
            $paths[] = new restore_path_element('lumina_item', $item);
            $paths[] = new restore_path_element('lumina_hotspot', "$item/hotspots/hotspot");
            $paths[] = new restore_path_element('lumina_reaction', "$item/reactions/reaction");
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Adds the gallery.
     *
     * @param array $data
     */
    protected function process_lumina($data): void {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $data->name = \core_text::substr((string) $data->name, 0, 255);
        $modes = [gallery::MODE_STANDARD, gallery::MODE_CRITIQUE, gallery::MODE_BLIND];
        $data->mode = in_array($data->mode, $modes, true) ? $data->mode : gallery::MODE_STANDARD;
        $methods = [gallery::GRADING_PARTICIPATION, gallery::GRADING_PEER];
        $data->gradingmethod = in_array($data->gradingmethod, $methods, true) ? $data->gradingmethod : $methods[0];
        $flags = ['requireapproval', 'stripgps', 'keepsize', 'enableai', 'enableexif', 'completionupload', 'completioncritique'];
        foreach ($flags as $name) {
            $data->$name = (int) (bool) $data->$name;
        }
        $data->maxitems = max(0, (int) $data->maxitems);
        $data->critiquequota = min(20, max(0, (int) $data->critiquequota));
        $data->blinduntil = $data->blinduntil ? $this->apply_date_offset($data->blinduntil) : 0;
        $data->grade = (int) $data->grade;
        if ($data->grade < 0) {
            $data->grade = -(int) $this->get_mappingid('scale', -$data->grade);
        }
        $this->apply_activity_instance($DB->insert_record('lumina', $data));
    }

    /**
     * Adds a picture.
     *
     * @param array $data
     */
    protected function process_lumina_item($data): void {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $userid = (int) $this->get_mappingid('user', $data->userid);
        // Notes and reviews belong to the picture read last. Without its author they must not go to the one before.
        $this->set_mapping('lumina_item', $oldid, 0);
        if (!$userid) {
            return;
        }
        $states = [items::PENDING, items::APPROVED, items::REJECTED];
        $exif = exif_parser::clean(json_decode((string) $data->exifjson, true));
        $row = items::clean([
            'title' => $data->title,
            'caption' => $data->caption,
            'alttext' => $data->alttext,
            'tags' => items::unpack_tags($data->tags),
        ]) + [
            'luminaid' => $this->get_new_parentid('lumina'),
            'userid' => $userid,
            'foreveryone' => (int) (bool) $data->foreveryone,
            'exifjson' => $exif ? json_encode($exif, JSON_UNESCAPED_UNICODE) : null,
            // Still the old id. The partner may come later in the file, so after_execute() changes it.
            'compareitemid' => (int) $data->compareitemid ?: null,
            'width' => max(1, (int) $data->width),
            'height' => max(1, (int) $data->height),
            'status' => in_array((int) $data->status, $states, true) ? (int) $data->status : items::PENDING,
            'moderationnote' => \core_text::substr((string) $data->moderationnote, 0, items::MAX_TEXT) ?: null,
            'blindcode' => max(0, (int) $data->blindcode),
            'sortorder' => (int) $data->sortorder,
            'timecreated' => (int) $data->timecreated,
            'timemodified' => (int) $data->timemodified,
        ];
        $this->set_mapping('lumina_item', $oldid, $DB->insert_record('lumina_items', (object) $row), true);
    }

    /**
     * Adds a note or an answer.
     *
     * @param array $data
     */
    protected function process_lumina_hotspot($data): void {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->itemid = (int) $this->get_new_parentid('lumina_item');
        $data->userid = (int) $this->get_mappingid('user', $data->userid);
        $data->parentid = $data->parentid ? (int) $this->get_mappingid('lumina_hotspot', $data->parentid) : null;
        if (!$data->itemid || !$data->userid || $data->parentid === 0) {
            return;
        }
        $data->xpercent = min(100, max(0, (float) $data->xpercent));
        $data->ypercent = min(100, max(0, (float) $data->ypercent));
        $data->message = \core_text::substr((string) $data->message, 0, hotspots::MAX_TEXT);
        $data->isinstructorpin = (int) (bool) $data->isinstructorpin;
        $this->set_mapping('lumina_hotspot', $oldid, $DB->insert_record('lumina_hotspots', $data));
    }

    /**
     * Adds a like or a review.
     *
     * @param array $data
     */
    protected function process_lumina_reaction($data): void {
        global $DB;
        $data = (object) $data;
        $data->itemid = (int) $this->get_new_parentid('lumina_item');
        $data->userid = (int) $this->get_mappingid('user', $data->userid);
        $known = in_array($data->reactiontype, [reactions::LIKE, reactions::CRITIQUE], true);
        if (!$data->itemid || !$data->userid || !$known) {
            return;
        }
        if ($data->reactiontype === reactions::CRITIQUE) {
            $data->scorevalue = min(reactions::MAX_SCORE, max(1, (int) $data->scorevalue));
            $data->feedbacktext = \core_text::substr((string) $data->feedbacktext, 0, reactions::MAX_FEEDBACK);
        } else {
            $data->scorevalue = null;
            $data->feedbacktext = null;
        }
        // Two people of the backup can be the same person here.
        $key = ['itemid' => $data->itemid, 'userid' => $data->userid, 'reactiontype' => $data->reactiontype];
        if (!$DB->record_exists('lumina_reactions', $key)) {
            $DB->insert_record('lumina_reactions', $data);
        }
    }

    /**
     * Restores the files and connects the pairs of before and after.
     */
    protected function after_execute(): void {
        global $DB;
        $this->add_related_files('mod_lumina', 'intro', null);
        foreach (media::AREAS as $area) {
            $this->add_related_files('mod_lumina', $area, 'lumina_item');
        }
        $id = (int) $this->task->get_activityid();
        foreach ($DB->get_records_select('lumina_items', 'luminaid = ? AND compareitemid IS NOT NULL', [$id]) as $item) {
            $before = (int) $this->get_mappingid('lumina_item', $item->compareitemid);
            $key = ['id' => $before, 'luminaid' => $id, 'userid' => $item->userid];
            $valid = $before && $before !== (int) $item->id && $DB->record_exists('lumina_items', $key);
            $DB->set_field('lumina_items', 'compareitemid', $valid ? $before : null, ['id' => $item->id]);
        }
    }
}
