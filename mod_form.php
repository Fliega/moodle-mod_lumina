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
 * Settings form of a gallery.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

use mod_lumina\local\gallery;

/**
 * Settings form of a gallery.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_lumina_mod_form extends moodleform_mod {
    /**
     * Fields.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'galleryheader', get_string('galleryheader', 'mod_lumina'));
        $mform->setExpanded('galleryheader');
        $mform->addElement('select', 'mode', get_string('mode', 'mod_lumina'), [
            gallery::MODE_STANDARD => get_string('mode_standard', 'mod_lumina'),
            gallery::MODE_CRITIQUE => get_string('mode_critique', 'mod_lumina'),
            gallery::MODE_BLIND => get_string('mode_blind', 'mod_lumina'),
        ]);
        $mform->addHelpButton('mode', 'mode', 'mod_lumina');
        $mform->addElement('date_time_selector', 'blinduntil', get_string('blinduntil', 'mod_lumina'), ['optional' => true]);
        $mform->addHelpButton('blinduntil', 'blinduntil', 'mod_lumina');
        $mform->hideIf('blinduntil', 'mode', 'neq', gallery::MODE_BLIND);
        $mform->addElement('advcheckbox', 'requireapproval', get_string('requireapproval', 'mod_lumina'));
        $mform->addHelpButton('requireapproval', 'requireapproval', 'mod_lumina');
        $limits = [0 => get_string('unlimited')];
        foreach ([1, 2, 3, 5, 10, 20, 50, 100] as $number) {
            $limits[$number] = $number;
        }
        $mform->addElement('select', 'maxitems', get_string('maxitems', 'mod_lumina'), $limits);
        $mform->setDefault('maxitems', 20);

        $mform->addElement('header', 'photoheader', get_string('photoheader', 'mod_lumina'));
        $mform->addElement('advcheckbox', 'stripgps', get_string('stripgps', 'mod_lumina'));
        $mform->addHelpButton('stripgps', 'stripgps', 'mod_lumina');
        $mform->setDefault('stripgps', 1);
        $warning = \core\output\html_writer::div(get_string('stripgps_warning', 'mod_lumina'), 'alert alert-warning');
        $mform->addElement('static', 'stripgpswarning', '', $warning);
        $mform->hideIf('stripgpswarning', 'stripgps', 'checked');
        $mform->addElement('advcheckbox', 'enableexif', get_string('enableexif', 'mod_lumina'));
        $mform->addHelpButton('enableexif', 'enableexif', 'mod_lumina');
        $mform->setDefault('enableexif', 1);
        $mform->addElement('advcheckbox', 'keepsize', get_string('keepsize', 'mod_lumina'));
        $mform->addHelpButton('keepsize', 'keepsize', 'mod_lumina');
        if (get_config('mod_lumina', 'allowai')) {
            $mform->addElement('advcheckbox', 'enableai', get_string('enableai', 'mod_lumina'));
            $mform->addHelpButton('enableai', 'enableai', 'mod_lumina');
        }

        $this->standard_grading_coursemodule_elements();
        $mform->setDefault('grade', 0);
        $mform->addElement('static', 'gradenote', '', get_string('gradenote', 'mod_lumina'));
        $mform->hideIf('gradenote', 'mode', 'neq', gallery::MODE_STANDARD);
        $mform->addElement('select', 'critiquequota', get_string('critiquequota', 'mod_lumina'), range(0, 20));
        $mform->addHelpButton('critiquequota', 'critiquequota', 'mod_lumina');
        $mform->setDefault('critiquequota', 3);
        $mform->hideIf('critiquequota', 'mode', 'eq', gallery::MODE_STANDARD);
        $mform->addElement('select', 'gradingmethod', get_string('gradingmethod', 'mod_lumina'), [
            gallery::GRADING_PARTICIPATION => get_string('gradingmethod_participation', 'mod_lumina'),
            gallery::GRADING_PEER => get_string('gradingmethod_peer', 'mod_lumina'),
        ]);
        $mform->addHelpButton('gradingmethod', 'gradingmethod', 'mod_lumina');
        $mform->hideIf('gradingmethod', 'mode', 'eq', gallery::MODE_STANDARD);

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Conditions for completion.
     *
     * @return string[] Names of the fields
     */
    public function add_completion_rules(): array {
        $mform = $this->_form;
        $names = [];
        foreach (['completionupload', 'completioncritique'] as $rule) {
            // Moodle shows this form several times on one page and tells the fields apart by a suffix.
            $name = $rule . $this->get_suffix();
            $mform->addElement('advcheckbox', $name, '', get_string($rule, 'mod_lumina'));
            $names[] = $name;
        }
        return $names;
    }

    /**
     * Whether a condition is switched on.
     *
     * @param array $data
     * @return bool
     */
    public function completion_rule_enabled($data): bool {
        $suffix = $this->get_suffix();
        return !empty($data['completionupload' . $suffix]) || !empty($data['completioncritique' . $suffix]);
    }

    /**
     * Checks the values.
     *
     * @param array $data
     * @param array $files
     * @return string[] Messages by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $rule = 'completioncritique' . $this->get_suffix();
        if (!empty($data[$rule]) && ($data['mode'] ?? '') === gallery::MODE_STANDARD) {
            $errors[$rule] = get_string('error_completionmode', 'mod_lumina');
        }
        return $errors;
    }
}
