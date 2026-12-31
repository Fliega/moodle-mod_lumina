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

namespace mod_lumina\courseformat;

use core\output\local\properties\text_align;
use core_courseformat\local\overview\overviewitem;
use mod_lumina\local\feed;
use mod_lumina\local\gallery;
use mod_lumina\local\progress;

/**
 * Columns of the activity overview of a course. Moodle 5.0 and later use it.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overview extends \core_courseformat\activityoverviewbase {
    /**
     * Pictures that wait for approval, for teachers.
     *
     * @return overviewitem|null
     */
    #[\Override]
    public function get_actions_overview(): ?overviewitem {
        $gallery = gallery::from_cmid((int) $this->cm->id);
        if (!$gallery->access()->moderator) {
            return null;
        }
        $waiting = (new feed($gallery))->count(feed::PENDING);
        $url = new \core\url('/mod/lumina/view.php', ['id' => $this->cm->id] + ($waiting ? ['filter' => feed::PENDING] : []));
        return new overviewitem(
            name: get_string('actions'),
            value: $waiting,
            content: \core\output\html_writer::link(
                $url,
                get_string($waiting ? 'page_pending' : 'view', $waiting ? 'mod_lumina' : 'moodle'),
                ['class' => 'btn btn-outline-secondary']
            ),
            textalign: text_align::CENTER,
            alertcount: $waiting,
            alertlabel: get_string('page_pending', 'mod_lumina'),
        );
    }

    /**
     * Number of pictures, and the own part.
     *
     * @return overviewitem[]
     */
    #[\Override]
    public function get_extra_overview_items(): array {
        $gallery = gallery::from_cmid((int) $this->cm->id);
        $count = (new feed($gallery))->count(feed::ALL);
        $columns = [
            'pictures' => new overviewitem(
                name: get_string('pictures', 'mod_lumina'),
                value: $count,
                content: (string) $count,
                textalign: text_align::CENTER,
            ),
            'mine' => null,
            'reviews' => null,
        ];
        if ($gallery->access()->moderator || !$gallery->can_take_part('upload')) {
            return $columns;
        }
        $progress = new progress($gallery->settings, $gallery->userid);
        $columns['mine'] = new overviewitem(
            name: get_string('filter_mine', 'mod_lumina'),
            value: $progress->uploads,
            content: (string) $progress->uploads,
            textalign: text_align::CENTER,
        );
        if ($progress->quota) {
            $columns['reviews'] = new overviewitem(
                name: get_string('reviews', 'mod_lumina'),
                value: $progress->reviews,
                content: "{$progress->reviews} / {$progress->quota}",
                textalign: text_align::CENTER,
            );
        }
        return $columns;
    }
}
