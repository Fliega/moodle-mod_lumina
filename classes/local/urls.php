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
 * Addresses of the files of several pictures, read with one query.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class urls {
    /** @var array File name and time by picture and area */
    private array $files = [];

    /**
     * Reads the files.
     *
     * @param \core\context $context
     * @param int[] $itemids
     */
    public function __construct(
        /** @var \core\context Context of the gallery */
        private readonly \core\context $context,
        array $itemids,
    ) {
        global $DB;
        if (!$itemids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($itemids, SQL_PARAMS_NAMED);
        $params += ['contextid' => $context->id, 'component' => 'mod_lumina'];
        $select = "contextid = :contextid AND component = :component AND itemid $in AND filename <> '.'";
        foreach ($DB->get_records_select('files', $select, $params, '', 'id, itemid, filearea, filename') as $file) {
            $this->files[(int) $file->itemid][$file->filearea] = $file->filename;
        }
    }

    /**
     * Addresses of a picture.
     *
     * @param int $itemid
     * @return string[] thumb, stage, full and srcset
     */
    public function export(int $itemid): array {
        $srcset = [];
        foreach ([media::THUMB, media::MEDIUM, media::STAGE] as $area) {
            $srcset[] = $this->url($itemid, $area) . ' ' . media_processor::WIDTHS[$area] . 'w';
        }
        return [
            'thumb' => $this->url($itemid, media::THUMB),
            'stage' => $this->url($itemid, media::STAGE),
            'full' => $this->url($itemid, media::IMAGE),
            'srcset' => implode(', ', $srcset),
        ];
    }

    /**
     * Address of one file.
     *
     * @param int $itemid
     * @param string $area
     * @return string
     */
    private function url(int $itemid, string $area): string {
        $name = $this->files[$itemid][$area] ?? 'missing.jpg';
        return \core\url::make_pluginfile_url($this->context->id, 'mod_lumina', $area, $itemid, '/', $name)->out(false);
    }
}
