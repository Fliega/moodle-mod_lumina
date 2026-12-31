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

namespace mod_lumina\output;

/**
 * Renderer of the plugin. Themes can replace it.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends \core\output\plugin_renderer_base {
    /**
     * Shows the page of a gallery.
     *
     * @param gallery_page $page
     * @return string
     */
    public function render_gallery_page(gallery_page $page): string {
        return $this->render_from_template('mod_lumina/gallery_main', $page->export_for_template($this));
    }

    /**
     * Shows pictures inside of another text or page.
     *
     * @param embed $embed
     * @return string
     */
    public function render_embed(embed $embed): string {
        return $this->render_from_template('mod_lumina/embed', $embed->export_for_template($this));
    }
}
