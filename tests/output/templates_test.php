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
 * Tests of the templates with texts that try to leave their place.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class templates_test extends \advanced_testcase {
    /** @var string Ends attributes and elements, with and without the help of quotation marks around it */
    private const HOSTILE = 'x onfocus=alert(1) autofocus \' " > <em class=planted>& {{title}}';

    /** @var string[] Fields that hold HTML made by the core */
    private const HTML = ['availability', 'groupmenu'];

    /**
     * All templates of the plugin.
     *
     * @return array
     */
    public static function templates(): array {
        global $CFG;
        $root = "$CFG->dirroot/mod/lumina/templates";
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $result = [];
        foreach ($files as $file) {
            $name = substr($file->getPathname(), strlen($root) + 1, -strlen('.mustache'));
            $result[$name] = [$name, $file->getPathname()];
        }
        return $result;
    }

    /**
     * Whatever people write stays text: it adds no attribute and no element.
     *
     * @dataProvider templates
     * @param string $name
     * @param string $path
     */
    public function test_hostile_texts(string $name, string $path): void {
        global $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/');
        $this->assertSame(1, preg_match('/Example context \(json\):\s*(\{.*?)\n\}\}/s', file_get_contents($path), $found));
        $context = json_decode($found[1], true, 512, JSON_THROW_ON_ERROR);
        array_walk_recursive($context, function (&$value, $key): void {
            if (is_string($value)) {
                $value = in_array($key, self::HTML, true) ? '' : self::HOSTILE;
            }
        });
        $document = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $OUTPUT->render_from_template("mod_lumina/$name", $context));
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $xpath = new \DOMXPath($document);
        $this->assertGreaterThan(0, $xpath->query('//body/*')->length);
        $this->assertSame(0, $xpath->query('//em | //*[@onfocus or @autofocus]')->length);
    }
}
