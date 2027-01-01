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
/**
 * Galleries inside of a text: each one has its own pictures, and links keep working without the scripts.
 *
 * @module     mod_lumina/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {EventTarget} from './kit/dom.mjs';
import {key, load, page, seen, server, settle, stub, template} from './kit/moodle.mjs';
import {answers, click, picture, sent} from './site.mjs';

/**
 * A page with these galleries; each is a list of pictures and the number of its activity, 0 for pictures of the text itself.
 * A function at the end changes the page before the scripts start.
 */
const open = async(...galleries) => {
    const prepare = typeof galleries.at(-1) === 'function' ? galleries.pop() : null;
    page(galleries.map(([items, cmid]) => template('embed', {cmid, title: 'Pictures', itemsjson: JSON.stringify(items), items, masonry: true})).join(''));
    prepare?.();
    globalThis.Image = class extends EventTarget {};
    answers({get_hotspots: {pins: [], reviews: []}});
    const roots = [...document.querySelectorAll('.lumina-embed')];
    const {init} = await load('embed');
    roots.forEach((root, index) => {
        root.id = `embed${index}`;
        init(root.id);
        // A filter can announce the same text twice.
        init(root.id);
    });
    const box = () => document.querySelector('.lumina-lightbox');
    return {roots, box, link: (root, id) => roots[root].querySelector(`[data-lumina-item="${id}"] a`),
        counter: () => box().querySelector('[data-lumina-region="counter"]').textContent};
};

test('the large view of a gallery goes only through its own pictures', async() => {
    const {roots, box, link, counter} = await open([[picture(1, 'Harbour'), picture(2, 'Lake, p<0.05')], 5], [[picture(7, 'Street')], 6]);
    await click(link(1, 7));
    assert.deepEqual([counter(), sent('get_hotspots')], ['Picture 1 / 1', [{cmid: 6, itemid: 7}]]);
    key(document.body, 'Escape');
    assert.equal(box().hidden, true);
    await click(link(0, 1));
    key(document.body, 'ArrowRight');
    await settle();
    assert.deepEqual([counter(), sent('get_hotspots').at(-1)], ['Picture 2 / 2', {cmid: 5, itemid: 2}]);
    assert.equal(box().querySelector('.lumina-details-title').textContent, 'Lake, p<0.05');
    assert.deepEqual([document.querySelectorAll('.lumina-lightbox').length, roots.length], [1, 2]);
});

test('pictures of a text ask the server for nothing and have no notes', async() => {
    const {box, link} = await open([[picture(1, 'First'), picture(2, 'Second')], 0]);
    server.state = 'refused';
    await click(link(0, 2));
    assert.deepEqual([server.requests, box().querySelector('[data-lumina-action="pin"]').hidden, seen.exceptions], [[], true, []]);
});

test('with a modifier key the browser opens the picture itself', async() => {
    const {box, link} = await open([[picture(1, 'First')], 0]);
    link(0, 1).dispatchEvent(new window.MouseEvent('click', {bubbles: true, cancelable: true, ctrlKey: true}));
    await settle();
    assert.equal(box(), null);
});

test('without a connection for the large view, the link opens the picture', async() => {
    const broken = () => stub('core/templates', {...globalThis.stubsOfMoodle('core/templates'), renderForPromise: async() => {
        throw new TypeError('Failed to fetch');
    }});
    const {link} = await open([[picture(1, 'First')], 0], broken);
    await click(link(0, 1));
    assert.deepEqual([seen.went, seen.pending.length], [['https://moodle.test/stage/1'], 0]);
});
