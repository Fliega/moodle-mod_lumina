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

namespace mod_lumina\local;

/**
 * Gives the codes of the Lumina text filter the new number of a gallery or folder when a course is restored.
 *
 * The rule of the core writes whole addresses. A code holds only the number.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class embed_decode_rule extends \restore_decode_rule {
    /**
     * Rule for codes that the backup has marked.
     */
    public function __construct() {
        parent::__construct('LUMINAEMBED', '/$1', 'course_module');
    }

    /**
     * Marks the numbers in a text for the backup.
     *
     * @param string $content
     * @return string
     */
    public static function encode(string $content): string {
        if (stripos($content, '[lumina') === false) {
            return $content;
        }
        $quote = '(?:"|\'|&quot;|&\#0?39;|\x{201C}|\x{201D}|\x{201E})?';
        $pattern = "~(\\[lumina\\s[^\\]<]*?\\b(?:activity|folder)\\s*=\\s*$quote)([0-9]+)~iu";
        return preg_replace($pattern, '$1$@LUMINAEMBED*$2@$', $content) ?? $content;
    }

    /**
     * Leaves the address of the site out.
     *
     * @param string $toreplace
     * @param bool $mappingsok
     * @return string
     */
    protected function apply_modifications($toreplace, $mappingsok) {
        return ltrim($toreplace, '/');
    }
}
