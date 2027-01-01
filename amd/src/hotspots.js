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
 * Notes pinned to the large picture, their answers, and reviews.
 *
 * The pins lie inside the same element as the picture, placed in percent. Zooming and moving that element moves them
 * along without any calculation.
 *
 * @module     mod_lumina/hotspots
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {deleteCancelPromise} from 'core/notification';
import {getString} from 'core/str';
import {renderForPromise, replaceNodeContents} from 'core/templates';
import {call, explain, notify, region, reveal} from './util';

/** @type {number} Step of the arrow keys while a pin is placed, in percent. */
const STEP = 2;

/** Notes of the picture that is open. */
export default class Hotspots {
    /**
     * Prepares the notes.
     *
     * @param {HTMLElement} root The large view
     * @param {Object} texts
     * @param {Object} hooks changed(item), reviewed(item, result), hint(text), stopped()
     */
    constructor(root, texts, hooks) {
        this.root = root;
        this.texts = texts;
        this.hooks = hooks;
        this.panel = region(root, 'discussion');
        this.item = null;
        this.pins = [];
        this.reviews = [];
        this.panel.addEventListener('submit', (event) => this.submit(event));
    }

    /**
     * Shows another picture.
     *
     * @param {Object} item
     * @param {number} cmid
     * @param {HTMLElement} canvas Element with the picture
     */
    async show(item, cmid, canvas) {
        this.stop();
        this.item = item;
        this.cmid = cmid;
        this.canvas = canvas;
        this.pins = [];
        this.reviews = [];
        this.panel.replaceChildren();
        if (!cmid) {
            return;
        }
        const pending = new Pending('mod_lumina/hotspots:show');
        try {
            const answer = await call('get_hotspots', {cmid, itemid: item.id});
            // The person may have moved on to another picture while the answer was on its way.
            if (this.item === item) {
                await this.take(answer);
            }
        } catch (error) {
            if (this.item === item) {
                notify(this.root, explain(this.texts, error), true, this.texts.dismiss);
            }
        }
        pending.resolve();
    }

    /**
     * Takes over the notes and reviews from the server.
     *
     * @param {Object} answer
     */
    async take(answer) {
        this.pins = answer.pins;
        this.reviews = answer.reviews;
        this.item.notes = this.pins.reduce((sum, pin) => sum + 1 + pin.replies.length, 0);
        this.drawPins();
        await this.drawPanel();
        this.hooks.changed(this.item);
    }

    /** Puts the pins on the picture. */
    drawPins() {
        this.canvas.querySelectorAll('.lumina-pin').forEach(pin => pin.remove());
        this.pins.forEach(pin => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `lumina-pin${pin.instructor ? ' is-teacher' : ''}`;
            button.dataset.luminaAction = 'showthread';
            button.dataset.pin = pin.id;
            button.style.left = `${pin.x}%`;
            button.style.top = `${pin.y}%`;
            button.textContent = pin.number;
            button.setAttribute('aria-label', `${pin.number}: ${pin.author.name}, ${pin.text.substring(0, 120)}`);
            this.canvas.append(button);
        });
        region(this.root, 'stage').querySelector('[data-lumina-action="togglepins"]').hidden = !this.pins.length;
    }

    /** Shows the review form, the reviews and the notes. */
    async drawPanel() {
        const item = this.item;
        const sum = this.reviews.reduce((total, review) => total + review.score, 0);
        const {html, js} = await renderForPromise('mod_lumina/discussion', {
            pins: this.pins.map(pin => ({...pin, canreply: item.canrespond})),
            haspins: this.pins.length > 0,
            canrespond: item.canrespond,
            canreview: item.canreview,
            reviewed: item.reviewed,
            myfeedback: item.myfeedback,
            stars: [1, 2, 3, 4, 5].map(value => ({value, checked: value === item.myscore})),
            canseereviews: item.canseereviews,
            reviews: this.reviews,
            hasreviews: this.reviews.length > 0,
            average: this.reviews.length ? (sum / this.reviews.length).toFixed(1) : '',
        });
        if (this.item === item) {
            // The panel is drawn anew after each change. Texts that are being written must survive that.
            const draft = this.draft();
            replaceNodeContents(this.panel, html, js);
            this.restore(draft);
        }
    }

    /**
     * Marks a note on the picture and beside it.
     *
     * @param {number} id
     * @param {string} target "thread" to bring the text into the window, "pin" for the picture
     */
    select(id, target) {
        this.root.querySelectorAll('.lumina-pin, .lumina-thread').forEach(element => {
            element.classList.toggle('is-on', Number(element.dataset.pin ?? element.dataset.thread) === id);
        });
        const thread = this.panel.querySelector(`[data-thread="${id}"]`);
        const pin = this.canvas.querySelector(`[data-pin="${id}"]`);
        if (target === 'thread' && thread) {
            this.hooks.openpanel();
            reveal(thread);
        } else if (pin) {
            this.canvas.classList.remove('hides-pins');
            pin.focus({preventScroll: true});
            reveal(region(this.root, 'stage'));
        }
    }

    /** Starts placing a new pin: by a click on the picture, or with the arrow keys and Enter. */
    start() {
        this.stop();
        this.canvas.classList.add('is-pinning');
        this.canvas.classList.remove('hides-pins');
        const cross = document.createElement('button');
        cross.type = 'button';
        cross.className = 'lumina-crosshair';
        cross.dataset.x = 50;
        cross.dataset.y = 50;
        cross.setAttribute('aria-label', this.texts.pin_hint);
        cross.innerHTML = '<i class="fa fa-plus" aria-hidden="true"></i>';
        cross.addEventListener('keydown', (event) => {
            const move = {ArrowLeft: [-STEP, 0], ArrowRight: [STEP, 0], ArrowUp: [0, -STEP], ArrowDown: [0, STEP]}[event.key];
            if (move) {
                event.preventDefault();
                event.stopPropagation();
                this.place(Number(cross.dataset.x) + move[0], Number(cross.dataset.y) + move[1]);
            }
        });
        cross.addEventListener('click', (event) => {
            event.stopPropagation();
            this.compose();
        });
        this.canvas.append(cross);
        this.cross = cross;
        this.place(50, 50);
        cross.focus({preventScroll: true});
        this.hooks.hint(this.texts.pin_hint);
    }

    /**
     * Moves the sign for the new pin.
     *
     * @param {number} x Percent
     * @param {number} y Percent
     */
    place(x, y) {
        const limit = (value) => Math.max(0, Math.min(100, value));
        this.cross.dataset.x = limit(x).toFixed(2);
        this.cross.dataset.y = limit(y).toFixed(2);
        this.cross.style.left = `${this.cross.dataset.x}%`;
        this.cross.style.top = `${this.cross.dataset.y}%`;
    }

    /**
     * Whether a pin is being placed.
     *
     * @returns {boolean}
     */
    get placing() {
        return Boolean(this.cross);
    }

    /**
     * Whether a note is being written.
     *
     * @returns {boolean}
     */
    get writing() {
        const note = this.panel.querySelector('#lumina-notetext');
        return Boolean(note && note.value.trim() !== note.defaultValue.trim());
    }

    /**
     * Whether a form holds text that has not been saved.
     *
     * @returns {boolean}
     */
    get unsaved() {
        const review = this.panel.querySelector('#lumina-feedback');
        return Boolean(this.writing
            || (review && review.value.trim() !== (this.item?.myfeedback ?? '').trim()));
    }

    /** Asks for the text of the new pin. */
    async compose() {
        this.hooks.hint('');
        this.hooks.openpanel();
        const args = {action: 'add', x: Number(this.cross.dataset.x), y: Number(this.cross.dataset.y)};
        if (this.writing && this.args.action === 'add') {
            // The pin was only moved. What is typed already belongs to the new place.
            this.args = args;
            this.panel.querySelector('#lumina-notetext').focus({preventScroll: true});
            return;
        }
        await this.instead(() => this.form(this.panel.querySelector('.lumina-notes h3'), this.texts.note_question, '', args));
    }

    /**
     * Opens another form in place of the present one, after a question if a note is being written.
     *
     * @param {Function} next
     */
    async instead(next) {
        if (this.writing) {
            try {
                await deleteCancelPromise(this.texts.discard, this.texts.discard_question, this.texts.discard);
            } catch (error) {
                return;
            }
        }
        await next();
    }

    /** Ends placing a pin and closes the form. */
    stop() {
        this.cross?.remove();
        this.cross = null;
        this.canvas?.classList.remove('is-pinning');
        this.panel.querySelector('[data-lumina-region="noteform"]')?.remove();
        this.hooks.hint('');
        this.hooks.stopped();
    }

    /**
     * Shows the form for a text.
     *
     * @param {HTMLElement} after Element that the form follows
     * @param {string} label
     * @param {string} text
     * @param {Object} args What to send with the text
     */
    async form(after, label, text, args) {
        const pending = new Pending('mod_lumina/hotspots:form');
        this.panel.querySelector('[data-lumina-region="noteform"]')?.remove();
        try {
            const {html} = await renderForPromise('mod_lumina/note_form', {label, text});
            after.insertAdjacentHTML('afterend', html);
            this.args = args;
            const field = this.panel.querySelector('#lumina-notetext');
            field.focus({preventScroll: true});
            reveal(field.closest('form'));
        } catch (error) {
            notify(this.root, explain(this.texts, error), true, this.texts.dismiss);
        }
        pending.resolve();
    }

    /**
     * Sends one of the forms.
     *
     * @param {Event} event
     */
    async submit(event) {
        event.preventDefault();
        const form = event.target;
        const button = form.querySelector('[type="submit"]');
        const pending = new Pending('mod_lumina/hotspots:submit');
        button.disabled = true;
        try {
            if (form.dataset.luminaRegion === 'review') {
                await this.sendReview(form);
            } else {
                await this.sendNote(form);
            }
        } catch (error) {
            // The text stays in the form, so it can be sent again.
            notify(this.root, explain(this.texts, error), true, this.texts.dismiss);
        }
        button.disabled = false;
        pending.resolve();
    }

    /**
     * Saves a note or an answer.
     *
     * @param {HTMLFormElement} form
     */
    async sendNote(form) {
        const {item, args} = this;
        const answer = await call('manage_hotspot', {cmid: this.cmid, itemid: item.id, ...args, text: form.elements.text.value});
        if (this.item !== item) {
            return;
        }
        if (form.isConnected) {
            this.stop();
        }
        await this.take(answer);
        notify(this.root, '');
        const id = args.action === 'add' ? Math.max(...this.pins.map(pin => pin.id)) : 0;
        const pin = this.pins.find(entry => entry.id === (id || args.id) || entry.replies.some(reply => reply.id === args.id));
        if (pin) {
            this.select(pin.id, 'thread');
            this.panel.querySelector(`[data-thread="${pin.id}"] .lumina-thread-number`).focus({preventScroll: true});
        }
        region(this.root, 'hint').textContent = '';
    }

    /**
     * The texts as typed so far.
     *
     * @returns {Object}
     */
    draft() {
        const review = region(this.panel, 'review');
        const note = region(this.panel, 'noteform');
        return {
            review: review && {score: review.elements.score.value, feedback: review.elements.feedback.value},
            note,
            focus: note?.contains(document.activeElement) ? document.activeElement : null,
        };
    }

    /**
     * Puts typed texts back: the review into its form, and the form of a note to its place.
     *
     * @param {Object} draft
     */
    restore(draft) {
        const {review, note, focus} = draft;
        const form = region(this.panel, 'review');
        if (form && review) {
            form.elements.score.value = review.score;
            form.elements.feedback.value = review.feedback;
        }
        if (note) {
            const {action, id} = this.args;
            const place = {
                reply: `[data-thread="${id}"] [data-lumina-action="reply"]`,
                change: `[data-note="${id}"]`,
            }[action];
            // If somebody has deleted the note meanwhile, the text stays at the top, where it can be copied.
            ((place && this.panel.querySelector(place)) ?? this.panel.querySelector('.lumina-notes h3')).after(note);
            focus?.focus({preventScroll: true});
        }
    }

    /**
     * Saves a review.
     *
     * @param {HTMLFormElement} form
     */
    async sendReview(form) {
        const item = this.item;
        const score = Number(form.elements.score.value);
        const feedback = form.elements.feedback.value;
        if (!score) {
            notify(this.root, this.texts.review_stars, true, this.texts.dismiss);
            return;
        }
        const answer = await call('toggle_reaction', {cmid: this.cmid, itemid: item.id, type: 'critique', score, feedback});
        item.reviewed = true;
        item.myscore = score;
        item.myfeedback = feedback;
        if (this.item === item) {
            await this.drawPanel();
            notify(this.root, this.texts.review_saved, false, this.texts.dismiss);
        }
        this.hooks.reviewed(item, answer);
    }

    /**
     * Handles a button beside the picture.
     *
     * @param {string} action
     * @param {HTMLElement} button
     * @returns {boolean} Whether the button belongs to the notes
     */
    act(action, button) {
        const note = button.closest('.lumina-note');
        const thread = button.closest('.lumina-thread');
        switch (action) {
            case 'showpin':
                this.select(Number(button.dataset.pin), 'pin');
                return true;
            case 'showthread':
                this.select(Number(button.dataset.pin), 'thread');
                return true;
            case 'reply':
                this.instead(() => this.form(button, this.texts.reply, '', {action: 'reply', id: Number(thread.dataset.thread)}));
                return true;
            case 'changenote':
                this.instead(() => this.form(note, this.texts.note_question, region(note, 'notetext').textContent, {
                    action: 'change',
                    id: Number(note.dataset.note),
                }));
                return true;
            case 'cancelnote':
                this.stop();
                return true;
            case 'deletenote':
                this.remove(Number(note.dataset.note));
                return true;
            default:
                return false;
        }
    }

    /**
     * Deletes a note after a question.
     *
     * @param {number} id
     */
    async remove(id) {
        const {item, cmid} = this;
        try {
            await deleteCancelPromise(getString('delete'), this.texts.deletenote_confirm);
        } catch (error) {
            return;
        }
        const pending = new Pending('mod_lumina/hotspots:remove');
        try {
            const answer = await call('manage_hotspot', {cmid, itemid: item.id, action: 'delete', id});
            if (this.item === item) {
                await this.take(answer);
            }
            this.root.querySelector('[data-lumina-region="panel"]').focus({preventScroll: true});
        } catch (error) {
            notify(this.root, explain(this.texts, error), true, this.texts.dismiss);
        }
        pending.resolve();
    }
}
