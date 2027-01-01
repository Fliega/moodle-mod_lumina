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
 * The large view: typed texts, notes, slideshow and deletion.
 *
 * @module     mod_lumina/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {key, seen, server, settle, texts, type} from './kit/moodle.mjs';
import {answer, answers, click, note, openGallery, picture, sent} from './site.mjs';

const LIST = [picture(1, 'Harbour'), picture(2, 'Lake'), picture(3, 'Street')];
const pins = [note(5, 'Why so dark?', {replies: [note(6, 'p<0.05 & night')]}), note(7, 'Nice line', {number: 2})];

afterEach(() => mock.timers.reset());

/** Opens the first picture with two notes. */
const open = async(more = {}) => {
    const gallery = await openGallery(LIST.map((item, index) => (index ? {...item} : {...item, ...more})));
    answers({get_hotspots: {pins, reviews: []}});
    await gallery.large.open(1);
    const {find} = gallery.large;
    return {...gallery, field: () => find('#lumina-notetext'), press: (action, place = '') => click(find(`${place} [data-lumina-action="${action}"]`)),
        send: async() => {
            find('.lumina-noteform').requestSubmit();
            await settle();
        }};
};

test('another note does not throw away the one that is being written', async() => {
    const {press, field} = await open();
    await press('reply', '[data-thread="5"]');
    type(field(), 'Because it was night');
    await press('reply', '[data-thread="7"]');
    assert.equal(seen.questions.length, 1);
    await answer(false);
    assert.equal(field().value, 'Because it was night');
    await press('changenote', '[data-note="6"]');
    await answer(true);
    assert.equal(field().value, 'p<0.05 & night');
});

test('a question that is closed without an answer blocks nothing', async() => {
    const {press, field, large, box} = await open();
    await press('reply', '[data-thread="5"]');
    type(field(), 'Half a sentence');
    await press('next');
    // Closed with Escape: Moodle then never answers.
    seen.questions.pop();
    assert.equal(large.title(), 'Harbour');
    answers({manage_hotspot: {pins, reviews: []}});
    large.find('.lumina-noteform').requestSubmit();
    await settle();
    assert.equal(sent('manage_hotspot').length, 1);
    await press('next');
    assert.equal(large.title(), 'Lake');
    await press('close');
    assert.equal(box.hidden, true);
    assert.equal(seen.pending.length, 0);
});

test('a pin can be moved while its note is being written', async() => {
    const {press, field, large, send} = await open();
    await press('pin');
    const cross = large.find('.lumina-crosshair');
    await click(cross);
    type(field(), 'The light comes from here');
    key(cross, 'ArrowRight');
    await click(cross);
    assert.deepEqual([field().value, seen.questions.length], ['The light comes from here', 0]);
    answers({manage_hotspot: {pins, reviews: []}});
    await send();
    const [request] = sent('manage_hotspot');
    assert.deepEqual([request.action, request.x, request.y, request.text], ['add', 52, 50, 'The light comes from here']);
});

for (const [state, message] of [['refused', 'error_connection'], ['down', 'error_connection'], ['loggedout', 'error_session']]) {
    test(`server ${state}: a typed note stays and can be sent again`, async() => {
        const {press, field, large, send} = await open();
        await press('reply', '[data-thread="5"]');
        type(field(), 'n<30 & dark');
        server.state = state;
        await send();
        assert.deepEqual([large.notice(), field().value, seen.signin], [texts[message], 'n<30 & dark', []]);
        server.state = 'ok';
        answers({manage_hotspot: {pins, reviews: []}});
        await send();
        assert.deepEqual([large.notice(), field(), sent('manage_hotspot').at(-1).text], ['', null, 'n<30 & dark']);
    });
}

test('deleting one note keeps another that is being written, and a review', async() => {
    const {press, field, large} = await open({canreview: true});
    type(large.find('#lumina-feedback'), 'The lines lead to the boat');
    await press('reply', '[data-thread="5"]');
    type(field(), 'Because it was night');
    answers({manage_hotspot: {pins: [pins[0]], reviews: []}});
    await press('deletenote', '[data-note="7"]');
    await answer(true);
    assert.equal(large.find('[data-note="7"]'), null);
    assert.deepEqual([field().value, large.find('#lumina-feedback').value], ['Because it was night', 'The lines lead to the boat']);
    assert.ok(field().closest('[data-thread="5"]'));
});

test('saving a review keeps a note that is being written', async() => {
    const {press, field, large} = await open({canreview: true});
    await press('reply', '[data-thread="5"]');
    type(field(), 'Half a note');
    large.find('#lumina-star-4').checked = true;
    type(large.find('#lumina-feedback'), 'The lines lead to the boat');
    answers({toggle_reaction: {liked: false, likes: 2, reviewsdone: 1, complete: false}});
    large.find('.lumina-review').requestSubmit();
    await settle();
    assert.deepEqual([large.notice(), field()?.value], [texts.review_saved, 'Half a note']);
});

test('a note whose picture was left during the deletion does not appear on the next one', async() => {
    const {press, large} = await open();
    let done = null;
    answers({manage_hotspot: () => new Promise((resolve) => {
        done = resolve;
    })});
    await press('deletenote', '[data-note="7"]');
    await answer(true);
    answers({get_hotspots: {pins: [], reviews: []}});
    await press('next');
    done({pins: [pins[0]], reviews: []});
    await settle();
    assert.deepEqual([large.title(), large.find('.lumina-thread')], ['Lake', null]);
});

test('the slideshow ends when somebody writes, and does not ask again and again', async() => {
    const {press, field, large} = await open();
    mock.timers.enable({apis: ['setInterval']});
    await press('play');
    await press('reply', '[data-thread="5"]');
    type(field(), 'Half a sentence');
    for (let round = 0; round < 3; round++) {
        mock.timers.tick(6000);
        await settle();
    }
    assert.deepEqual([seen.questions.length, large.title(), field().value], [0, 'Harbour', 'Half a sentence']);
    assert.equal(large.find('[data-lumina-action="play"]').getAttribute('aria-pressed'), 'false');
});

test('the picture that was asked about is deleted, even if the slideshow has moved on', async() => {
    const {press, large, titles} = await open({canedit: true});
    mock.timers.enable({apis: ['setInterval']});
    await press('play');
    await press('delete');
    mock.timers.tick(6000);
    await settle();
    answers({delete_item: {deleted: true}});
    await answer(true);
    assert.deepEqual(sent('delete_item').map(({itemid}) => itemid), [1]);
    assert.deepEqual([titles(), large.title()], [['Lake', 'Street'], 'Lake']);
});

test('the slideshow waits behind an open window', async() => {
    const {press, large} = await open();
    mock.timers.enable({apis: ['setInterval']});
    await press('play');
    const box = document.createElement('div');
    box.className = 'modal show';
    document.body.append(box);
    mock.timers.tick(6000);
    await settle();
    assert.equal(large.title(), 'Harbour');
    box.remove();
    mock.timers.tick(6000);
    await settle();
    assert.equal(large.title(), 'Lake');
});

test('after a deletion the large view goes on through pictures that are loaded later', async() => {
    const {press, large} = await openGallery([picture(1, 'One', {canedit: true}), picture(2, 'Two')], {hasmore: true, total: 3})
        .then((gallery) => ({...gallery, press: (action) => click(gallery.large.find(`[data-lumina-action="${action}"]`))}));
    await large.open(1);
    answers({delete_item: {deleted: true}, fetch_items: {items: [picture(2, 'Two'), picture(3, 'Three')], total: 2, hasmore: false}});
    await press('delete');
    await answer(true);
    await press('next');
    assert.equal(large.title(), 'Three');
});

test('approving asks before it drops a typed text, and changes the right picture', async() => {
    const {press, field, large, card} = await open({canmoderate: true, pending: true});
    await press('reply', '[data-thread="5"]');
    type(field(), 'Half a sentence');
    await press('approve');
    await answer(false);
    assert.deepEqual([field().value, sent('moderate_item')], ['Half a sentence', []]);
    let done = null;
    answers({moderate_item: {pending: 0}, fetch_items: ({itemid}) => (itemid ? new Promise((resolve) => {
        done = () => resolve({items: [picture(1, 'Harbour, approved')], total: 1, hasmore: false});
    }) : {items: [], total: 0, hasmore: false})});
    await press('approve');
    await answer(true);
    await press('next');
    if (seen.questions.length) {
        await answer(true);
    }
    done();
    await settle();
    assert.equal(large.title(), 'Lake');
    assert.match(card(1).textContent, /Harbour, approved/);
    assert.match(card(2).textContent, /Lake/);
});

test('a form in the large view keeps its text after a lost connection', async() => {
    const {press, windows} = await open({canedit: true});
    await press('edit');
    windows[0].arrive('Old caption');
    windows[0].getFormNode().querySelector('textarea').value = 'New caption';
    windows[0].tell('ERROR', {errorcode: 'servicerequireslogin'});
    windows[0].tell('ERROR', {});
    const alerts = [...windows[0].modal.root.querySelectorAll('[role="alert"]')].map((one) => one.textContent);
    assert.deepEqual([alerts, windows[0].getFormNode().querySelector('textarea').value], [[texts.error_connection], 'New caption']);
});

test('a double click on the heart of the large view counts once, and the card shows it', async() => {
    const {large, card} = await open();
    answers({toggle_reaction: {liked: true, likes: 3}});
    await click(large.find('.lumina-like'), 2);
    assert.equal(sent('toggle_reaction').length, 1);
    assert.equal(card(1).querySelector('[data-lumina-region="likes"]').textContent, '3');
});
