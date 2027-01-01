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
 * Small helpers: texts, requests and messages.
 *
 * All texts are loaded when the page opens. A message about a lost connection must not need the connection itself.
 *
 * @module     mod_lumina/util
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Config from 'core/config';
import {getStrings} from 'core/str';

const KEYS = [
    'alt_missing', 'copied', 'copylink_manual', 'counter', 'delete_confirm', 'deleted', 'discard', 'discard_question',
    'empty_all', 'empty_filtered', 'empty_mine', 'empty_pending', 'empty_rejected', 'empty_toreview', 'error_connection',
    'error_session', 'error_unknown', 'found', 'link', 'nomorereviews', 'note_question', 'note_saved', 'pin_hint',
    'places_none', 'placesleft_js', 'reply', 'review_saved', 'review_stars', 'saved', 'send_many', 'send_one', 'sent',
    'sent_approval', 'state_compress', 'state_failed', 'state_sending', 'state_sent', 'toobig', 'toomany', 'wrongtype',
    'dismiss', 'approved', 'rejected_done', 'deletenote_confirm',
];

/** @type {number} Milliseconds until a request counts as lost. */
const TIMEOUT = 30000;

/** @type {string[]} Codes of Moodle for a session that has ended or been replaced. */
const SESSION_ERRORS = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror', 'sessiontimeout'];

let texts = null;

/** @type {Set<number>} Pictures whose like is on its way. */
const liking = new Set();

/**
 * Loads all texts once.
 *
 * @returns {Promise<Object>}
 */
export const loadTexts = () => {
    texts = texts ?? getStrings(KEYS.map(key => ({key, component: 'mod_lumina', param: '{$a}'})))
        .then(list => Object.fromEntries(KEYS.map((key, index) => [key, list[index]])));
    return texts;
};

/**
 * A loaded text with its value filled in.
 *
 * @param {Object} all Result of loadTexts()
 * @param {string} key
 * @param {string|number} value
 * @returns {string}
 */
export const fill = (all, key, value = '') => all[key].split('{$a}').join(value);

/**
 * Gets the key of the new session after somebody has logged in again in another tab.
 *
 * The key stands in every page. It is only taken over if the same person has logged in: on a shared computer, a text must
 * not be saved in the name of the next person.
 *
 * @param {string} used Key of the request that failed
 * @returns {Promise<boolean>} Whether there is a new key
 */
const renewKey = async(used) => {
    if (Config.sesskey !== used) {
        // Another request that failed at the same moment was quicker.
        return true;
    }
    try {
        const response = await fetch(window.location.href, {credentials: 'same-origin', signal: AbortSignal.timeout(TIMEOUT)});
        const page = await response.text();
        const key = page.match(/"sesskey":"(\w+)"/)?.[1];
        const user = page.match(/"userId":(\d+)/)?.[1];
        if (!key || key === used || Number(user) !== Number(Config.userId)) {
            return false;
        }
        Config.sesskey = key;
        return true;
    } catch (error) {
        return false;
    }
};

/**
 * Runs a request, and once more with a new key if the session was replaced in the meantime.
 *
 * @param {Function} request Returns a promise and reads the key from core/config
 * @returns {Promise<Object>}
 */
export const withSession = async(request) => {
    const used = Config.sesskey;
    try {
        return await request();
    } catch (error) {
        if (!SESSION_ERRORS.includes(error?.errorcode) || !await renewKey(used)) {
            throw error;
        }
        return request();
    }
};

/**
 * Calls a web service of the plugin. An ended session rejects the promise instead of leaving the page, so that typed
 * text is not lost.
 *
 * @param {string} name Name without "mod_lumina_"
 * @param {Object} args
 * @returns {Promise<Object>}
 */
export const call = (name, args) => withSession(
    () => Ajax.call([{methodname: `mod_lumina_${name}`, args}], true, true, true, TIMEOUT)[0]
);

/**
 * Likes a picture, or takes the like back. A double click counts once.
 *
 * @param {number} cmid
 * @param {Object} item Gets the new state
 * @returns {Promise<boolean>} Whether something has changed
 */
export const toggleLike = async(cmid, item) => {
    if (liking.has(item.id)) {
        return false;
    }
    liking.add(item.id);
    try {
        const answer = await call('toggle_reaction', {cmid, itemid: item.id, type: 'like'});
        item.liked = answer.liked;
        item.likes = answer.likes;
        return true;
    } finally {
        liking.delete(item.id);
    }
};

/**
 * Sentence for people about a failed request.
 *
 * @param {Object} all Result of loadTexts()
 * @param {Object} error
 * @returns {string}
 */
export const explain = (all, error) => {
    if (SESSION_ERRORS.includes(error?.errorcode)) {
        return all.error_session;
    }
    // Errors without a code come from the network or from a server in front of Moodle.
    return error?.errorcode ? (error.message || error.error || all.error_unknown) : all.error_connection;
};

/**
 * Shows a message in its box, and brings it into the window.
 *
 * @param {HTMLElement} root Gallery or large view
 * @param {string} text Plain text, empty to remove the message
 * @param {boolean} bad Whether something went wrong
 * @param {string} dismiss Name of the button that closes the message
 */
export const notify = (root, text, bad = false, dismiss = '') => {
    const box = root.querySelector('[data-lumina-region="notice"]');
    box.replaceChildren();
    box.classList.toggle('is-error', bad);
    if (!text) {
        return;
    }
    const span = document.createElement('span');
    span.textContent = text;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'lumina-iconbutton';
    button.setAttribute('aria-label', dismiss);
    button.innerHTML = '<i class="fa fa-times" aria-hidden="true"></i>';
    button.addEventListener('click', () => box.replaceChildren());
    box.append(span, button);
    reveal(box);
};

/**
 * Scrolls an element into the window if it is outside.
 *
 * @param {HTMLElement} element
 */
export const reveal = (element) => {
    const box = element.getBoundingClientRect();
    if (box.top < 70 || box.bottom > window.innerHeight) {
        element.scrollIntoView({block: box.height > window.innerHeight * 0.7 ? 'start' : 'nearest'});
    }
};

/**
 * What "to the right" means for a row of pictures: forward, or back in languages that are written from right to left.
 *
 * @returns {number} 1 or -1
 */
export const toRight = () => (document.documentElement.dir === 'rtl' ? -1 : 1);

/**
 * Whether the person wants little movement.
 *
 * @returns {boolean}
 */
export const calm = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Finds a part of the page by its name.
 *
 * @param {HTMLElement} root
 * @param {string} name
 * @returns {HTMLElement|null}
 */
export const region = (root, name) => root.querySelector(`[data-lumina-region="${name}"]`);

/**
 * Text as HTML, for the windows of Moodle that take HTML only.
 *
 * @param {string} text
 * @returns {string}
 */
export const escape = (text) => {
    const box = document.createElement('div');
    box.textContent = text;
    return box.innerHTML;
};
