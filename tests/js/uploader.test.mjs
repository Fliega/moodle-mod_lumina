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
 * Adding pictures: files that are refused, connections that break, and pairs.
 *
 * @module     mod_lumina/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {EventTarget} from './kit/dom.mjs';
import {seen, send, settle, texts} from './kit/moodle.mjs';
import {answers, click, openGallery, picture, until} from './site.mjs';

const file = (name, type = 'image/jpeg', size = 20) => new File(['x'.repeat(size)], name, {type});
let posts = [];
let results = [];

/** Sends nothing. Each request takes the next result: an answer, "away" for a lost connection, or "silent" for no answer at all. */
class Request extends EventTarget {
    constructor() {
        super();
        this.upload = new EventTarget();
        this.responseText = '';
    }
    open(method, address) {
        this.address = address;
    }
    send(data) {
        posts.push(Object.fromEntries(data.entries()));
        const result = results.shift();
        if (result !== 'silent') {
            this.responseText = result === 'away' ? '' : typeof result === 'string' ? result : JSON.stringify(result);
            setImmediate(() => this.dispatchEvent(new Event('loadend')));
        }
    }
    abort() {
        this.dispatchEvent(new Event('loadend'));
    }
}

const arrived = (id) => ({item: picture(id, `Picture ${id}`, {own: true}), placesleft: 4});

/** A gallery whose upload panel holds these files. */
const choose = async(files, next = [], context = {}) => {
    const gallery = await openGallery([], context);
    posts = [];
    results = next;
    globalThis.XMLHttpRequest = Request;
    globalThis.createImageBitmap = async() => {
        throw new Error('The browser cannot open this file');
    };
    answers({fetch_items: {items: [picture(8, 'New')], total: 1, hasmore: false}});
    await click(gallery.find('[data-lumina-action="toggleupload"]'));
    const field = gallery.find('[data-lumina-region="input"]');
    field.files = files;
    send(field, 'change');
    await until(() => !seen.pending.length);
    const button = gallery.find('[data-lumina-action="sendupload"]');
    return {...gallery, button, rows: () => [...gallery.root.querySelectorAll('.lumina-queue-row')],
        messages: () => [...gallery.root.querySelectorAll('[data-lumina-region="message"]')].map((one) => one.textContent),
        press: async(times = 1) => {
            await click(button, times);
            await until(() => !seen.pending.length);
        }};
};

afterEach(() => mock.timers.reset());

test('a picture is sent once, also after a double click', async() => {
    const {press, find, notice} = await choose([file('p_0.05-&_<b>.jpg')], [arrived(8), arrived(9)]);
    assert.equal(find('[data-field="title"]').value, 'p 0.05 & <b>');
    await press(2);
    assert.deepEqual(posts.map((one) => [one.title, one.sesskey, one.before]), [['p 0.05 & <b>', 'key', 0]]);
    assert.deepEqual([notice(), find('[data-lumina-region="uploader"]').hidden], [texts.sent, true]);
});

test('files of a wrong kind and too many files are refused before anything is sent', async() => {
    const files = [file('a.gif', 'image/gif'), file('notes.pdf', 'application/pdf'), ...[1, 2, 3, 4, 5, 6].map((number) => file(`${number}.jpg`))];
    const {rows, notice} = await choose(files);
    assert.equal(rows().length, 5);
    assert.equal(notice(), `${texts.wrongtype} ${texts.toomany.replace('{$a}', 5)}`);
});

test('a file that is too large stays in the list with the reason, the others are sent', async() => {
    const {press, rows, messages} = await choose([file('big.jpg', 'image/jpeg', 2000), file('small.jpg')], [arrived(8)]);
    await press();
    assert.equal(posts.length, 1);
    assert.deepEqual([rows().length, messages()], [1, [texts.toobig.replace('{$a}', '1 KB')]]);
});

for (const [name, result, message] of [
    ['a lost connection', 'away', 'error_connection'], ['an error page', '<html>502</html>', 'error_connection'],
    ['an ended login', {errorcode: 'servicerequireslogin', error: 'Log in'}, 'error_session'],
]) {
    test(`${name}: the file stays with its texts and can be sent again`, async() => {
        const {press, rows, messages, find} = await choose([file('lake.jpg')], [result, arrived(8)]);
        find('[data-field="caption"]').value = 'n<30 & calm';
        await press();
        assert.deepEqual([messages(), find('[data-field="caption"]').value], [[texts[message]], 'n<30 & calm']);
        await press();
        assert.deepEqual([rows().length, posts.map(({caption}) => caption)], [0, ['n<30 & calm', 'n<30 & calm']]);
    });
}

test('a refusal of the server is shown in its words', async() => {
    const {press, messages} = await choose([file('lake.jpg')], [{errorcode: 'error_type', error: texts.error_type}]);
    await press();
    assert.deepEqual(messages(), [texts.error_type]);
});

test('a server that says nothing for a minute is given up', async() => {
    const {button, messages} = await choose([file('lake.jpg')], ['silent']);
    mock.timers.enable({apis: ['setTimeout']});
    button.click();
    await settle(40);
    assert.equal(posts.length, 1);
    mock.timers.tick(59000);
    await settle();
    assert.deepEqual(messages(), ['']);
    mock.timers.tick(1000);
    await settle();
    assert.deepEqual([messages(), button.disabled], [[texts.error_connection], false]);
});

const before = () => posts.map((one) => one.before);

test('a pair: the first picture is the "before" of the second', async() => {
    const {press, find} = await choose([file('old.jpg'), file('new.jpg')], [arrived(8), arrived(9)]);
    find('[data-lumina-region="pair"]').checked = true;
    await press();
    assert.deepEqual(before(), [0, 8]);
});

test('a pair stays a pair when its second picture has to be sent again', async() => {
    const {press, find, rows} = await choose([file('old.jpg'), file('new.jpg')], [arrived(8), 'away', arrived(9)]);
    find('[data-lumina-region="pair"]').checked = true;
    await press();
    assert.equal(rows().length, 1);
    await press();
    assert.deepEqual(before(), [0, 8, 8]);
});

test('without its first picture, the second of a pair is not sent alone', async() => {
    const {press, find, rows} = await choose([file('old.jpg'), file('new.jpg')], ['away', arrived(8), arrived(9)]);
    find('[data-lumina-region="pair"]').checked = true;
    await press();
    assert.deepEqual([before(), rows().length, find('[data-lumina-region="pair"]').checked], [[0], 2, true]);
    await press();
    assert.deepEqual(before(), [0, 0, 8]);
});
