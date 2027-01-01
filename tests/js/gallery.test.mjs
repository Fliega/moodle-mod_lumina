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
 * The page of a gallery: finding, liking and approving pictures.
 *
 * @module     mod_lumina/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, seen, server, settle, texts, type} from './kit/moodle.mjs';
import {answers, click, openGallery, picture, sent} from './site.mjs';

const HARBOUR = picture(1, 'A & <b>Harbour</b>');
const LAKE = picture(2, 'Lake, p<0.05');

test('a double click on the heart likes a picture once', async() => {
    const {card} = await openGallery([HARBOUR]);
    answers({toggle_reaction: {liked: true, likes: 3}});
    await click(card(1).querySelector('.lumina-like'), 2);
    assert.equal(sent('toggle_reaction').length, 1);
    assert.deepEqual([card(1).querySelector('[data-lumina-region="likes"]').textContent, card(1).querySelector('.lumina-like').getAttribute('aria-pressed')], ['3', 'true']);
    answers({toggle_reaction: {liked: false, likes: 2}});
    await click(card(1).querySelector('.lumina-like'));
    assert.equal(sent('toggle_reaction').length, 2);
});

test('a like without a connection says so, and the next click works', async() => {
    const {card, notice} = await openGallery([HARBOUR]);
    server.state = 'refused';
    await click(card(1).querySelector('.lumina-like'));
    assert.equal(notice(), texts.error_connection);
    server.state = 'ok';
    answers({toggle_reaction: {liked: true, likes: 3}});
    await click(card(1).querySelector('.lumina-like'));
    assert.equal(card(1).querySelector('[data-lumina-region="likes"]').textContent, '3');
});

test('names with signs of HTML arrive as text', async() => {
    const {titles, find} = await openGallery([HARBOUR, LAKE]);
    answers({fetch_items: {items: [LAKE, HARBOUR], total: 2, hasmore: false}});
    choose(find('[data-lumina-region="sort"]'), 'oldest');
    await settle();
    assert.deepEqual(titles(), ['Lake, p<0.05', 'A & <b>Harbour</b>']);
});

test('only the answer to the newest search counts', async() => {
    const {titles, find} = await openGallery([HARBOUR, LAKE]);
    const waiting = [];
    answers({fetch_items: () => new Promise((resolve) => waiting.push(resolve))});
    await click(find('[data-filter="mine"]'));
    await click(find('[data-tag="street"]'));
    waiting[1]({items: [LAKE], total: 1, hasmore: false});
    await settle();
    waiting[0]({items: [HARBOUR], total: 1, hasmore: false});
    await settle();
    assert.deepEqual(titles(), ['Lake, p<0.05']);
});

test('a search that fails keeps the old list and the old buttons', async() => {
    const {titles, find, notice} = await openGallery([HARBOUR]);
    server.state = 'down';
    await click(find('[data-filter="mine"]'));
    assert.deepEqual([titles(), notice()], [['A & <b>Harbour</b>'], texts.error_connection]);
    assert.equal(find('[data-filter="all"]').getAttribute('aria-pressed'), 'true');
});

test('more pictures: none twice, and after an error the button can be pressed again', async() => {
    const {titles, find, notice} = await openGallery([HARBOUR], {hasmore: true, total: 2});
    server.state = 'refused';
    await click(find('[data-lumina-action="more"]'));
    assert.deepEqual([notice(), find('[data-lumina-region="more"]').hidden], [texts.error_connection, false]);
    server.state = 'ok';
    answers({fetch_items: {items: [HARBOUR, LAKE], total: 2, hasmore: false}});
    await click(find('[data-lumina-action="more"]'));
    assert.deepEqual([titles(), find('[data-lumina-region="more"]').hidden], [['A & <b>Harbour</b>', 'Lake, p<0.05'], true]);
});

const waiting = (id, title) => picture(id, title, {pending: true, canmoderate: true, canrespond: false});

test('a reason typed for a rejection survives a lost connection', async() => {
    const {card, windows, notice} = await openGallery([waiting(1, 'One'), waiting(2, 'Two')], {filter: 'pending'});
    await click(card(1).querySelector('[data-lumina-action="reject"]'));
    const [form] = windows;
    form.arrive();
    const field = form.getFormNode().querySelector('textarea');
    type(field, 'Please take a photo without faces');
    assert.equal(form.tell('ERROR', {}), true);
    assert.ok(form.modal.isVisible());
    assert.deepEqual([form.modal.root.querySelector('[role="alert"]').textContent, form.getFormNode().querySelector('textarea').value, form.buttons],
        [texts.error_connection, 'Please take a photo without faces', 1]);
    assert.equal(notice(), '');
    answers({fetch_items: {items: [], total: 1, hasmore: false}});
    form.tell('FORM_SUBMITTED', {});
    await settle();
    assert.equal(card(1), null);
});

test('a window whose form could not be loaded closes, and the page tells why', async() => {
    const {card, windows, notice} = await openGallery([waiting(1, 'One')], {filter: 'pending'});
    await click(card(1).querySelector('[data-lumina-action="reject"]'));
    windows[0].tell('ERROR', {});
    assert.deepEqual([windows[0].modal.isVisible(), notice()], [false, texts.error_connection]);
});

test('a picture is approved once, also when the list has changed meanwhile', async() => {
    const {card, find, notice, titles} = await openGallery([waiting(1, 'One'), waiting(2, 'Two')], {filter: 'pending'});
    let done = null;
    answers({moderate_item: () => new Promise((resolve) => {
        done = resolve;
    }), fetch_items: {items: [waiting(2, 'Two')], total: 1, hasmore: false}});
    await click(card(1).querySelector('[data-lumina-action="approve"]'), 2);
    await click(find('[data-tag="street"]'));
    done({pending: 1});
    await settle();
    assert.deepEqual([sent('moderate_item').length, titles(), notice()], [1, ['Two'], '']);
    assert.equal(seen.pending.length, 0);
});
