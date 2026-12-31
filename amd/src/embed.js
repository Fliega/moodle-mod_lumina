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
 * Pictures inside of a text or another page.
 *
 * @module     mod_lumina/embed
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {init as initCompare} from './compare';
import {init as initCoverflow} from './coverflow';
import {getLightbox} from './lightbox';
import {region} from './util';

/**
 * Starts one embed.
 *
 * @param {string} id Id of the element
 */
export const init = (id) => {
    const root = document.getElementById(id);
    if (!root || root.dataset.ready) {
        return;
    }
    root.dataset.ready = '1';
    const items = JSON.parse(root.dataset.items);
    root.querySelectorAll('.lumina-compare').forEach(element => initCompare(element, items[0]));
    const flow = region(root, 'coverflow');
    if (flow) {
        initCoverflow(flow);
    }
    // In rows, each picture is as wide as its proportions ask for. Pictures from texts tell their size after loading.
    root.querySelectorAll('.lumina-rows .lumina-tile').forEach((tile, index) => {
        const image = tile.querySelector('img');
        const share = () => {
            const known = items[index].measured !== false || !image.naturalWidth;
            const width = known ? items[index].width : image.naturalWidth;
            const height = known ? items[index].height : image.naturalHeight;
            if (width && height) {
                tile.style.setProperty('--lumina-share', Math.max(0.6, Math.min(2.4, width / height)).toFixed(3));
            }
        };
        image.addEventListener('load', share, {once: true});
        share();
    });
    root.addEventListener('click', async(event) => {
        const link = event.target.closest('[data-lumina-action="open"]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey) {
            return;
        }
        event.preventDefault();
        const pending = new Pending('mod_lumina/embed:open');
        const number = Number(link.closest('[data-lumina-item]').dataset.luminaItem);
        try {
            const lightbox = await getLightbox();
            await lightbox.open(items, items.findIndex(item => item.id === number), {
                cmid: Number(root.dataset.cmid),
                find: item => root.querySelector(`[data-lumina-item="${item.id}"] a`),
            });
        } catch (error) {
            // Without a connection for the large view, the browser opens the picture itself.
            window.location.assign(link.href);
        }
        pending.resolve();
    });
};
