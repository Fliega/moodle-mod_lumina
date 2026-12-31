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
 * Reads the camera settings of a photo and nothing else.
 *
 * Only the fields named here leave this class. The place of the photo, serial numbers and names are never read.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exif_parser {
    /** @var string[] Known fields in the order in which they are shown */
    public const FIELDS = ['camera', 'lens', 'focal', 'aperture', 'shutter', 'iso'];

    /** @var int Longest value */
    private const MAX_LENGTH = 80;

    /**
     * Reads the camera settings from a file.
     *
     * @param string $path
     * @param string $mime
     * @return string[] Values by field, empty if there are none
     */
    public static function read(string $path, string $mime): array {
        $exif = self::raw($path, $mime);
        if (!$exif) {
            return [];
        }
        $make = self::text($exif['Make'] ?? '');
        $model = self::text($exif['Model'] ?? '');
        $lens = $exif['UndefinedTag:0xA434'] ?? $exif['LensModel'] ?? '';
        $fnumber = self::number($exif['FNumber'] ?? '');
        $focal = self::number($exif['FocalLength'] ?? '');
        $time = self::number($exif['ExposureTime'] ?? '');
        $iso = $exif['ISOSpeedRatings'] ?? $exif['PhotographicSensitivity'] ?? '';
        $iso = is_array($iso) ? reset($iso) : $iso;
        return self::clean([
            // Many makers repeat their name in the model ("Canon", "Canon EOS R6").
            'camera' => $make !== '' && stripos($model, $make) === false ? trim("$make $model") : $model,
            'lens' => $lens,
            'focal' => $focal ? round($focal, 1) . ' mm' : '',
            'aperture' => $fnumber ? 'f/' . round($fnumber, 1) : '',
            'shutter' => $time ? self::shutter($time) : '',
            'iso' => (int) $iso > 0 ? 'ISO ' . (int) $iso : '',
        ]);
    }

    /**
     * Cleans camera settings that come from a browser or a backup.
     *
     * @param mixed $values
     * @return string[] Known fields with a value
     */
    public static function clean(mixed $values): array {
        $result = [];
        foreach (self::FIELDS as $field) {
            $value = is_array($values) ? self::text($values[$field] ?? '') : '';
            if ($value !== '') {
                $result[$field] = $value;
            }
        }
        return $result;
    }

    /**
     * How the picture has to be turned.
     *
     * @param string $path
     * @param string $mime
     * @return int 1 to 8, 1 for upright
     */
    public static function orientation(string $path, string $mime): int {
        $turn = self::raw($path, $mime)['Orientation'] ?? 1;
        return is_numeric($turn) && $turn >= 1 && $turn <= 8 ? (int) $turn : 1;
    }

    /**
     * Reads the EXIF block.
     *
     * @param string $path
     * @param string $mime
     * @return array
     */
    private static function raw(string $path, string $mime): array {
        // Some cameras write broken blocks, about which PHP warns although it reads the rest.
        $exif = $mime === 'image/jpeg' && function_exists('exif_read_data') ? @exif_read_data($path) : false;
        return $exif ?: [];
    }

    /**
     * One value as a short text.
     *
     * @param mixed $value
     * @return string
     */
    private static function text(mixed $value): string {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return '';
        }
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', fix_utf8((string) $value));
        return trim(\core_text::substr(trim((string) $value), 0, self::MAX_LENGTH));
    }

    /**
     * Value of a fraction such as "18/10".
     *
     * @param mixed $value
     * @return float 0 if it is not a number
     */
    private static function number(mixed $value): float {
        $parts = explode('/', self::text($value));
        if (!is_numeric($parts[0]) || (isset($parts[1]) && (!is_numeric($parts[1]) || (float) $parts[1] === 0.0))) {
            return 0.0;
        }
        return max(0.0, (float) $parts[0] / (float) ($parts[1] ?? 1));
    }

    /**
     * Shutter speed as on a camera: 1/250 s, 2.5 s.
     *
     * @param float $seconds
     * @return string
     */
    private static function shutter(float $seconds): string {
        return $seconds < 0.4 ? '1/' . round(1 / $seconds) . ' s' : round($seconds, 1) . ' s';
    }
}
