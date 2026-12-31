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
 * Depth, arrows and keys for a row of pictures.
 *
 * The row scrolls by itself. The script only reads how far each picture is from the middle and passes that on to the
 * style sheet.
 *
 * @module     mod_lumina/coverflow
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {calm, toRight} from './util';

/**
 * Starts a row.
 *
 * @param {HTMLElement} root Element of the template coverflow_carousel
 */
export const init = (root) => {
    const track = root.querySelector('[data-lumina-region="track"]');
    const tiles = [...track.children];
    let current = 0;
    let waiting = false;

    const draw = () => {
        waiting = false;
        const middle = track.scrollLeft + track.clientWidth / 2;
        let nearest = Infinity;
        tiles.forEach((tile, index) => {
            const distance = (tile.offsetLeft - track.offsetLeft + tile.offsetWidth / 2 - middle) / tile.offsetWidth;
            const flow = Math.max(-2, Math.min(2, distance));
            tile.style.setProperty('--lumina-flow', calm() ? 0 : flow.toFixed(3));
            tile.style.setProperty('--lumina-depth', Math.min(1.5, Math.abs(flow)).toFixed(3));
            // Further pictures lie behind nearer ones.
            tile.style.zIndex = 100 - Math.round(Math.abs(distance) * 10);
            if (Math.abs(distance) < nearest) {
                nearest = Math.abs(distance);
                current = index;
            }
        });
        root.querySelector('[data-lumina-action="flowprev"]').disabled = current === 0;
        root.querySelector('[data-lumina-action="flownext"]').disabled = current === tiles.length - 1;
    };

    const plan = () => {
        if (!waiting) {
            waiting = true;
            requestAnimationFrame(draw);
        }
    };

    const go = (index) => {
        const tile = tiles[Math.max(0, Math.min(tiles.length - 1, index))];
        track.scrollTo({
            left: tile.offsetLeft - track.offsetLeft + tile.offsetWidth / 2 - track.clientWidth / 2,
            behavior: calm() ? 'auto' : 'smooth',
        });
    };

    root.addEventListener('click', (event) => {
        const action = event.target.closest('[data-lumina-action]')?.dataset.luminaAction;
        if (action === 'flowprev' || action === 'flownext') {
            go(current + (action === 'flownext' ? 1 : -1));
            return;
        }
        // The first click on a picture at the side brings it to the middle, the next one opens it.
        const tile = event.target.closest('.lumina-tile');
        if (tile && tiles.indexOf(tile) !== current && event.detail > 0) {
            event.preventDefault();
            event.stopImmediatePropagation();
            go(tiles.indexOf(tile));
        }
    }, true);
    track.addEventListener('keydown', (event) => {
        const step = {ArrowLeft: -toRight(), ArrowRight: toRight()}[event.key];
        if (step) {
            event.preventDefault();
            go(current + step);
        }
    });
    track.addEventListener('focusin', (event) => {
        const index = tiles.indexOf(event.target.closest('.lumina-tile'));
        if (index >= 0 && event.target.matches(':focus-visible')) {
            go(index);
        }
    });
    track.addEventListener('scroll', plan, {passive: true});
    new ResizeObserver(plan).observe(track);
    if (tiles.length > 4 && !track.dataset.started) {
        // Starting with the third picture shows from the first moment that there is more on both sides.
        track.dataset.started = '1';
        const tile = tiles[2];
        track.scrollLeft = tile.offsetLeft - track.offsetLeft + tile.offsetWidth / 2 - track.clientWidth / 2;
    }
    draw();
};
