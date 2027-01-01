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
 * Upload panel: choosing files, making them smaller in the browser, texts, and sending them one after the other.
 *
 * @module     mod_lumina/uploader
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import Pending from 'core/pending';
import {renderForPromise, runTemplateJS} from 'core/templates';
import {read as readExif} from './exif';
import {explain, fill, notify, region, reveal, withSession} from './util';

/** @type {number} Milliseconds without any progress until an upload counts as lost. */
const STALL = 60000;
/** @type {number} Most files that wait at once. */
const MAX_QUEUE = 30;

/**
 * Error with a text that can be shown as it is.
 *
 * @param {string} text
 * @return {Error}
 */
const refusal = (text) => Object.assign(new Error(text), {local: text});

/**
 * Makes a photo smaller. WebP is used where the browser can write it, else JPEG.
 *
 * @param {File} file
 * @param {number} edge Longest edge in pixels
 * @param {string[]} types Types the server takes. Other files, such as HEIC, are always written anew
 * @returns {Promise<Blob>} The file itself if it is small already
 */
const compress = async(file, edge, types) => {
    const bitmap = await createImageBitmap(file, {imageOrientation: 'from-image'});
    const scale = Math.min(1, edge / Math.max(bitmap.width, bitmap.height));
    const known = types.includes(file.type);
    if (scale === 1 && file.size < 1500000 && known) {
        bitmap.close();
        return file;
    }
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    const context = canvas.getContext('2d');
    context.imageSmoothingQuality = 'high';
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    const write = (type) => new Promise(resolve => canvas.toBlob(resolve, type, 0.88));
    let blob = await write('image/webp');
    if (blob?.type !== 'image/webp') {
        // JPEG has no transparency, so only photos are written that way.
        blob = file.type === 'image/jpeg' || !known ? await write('image/jpeg') : blob;
    }
    return blob && (blob.size < file.size || !known) ? blob : file;
};

/** Upload panel of a gallery. */
export default class Uploader {
    /**
     * Prepares the panel.
     *
     * @param {HTMLElement} root The panel
     * @param {HTMLElement} gallery Element of the gallery, shows messages
     * @param {Object} texts
     * @param {Function} onadded Called with the last picture after a round of uploads
     */
    constructor(root, gallery, texts, onadded) {
        this.root = root;
        this.gallery = gallery;
        this.texts = texts;
        this.onadded = onadded;
        this.places = Number(root.dataset.places);
        this.rows = [];
        this.counter = 0;
        this.busy = false;
        this.queue = region(root, 'queue');
        this.input = region(root, 'input');
        this.listen();
        this.refresh();
    }

    /** Connects the buttons and the drop zone. */
    listen() {
        const drop = region(this.root, 'drop');
        this.root.addEventListener('click', (event) => {
            const action = event.target.closest('[data-lumina-action]')?.dataset.luminaAction;
            if (action === 'choose') {
                this.input.click();
            } else if (action === 'cancelupload') {
                this.clear();
                this.toggle(false);
            } else if (action === 'sendupload') {
                this.send();
            } else if (action === 'removerow') {
                this.remove(event.target.closest('.lumina-queue-row').dataset.key);
            }
        });
        this.input.addEventListener('change', () => {
            this.add([...this.input.files]);
            this.input.value = '';
        });
        region(this.root, 'pair').addEventListener('change', () => this.label());
        // The whole gallery takes dropped files, not only the box that asks for them.
        ['dragenter', 'dragover'].forEach(name => this.gallery.addEventListener(name, (event) => {
            if ([...event.dataTransfer?.types ?? []].includes('Files')) {
                event.preventDefault();
                this.toggle(true);
                drop.classList.add('is-over');
            }
        }));
        ['dragleave', 'drop'].forEach(name => this.gallery.addEventListener(name, (event) => {
            if (name === 'drop' || !this.gallery.contains(event.relatedTarget)) {
                drop.classList.remove('is-over');
            }
        }));
        this.gallery.addEventListener('drop', (event) => {
            if (event.dataTransfer?.files.length) {
                event.preventDefault();
                this.add([...event.dataTransfer.files]);
            }
        });
        window.addEventListener('beforeunload', (event) => {
            if (this.busy) {
                event.preventDefault();
            }
        });
    }

    /**
     * Opens or closes the panel.
     *
     * @param {boolean} open
     */
    toggle(open) {
        if (this.root.hidden === !open) {
            return;
        }
        this.root.hidden = !open;
        const button = this.gallery.querySelector('[data-lumina-action="toggleupload"]');
        button?.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            reveal(this.root);
            this.root.querySelector('[data-lumina-action="choose"]').focus({preventScroll: true});
        } else {
            button?.focus({preventScroll: true});
        }
    }

    /**
     * Adds files to the queue.
     *
     * @param {File[]} files
     */
    async add(files) {
        const pending = new Pending('mod_lumina/uploader:add');
        const types = this.root.dataset.types.split(',');
        // Browsers that can open other photos (HEIC in Safari) turn them into a type the server knows.
        const good = files.filter(file => file.type.startsWith('image/') && !/svg|gif/.test(file.type));
        const room = Math.min(this.places, MAX_QUEUE) - this.rows.length;
        const problems = [];
        if (good.length < files.length) {
            problems.push(this.texts.wrongtype);
        }
        if (good.length > room) {
            problems.push(fill(this.texts, 'toomany', Math.max(0, room + this.rows.length)));
        }
        notify(this.gallery, problems.join(' '), true, this.texts.dismiss);
        try {
            for (const file of good.slice(0, Math.max(0, room))) {
                await this.addRow(file, types);
            }
        } catch (error) {
            notify(this.gallery, explain(this.texts, error), true, this.texts.dismiss);
        }
        this.refresh();
        pending.resolve();
    }

    /**
     * Adds one file to the queue.
     *
     * @param {File} file
     * @param {string[]} types Types the server takes
     */
    async addRow(file, types) {
        const key = String(++this.counter);
        const title = file.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim();
        const {html, js} = await renderForPromise('mod_lumina/upload_row', {key, name: file.name, title});
        this.queue.insertAdjacentHTML('beforeend', html);
        runTemplateJS(js);
        const element = this.queue.lastElementChild;
        const url = URL.createObjectURL(file);
        const preview = document.createElement('img');
        preview.alt = '';
        preview.src = url;
        element.querySelector('.lumina-queue-preview').prepend(preview);
        this.rows.push({key, file, element, url, types, sent: null});
    }

    /**
     * Takes a file out of the queue.
     *
     * @param {string} key
     */
    remove(key) {
        const row = this.rows.find(entry => entry.key === key);
        if (!row || this.busy) {
            return;
        }
        URL.revokeObjectURL(row.url);
        row.element.remove();
        this.rows = this.rows.filter(entry => entry !== row);
        this.refresh();
        this.root.querySelector('[data-lumina-action="choose"]').focus({preventScroll: true});
    }

    /** Empties the queue. */
    clear() {
        if (!this.busy) {
            [...this.rows].forEach(row => this.remove(row.key));
        }
    }

    /** Shows what fits the present queue. */
    refresh() {
        const open = this.rows.filter(row => !row.sent).length;
        const full = this.places < 1;
        this.root.classList.toggle('has-queue', this.rows.length > 0);
        region(this.root, 'foot').hidden = !this.rows.length;
        const pairbox = region(this.root, 'pairbox');
        pairbox.hidden = this.rows.length !== 2 || open !== 2;
        if (pairbox.hidden) {
            region(this.root, 'pair').checked = false;
        }
        this.root.querySelector('[data-lumina-action="choose"]').disabled = full || this.busy;
        this.root.querySelector('[data-lumina-action="cancelupload"]').disabled = this.busy;
        const places = region(this.root, 'places');
        if (places) {
            places.textContent = full ? this.texts.places_none : fill(this.texts, 'placesleft_js', this.places);
        }
        this.label();
    }

    /** Names the button after the number of files. */
    label() {
        const open = this.rows.filter(row => !row.sent).length;
        const button = this.root.querySelector('[data-lumina-action="sendupload"]');
        button.textContent = open === 1 ? this.texts.send_one : fill(this.texts, 'send_many', open);
        button.disabled = this.busy || !open;
    }

    /** Sends all files. Files that fail stay in the queue with the reason, and can be sent again. */
    async send() {
        if (this.busy) {
            return;
        }
        const pending = new Pending('mod_lumina/uploader:send');
        const pair = region(this.root, 'pair').checked;
        let last = null;
        this.busy = true;
        this.refresh();
        for (const row of this.rows.filter(entry => !entry.sent)) {
            if (pair && last) {
                // The first file of a pair is the "before" of the second, also when that one has to be sent again.
                row.before = last.id;
            }
            const item = await this.sendRow(row, row.before ?? 0);
            last = item ?? last;
            if (pair && !item) {
                // Without its first file the second would arrive as a single picture.
                break;
            }
        }
        this.busy = false;
        const failed = this.rows.filter(row => !row.sent);
        this.rows.filter(row => row.sent).forEach(row => this.remove(row.key));
        this.refresh();
        if (!failed.length) {
            this.toggle(false);
        }
        if (last) {
            await this.onadded(last);
            notify(this.gallery, last.pending ? this.texts.sent_approval : this.texts.sent, false, this.texts.dismiss);
        } else if (failed.length) {
            reveal(failed[0].element);
        }
        pending.resolve();
    }

    /**
     * Sends one file.
     *
     * @param {Object} row
     * @param {number} before Id of the picture shown as "before", or 0
     * @returns {Promise<Object|null>} The new picture, null if it failed
     */
    async sendRow(row, before) {
        const state = region(row.element, 'state');
        const message = region(row.element, 'message');
        const progress = region(row.element, 'progress');
        row.element.classList.remove('is-failed');
        message.textContent = '';
        progress.hidden = false;
        try {
            state.textContent = this.texts.state_compress;
            const data = await this.pack(row, before);
            state.textContent = this.texts.state_sending;
            const answer = await withSession(() => this.post(data, share => {
                progress.firstElementChild.style.width = `${Math.round(share * 100)}%`;
            }));
            state.textContent = this.texts.state_sent;
            row.sent = answer.item;
            this.places = answer.placesleft;
            return answer.item;
        } catch (error) {
            state.textContent = this.texts.state_failed;
            row.element.classList.add('is-failed');
            progress.hidden = true;
            message.textContent = error.local ?? explain(this.texts, error);
            return null;
        }
    }

    /**
     * Prepares the data of a file.
     *
     * @param {Object} row
     * @param {number} before
     * @returns {Promise<FormData>}
     */
    async pack(row, before) {
        const data = new FormData();
        const keep = region(this.root, 'keepfull')?.checked && row.types.includes(row.file.type);
        let blob = row.file;
        if (!keep) {
            try {
                blob = await compress(row.file, Number(this.root.dataset.maxedge), row.types);
            } catch (error) {
                // The browser cannot open the file. The server decides whether it can.
                blob = row.file;
            }
        }
        if (!row.types.includes(blob.type)) {
            throw refusal(this.texts.wrongtype);
        }
        if (blob.size > Number(this.root.dataset.maxbytes)) {
            throw refusal(fill(this.texts, 'toobig', this.root.dataset.maxsize));
        }
        if (this.root.dataset.exif) {
            data.append('exif', JSON.stringify(await readExif(row.file)));
        }
        row.element.querySelectorAll('[data-field]').forEach(field => data.append(field.dataset.field, field.value));
        data.append('id', this.gallery.dataset.cmid);
        data.append('before', before);
        data.append('picture', blob, 'picture');
        return data;
    }

    /**
     * Sends data and reports the progress, which fetch cannot do.
     *
     * @param {FormData} data
     * @param {Function} onprogress Called with a share from 0 to 1
     * @returns {Promise<Object>}
     */
    post(data, onprogress) {
        return new Promise((resolve, reject) => {
            const request = new XMLHttpRequest();
            let timer = 0;
            const alive = () => {
                clearTimeout(timer);
                timer = setTimeout(() => request.abort(), STALL);
            };
            request.open('POST', `${Config.wwwroot}/mod/lumina/upload.php`);
            request.upload.addEventListener('progress', (event) => {
                alive();
                if (event.lengthComputable) {
                    onprogress(event.loaded / event.total);
                }
            });
            request.addEventListener('loadend', () => {
                clearTimeout(timer);
                let answer = null;
                try {
                    answer = JSON.parse(request.responseText);
                } catch (error) {
                    // An error page of a server in front of Moodle, or no answer at all.
                    reject({});
                    return;
                }
                if (answer.item) {
                    resolve(answer);
                } else {
                    reject({errorcode: answer.errorcode, message: answer.error});
                }
            });
            // Set here and not in pack(): a second try after a new login needs the new key.
            data.set('sesskey', Config.sesskey);
            alive();
            request.send(data);
        });
    }
}
