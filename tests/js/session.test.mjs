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
 * Requests after an ended login, and with a server that is away, slow or broken.
 *
 * @module     mod_lumina/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, modules, page, refusal, seen, server, settle, texts} from './kit/moodle.mjs';
import {answers, sent} from './site.mjs';

const start = async() => {
    page();
    const util = await load('util');
    return {...util, all: await util.loadTexts()};
};
const config = () => globalThis.stubsOfMoodle('core/config');

afterEach(() => mock.timers.reset());

test('every module loads', async() => {
    for (const name of modules()) {
        page();
        assert.ok(await load(name), name);
    }
});

for (const [state, key] of [['refused', 'error_connection'], ['down', 'error_connection'], ['garbage', 'error_connection'], ['loggedout', 'error_session']]) {
    test(`server ${state}: a sentence for people, and the page stays`, async() => {
        const {call, explain, all} = await start();
        server.state = state;
        const error = await call('get_hotspots', {}).then(() => null, (reason) => reason);
        assert.equal(explain(all, error), texts[key]);
        assert.deepEqual([seen.signin, seen.went], [[], []]);
    });
}

test('a server that never answers is given up after half a minute', async() => {
    const {call, explain, all} = await start();
    mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    let error = null;
    call('get_hotspots', {}).catch((reason) => {
        error = reason;
    });
    await settle();
    mock.timers.tick(29000);
    await settle();
    assert.equal(error, null);
    mock.timers.tick(1000);
    await settle();
    assert.equal(explain(all, error), texts.error_connection);
});

test('a refusal keeps its own words', async() => {
    const {call, explain, all} = await start();
    answers({manage_hotspot: refusal('error_toomanynotes', 'You have written 40 notes')});
    await assert.rejects(call('manage_hotspot', {}), (error) => explain(all, error) === 'You have written 40 notes');
});

/** Somebody has logged in again in another tab: requests with the old key are refused. */
const relogin = (userid = 3) => {
    const old = config().sesskey;
    server.answers({
        'mod_lumina_': () => {
            if (config().sesskey === old) {
                throw refusal('invalidsesskey');
            }
            return {done: true};
        },
        'page.php': `M.cfg = {"sesskey":"fresh1","userId":${userid}}`,
    });
};

test('after a new login the request is sent once more with the new key', async() => {
    const {call} = await start();
    relogin();
    assert.deepEqual(await call('manage_hotspot', {text: 'p<0.05'}), {done: true});
    assert.deepEqual(sent('manage_hotspot'), [{text: 'p<0.05'}, {text: 'p<0.05'}]);
});

test('two requests that fail at the same moment after a new login both go through', async() => {
    const {call} = await start();
    relogin();
    assert.deepEqual(await Promise.all([call('toggle_reaction', {}), call('manage_hotspot', {})]), [{done: true}, {done: true}]);
});

test('a request that fails later, when the new key is already in place, goes through as well', async() => {
    const {withSession} = await start();
    config().sesskey = 'old';
    let tries = 0;
    const result = await withSession(async() => {
        if (++tries === 1) {
            config().sesskey = 'fresh1';
            throw refusal('invalidsesskey');
        }
        return 'saved';
    });
    assert.deepEqual([result, server.requests], ['saved', []]);
});

test('nothing is sent in the name of the next person at the same computer', async() => {
    const {call} = await start();
    relogin(44);
    await assert.rejects(call('manage_hotspot', {}), {errorcode: 'invalidsesskey'});
    assert.deepEqual([sent('manage_hotspot').length, config().sesskey], [1, 'key']);
});
