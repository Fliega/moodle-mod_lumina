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
 * The large view: zoom, moving, swiping, keys, slideshow, camera settings, notes and reviews.
 *
 * One view serves the whole page, whether a picture was opened in a gallery, in a text or on a course page. Whoever
 * opens it hands over the list of pictures and functions that keep the page behind up to date.
 *
 * @module     mod_lumina/lightbox
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import ModalForm from 'core_form/modalform';
import Pending from 'core/pending';
import {deleteCancelPromise} from 'core/notification';
import {getString} from 'core/str';
import {renderForPromise, replaceNodeContents} from 'core/templates';
import {trapFocus, untrapFocus} from 'core/local/aria/focuslock';
import {init as initCompare} from './compare';
import Hotspots from './hotspots';
import {call, calm, escape, explain, fill, loadTexts, notify, region, toggleLike, toRight} from './util';

/** @type {number} Largest zoom. */
const MAX_ZOOM = 6;
/** @type {number} Milliseconds each picture of a slideshow is shown. */
const SLIDE = 6000;

/** The large view. */
class Lightbox {
    /**
     * Takes over the element.
     *
     * @param {HTMLElement} root
     * @param {Object} texts
     */
    constructor(root, texts) {
        this.root = root;
        this.texts = texts;
        this.view = region(root, 'view');
        this.panel = region(root, 'panel');
        this.pointers = new Map();
        this.items = [];
        this.index = 0;
        this.zoom = 1;
        this.x = 0;
        this.y = 0;
        this.hotspots = new Hotspots(root, texts, {
            changed: item => this.options.changed?.(item),
            reviewed: (item, answer) => this.options.reviewed?.(item, answer),
            hint: text => this.hint(text),
            openpanel: () => this.togglePanel(true),
            stopped: () => this.press('pin', false),
        });
        this.listen();
    }

    /** Connects buttons, keys and pointers. */
    listen() {
        this.root.addEventListener('click', (event) => {
            const button = event.target.closest('[data-lumina-action]');
            if (button) {
                this.act(button.dataset.luminaAction, button);
            }
        });
        document.addEventListener('keydown', (event) => this.key(event));
        this.view.addEventListener('pointerdown', (event) => this.down(event));
        this.view.addEventListener('pointermove', (event) => this.move(event));
        ['pointerup', 'pointercancel'].forEach(name => this.view.addEventListener(name, (event) => this.up(event)));
        this.view.addEventListener('wheel', (event) => {
            if (!this.comparing) {
                event.preventDefault();
                this.zoomTo(this.zoom * Math.exp(-event.deltaY / 400), event.clientX, event.clientY);
            }
        }, {passive: false});
        new ResizeObserver(() => this.fit()).observe(this.view);
    }

    /**
     * Opens the view.
     *
     * @param {Object[]} items
     * @param {number} index
     * @param {Object} options cmid, changed(item), removed(item), reviewed(item, answer), tag(name), more()
     */
    async open(items, index, options) {
        this.items = items;
        this.options = options;
        this.opener = document.activeElement;
        this.root.hidden = false;
        document.body.classList.add('lumina-locked');
        trapFocus(this.root);
        this.root.querySelector('[data-lumina-action="close"]').focus({preventScroll: true});
        await this.show(index);
    }

    /**
     * Whether the view is open.
     *
     * @returns {boolean}
     */
    get isopen() {
        return !this.root.hidden;
    }

    /**
     * The picture on the stage.
     *
     * @returns {Object}
     */
    get item() {
        return this.items[this.index];
    }

    /** Closes the view and returns to the picture that was open last. */
    close() {
        this.play(false);
        this.hotspots.stop();
        untrapFocus();
        this.root.hidden = true;
        this.view.replaceChildren();
        document.body.classList.remove('lumina-locked');
        const last = this.options.find?.(this.item);
        (last ?? this.opener)?.focus();
    }

    /**
     * Leaves the picture, after a question if a text has not been saved.
     *
     * @param {Function} next
     */
    async leave(next) {
        if (this.hotspots.unsaved) {
            try {
                await deleteCancelPromise(this.texts.discard, this.texts.discard_question, this.texts.discard);
            } catch (error) {
                return;
            }
        }
        next();
    }

    /**
     * Shows a picture of the list.
     *
     * @param {number} index
     */
    async show(index) {
        const pending = new Pending('mod_lumina/lightbox:show');
        this.index = Math.max(0, Math.min(this.items.length - 1, index));
        const item = this.item;
        notify(this.root, '');
        this.root.scrollTop = 0;
        this.panel.scrollTop = 0;
        region(this.root, 'counter').textContent = this.texts.counter
            .replace('{$a}', `${this.index + 1} / ${this.items.length}`);
        if (!this.options.cmid && !item.caption && item.title) {
            // Pictures of a text have no panel. Their name stands beside the number.
            region(this.root, 'counter').textContent += `: ${item.title}`;
        }
        this.root.querySelector('[data-lumina-action="prev"]').disabled = this.index === 0;
        const last = this.index === this.items.length - 1;
        this.root.querySelector('[data-lumina-action="next"]').disabled = last && !this.options.more;
        this.button('pin').hidden = !this.options.cmid || !item.canrespond;
        this.button('togglepins').hidden = true;
        this.button('togglecompare').hidden = !item.before;
        this.togglePanel(Boolean(this.options.cmid || item.caption) && !this.playing);
        this.button('panel').hidden = !this.options.cmid && !item.caption;
        await this.stage(Boolean(item.before) && !this.playing);
        try {
            const notes = this.hotspots.show(item, this.options.cmid, this.canvas);
            await this.details();
            await notes;
        } catch (error) {
            notify(this.root, explain(this.texts, error), true, this.texts.dismiss);
        }
        this.preload();
        pending.resolve();
    }

    /**
     * Puts the picture on the stage.
     *
     * @param {boolean} comparing Show it together with its "before"
     */
    async stage(comparing) {
        const item = this.item;
        this.comparing = comparing;
        this.zoom = 1;
        this.x = 0;
        this.y = 0;
        const canvas = document.createElement('div');
        canvas.className = 'lumina-canvas is-entering';
        if (comparing) {
            try {
                const {html} = await renderForPromise('mod_lumina/compare_slider', item);
                canvas.innerHTML = html;
            } catch (error) {
                this.comparing = false;
            }
        }
        if (!this.comparing) {
            const image = document.createElement('img');
            image.alt = item.alt;
            image.draggable = false;
            image.src = item.stage;
            image.addEventListener('load', () => {
                // Pictures from texts come without a size.
                if (item.measured === false) {
                    item.width = image.naturalWidth || item.width;
                    item.height = image.naturalHeight || item.height;
                    this.fit();
                }
            }, {once: true});
            canvas.append(image);
        }
        if (this.item !== item) {
            return;
        }
        this.view.replaceChildren(canvas);
        this.canvas = canvas;
        this.canvas.classList.toggle('is-moving', Boolean(this.playing) && !calm());
        this.press('togglecompare', this.comparing);
        this.root.querySelectorAll('.is-zoom').forEach(button => {
            button.disabled = this.comparing;
        });
        this.button('pin').disabled = this.comparing;
        this.fit();
        if (this.comparing) {
            initCompare(canvas.firstElementChild, item, () => this.item === item && this.fit());
        }
    }

    /** Gives the picture the largest size that fits. */
    fit() {
        if (!this.canvas || !this.isopen) {
            return;
        }
        const {width, height} = this.item;
        // Small pictures are enlarged a little, but not until they are a blur.
        const limit = this.comparing ? Infinity : 1.5;
        const scale = Math.min(this.view.clientWidth / width, this.view.clientHeight / height, limit);
        this.canvas.style.width = `${width * scale}px`;
        this.canvas.style.height = `${height * scale}px`;
        this.apply();
    }

    /** Hands zoom and position to the style sheet, and keeps the picture from leaving the stage. */
    apply() {
        const roomx = Math.max(0, (this.canvas.offsetWidth * this.zoom - this.view.clientWidth) / 2);
        const roomy = Math.max(0, (this.canvas.offsetHeight * this.zoom - this.view.clientHeight) / 2);
        if (this.zoom > 1) {
            this.x = Math.max(-roomx, Math.min(roomx, this.x));
            this.y = Math.max(-roomy, Math.min(roomy, this.y));
        }
        this.canvas.style.setProperty('--lumina-zoom', this.zoom.toFixed(3));
        this.canvas.style.setProperty('--lumina-x', `${this.x.toFixed(1)}px`);
        this.canvas.style.setProperty('--lumina-y', `${this.y.toFixed(1)}px`);
        this.canvas.classList.toggle('is-zoomed', this.zoom > 1);
    }

    /**
     * Changes the zoom around a point, so that the point stays where it is.
     *
     * @param {number} zoom
     * @param {number|null} clientx
     * @param {number|null} clienty
     */
    zoomTo(zoom, clientx = null, clienty = null) {
        const box = this.view.getBoundingClientRect();
        const px = (clientx ?? box.left + box.width / 2) - box.left - box.width / 2;
        const py = (clienty ?? box.top + box.height / 2) - box.top - box.height / 2;
        const next = Math.max(1, Math.min(MAX_ZOOM, zoom));
        this.x = px - (px - this.x) * next / this.zoom;
        this.y = py - (py - this.y) * next / this.zoom;
        this.zoom = next;
        if (next === 1) {
            this.x = 0;
            this.y = 0;
        }
        const image = this.canvas.querySelector(':scope > img');
        if (image && next > 1.3 && image.src !== this.item.full) {
            // The largest file is loaded only when somebody looks closely.
            const full = new Image();
            full.addEventListener('load', () => {
                image.src = full.src;
            }, {once: true});
            full.src = this.item.full;
        }
        this.apply();
    }

    /**
     * A finger or the mouse goes down.
     *
     * @param {PointerEvent} event
     */
    down(event) {
        if (this.comparing || event.button > 0 || event.target.closest('button')) {
            return;
        }
        this.pointers.set(event.pointerId, {x: event.clientX, y: event.clientY});
        this.view.setPointerCapture?.(event.pointerId);
        this.canvas.classList.remove('is-smooth', 'is-entering');
        this.start = {x: event.clientX, y: event.clientY, fromx: this.x, fromy: this.y, moved: false, time: event.timeStamp};
        if (this.pointers.size === 2) {
            this.pinch = {distance: this.spread(), zoom: this.zoom};
        }
    }

    /**
     * Distance between two fingers.
     *
     * @returns {number}
     */
    spread() {
        const [first, second] = [...this.pointers.values()];
        return Math.hypot(first.x - second.x, first.y - second.y) || 1;
    }

    /**
     * A finger or the mouse moves.
     *
     * @param {PointerEvent} event
     */
    move(event) {
        if (!this.pointers.has(event.pointerId)) {
            return;
        }
        this.pointers.set(event.pointerId, {x: event.clientX, y: event.clientY});
        if (this.pinch && this.pointers.size === 2) {
            const [first, second] = [...this.pointers.values()];
            this.start.moved = true;
            this.zoomTo(this.pinch.zoom * this.spread() / this.pinch.distance, (first.x + second.x) / 2, (first.y + second.y) / 2);
            return;
        }
        if (this.pinch) {
            return;
        }
        const dx = event.clientX - this.start.x;
        const dy = event.clientY - this.start.y;
        this.start.moved = this.start.moved || Math.hypot(dx, dy) > 6;
        if (this.start.moved) {
            this.x = this.start.fromx + dx;
            this.y = this.zoom > 1 ? this.start.fromy + dy : Math.max(0, this.start.fromy + dy);
            this.apply();
        }
    }

    /**
     * A finger or the mouse goes up: end of a swipe, or a click.
     *
     * @param {PointerEvent} event
     */
    up(event) {
        if (!this.pointers.delete(event.pointerId)) {
            return;
        }
        if (this.pinch) {
            if (!this.pointers.size) {
                this.pinch = null;
            }
            return;
        }
        this.canvas.classList.add('is-smooth');
        if (event.type === 'pointercancel') {
            this.zoomTo(this.zoom);
            return;
        }
        if (!this.start.moved) {
            this.click(event);
            return;
        }
        if (this.zoom === 1) {
            const dx = event.clientX - this.start.x;
            const dy = event.clientY - this.start.y;
            this.x = 0;
            this.y = 0;
            this.apply();
            if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy)) {
                // The finger pulls the picture away, and the next one follows from the other side.
                this.step(dx < 0 ? toRight() : -toRight());
            } else if (dy > 120) {
                this.leave(() => this.close());
            }
        }
    }

    /**
     * A click on the stage: place a pin, zoom, or close beside the picture.
     *
     * @param {PointerEvent} event
     */
    click(event) {
        const box = this.canvas.getBoundingClientRect();
        const x = (event.clientX - box.left) / box.width * 100;
        const y = (event.clientY - box.top) / box.height * 100;
        const inside = x >= 0 && x <= 100 && y >= 0 && y <= 100;
        if (this.hotspots.placing) {
            if (inside) {
                this.hotspots.place(x, y);
                this.hotspots.compose();
            }
        } else if (inside) {
            this.zoomTo(this.zoom > 1 ? 1 : 2.5, event.clientX, event.clientY);
        } else if (event.pointerType === 'mouse') {
            this.leave(() => this.close());
        }
    }

    /**
     * Goes to a picture before or after this one. At the end of the list, more pictures are loaded if there are any.
     *
     * @param {number} by
     */
    step(by) {
        this.leave(async() => {
            const target = this.index + by;
            if (target >= this.items.length && this.options.more) {
                const more = await this.options.more();
                if (!more) {
                    this.options.more = null;
                }
            }
            if (!this.isopen) {
                return;
            }
            if (target >= 0 && target < this.items.length) {
                await this.show(target);
            } else if (this.playing && this.items.length > 1) {
                await this.show(0);
            } else {
                this.root.querySelector('[data-lumina-action="next"]').disabled = by > 0;
            }
        });
    }

    /**
     * Handles a key.
     *
     * @param {KeyboardEvent} event
     */
    key(event) {
        // Windows of Moodle lie above the view and have keys of their own.
        if (!this.isopen || document.querySelector('.modal.show') || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }
        const typing = event.target.matches?.('input:not([type="range"]), textarea, select');
        if (event.key === 'Escape') {
            event.preventDefault();
            if (this.hotspots.placing) {
                this.hotspots.instead(() => this.hotspots.stop());
            } else {
                this.leave(() => this.close());
            }
            return;
        }
        if (typing || event.defaultPrevented) {
            return;
        }
        const onbutton = event.target.closest?.('button, a, input');
        const actions = {
            ArrowLeft: () => this.step(-toRight()),
            ArrowRight: () => this.step(toRight()),
            '+': () => this.act('zoomin'),
            '-': () => this.act('zoomout'),
        };
        // On a button the space bar presses that button. The close button has the focus at the start, so it is left out.
        if (event.key === ' ' && (!onbutton || onbutton.closest('.lumina-bar'))) {
            actions[' '] = () => this.play(!this.playing);
        }
        const range = event.target.matches?.('input[type="range"]');
        if (actions[event.key] && !(range && event.key.startsWith('Arrow'))) {
            event.preventDefault();
            actions[event.key]();
        }
    }

    /**
     * Handles a button.
     *
     * @param {string} action
     * @param {HTMLElement|null} button
     */
    act(action, button = null) {
        const actions = {
            close: () => this.leave(() => this.close()),
            prev: () => this.step(-1),
            next: () => this.step(1),
            zoomin: () => this.glide(this.zoom * 1.6),
            zoomout: () => this.glide(this.zoom / 1.6),
            play: () => this.play(!this.playing),
            panel: () => this.togglePanel(this.root.classList.contains('is-wide')),
            pin: () => this.pin(),
            togglepins: () => {
                const hidden = this.canvas.classList.toggle('hides-pins');
                this.press('togglepins', !hidden);
            },
            togglecompare: () => this.leave(async() => {
                await this.stage(!this.comparing);
                await this.hotspots.show(this.item, this.options.cmid, this.canvas);
            }),
            like: () => this.like(button),
            copylink: () => this.copyLink(),
            // These read the picture anew afterwards, which would drop a text that is being typed.
            edit: () => this.leave(() => this.edit(false)),
            usesuggestion: () => this.leave(() => this.edit(true)),
            dismisssuggestion: () => this.dismissSuggestion(),
            'delete': () => this.remove(),
            approve: () => this.leave(() => this.approve()),
            reject: () => this.leave(() => this.reject()),
            tag: () => this.leave(() => {
                this.close();
                this.options.tag?.(button.dataset.tag);
            }),
        };
        if (!this.hotspots.act(action, button ?? this.root)) {
            actions[action]?.();
        }
    }

    /**
     * Button of the bar.
     *
     * @param {string} action
     * @returns {HTMLElement}
     */
    button(action) {
        return this.root.querySelector(`.lumina-bar [data-lumina-action="${action}"]`);
    }

    /**
     * Shows whether a button of the bar is switched on.
     *
     * @param {string} action
     * @param {boolean} on
     */
    press(action, on) {
        this.button(action).setAttribute('aria-pressed', on ? 'true' : 'false');
    }

    /**
     * Zooms with a soft movement.
     *
     * @param {number} zoom
     */
    glide(zoom) {
        if (!this.comparing) {
            this.canvas.classList.remove('is-entering');
            this.canvas.classList.add('is-smooth');
            this.zoomTo(zoom);
        }
    }

    /** Starts or ends placing a pin. */
    pin() {
        if (this.hotspots.placing) {
            this.hotspots.instead(() => this.hotspots.stop());
            return;
        }
        this.play(false);
        this.hotspots.instead(() => {
            this.hotspots.start();
            this.press('pin', true);
        });
    }

    /**
     * Shows a hint at the bottom of the stage.
     *
     * @param {string} text
     */
    hint(text) {
        region(this.root, 'hint').textContent = text;
    }

    /**
     * Opens or closes the panel beside the picture.
     *
     * @param {boolean} open
     */
    togglePanel(open) {
        this.root.classList.toggle('is-wide', !open);
        this.press('panel', open);
    }

    /**
     * Starts or stops the slideshow.
     *
     * @param {boolean} on
     */
    play(on) {
        if (Boolean(this.playing) === on) {
            return;
        }
        clearInterval(this.playing);
        this.playing = on ? setInterval(() => this.advance(), SLIDE) : null;
        this.press('play', on);
        this.button('play').querySelector('i').className = `fa ${on ? 'fa-pause' : 'fa-play'}`;
        if (on) {
            this.togglePanel(false);
        }
        this.canvas?.classList.toggle('is-moving', on && !calm());
    }

    /** Shows the next picture of the slideshow. It waits for open windows, and ends when somebody has typed a text. */
    advance() {
        if (this.hotspots.unsaved) {
            this.play(false);
        } else if (!document.querySelector('.modal.show')) {
            this.step(1);
        }
    }

    /** Loads the neighbours, so that the next step is immediate. */
    preload() {
        [this.items[this.index + 1], this.items[this.index - 1]].filter(Boolean).forEach(item => {
            new Image().src = item.stage;
        });
    }

    /** Shows the texts and buttons beside the picture. */
    async details() {
        const item = this.item;
        const {html, js} = await renderForPromise('mod_lumina/details', {...item, fromgallery: Boolean(this.options.cmid)});
        if (this.item === item) {
            replaceNodeContents(region(this.root, 'details'), html, js);
        }
    }

    /**
     * Runs a request that changes something, and shows an error if it fails.
     *
     * @param {Function} work
     */
    async change(work) {
        const pending = new Pending('mod_lumina/lightbox:change');
        try {
            await work();
        } catch (error) {
            notify(this.root, explain(this.texts, error), true, this.texts.dismiss);
        }
        pending.resolve();
    }

    /**
     * Likes the picture, or takes the like back.
     *
     * @param {HTMLElement} button
     */
    like(button) {
        const item = this.item;
        this.change(async() => {
            if (await toggleLike(this.options.cmid, item)) {
                paintLike(button, item);
                this.options.changed?.(item);
            }
        });
    }

    /** Copies the address of the picture. */
    async copyLink() {
        const url = `${Config.wwwroot}/mod/lumina/view.php?id=${this.options.cmid}&item=${this.item.id}`;
        try {
            await navigator.clipboard.writeText(url);
            notify(this.root, this.texts.copied, false, this.texts.dismiss);
        } catch (error) {
            // Browsers allow copying on secure pages only.
            notify(this.root, fill(this.texts, 'copylink_manual', url), false, this.texts.dismiss);
        }
    }

    /**
     * Opens a window with a form for the picture.
     *
     * @param {string} form Name of the class
     * @param {string} title Key of the title
     * @param {string} message Key of the message after saving
     * @param {Object} args
     */
    openForm(form, title, message, args = {}) {
        const item = this.item;
        openForm(this.root, this.texts, form, title, {cmid: this.options.cmid, itemid: item.id, ...args},
            () => this.reload(item, this.texts[message]));
    }

    /**
     * Changes the texts of the picture.
     *
     * @param {boolean} suggestion Fill empty fields with the suggestion
     */
    edit(suggestion) {
        this.openForm('item_form', 'editpicture', 'saved', {suggestion: suggestion ? 1 : 0});
    }

    /** Rejects the picture, with a reason. */
    reject() {
        this.openForm('reject_form', 'rejectpicture', 'rejected_done');
    }

    /** Approves the picture. */
    approve() {
        const item = this.item;
        this.change(async() => {
            await call('moderate_item', {cmid: this.options.cmid, itemid: item.id, approve: true});
            await this.reload(item, this.texts.approved);
        });
    }

    /** Discards the suggestion. */
    dismissSuggestion() {
        const item = this.item;
        this.change(async() => {
            await call('dismiss_suggestion', {cmid: this.options.cmid, itemid: item.id});
            item.suggestion = null;
            await this.details();
        });
    }

    /**
     * Reads a picture anew after a change. The person may have moved on to another one meanwhile.
     *
     * @param {Object} item
     * @param {string} message
     * @returns {Promise}
     */
    reload(item, message) {
        return this.change(async() => {
            const answer = await call('fetch_items', {cmid: this.options.cmid, itemid: item.id});
            const index = this.items.indexOf(item);
            if (answer.items.length && index >= 0) {
                this.items[index] = answer.items[0];
                if (index === this.index && this.isopen) {
                    await this.show(index);
                }
                this.options.changed?.(answer.items[0], true);
            }
            notify(this.root, message, false, this.texts.dismiss);
        });
    }

    /** Deletes the picture after a question. */
    async remove() {
        const item = this.item;
        try {
            await deleteCancelPromise(getString('delete'), escape(fill(this.texts, 'delete_confirm', item.title)));
        } catch (error) {
            return;
        }
        this.change(async() => {
            await call('delete_item', {cmid: this.options.cmid, itemid: item.id});
            const shown = this.item;
            this.items.splice(this.items.indexOf(item), 1);
            this.options.removed?.(item);
            if (shown !== item) {
                this.index = this.items.indexOf(shown);
            } else if (this.items.length) {
                await this.show(Math.min(this.index, this.items.length - 1));
            } else {
                this.items.push(item);
                this.close();
                this.items.pop();
                return;
            }
            notify(this.root, this.texts.deleted, false, this.texts.dismiss);
        });
    }
}

let instance = null;

/**
 * Shows the state of a like on its button.
 *
 * @param {HTMLElement} button
 * @param {Object} item
 */
export const paintLike = (button, item) => {
    button.classList.toggle('is-on', item.liked);
    button.classList.toggle('is-new', item.liked);
    button.setAttribute('aria-pressed', item.liked ? 'true' : 'false');
    button.querySelector('i').className = `fa ${item.liked ? 'fa-heart' : 'fa-heart-o'}`;
    region(button, 'likes').textContent = item.likes;
};

/**
 * Opens a window with a form of the plugin. After a failed request it stays open with the reason, and with the typed text.
 *
 * @param {HTMLElement} root Gallery or large view, shows the message if not even the form could be loaded
 * @param {Object} texts
 * @param {string} form Name of the class
 * @param {string} title Key of the title
 * @param {Object} args
 * @param {Function} done
 */
export const openForm = (root, texts, form, title, args, done) => {
    const modal = new ModalForm({
        formClass: `mod_lumina\\form\\${form}`,
        args,
        modalConfig: {title: getString(title, 'mod_lumina')},
        ...(form === 'reject_form' && {saveButtonText: getString('reject', 'mod_lumina')}),
    });
    modal.addEventListener(modal.events.FORM_SUBMITTED, () => done());
    // Without this the buttons of the window stay switched off after a lost connection.
    modal.addEventListener(modal.events.ERROR, (event) => {
        event.preventDefault();
        modal.enableButtons();
        if (!modal.getFormNode()) {
            modal.modal.hide();
            notify(root, explain(texts, event.detail), true, texts.dismiss);
            return;
        }
        const box = modal.modal.getRoot()[0].querySelector('.modal-body');
        box.querySelector('.lumina-formerror')?.remove();
        const message = document.createElement('div');
        message.className = 'alert alert-danger lumina-formerror';
        message.setAttribute('role', 'alert');
        message.textContent = explain(texts, event.detail);
        box.prepend(message);
    });
    modal.show();
};

/**
 * The large view of this page. It is built once, before the first click, so that it opens at once.
 *
 * @returns {Promise<Lightbox>}
 */
export const getLightbox = () => {
    instance = instance ?? (async() => {
        const [texts, {html}] = await Promise.all([loadTexts(), renderForPromise('mod_lumina/lightbox_modal', {})]);
        document.body.insertAdjacentHTML('beforeend', html);
        return new Lightbox(document.body.lastElementChild, texts);
    })().catch((error) => {
        // The next click tries again.
        instance = null;
        throw error;
    });
    return instance;
};
