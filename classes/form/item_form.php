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
 * Form for the texts of a picture and its partner in a comparison. It opens in a window over the gallery.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class item_form extends dynamic_form {
    /** @var gallery|null The gallery */
    private ?gallery $gallery = null;
    /** @var \stdClass|null The picture */
    private ?\stdClass $item = null;

    /**
     * Opens the gallery of the picture.
     *
     * @return gallery
     */
    private function gallery(): gallery {
        return $this->gallery ??= gallery::from_cmid((int) $this->optional_param('cmid', 0, PARAM_INT));
    }

    /**
     * Reads the picture. Only pictures of this gallery that the person sees are found.
     *
     * @return \stdClass
     */
    private function item(): \stdClass {
        return $this->item ??= $this->gallery()->access()->require_item((int) $this->optional_param('itemid', 0, PARAM_INT));
    }

    /**
     * Fields.
     */
    protected function definition() {
        $mform = $this->_form;
        $item = $this->item();
        $mform->addElement('hidden', 'cmid', $this->gallery()->cm->id);
        $mform->setType('cmid', PARAM_INT);
        $mform->addElement('hidden', 'itemid', $item->id);
        $mform->setType('itemid', PARAM_INT);

        $mform->addElement('text', 'title', get_string('title', 'mod_lumina'), ['maxlength' => items::MAX_TITLE, 'size' => 50]);
        $mform->setType('title', PARAM_RAW);
        $mform->addElement('textarea', 'alttext', get_string('alttext', 'mod_lumina'), ['rows' => 2, 'cols' => 50]);
        $mform->setType('alttext', PARAM_RAW);
        $mform->addHelpButton('alttext', 'alttext', 'mod_lumina');
        $mform->addElement('textarea', 'caption', get_string('caption', 'mod_lumina'), ['rows' => 4, 'cols' => 50]);
        $mform->setType('caption', PARAM_RAW);
        $mform->addElement('text', 'tags', get_string('tags', 'mod_lumina'), ['maxlength' => 255, 'size' => 50]);
        $mform->setType('tags', PARAM_RAW);
        $mform->addHelpButton('tags', 'tags', 'mod_lumina');

        $candidates = items::pair_candidates($this->gallery(), $item);
        if ($candidates) {
            $options = [0 => get_string('none')];
            foreach ($candidates as $id => $title) {
                $options[$id] = $title !== '' ? $title : get_string('untitled', 'mod_lumina') . " ($id)";
            }
            $mform->addElement('select', 'compareitemid', get_string('beforepicture', 'mod_lumina'), $options);
            $mform->addHelpButton('compareitemid', 'beforepicture', 'mod_lumina');
        }
        if ($this->gallery()->settings->requireapproval && !$this->gallery()->access()->moderator) {
            $mform->addElement('static', 'approvalnote', '', get_string('approvalagain', 'mod_lumina'));
        }
    }

    /**
     * Checks the lengths.
     *
     * @param array $data
     * @param array $files
     * @return string[] Messages by field
     */
    public function validation($data, $files): array {
        $errors = [];
        foreach (['alttext', 'caption'] as $field) {
            if (\core_text::strlen($data[$field]) > items::MAX_TEXT) {
                $errors[$field] = get_string('maximumchars', '', items::MAX_TEXT);
            }
        }
        return $errors;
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
     * Stops people who may not change the picture.
     */
    protected function check_access_for_dynamic_submission(): void {
        require_capability('mod/lumina:view', $this->gallery()->context());
        if (!$this->gallery()->access()->can_edit($this->item())) {
            throw new \moodle_exception('error_notallowed', 'mod_lumina');
        }
    }

    /**
     * Saves the form.
     *
     * @return array Id of the picture
     */
    public function process_dynamic_submission(): array {
        $data = $this->get_data();
        // The field is missing when nothing can be paired, for example for a picture that is itself a "before".
        $before = $data->compareitemid ?? $this->item()->compareitemid;
        items::update($this->gallery(), $this->item(), (array) $data, (int) $before);
        return ['itemid' => (int) $this->item()->id];
    }

    /**
     * Fills the form. A suggestion fills only empty fields, and nothing is saved before the author presses "Save".
     */
    public function set_data_for_dynamic_submission(): void {
        $item = $this->item();
        $alttext = (string) $item->alttext;
        $tags = items::unpack_tags($item->tags);
        $suggestion = $this->optional_param('suggestion', 0, PARAM_BOOL) ? json_decode((string) $item->suggestion, true) : null;
        if (is_array($suggestion)) {
            $alttext = $alttext !== '' ? $alttext : (string) ($suggestion['alt'] ?? '');
            $tags = array_merge($tags, array_filter((array) ($suggestion['tags'] ?? []), 'is_string'));
        }
        $this->set_data([
            'title' => $item->title,
            'caption' => $item->caption,
            'alttext' => $alttext,
            'tags' => implode(', ', $tags),
            'compareitemid' => (int) $item->compareitemid,
        ]);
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
