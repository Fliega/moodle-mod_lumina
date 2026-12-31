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
 * The page of a gallery: lists, search, tags, views, loading more pictures, likes and approval.
 *
 * @module     mod_lumina/gallery_controller
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ModalForm from 'core_form/modalform';
import Pending from 'core/pending';
import {getString} from 'core/str';
import {renderForPromise, runTemplateJS} from 'core/templates';
import {init as initCoverflow} from './coverflow';
import {getLightbox, paintLike} from './lightbox';
import {init as initMasonry} from './masonry';
import Uploader from './uploader';
import {call, explain, fill, loadTexts, notify, region} from './util';

/** @type {number} Pictures loaded at once. */
const PAGE = 24;
/** @type {number} Milliseconds after the last key until a search starts. */
const TYPING = 350;

/** Page of a gallery. */
class Gallery {
    /**
     * Prepares the page.
     *
     * @param {HTMLElement} root
     * @param {Object} texts
     */
    constructor(root, texts) {
        this.root = root;
        this.texts = texts;
        this.cmid = Number(root.dataset.cmid);
        this.items = JSON.parse(root.dataset.items);
        this.total = Number(root.dataset.total);
        this.hasmore = Boolean(root.dataset.hasmore);
        this.query = {filter: root.dataset.filter, tag: '', search: '', sort: 'newest', groupid: Number(root.dataset.groupid)};
        this.grid = region(root, 'grid');
        this.flow = region(root, 'flow');
        this.layout = initMasonry(this.grid);
        this.run = 0;
        const uploader = region(root, 'uploader');
        if (uploader) {
            this.uploader = new Uploader(uploader, root, texts, item => this.added(item));
        }
        this.listen();
        root.querySelectorAll('.lumina-add').forEach(button => {
            button.disabled = false;
        });
    }

    /** Connects the tools and the cards. */
    listen() {
        this.root.addEventListener('click', (event) => {
            const button = event.target.closest('[data-lumina-action]');
            // With a modifier key the browser opens the picture in a new tab.
            if (button && !(button.matches('a') && (event.ctrlKey || event.metaKey || event.shiftKey))) {
                this.act(button.dataset.luminaAction, button, event);
            }
        });
        const search = region(this.root, 'search');
        let timer = 0;
        search.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => this.find({search: search.value.trim()}), TYPING);
        });
        region(this.root, 'sort')?.addEventListener('change', (event) => this.find({sort: event.target.value}));
        // More pictures are loaded shortly before the end of the page comes into sight. The button does the same.
        new IntersectionObserver((entries) => {
            if (entries.some(entry => entry.isIntersecting) && this.hasmore && !this.flowing) {
                this.more();
            }
        }, {rootMargin: '600px'}).observe(region(this.root, 'more'));
    }

    /**
     * Handles a button.
     *
     * @param {string} action
     * @param {HTMLElement} button
     * @param {Event} event
     */
    act(action, button, event) {
        const id = Number(button.closest('[data-lumina-item]')?.dataset.luminaItem);
        const actions = {
            open: () => {
                event.preventDefault();
                this.open(id);
            },
            like: () => this.like(id, button),
            approve: () => this.approve(id, button),
            reject: () => this.reject(id),
            more: () => this.more(),
            filter: () => this.find({filter: button.dataset.filter}),
            tag: () => this.find({tag: this.query.tag === button.dataset.tag ? '' : button.dataset.tag}),
            viewgrid: () => this.view(false),
            viewflow: () => this.view(true),
            toggleupload: () => this.uploader.toggle(button.getAttribute('aria-expanded') !== 'true'),
            nextreview: () => this.nextReview(),
        };
        actions[action]?.();
    }

    /**
     * Runs a request, and shows an error if it fails.
     *
     * @param {Function} work
     * @returns {Promise<boolean>} Whether it worked
     */
    async change(work) {
        const pending = new Pending('mod_lumina/gallery:change');
        let done = true;
        try {
            await work();
        } catch (error) {
            done = false;
            notify(this.root, explain(this.texts, error), true, this.texts.dismiss);
        }
        pending.resolve();
        return done;
    }

    /**
     * Shows another list.
     *
     * @param {Object} query What changes
     * @returns {Promise}
     */
    find(query) {
        const before = this.query;
        this.query = {...this.query, ...query};
        this.paintTools();
        const run = ++this.run;
        return this.change(async() => {
            let answer;
            try {
                answer = await call('fetch_items', {cmid: this.cmid, ...this.query, offset: 0, limit: PAGE});
            } catch (error) {
                if (run === this.run) {
                    this.query = before;
                    this.paintTools();
                }
                throw error;
            }
            // Only the answer to the newest question counts.
            if (run !== this.run) {
                return;
            }
            notify(this.root, '');
            this.items = answer.items;
            this.total = answer.total;
            this.hasmore = answer.hasmore;
            const cards = await this.cards(answer.items);
            if (run === this.run) {
                this.grid.innerHTML = cards;
                this.layout();
                this.paintState();
                await this.paintFlow();
                region(this.root, 'status').textContent = fill(this.texts, 'found', this.total);
            }
        });
    }

    /** Loads the next pictures. */
    more() {
        if (this.loading) {
            return this.loading;
        }
        const run = this.run;
        this.loading = this.change(async() => {
            // Pictures added by others meanwhile move the list. Known ones are left out below.
            const answer = await call('fetch_items', {cmid: this.cmid, ...this.query, offset: this.items.length, limit: PAGE});
            if (run !== this.run) {
                return;
            }
            const fresh = answer.items.filter(item => !this.items.some(known => known.id === item.id));
            const cards = await this.cards(fresh);
            this.items.push(...fresh);
            this.total = answer.total;
            this.hasmore = answer.hasmore && fresh.length > 0;
            this.grid.insertAdjacentHTML('beforeend', cards);
            this.layout();
            this.paintState();
        }).then((done) => {
            this.loading = null;
            // After an error the button stays, but nothing is loaded by itself again and again.
            this.hasmore = this.hasmore && done;
            return this.hasmore;
        });
        return this.loading;
    }

    /**
     * Cards as HTML.
     *
     * @param {Object[]} items
     * @returns {Promise<string>}
     */
    async cards(items) {
        const parts = await Promise.all(items.map(item => renderForPromise('mod_lumina/card', item)));
        return parts.map(part => part.html).join('');
    }

    /** Shows which list, tag and order are chosen. */
    paintTools() {
        this.root.querySelectorAll('[data-lumina-action="filter"]').forEach(button => {
            const on = button.dataset.filter === this.query.filter;
            button.classList.toggle('is-on', on);
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        const tags = region(this.root, 'tags');
        if (this.query.tag && ![...tags.children].some(chip => chip.dataset.tag === this.query.tag)) {
            // A rare tag chosen in the large view has no button yet.
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'lumina-chip';
            chip.dataset.luminaAction = 'tag';
            chip.dataset.tag = this.query.tag;
            chip.textContent = this.query.tag;
            tags.prepend(chip);
        }
        [...tags.children].forEach(chip => {
            chip.setAttribute('aria-pressed', chip.dataset.tag === this.query.tag ? 'true' : 'false');
        });
    }

    /** Shows whether there are pictures, and whether more follow. */
    paintState() {
        const filtered = this.query.tag || this.query.search;
        region(this.root, 'emptytext').textContent = this.texts[filtered ? 'empty_filtered' : `empty_${this.query.filter}`];
        region(this.root, 'empty').hidden = this.items.length > 0;
        region(this.root, 'more').hidden = !this.hasmore || Boolean(this.flowing);
    }

    /**
     * Changes between grid and row.
     *
     * @param {boolean} flowing
     */
    view(flowing) {
        this.flowing = flowing;
        this.root.querySelectorAll('.lumina-switch button').forEach(button => {
            const on = (button.dataset.luminaAction === 'viewflow') === flowing;
            button.classList.toggle('is-on', on);
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        this.change(() => this.paintFlow());
    }

    /** Draws the row, or hides it. */
    async paintFlow() {
        const flowing = Boolean(this.flowing) && this.items.length > 0;
        if (flowing) {
            const {html, js} = await renderForPromise('mod_lumina/coverflow_carousel', {
                title: await getString('pictures', 'mod_lumina'),
                items: this.items,
            });
            this.flow.innerHTML = html;
            this.flow.hidden = false;
            runTemplateJS(js);
            initCoverflow(this.flow.firstElementChild);
        } else {
            this.flow.hidden = true;
            this.flow.replaceChildren();
        }
        this.grid.hidden = flowing;
        this.paintState();
        if (!flowing) {
            this.layout();
        }
    }

    /**
     * Opens a picture.
     *
     * @param {number} id
     * @param {Object[]} items
     */
    async open(id, items = this.items) {
        await this.change(async() => {
            const lightbox = await getLightbox();
            await lightbox.open(items, items.findIndex(item => item.id === id), {
                cmid: this.cmid,
                changed: (item, all) => this.changed(item, all),
                removed: item => this.removed(item),
                reviewed: (item, answer) => this.reviewed(item, answer),
                tag: tag => this.find({tag, search: '', filter: 'all'}),
                more: items === this.items && this.hasmore ? () => this.more() : null,
                find: item => (this.flowing ? this.flow : this.grid).querySelector(`[data-lumina-item="${item.id}"] a`),
            });
        });
    }

    /** Opens the picture that needs a review most. */
    nextReview() {
        this.change(async() => {
            const answer = await call('fetch_items', {cmid: this.cmid, filter: 'toreview', limit: PAGE});
            if (answer.items.length) {
                await this.open(answer.items[0].id, answer.items);
            } else {
                notify(this.root, this.texts.nomorereviews, false, this.texts.dismiss);
            }
        });
    }

    /**
     * Likes a picture from its card.
     *
     * @param {number} id
     * @param {HTMLElement} button
     */
    like(id, button) {
        this.change(async() => {
            const answer = await call('toggle_reaction', {cmid: this.cmid, itemid: id, type: 'like'});
            const item = this.items.find(entry => entry.id === id);
            item.liked = answer.liked;
            item.likes = answer.likes;
            paintLike(button, item);
        });
    }

    /**
     * Approves a picture from its card.
     *
     * @param {number} id
     * @param {HTMLElement} button
     */
    approve(id, button) {
        button.disabled = true;
        this.change(async() => {
            const answer = await call('moderate_item', {cmid: this.cmid, itemid: id, approve: true});
            this.paintPending(answer.pending);
            this.decided(id);
            region(this.root, 'status').textContent = this.texts.approved;
        }).then(() => {
            button.disabled = false;
            return true;
        }).catch(() => null);
    }

    /**
     * Rejects a picture from its card, with a reason.
     *
     * @param {number} id
     */
    reject(id) {
        const modal = new ModalForm({
            formClass: 'mod_lumina\\form\\reject_form',
            args: {cmid: this.cmid, itemid: id},
            modalConfig: {title: getString('rejectpicture', 'mod_lumina')},
            saveButtonText: getString('reject', 'mod_lumina'),
        });
        modal.addEventListener(modal.events.FORM_SUBMITTED, () => {
            this.decided(id);
            this.countPending();
        });
        modal.addEventListener(modal.events.ERROR, (event) => {
            event.preventDefault();
            modal.enableButtons();
            modal.hide();
            notify(this.root, explain(this.texts, event.detail), true, this.texts.dismiss);
        });
        modal.show();
    }

    /**
     * Removes a card after a decision where the list no longer contains it, and moves the focus to the next one.
     *
     * @param {number} id
     */
    decided(id) {
        const card = this.grid.querySelector(`[data-lumina-item="${id}"]`);
        if (this.query.filter !== 'pending') {
            this.find({});
            return;
        }
        const next = card.nextElementSibling ?? card.previousElementSibling;
        this.removed(this.items.find(item => item.id === id));
        (next?.querySelector('[data-lumina-action="approve"]') ?? this.root.querySelector('.lumina-tab.is-on'))
            ?.focus({preventScroll: true});
    }

    /** Asks how many pictures still wait. */
    countPending() {
        this.change(async() => {
            const answer = await call('fetch_items', {cmid: this.cmid, filter: 'pending', limit: 1});
            this.paintPending(answer.total);
        });
    }

    /**
     * Shows how many pictures wait.
     *
     * @param {number} count
     */
    paintPending(count) {
        const badge = region(this.root, 'pendingcount');
        if (badge) {
            badge.textContent = count;
            badge.hidden = !count;
        }
    }

    /**
     * A picture has changed in the large view.
     *
     * @param {Object} item
     * @param {boolean} all Whether more than the numbers have changed
     */
    changed(item, all = false) {
        const index = this.items.findIndex(entry => entry.id === item.id);
        if (index < 0) {
            return;
        }
        this.items[index] = item;
        const card = this.grid.querySelector(`[data-lumina-item="${item.id}"]`);
        if (all) {
            this.change(async() => {
                card.outerHTML = await this.cards([item]);
                this.layout();
                if (item.canmoderate) {
                    this.countPending();
                }
            });
            return;
        }
        paintLike(card.querySelector('.lumina-like'), item);
        region(card, 'notes').textContent = item.notes;
    }

    /**
     * A picture has gone.
     *
     * @param {Object} item
     */
    removed(item) {
        this.items = this.items.filter(entry => entry !== item && entry.id !== item.id);
        this.total--;
        this.grid.querySelector(`[data-lumina-item="${item.id}"]`)?.remove();
        this.layout();
        this.paintState();
        if (this.flowing) {
            this.change(() => this.paintFlow());
        }
        if (this.uploader && item.own) {
            this.uploader.places++;
            this.uploader.refresh();
        }
    }

    /**
     * A review was saved.
     *
     * @param {Object} item
     * @param {Object} answer
     */
    reviewed(item, answer) {
        const steps = region(this.root, 'steps');
        if (steps) {
            const enough = answer.reviewsdone >= Number(steps.dataset.quota);
            region(steps, 'reviewcount').textContent = answer.reviewsdone;
            steps.querySelector('[data-step="review"]').classList.toggle('is-done', enough);
            steps.querySelector('[data-lumina-action="nextreview"]').hidden = enough;
            region(steps, 'alldone').hidden = !answer.complete;
        }
        this.changed(item, true);
    }

    /**
     * Pictures were uploaded. Shows them in the list where the person finds them.
     *
     * @param {Object} item The last one
     */
    async added(item) {
        const step = this.root.querySelector('[data-step="upload"]');
        if (step && !item.pending) {
            step.classList.add('is-done');
        }
        const sort = region(this.root, 'sort');
        if (sort) {
            sort.value = 'newest';
        }
        region(this.root, 'search').value = '';
        // Pictures that wait for approval, and those of a blind exhibition, are easiest to find among the own ones.
        const filter = item.pending || !sort ? 'mine' : 'all';
        await this.find({filter, tag: '', search: '', sort: 'newest'});
    }
}

/**
 * Starts the page.
 *
 * @param {string} id Id of the element
 */
export const init = async(id) => {
    const pending = new Pending('mod_lumina/gallery:init');
    const root = document.getElementById(id);
    try {
        const gallery = new Gallery(root, await loadTexts());
        await getLightbox();
        if (root.dataset.open) {
            const item = JSON.parse(root.dataset.open);
            const known = gallery.items.some(entry => entry.id === item.id);
            await gallery.open(item.id, known ? gallery.items : [item]);
        }
    } catch (error) {
        // Without the scripts the cards still lead to the pictures, so the page stays of use.
        window.console.warn(error);
    }
    pending.resolve();
};
