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
 * Turns an uploaded picture into the files a gallery stores: the cleaned picture and three smaller copies.
 *
 * Nothing of the upload reaches Moodle's file storage before this class has removed the hidden data. The smaller copies
 * are WebP. A server whose PHP cannot write WebP gets JPEG files, and PNG files where the picture is transparent.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class media_processor {
    /** @var string[] Accepted types and their file extensions */
    public const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** @var int[] Width of the smaller copies */
    public const WIDTHS = [media::STAGE => 1600, media::MEDIUM => 960, media::THUMB => 480];

    /** @var int Longest edge of a stored picture unless the full size is kept */
    public const MAX_EDGE = 2560;

    /** @var int Largest picture that is opened. GD needs about five bytes per pixel, whatever the size of the file */
    public const MAX_PIXELS = 50000000;

    /** @var int Longest edge of a copy. WebP cannot hold more */
    public const MAX_SIDE = 16383;

    /**
     * Prepares the class.
     *
     * @param bool $strip Remove places, serial numbers and all other hidden data
     * @param bool $keepsize Keep the full size
     * @param bool|null $webp Write WebP. Null asks the server
     */
    public function __construct(
        /** @var bool Remove hidden data */
        private readonly bool $strip = true,
        /** @var bool Keep the full size */
        private readonly bool $keepsize = false,
        /** @var bool|null Write WebP */
        private ?bool $webp = null,
    ) {
        $this->webp ??= self::server_writes_webp();
    }

    /**
     * Whether PHP on this server can write WebP.
     *
     * @return bool
     */
    public static function server_writes_webp(): bool {
        return function_exists('imagewebp') && (imagetypes() & IMG_WEBP);
    }

    /**
     * Types this server can open.
     *
     * @return string[]
     */
    public static function accepted_types(): array {
        $types = array_keys(self::EXTENSIONS);
        return array_values(array_filter($types, static fn(string $type): bool =>
            $type !== 'image/webp' || (function_exists('imagecreatefromwebp') && (imagetypes() & IMG_WEBP))));
    }

    /**
     * Processes a picture.
     *
     * @param string $source Path of the upload. It is only read
     * @return media
     */
    public function process(string $source): media {
        // The type comes from the content. Name and type sent by the browser prove nothing.
        $info = @getimagesize($source);
        if (!$info || !in_array($info['mime'], self::accepted_types(), true) || $info[0] < 1 || $info[1] < 1) {
            throw new \moodle_exception('error_type', 'mod_lumina');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new \moodle_exception('error_pixels', 'mod_lumina', '', self::MAX_PIXELS / 1000000);
        }
        raise_memory_limit(MEMORY_HUGE);
        $turn = exif_parser::orientation($source, $info['mime']);
        $exif = exif_parser::read($source, $info['mime']);
        $canvas = $this->open($source, $info['mime'], $turn);
        $paths = [];
        try {
            $paths[media::IMAGE] = make_request_directory() . '/image';
            $paths[media::IMAGE] = $this->write_picture($source, $canvas, $info['mime'], $turn, $paths[media::IMAGE]);
            foreach (self::WIDTHS as $area => $width) {
                $paths[$area] = $this->write_copy($canvas, $width);
            }
        } catch (\Throwable $e) {
            array_map(static fn(string $path): bool => is_file($path) && unlink($path), $paths);
            throw $e;
        }
        [$width, $height] = getimagesize($paths[media::IMAGE]);
        return new media($paths, $width, $height, $exif);
    }

    /**
     * Opens a picture and turns it upright.
     *
     * @param string $source
     * @param string $mime
     * @param int $turn Orientation from the camera, 1 to 8
     * @return \GdImage
     */
    private function open(string $source, string $mime, int $turn): \GdImage {
        $canvas = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($source),
            'image/png' => @imagecreatefrompng($source),
            'image/webp' => @imagecreatefromwebp($source),
        };
        if (!$canvas) {
            throw new \moodle_exception('error_broken', 'mod_lumina');
        }
        if (!imageistruecolor($canvas)) {
            imagepalettetotruecolor($canvas);
        }
        $angle = [3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$turn] ?? 0;
        if ($angle) {
            $canvas = imagerotate($canvas, $angle, 0);
        }
        // The even numbers up to 4 and the odd ones above are mirrored as well.
        if (in_array($turn, [2, 4, 5, 7], true)) {
            imageflip($canvas, IMG_FLIP_HORIZONTAL);
        }
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        return $canvas;
    }

    /**
     * Writes the picture itself. The original data stay untouched when only hidden data have to go, so no quality is lost.
     *
     * @param string $source
     * @param \GdImage $canvas
     * @param string $mime
     * @param int $turn
     * @param string $target
     * @return string Path
     */
    private function write_picture(string $source, \GdImage $canvas, string $mime, int $turn, string $target): string {
        $fits = max(imagesx($canvas), imagesy($canvas)) <= self::MAX_EDGE;
        if ($turn > 1 || !($fits || $this->keepsize)) {
            $edge = $this->keepsize ? PHP_INT_MAX : self::MAX_EDGE;
            $scale = min(1, $edge / max(imagesx($canvas), imagesy($canvas)));
            return $this->write_copy($canvas, (int) round(imagesx($canvas) * $scale), 90);
        }
        if (!$this->strip) {
            copy($source, $target);
            return $target;
        }
        $clean = metadata_stripper::strip((string) file_get_contents($source), $mime);
        if ($clean === null) {
            // The file has parts that cannot be read safely. Writing it anew leaves nothing hidden behind.
            return $this->write_copy($canvas, imagesx($canvas), 90);
        }
        file_put_contents($target, $clean);
        return $target;
    }

    /**
     * Writes a copy with a new width.
     *
     * @param \GdImage $canvas
     * @param int $width Wider than the picture means its own width
     * @param int $quality
     * @return string Path
     */
    private function write_copy(\GdImage $canvas, int $width, int $quality = 82): string {
        $width = max(1, min($width, imagesx($canvas)));
        if (imagesy($canvas) * $width / imagesx($canvas) > self::MAX_SIDE) {
            // A screenshot of a long page is many times as high as it is wide.
            $width = max(1, (int) floor(self::MAX_SIDE * imagesx($canvas) / imagesy($canvas)));
        }
        $height = max(1, (int) round(imagesy($canvas) * $width / imagesx($canvas)));
        $copy = imagecreatetruecolor($width, $height);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $canvas, 0, 0, 0, 0, $width, $height, imagesx($canvas), imagesy($canvas));
        $path = make_request_directory() . '/copy';
        $done = match (true) {
            $this->webp => imagewebp($copy, $path, $quality),
            $this->is_transparent($copy) => imagepng($copy, $path, 7),
            default => imagejpeg($copy, $path, $quality),
        };
        if (!$done || !filesize($path)) {
            throw new \moodle_exception('error_broken', 'mod_lumina');
        }
        return $path;
    }

    /**
     * Whether a picture has transparent parts. Looks at a grid of points, since reading every pixel takes seconds.
     *
     * @param \GdImage $canvas
     * @return bool
     */
    private function is_transparent(\GdImage $canvas): bool {
        $stepx = max(1, intdiv(imagesx($canvas), 40));
        $stepy = max(1, intdiv(imagesy($canvas), 40));
        for ($y = 0; $y < imagesy($canvas); $y += $stepy) {
            for ($x = 0; $x < imagesx($canvas); $x += $stepx) {
                if ((imagecolorat($canvas, $x, $y) >> 24) & 0x7F) {
                    return true;
                }
            }
        }
        return false;
    }
}
