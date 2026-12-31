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

use mod_lumina\local\gallery;
use mod_lumina\local\hotspots;
use mod_lumina\local\items;
use mod_lumina\local\media_processor;
use mod_lumina\local\reactions;

/**
 * Test data for the gallery.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_lumina_generator extends testing_module_generator {
    /** @var int Pictures made so far */
    private int $pictures = 0;

    /**
     * Creates a gallery.
     *
     * @param array|stdClass|null $record
     * @param array|null $options
     * @return stdClass
     */
    public function create_instance($record = null, ?array $options = null) {
        $defaults = [
            'mode' => gallery::MODE_STANDARD,
            'requireapproval' => 0,
            'maxitems' => 20,
            'stripgps' => 1,
            'keepsize' => 0,
            'enableai' => 0,
            'enableexif' => 1,
            'critiquequota' => 2,
            'gradingmethod' => gallery::GRADING_PARTICIPATION,
            'blinduntil' => 0,
            'grade' => 0,
            'completionupload' => 0,
            'completioncritique' => 0,
        ];
        return parent::create_instance((object) ((array) $record + $defaults), $options);
    }

    /**
     * Adds a picture as if its author had uploaded it.
     *
     * @param array|stdClass $record luminaid and userid, optionally file, status, exif and the texts
     * @return stdClass
     */
    public function create_item($record): stdClass {
        global $DB;
        $record = (array) $record;
        $gallery = gallery::from_id((int) $record['luminaid'], (int) $record['userid']);
        $file = $record['file'] ?? $this->picture($record);
        $settings = $gallery->settings;
        $media = (new media_processor((bool) $settings->stripgps, (bool) $settings->keepsize))->process($file);
        $media->exif = $record['exif'] ?? $media->exif;
        $item = items::add($gallery, $media, $record + ['title' => 'Picture ' . $this->pictures]);
        foreach (['status', 'timecreated', 'blindcode', 'compareitemid', 'suggestion', 'foreveryone'] as $field) {
            if (isset($record[$field])) {
                $DB->set_field('lumina_items', $field, $record[$field], ['id' => $item->id]);
            }
        }
        return $DB->get_record('lumina_items', ['id' => $item->id], '*', MUST_EXIST);
    }

    /**
     * Pins a note to a picture.
     *
     * @param array|stdClass $record itemid, userid and message, optionally x, y and parentid
     * @return stdClass
     */
    public function create_hotspot($record): stdClass {
        global $DB;
        $record = (array) $record;
        [$gallery, $item] = $this->open($record);
        $id = hotspots::add(
            $gallery,
            $item,
            (float) ($record['x'] ?? 50),
            (float) ($record['y'] ?? 50),
            $record['message'],
            (int) ($record['parentid'] ?? 0)
        );
        return $DB->get_record('lumina_hotspots', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Likes or reviews a picture.
     *
     * @param array|stdClass $record itemid and userid, for a review also score and feedback
     */
    public function create_reaction($record): void {
        $record = (array) $record;
        [$gallery, $item] = $this->open($record);
        if (empty($record['score'])) {
            reactions::toggle_like($gallery, $item);
        } else {
            $text = $record['feedback'] ?? 'The lines lead straight to the subject.';
            reactions::save_critique($gallery, $item, (int) $record['score'], $text);
        }
    }

    /**
     * Gallery and picture of a response.
     *
     * @param array $record
     * @return array
     */
    private function open(array $record): array {
        global $DB;
        $item = $DB->get_record('lumina_items', ['id' => $record['itemid']], '*', MUST_EXIST);
        return [gallery::from_id((int) $item->luminaid, (int) $record['userid']), $item];
    }

    /**
     * Draws a small picture.
     *
     * @param array $options width, height and type (jpg, png or webp)
     * @return string Path of the file
     */
    public function picture(array $options = []): string {
        $number = ++$this->pictures;
        [$width, $height] = [(int) ($options['width'] ?? 120), (int) ($options['height'] ?? 80)];
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, ($number * 47) % 256, ($number * 89) % 256, 160));
        // A light upper left corner shows whether a picture was turned.
        $light = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, intdiv($width, 4), intdiv($height, 4), $light);
        $path = make_request_directory() . "/picture$number";
        match ($options['type'] ?? 'jpg') {
            'png' => imagepng($canvas, $path),
            'webp' => imagewebp($canvas, $path),
            default => imagejpeg($canvas, $path, 90),
        };
        return $path;
    }

    /**
     * Draws a photo with camera settings, a place and an orientation, like a phone writes it.
     *
     * @param int $orientation 1 to 8
     * @return string Path of the file
     */
    public function photo(int $orientation = 1): string {
        $path = $this->picture();
        $jpeg = file_get_contents($path);
        $tiff = $this->tiff($orientation);
        $segment = "Exif\0\0" . $tiff;
        file_put_contents($path, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($segment) + 2) . $segment . substr($jpeg, 2));
        return $path;
    }

    /**
     * Metadata block of a photo: three directories (picture, camera, place) and the values that do not fit into them.
     *
     * @param int $orientation
     * @return string
     */
    private function tiff(int $orientation): string {
        $rational = static fn(int ...$numbers): string => pack('V*', ...$numbers);
        $directories = [
            [
                [0x010F, 2, "Lumina\0"],
                [0x0110, 2, "Lumina Test 5\0"],
                [0x0112, 3, pack('v', $orientation)],
                [0x8769, 4, 1],
                [0x8825, 4, 2],
            ],
            [
                [0x829A, 5, $rational(1, 250)],
                [0x829D, 5, $rational(28, 10)],
                [0x8827, 3, pack('v', 400)],
                [0x920A, 5, $rational(50, 1)],
            ],
            [
                [0x0001, 2, "N\0"],
                [0x0002, 5, $rational(47, 1, 22, 1, 35, 1)],
                [0x0003, 2, "E\0"],
                [0x0004, 5, $rational(8, 1, 32, 1, 53, 1)],
            ],
        ];
        $starts = [];
        $position = 8;
        foreach ($directories as $entries) {
            $starts[] = $position;
            $position += 6 + 12 * count($entries);
        }
        $values = '';
        $result = "II*\0" . pack('V', 8);
        foreach ($directories as $entries) {
            $result .= pack('v', count($entries));
            foreach ($entries as [$tag, $type, $value]) {
                $value = is_int($value) ? pack('V', $starts[$value]) : $value;
                $count = intdiv(strlen($value), [2 => 1, 3 => 2, 4 => 4, 5 => 8][$type]);
                $result .= pack('vvV', $tag, $type, $count);
                if (strlen($value) > 4) {
                    $result .= pack('V', $position + strlen($values));
                    $values .= $value . (strlen($value) % 2 ? "\0" : '');
                } else {
                    $result .= str_pad($value, 4, "\0");
                }
            }
            $result .= pack('V', 0);
        }
        return $result . $values;
    }
}
