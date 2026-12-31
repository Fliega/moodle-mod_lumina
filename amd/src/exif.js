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

/**
 * Reads the camera settings of a JPEG file in the browser.
 *
 * Making a photo smaller on a canvas removes everything except the pixels. The settings people want to discuss are
 * therefore read before. Only the named fields are read; the place of the photo is not among them.
 *
 * @module     mod_lumina/exif
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const TAGS = new Map([[0x010F, 'make'], [0x0110, 'model'], [0x829A, 'time'], [0x829D, 'fnumber'], [0x8827, 'iso'],
    [0x920A, 'focal'], [0xA434, 'lens']]);
const EXIF_BLOCK = 0x8769;

/**
 * Reads one value.
 *
 * @param {DataView} view
 * @param {number} base Start of the TIFF block
 * @param {number} entry Start of the entry
 * @param {boolean} little Byte order
 * @returns {string|number}
 */
const value = (view, base, entry, little) => {
    const type = view.getUint16(entry + 2, little);
    const count = view.getUint32(entry + 4, little);
    if (type === 3) {
        return view.getUint16(entry + 8, little);
    }
    const offset = view.getUint32(entry + 8, little);
    if (type === 4) {
        return offset;
    }
    if (type === 5) {
        const divisor = view.getUint32(base + offset + 4, little);
        return divisor ? view.getUint32(base + offset, little) / divisor : 0;
    }
    if (type === 2) {
        const start = count > 4 ? base + offset : entry + 8;
        const bytes = new Uint8Array(view.buffer, view.byteOffset + start, Math.min(count, 100));
        return new TextDecoder().decode(bytes).replace(/\0.*$/s, '').trim();
    }
    return 0;
};

/**
 * Reads a list of entries.
 *
 * @param {DataView} view
 * @param {number} base
 * @param {number} start
 * @param {boolean} little
 * @param {Object} found
 */
const readBlock = (view, base, start, little, found) => {
    const entries = Math.min(view.getUint16(start, little), 200);
    for (let index = 0; index < entries; index++) {
        const entry = start + 2 + index * 12;
        const tag = view.getUint16(entry, little);
        if (TAGS.has(tag)) {
            found[TAGS.get(tag)] = value(view, base, entry, little);
        } else if (tag === EXIF_BLOCK && !found.nested) {
            found.nested = true;
            readBlock(view, base, base + view.getUint32(entry + 8, little), little, found);
        }
    }
};

/**
 * Writes the values as people know them from a camera. The server does the same for files it reads itself.
 *
 * @param {Object} found
 * @returns {Object}
 */
const format = (found) => {
    const make = String(found.make ?? '');
    const model = String(found.model ?? '');
    const round = (number) => Math.round(number * 10) / 10;
    const result = {
        camera: make && !model.toLowerCase().includes(make.toLowerCase()) ? `${make} ${model}`.trim() : model,
        lens: String(found.lens ?? ''),
        focal: found.focal > 0 ? `${round(found.focal)} mm` : '',
        aperture: found.fnumber > 0 ? `f/${round(found.fnumber)}` : '',
        shutter: '',
        iso: found.iso > 0 ? `ISO ${found.iso}` : '',
    };
    if (found.time > 0) {
        result.shutter = found.time < 0.4 ? `1/${Math.round(1 / found.time)} s` : `${round(found.time)} s`;
    }
    return Object.fromEntries(Object.entries(result).filter(([, text]) => text !== ''));
};

/**
 * Reads the camera settings of a file.
 *
 * @param {File} file
 * @returns {Promise<Object>} Empty if there are none
 */
export const read = async(file) => {
    if (file.type !== 'image/jpeg') {
        return {};
    }
    try {
        // The block stands at the start of the file and has at most 64 KB.
        const view = new DataView(await file.slice(0, 256 * 1024).arrayBuffer());
        let position = 2;
        while (position + 10 < view.byteLength && view.getUint8(position) === 0xFF) {
            const marker = view.getUint8(position + 1);
            const isexif = marker === 0xE1 && view.getUint32(position + 4) === 0x45786966;
            if (isexif) {
                const base = position + 10;
                const little = view.getUint16(base) === 0x4949;
                const found = {};
                readBlock(view, base, base + view.getUint32(base + 4, little), little, found);
                return format(found);
            }
            if (marker === 0xDA) {
                break;
            }
            position += 2 + view.getUint16(position + 2);
        }
    } catch (error) {
        // A damaged block is no reason to refuse a photo. It is then shown without camera settings.
        return {};
    }
    return {};
};
