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

use mod_lumina\local\feed;
use mod_lumina\local\gallery;

/**
 * Pictures shown inside of another text or page. The companion plugins filter_lumina and format_lumina use it.
 *
 * The pictures come from a gallery (then the large view offers likes and notes) or from anywhere else, given as plain
 * addresses (then it only shows the picture and its caption).
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class embed implements \core\output\renderable, \core\output\templatable {
    /** @var string Rows of different heights */
    public const MASONRY = 'masonry';
    /** @var string A row with depth, moved by touch, arrows or keys */
    public const COVERFLOW = 'coverflow';
    /** @var string Two pictures under one divider */
    public const COMPARE = 'compare';

    /** @var string[] Known layouts */
    public const LAYOUTS = [self::MASONRY, self::COVERFLOW, self::COMPARE];

    /**
     * Prepares the embed. Use from_gallery() or from_pictures().
     *
     * @param array $items
     * @param string $layout
     * @param int $cmid 0 if the pictures do not come from a gallery
     * @param string $title
     */
    private function __construct(
        /** @var array Pictures in the form of the feed */
        private readonly array $items,
        /** @var string One of LAYOUTS */
        private readonly string $layout,
        /** @var int Course module id of the gallery, or 0 */
        private readonly int $cmid,
        /** @var string Name for screen readers, plain text */
        private readonly string $title,
    ) {
    }

    /**
     * Pictures of a gallery, as far as the person may see them. The caller has checked the access to the activity.
     *
     * @param gallery $gallery
     * @param string $layout
     * @param array $options See feed::page()
     * @return self
     */
    public static function from_gallery(gallery $gallery, string $layout, array $options = []): self {
        $items = (new feed($gallery))->page($options)['items'];
        if ($layout === self::COMPARE) {
            $items = array_values(array_filter($items, static fn(array $item): bool => $item['before'] !== null));
        }
        return new self($items, $layout, (int) $gallery->cm->id, $gallery->cm->get_formatted_name(['escape' => false]));
    }

    /**
     * Pictures from addresses.
     *
     * @param array $pictures Each with url and alt, and optionally caption, width and height. The key scaled says that these
     *     are the measures in the text, and that the file may be larger.
     * @param string $layout Two pictures are needed for a comparison: first "before", then "after"
     * @param string $title
     * @return self
     */
    public static function from_pictures(array $pictures, string $layout, string $title = ''): self {
        $items = [];
        foreach (array_values($pictures) as $index => $picture) {
            // One measure alone says nothing about the proportions.
            $known = !empty($picture['width']) && !empty($picture['height']);
            $items[] = [
                'id' => $index + 1,
                'thumb' => $picture['url'],
                'stage' => $picture['url'],
                'full' => $picture['url'],
                'srcset' => '',
                'title' => (string) ($picture['alt'] ?? ''),
                'alt' => (string) ($picture['alt'] ?? ''),
                'caption' => (string) ($picture['caption'] ?? ''),
                'width' => $known ? (int) $picture['width'] : 4,
                'height' => $known ? (int) $picture['height'] : 3,
                'measured' => $known && empty($picture['scaled']),
                'tags' => [],
                'exif' => [],
                'before' => null,
            ];
        }
        if ($layout === self::COMPARE && count($items) >= 2) {
            $items[1]['before'] = $items[0];
            $items = [$items[1]];
        } else if ($layout === self::COMPARE) {
            $layout = self::MASONRY;
        }
        return new self($items, $layout, 0, $title);
    }

    /**
     * Whether there is nothing to show.
     *
     * @return bool
     */
    public function is_empty(): bool {
        return !$this->items;
    }

    /**
     * Data for the template.
     *
     * @param \core\output\renderer_base $output
     * @return array
     */
    public function export_for_template(\core\output\renderer_base $output): array {
        return [
            'uniqid' => \core\output\html_writer::random_id('lumina'),
            'cmid' => $this->cmid,
            'fromgallery' => $this->cmid > 0,
            'title' => $this->title !== '' ? $this->title : get_string('pictures', 'mod_lumina'),
            'items' => $this->items,
            'itemsjson' => json_encode($this->items, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            'empty' => $this->is_empty(),
            'masonry' => $this->layout === self::MASONRY,
            'coverflow' => $this->layout === self::COVERFLOW,
            'compare' => $this->layout === self::COMPARE,
        ];
    }
}
