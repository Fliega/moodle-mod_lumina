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

/**
 * Test data for browser tests.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_lumina_generator extends behat_generator_base {
    /**
     * Kinds of data.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'pictures' => [
                'singular' => 'picture',
                'datagenerator' => 'item',
                'required' => ['gallery', 'user', 'title'],
                'switchids' => ['gallery' => 'luminaid', 'user' => 'userid', 'before' => 'compareitemid'],
            ],
            'notes' => [
                'singular' => 'note',
                'datagenerator' => 'hotspot',
                'required' => ['picture', 'user', 'message'],
                'switchids' => ['picture' => 'itemid', 'user' => 'userid'],
            ],
            'reactions' => [
                'singular' => 'reaction',
                'datagenerator' => 'reaction',
                'required' => ['picture', 'user'],
                'switchids' => ['picture' => 'itemid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Gallery with an id number or name.
     *
     * @param string $name
     * @return int
     */
    protected function get_gallery_id(string $name): int {
        return (int) $this->get_cm_by_activity_name('lumina', $name)->instance;
    }

    /**
     * Picture with a title.
     *
     * @param string $title
     * @return int
     */
    protected function get_picture_id(string $title): int {
        global $DB;
        return (int) $DB->get_field('lumina_items', 'id', ['title' => $title], MUST_EXIST);
    }

    /**
     * Picture used as "before".
     *
     * @param string $title
     * @return int
     */
    protected function get_before_id(string $title): int {
        return $this->get_picture_id($title);
    }
}
