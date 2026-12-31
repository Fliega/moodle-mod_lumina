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
 * Divider between two pictures: pointer, touch and keys.
 *
 * @module     mod_lumina/compare
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Starts a comparison.
 *
 * @param {HTMLElement} root Element of the template compare_slider
 * @param {Object|null} item The picture. Without a known size, the frame takes the proportions of the loaded file.
 * @param {Function|null} resized Called when the size has become known
 */
export const init = (root, item = null, resized = null) => {
    const range = root.querySelector('.lumina-compare-range');
    let dragging = false;

    const show = (value) => {
        const position = Math.max(0, Math.min(100, value));
        range.value = Math.round(position);
        root.style.setProperty('--lumina-pos', `${position}%`);
    };

    const follow = (event) => {
        const box = root.getBoundingClientRect();
        show((event.clientX - box.left) / box.width * 100);
    };

    root.addEventListener('pointerdown', (event) => {
        if (event.button > 0) {
            return;
        }
        dragging = true;
        root.setPointerCapture?.(event.pointerId);
        follow(event);
        range.focus({preventScroll: true});
        event.preventDefault();
    });
    root.addEventListener('pointermove', (event) => {
        if (dragging) {
            follow(event);
        }
    });
    ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(name => root.addEventListener(name, () => {
        dragging = false;
    }));
    // The browser moves the hidden field with the arrow keys.
    ['input', 'change'].forEach(name => range.addEventListener(name, () => show(Number(range.value))));
    show(50);

    if (item?.measured === false) {
        const image = root.querySelector('.lumina-compare-after');
        const measure = () => {
            if (image.naturalWidth && image.naturalHeight) {
                item.width = image.naturalWidth;
                item.height = image.naturalHeight;
                root.style.setProperty('--lumina-ratio', `${item.width} / ${item.height}`);
                resized?.();
            }
        };
        image.addEventListener('load', measure, {once: true});
        measure();
    }
};
