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
 * Tests of the work on picture files.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_lumina\local\media_processor
 * @covers \mod_lumina\local\metadata_stripper
 * @covers \mod_lumina\local\exif_parser
 * @covers \mod_lumina\local\media
 */
final class media_test extends \advanced_testcase {
    /**
     * The generator of the plugin.
     *
     * @return \mod_lumina_generator
     */
    private function generator(): \mod_lumina_generator {
        return $this->getDataGenerator()->get_plugin_generator('mod_lumina');
    }

    /**
     * The place leaves the file, the camera settings are kept as data.
     */
    public function test_strip(): void {
        $source = $this->generator()->photo();
        $this->assertArrayHasKey('GPSLatitude', exif_read_data($source));
        $media = (new media_processor(true))->process($source);
        $this->assertSame('Lumina Test 5', $media->exif['camera']);
        $this->assertStringContainsString('1/250', $media->exif['shutter']);
        $this->assertStringContainsString('400', $media->exif['iso']);
        $this->assertArrayNotHasKey('gps', $media->exif);
        foreach (media::AREAS as $area) {
            $this->assertStringNotContainsString('Exif', file_get_contents($media->path($area)));
        }
        $this->assertSame([120, 80], [$media->width, $media->height]);
    }

    /**
     * With the setting switched off, the original file stays as it is.
     */
    public function test_keep(): void {
        $source = $this->generator()->photo();
        $media = (new media_processor(false))->process($source);
        $this->assertFileEquals($source, $media->path(media::IMAGE));
        $this->assertStringNotContainsString('Exif', file_get_contents($media->path(media::THUMB)));
    }

    /**
     * Orientations and the corner where the light mark of the picture ends up.
     *
     * @return array
     */
    public static function orientations(): array {
        return [
            'as is' => [1, false, 'left', 'top'],
            'mirrored' => [2, false, 'right', 'top'],
            'upside down' => [3, false, 'right', 'bottom'],
            'mirrored upside down' => [4, false, 'left', 'bottom'],
            'mirrored to the left' => [5, true, 'left', 'top'],
            'to the right' => [6, true, 'right', 'top'],
            'mirrored to the right' => [7, true, 'right', 'bottom'],
            'to the left' => [8, true, 'left', 'bottom'],
        ];
    }

    /**
     * Photos are turned the way the camera was held.
     *
     * @dataProvider orientations
     * @param int $orientation
     * @param bool $upright
     * @param string $column
     * @param string $row
     */
    public function test_orientation(int $orientation, bool $upright, string $column, string $row): void {
        $media = (new media_processor(true, false, false))->process($this->generator()->photo($orientation));
        $this->assertSame($upright ? [80, 120] : [120, 80], [$media->width, $media->height]);
        $canvas = imagecreatefromstring(file_get_contents($media->path(media::IMAGE)));
        $x = $column === 'left' ? 5 : imagesx($canvas) - 6;
        $y = $row === 'top' ? 5 : imagesy($canvas) - 6;
        $this->assertGreaterThan(230, imagecolorat($canvas, $x, $y) & 0xFF);
        $this->assertLessThan(200, imagecolorat($canvas, imagesx($canvas) - 1 - $x, imagesy($canvas) - 1 - $y) & 0xFF);
    }

    /**
     * Large pictures become smaller, copies never larger than the original.
     */
    public function test_sizes(): void {
        $large = $this->generator()->picture(['width' => 3000, 'height' => 1500, 'type' => 'png']);
        $media = (new media_processor())->process($large);
        $this->assertSame([2560, 1280], [$media->width, $media->height]);
        $widths = array_map(static fn(string $area): int => getimagesize($media->path($area))[0], media::AREAS);
        $this->assertSame([2560, 1600, 960, 480], $widths);
        $media = (new media_processor(true, true))->process($large);
        $this->assertSame(3000, $media->width);
        $type = function_exists('imagewebp') ? 'webp' : 'png';
        $small = (new media_processor())->process($this->generator()->picture(['type' => $type]));
        $this->assertSame(120, getimagesize($small->path(media::STAGE))[0]);
    }

    /**
     * Files that are no pictures.
     *
     * @return array
     */
    public static function no_pictures(): array {
        return [
            'text' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'error_type'],
            'empty' => ['', 'error_type'],
            'gif' => ["GIF89a\x01\x00\x01\x00\x80\x00\x00\xFF\xFF\xFF\x00\x00\x00"
                . ",\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;",
                'error_type'],
            'broken' => ["\x89PNG\r\n\x1A\n\x00\x00\x00\rIHDR\x00\x00\x00\x10\x00\x00\x00\x10\x08\x02\x00\x00\x00", 'error_broken'],
            'far too large' => [
                "\x89PNG\r\n\x1A\n\x00\x00\x00\rIHDR\x00\x00\xFF\xFF\x00\x00\xFF\xFF\x08\x02\x00\x00\x00",
                'error_pixels',
            ],
        ];
    }

    /**
     * The content decides, not the name.
     *
     * @dataProvider no_pictures
     * @param string $content
     * @param string $error
     */
    public function test_no_picture(string $content, string $error): void {
        $path = make_request_directory() . '/picture.jpg';
        file_put_contents($path, $content);
        try {
            (new media_processor())->process($path);
            $this->fail('Accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
    }

    /**
     * Text blocks leave PNG files, and what follows the end of a JPEG file goes too.
     */
    public function test_strip_other(): void {
        $png = file_get_contents($this->generator()->picture(['type' => 'png']));
        $text = "Comment\0My home address";
        $chunk = pack('N', strlen($text)) . 'tEXt' . $text . pack('N', crc32('tEXt' . $text));
        $clean = metadata_stripper::strip(substr($png, 0, 33) . $chunk . substr($png, 33), 'image/png');
        $this->assertStringNotContainsString('home', $clean);
        $this->assertNotFalse(imagecreatefromstring($clean));
        $jpeg = file_get_contents($this->generator()->picture()) . 'PK hidden archive';
        $this->assertStringNotContainsString('hidden', (string) metadata_stripper::strip($jpeg, 'image/jpeg'));
    }

    /**
     * Camera settings sent by the browser are cut to known fields.
     */
    public function test_clean_exif(): void {
        $this->assertSame([], exif_parser::clean('no list'));
        $clean = exif_parser::clean(['camera' => "X\x00Y", 'gps' => '1,2', 'iso' => ['a'], 'lens' => str_repeat('l', 200)]);
        $this->assertArrayNotHasKey('gps', $clean);
        $this->assertArrayNotHasKey('iso', $clean);
        $this->assertLessThanOrEqual(80, \core_text::strlen($clean['lens']));
    }

    /**
     * A screenshot of a long page is higher than WebP allows. The copies become narrower instead of failing.
     */
    public function test_very_tall(): void {
        $tall = $this->generator()->picture(['width' => 400, 'height' => 20000, 'type' => 'png']);
        $media = (new media_processor(true, true))->process($tall);
        $this->assertSame([400, 20000], [$media->width, $media->height]);
        [$width, $height] = getimagesize($media->path(media::STAGE));
        $this->assertLessThanOrEqual(media_processor::MAX_SIDE, $height);
        $this->assertEqualsWithDelta(400 / 20000, $width / $height, 0.001);
        $this->assertSame(51, (new media_processor())->process($tall)->width);
    }

    /**
     * The name of a file proves nothing, and neither type nor size sent by a browser. A cut photo is refused or stored
     * without its place.
     */
    public function test_damaged_photo(): void {
        $photo = $this->generator()->photo();
        $whole = file_get_contents($photo);
        $path = make_request_directory() . '/cut.jpg';
        file_put_contents($path, substr($whole, 0, (int) (strlen($whole) * 0.8)));
        $this->assertNotEmpty(@exif_read_data($path, 'GPS')['GPSLatitude'] ?? null);
        $media = (new media_processor())->process($path);
        foreach (media::AREAS as $area) {
            $this->assertStringNotContainsString('Exif', file_get_contents($media->path($area)));
        }
    }
}
