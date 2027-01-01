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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for galleries.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_lumina extends behat_base {
    /**
     * Drops a drawn picture into the upload area, as if it had been dragged from the desktop.
     *
     * @When /^I drop a picture called "(?P<name_string>(?:[^"]|\\")*)" into the Lumina gallery$/
     * @param string $name
     */
    public function i_drop_a_picture(string $name): void {
        $this->require_javascript();
        $name = json_encode($name);
        $this->evaluate_script("return (() => {
            const canvas = Object.assign(document.createElement('canvas'), {width: 640, height: 400});
            const pen = canvas.getContext('2d');
            pen.fillStyle = '#27548a';
            pen.fillRect(0, 0, 640, 400);
            pen.fillStyle = '#f3c623';
            pen.fillRect(80, 60, 200, 120);
            const bytes = Uint8Array.from(atob(canvas.toDataURL('image/jpeg').split(',')[1]), sign => sign.charCodeAt(0));
            const data = new DataTransfer();
            data.items.add(new File([bytes], $name, {type: 'image/jpeg'}));
            const area = document.querySelector('[data-lumina-region=\"drop\"]');
            area.dispatchEvent(new DragEvent('drop', {bubbles: true, cancelable: true, dataTransfer: data}));
            return true;
        })()");
        $this->wait_for_pending_js();
    }

    /**
     * Opens the large view of a picture in the gallery.
     *
     * @When /^I open the Lumina picture "(?P<title_string>(?:[^"]|\\")*)"$/
     * @param string $title
     */
    public function i_open_the_picture(string $title): void {
        $label = behat_context_helper::escape(get_string('openpicture', 'mod_lumina', $title));
        $this->execute('behat_general::i_click_on', ["//a[contains(normalize-space(.), $label)]", 'xpath_element']);
    }

    /**
     * Counts the pictures in the grid or in an embed.
     *
     * @Then /^I should see "(?P<number>\d+)" Lumina pictures$/
     * @param int $number
     */
    public function i_should_see_pictures(int $number): void {
        $this->spin(function () use ($number): bool {
            $found = 0;
            foreach ($this->getSession()->getPage()->findAll('css', '.lumina-card, .lumina-tile') as $node) {
                $found += $node->isVisible() ? 1 : 0;
            }
            if ($found !== $number) {
                throw new ExpectationException("There are $found pictures.", $this->getSession());
            }
            return true;
        });
    }

    /**
     * Ends the session of a user, as after a long break.
     *
     * @When the session of :username ends beside the Lumina gallery
     * @param string $username
     */
    public function the_session_ends(string $username): void {
        global $DB;
        \core\session\manager::destroy_user_sessions($DB->get_field('user', 'id', ['username' => $username], MUST_EXIST));
    }

    /**
     * Opens the page once more in a second tab, as people do to log in again.
     *
     * @When I open the Lumina gallery in a second tab
     */
    public function i_open_the_gallery_in_a_second_tab(): void {
        $this->execute_script("window.open(window.location.href, 'luminasecond');");
        $this->execute('behat_general::switch_to_window', ['luminasecond']);
    }

    /**
     * Writes the codes of galleries into a page, as a teacher does who copies them from the galleries.
     *
     * @Given the page :page shows the Lumina galleries :galleries
     * @param string $page Name or id number
     * @param string $galleries Names or id numbers, separated by commas
     */
    public function the_page_shows_galleries(string $page, string $galleries): void {
        global $DB;
        $codes = array_map(
            function (string $name): string {
                $cm = $this->get_course_module_for_identifier(trim($name));
                return '<p>[lumina activity="' . $cm->id . '"]</p>';
            },
            explode(',', $galleries)
        );
        $id = $this->get_course_module_for_identifier($page)->instance;
        $DB->set_field('page', 'content', implode('<p>Between</p>', $codes), ['id' => $id]);
    }
}
