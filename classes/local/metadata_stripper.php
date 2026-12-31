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
 * Removes hidden data from a picture without compressing it again.
 *
 * Phones write the place of a photo into EXIF and XMP, and editors add names, serial numbers and small previews of the
 * uncropped picture. The class keeps an explicit list of the parts a picture needs and drops everything else, so a new
 * kind of metadata is removed as well. It answers null for files it cannot follow; the caller then writes them anew.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class metadata_stripper {
    /** @var string[] Chunks a PNG needs to look the same */
    private const PNG_KEEP = [
        'IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'cICP', 'sBIT', 'bKGD', 'pHYs',
    ];

    /** @var string[] Chunks a WebP needs to look the same */
    private const WEBP_KEEP = ['VP8 ', 'VP8L', 'ALPH', 'ICCP'];

    /**
     * Removes hidden data.
     *
     * @param string $data Content of the file
     * @param string $mime
     * @return string|null Null if the file cannot be followed to its end
     */
    public static function strip(string $data, string $mime): ?string {
        return match ($mime) {
            'image/jpeg' => self::jpeg($data),
            'image/png' => self::png($data),
            'image/webp' => self::webp($data),
            default => null,
        };
    }

    /**
     * JPEG: a row of segments, each with a marker and a length, then the scans up to the end marker.
     *
     * @param string $data
     * @return string|null
     */
    private static function jpeg(string $data): ?string {
        $size = strlen($data);
        if (substr($data, 0, 2) !== "\xFF\xD8") {
            return null;
        }
        $out = "\xFF\xD8";
        $pos = 2;
        while ($pos + 4 <= $size) {
            if ($data[$pos] !== "\xFF") {
                return null;
            }
            $marker = ord($data[$pos + 1]);
            if ($marker === 0xFF) {
                // Fill bytes may stand before a marker.
                $pos++;
                continue;
            }
            if ($marker === 0xD9) {
                return $out . "\xFF\xD9";
            }
            $length = unpack('n', $data, $pos + 2)[1];
            if ($length < 2 || $pos + 2 + $length > $size) {
                return null;
            }
            $segment = substr($data, $pos, 2 + $length);
            $pos += 2 + $length;
            if (self::keeps_segment($marker, $segment)) {
                $out .= $segment;
            }
            if ($marker === 0xDA) {
                // The coded picture follows without a length. It ends at the next marker that is not a restart marker.
                $end = self::end_of_scan($data, $pos);
                if ($end === null) {
                    return null;
                }
                $out .= substr($data, $pos, $end - $pos);
                $pos = $end;
            }
        }
        // Many phones append a second picture or a video after the end marker. Without that marker the file is cut off.
        return substr($data, $pos, 2) === "\xFF\xD9" ? $out . "\xFF\xD9" : null;
    }

    /**
     * Whether a JPEG segment is needed to show the picture.
     *
     * @param int $marker
     * @param string $segment With its marker
     * @return bool
     */
    private static function keeps_segment(int $marker, string $segment): bool {
        if ($marker === 0xFE) {
            return false;
        }
        if ($marker < 0xE0 || $marker > 0xEF) {
            return true;
        }
        return match ($marker) {
            // Without this one the colours of some files change.
            0xEE => substr($segment, 4, 5) === 'Adobe',
            // Colour profile. Other data under this marker describe previews.
            0xE2 => substr($segment, 4, 11) === 'ICC_PROFILE',
            // JFIF, but not the variant that carries a small preview.
            0xE0 => substr($segment, 4, 4) === 'JFIF' && strlen($segment) <= 18,
            default => false,
        };
    }

    /**
     * Position of the first real marker after the coded picture.
     *
     * @param string $data
     * @param int $pos
     * @return int|null
     */
    private static function end_of_scan(string $data, int $pos): ?int {
        while (($pos = strpos($data, "\xFF", $pos)) !== false) {
            $next = ord($data[$pos + 1] ?? "\x00");
            if ($next !== 0x00 && $next !== 0xFF && ($next < 0xD0 || $next > 0xD7)) {
                return $pos;
            }
            $pos += $next === 0xFF ? 1 : 2;
        }
        return null;
    }

    /**
     * PNG: chunks with length, name, data and checksum.
     *
     * @param string $data
     * @return string|null
     */
    private static function png(string $data): ?string {
        $size = strlen($data);
        $out = substr($data, 0, 8);
        $pos = 8;
        while ($pos + 12 <= $size) {
            $length = unpack('N', $data, $pos)[1];
            $name = substr($data, $pos + 4, 4);
            if ($pos + 12 + $length > $size) {
                return null;
            }
            if (in_array($name, self::PNG_KEEP, true)) {
                $out .= substr($data, $pos, 12 + $length);
            }
            if ($name === 'IEND') {
                return $out;
            }
            $pos += 12 + $length;
        }
        return null;
    }

    /**
     * WebP: a RIFF file. The header names the parts that follow, so its flags change when parts are dropped.
     *
     * @param string $data
     * @return string|null
     */
    private static function webp(string $data): ?string {
        if (strlen($data) < 20 || substr($data, 0, 4) !== 'RIFF' || substr($data, 8, 4) !== 'WEBP') {
            return null;
        }
        $end = min(strlen($data), 8 + unpack('V', $data, 4)[1]);
        $out = '';
        $pos = 12;
        while ($pos + 8 <= $end) {
            $name = substr($data, $pos, 4);
            $length = unpack('V', $data, $pos + 4)[1];
            $whole = 8 + $length + ($length % 2);
            if ($pos + 8 + $length > $end || $name === 'ANIM') {
                // Moving pictures are written anew as a still picture.
                return null;
            }
            $chunk = str_pad(substr($data, $pos, $whole), $whole, "\0");
            if ($name === 'VP8X') {
                // Bits 0x08 and 0x04 announce EXIF and XMP.
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C);
                $out .= $chunk;
            } else if (in_array($name, self::WEBP_KEEP, true)) {
                $out .= $chunk;
            }
            $pos += $whole;
        }
        return 'RIFF' . pack('V', 4 + strlen($out)) . 'WEBP' . $out;
    }
}
