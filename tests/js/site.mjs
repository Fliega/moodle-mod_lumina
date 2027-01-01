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
 * A gallery with pictures, and what its tests need from a browser besides the kit: windows with forms and uploads.
 *
 * @module     mod_lumina/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {EventTarget} from './kit/dom.mjs';
import {load, page, seen, server, settle, stub, template} from './kit/moodle.mjs';

const P = 'mod_lumina_';
export const CMID = 12;

/** Arguments of the requests to one web service. */
export const sent = (name) => server.requests.filter((one) => one.name === P + name).map(({args}) => args);

/** Sets the answers of web services by their short names. */
export const answers = (list) => server.answers(Object.fromEntries(Object.entries(list).map(([name, value]) => [P + name, value])));

const person = (name) => ({name, picture: '', initials: name[0], profile: '', anonymous: false, own: false});

/** A picture as the server sends it. */
export const picture = (id, title, more = {}) => ({
    id, title, caption: '', alt: title, needsalt: false, tags: [], width: 1600, height: 1067, author: person('Chloe Chen'), own: false,
    pending: false, rejected: false, moderationnote: '', likes: 2, liked: false, notes: 0, reviews: 0, exif: [], canedit: false, canmoderate: false,
    canrespond: true, canreview: false, canseereviews: false, reviewed: false, myscore: 0, myfeedback: '', suggestion: null, before: null,
    thumb: `https://moodle.test/thumb/${id}`, medium: `https://moodle.test/medium/${id}`, stage: `https://moodle.test/stage/${id}`,
    full: `https://moodle.test/full/${id}`, srcset: '', ...more,
});

/** A note as the server sends it. */
export const note = (id, text, more = {}) => ({id, text, x: 20, y: 30, number: 1, time: 'today', instructor: false, byauthor: false, author: person('Ben'),
    canedit: true, candelete: true, replies: [], ...more});

/** The forms of Moodle in a window. Tests load them, type into them, and let them fail or succeed. */
const forms = () => {
    const Base = globalThis.stubsOfMoodle('core_form/modalform').default;
    const shown = [];
    stub('core_form/modalform', {default: class extends Base {
        constructor(options) {
            super(options);
            this.buttons = 0;
            shown.push(this);
        }
        enableButtons() {
            this.buttons++;
        }
        arrive(text = '') {
            this.modal.root.querySelector('.modal-body').innerHTML = `<form><textarea name="text">${text}</textarea></form>`;
        }
        tell(name, detail) {
            const event = new Event(this.events[name], {cancelable: true});
            event.detail = detail;
            this.dispatchEvent(event);
            return event.defaultPrevented;
        }
    }});
    return shown;
};

/** Starts a gallery with these pictures. */
export const openGallery = async(items, context = {}) => {
    const upload = {placesleft: 5, limited: true, full: false, maxbytes: 1000, maxsize: '1 KB', types: 'image/jpeg,image/png', maxedge: 2560,
        keepsize: false, stripgps: true, exif: false, approval: false, ai: false};
    page(template('gallery_main', {cmid: CMID, groupid: 0, items, itemsjson: JSON.stringify(items), total: items.length, hasmore: false,
        openitem: '', filter: 'all', filters: ['all', 'mine', 'pending'].map((filter) => ({filter, name: filter, active: filter === (context.filter ?? 'all'),
            counted: filter === 'pending', count: 2})), hasfilters: true, tags: [{tag: 'street', count: 4}], sortable: true, groupmenu: '', ingroup: true,
        blind: false, blindnote: '', canupload: true, upload, progress: null, embedcode: '', ...context}));
    globalThis.Image = class extends EventTarget {};
    const windows = forms();
    answers({get_hotspots: {pins: [], reviews: []}});
    const root = document.getElementById('uniq1');
    await (await load('gallery_controller')).init('uniq1');
    await settle();
    const box = document.querySelector('.lumina-lightbox');
    const find = (selector) => root.querySelector(selector);
    return {
        root, box, windows, find,
        notice: () => find('[data-lumina-region="notice"]').textContent,
        titles: () => [...root.querySelectorAll('.lumina-card-title')].map((one) => one.textContent),
        card: (id) => find(`.lumina-card[data-lumina-item="${id}"]`),
        large: {
            find: (selector) => box.querySelector(selector),
            notice: () => box.querySelector('[data-lumina-region="notice"]').textContent,
            title: () => box.querySelector('.lumina-details-title')?.textContent,
            open: async(id) => click(find(`.lumina-card[data-lumina-item="${id}"] a`)),
        },
    };
};

/** Clicks, and waits until the page is quiet. */
export const click = async(element, times = 1) => {
    for (let round = 0; round < times; round++) {
        element.click();
    }
    await settle();
};

/** Waits for work that takes real time, such as reading a file. */
export const until = async(condition) => {
    for (let round = 0; round < 400 && !condition(); round++) {
        await new Promise((resolve) => setTimeout(resolve, 5));
    }
    await settle();
};

/** Answers the question that is open. */
export const answer = async(yes) => {
    seen.questions.pop().answer(yes);
    await settle();
};
