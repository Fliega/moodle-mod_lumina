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

namespace mod_lumina\form;

use core_form\dynamic_form;
use mod_lumina\local\gallery;
use mod_lumina\local\items;

/**
 * Asks for the reason of a rejection.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reject_form extends dynamic_form {
    /**
     * Opens the gallery.
     *
     * @return gallery
     */
    private function gallery(): gallery {
        return gallery::from_cmid((int) $this->optional_param('cmid', 0, PARAM_INT));
    }

    /**
     * Fields.
     */
    protected function definition() {
        $mform = $this->_form;
        foreach (['cmid', 'itemid'] as $name) {
            $mform->addElement('hidden', $name, $this->optional_param($name, 0, PARAM_INT));
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('textarea', 'note', get_string('rejectreason', 'mod_lumina'), ['rows' => 4, 'cols' => 50]);
        $mform->setType('note', PARAM_RAW);
        $mform->addElement('static', 'hint', '', get_string('rejectreason_hint', 'mod_lumina'));
    }

    /**
     * Context of the form.
     *
     * @return \core\context
     */
    protected function get_context_for_dynamic_submission(): \core\context {
        return $this->gallery()->context();
    }

    /**
     * Stops people who may not approve pictures.
     */
    protected function check_access_for_dynamic_submission(): void {
        require_capability('mod/lumina:view', $this->gallery()->context());
        require_capability('mod/lumina:moderate', $this->gallery()->context());
    }

    /**
     * Rejects the picture.
     *
     * @return array Id of the picture
     */
    public function process_dynamic_submission(): array {
        $data = $this->get_data();
        $gallery = $this->gallery();
        $item = $gallery->access()->require_item((int) $data->itemid);
        items::moderate($gallery, $item, items::REJECTED, $data->note);
        return ['itemid' => (int) $item->id];
    }

    /**
     * Fills the form.
     */
    public function set_data_for_dynamic_submission(): void {
        $item = $this->gallery()->access()->require_item((int) $this->optional_param('itemid', 0, PARAM_INT));
        $this->set_data(['note' => $item->moderationnote]);
    }

    /**
     * Address of the page behind the form.
     *
     * @return \core\url
     */
    protected function get_page_url_for_dynamic_submission(): \core\url {
        return new \core\url('/mod/lumina/view.php', ['id' => $this->gallery()->cm->id]);
    }
}
