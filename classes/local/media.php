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
 * The processed files of one picture, still outside of Moodle's file storage.
 *
 * media_processor makes it, items stores it. The object deletes its temporary files when it is no longer used.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class media {
    /** @var string The picture itself, without hidden data */
    public const IMAGE = 'image';
    /** @var string 1600 pixels wide, for the lightbox */
    public const STAGE = 'stage';
    /** @var string 960 pixels wide, for sharp screens */
    public const MEDIUM = 'medium';
    /** @var string 480 pixels wide, for the grid */
    public const THUMB = 'thumb';

    /** @var string[] All file areas */
    public const AREAS = [self::IMAGE, self::STAGE, self::MEDIUM, self::THUMB];

    /**
     * Keeps the files together.
     *
     * @param string[] $paths Temporary files by file area
     * @param int $width Pixels of the picture
     * @param int $height Pixels of the picture
     * @param string[] $exif Camera details, see exif_parser
     */
    public function __construct(
        /** @var string[] Temporary files by file area */
        private readonly array $paths,
        /** @var int Pixels of the picture */
        public readonly int $width,
        /** @var int Pixels of the picture */
        public readonly int $height,
        /** @var string[] Camera details */
        public array $exif = [],
    ) {
    }

    /**
     * Deletes the temporary files.
     */
    public function __destruct() {
        foreach ($this->paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Temporary file of an area.
     *
     * @param string $area
     * @return string
     */
    public function path(string $area): string {
        return $this->paths[$area];
    }

    /**
     * Copies the files into Moodle's file storage.
     *
     * The rows of the files name no author and the files have neutral names, because both would give the author away in
     * a blind exhibition.
     *
     * @param \core\context $context
     * @param int $itemid
     */
    public function store(\core\context $context, int $itemid): void {
        $fs = get_file_storage();
        foreach ($this->paths as $area => $path) {
            $mime = getimagesize($path)['mime'];
            $fs->create_file_from_pathname([
                'contextid' => $context->id,
                'component' => 'mod_lumina',
                'filearea' => $area,
                'itemid' => $itemid,
                'filepath' => '/',
                'filename' => 'picture.' . media_processor::EXTENSIONS[$mime],
                'mimetype' => $mime,
                'userid' => null,
                'author' => null,
            ], $path);
        }
    }
}
