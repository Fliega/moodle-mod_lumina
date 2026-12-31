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
 * Closes the gaps between cards of different height.
 *
 * The grid has very low rows, and each card takes as many as its height needs. Cards keep their place in the page, so
 * the order for keys and screen readers is the one people see.
 *
 * @module     mod_lumina/masonry
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {number} Height of a row in the style sheet. */
const ROW = 4;

/**
 * Starts the layout of a grid.
 *
 * @param {HTMLElement} grid
 * @returns {Function} Call it after cards were added or removed
 */
export const init = (grid) => {
    let waiting = false;
    const observer = new ResizeObserver(() => refresh());

    const layout = () => {
        waiting = false;
        const cards = [...grid.children];
        // First read all heights, then write: mixing both makes the browser calculate the page again for each card.
        const heights = cards.map(card => card.firstElementChild.offsetHeight);
        const gap = parseFloat(getComputedStyle(grid).columnGap) || 20;
        cards.forEach((card, index) => {
            if (heights[index]) {
                card.style.gridRowEnd = `span ${Math.ceil((heights[index] + gap) / ROW)}`;
            }
        });
        grid.classList.add('is-ready');
    };

    const refresh = () => {
        if (!waiting) {
            waiting = true;
            requestAnimationFrame(layout);
        }
    };

    const watch = () => {
        observer.disconnect();
        observer.observe(grid);
        [...grid.children].forEach(card => observer.observe(card.firstElementChild));
        layout();
    };
    watch();
    return watch;
};
