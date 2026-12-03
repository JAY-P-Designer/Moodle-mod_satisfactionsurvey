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
 * Dependency-free sortable list: native HTML5 drag-and-drop plus an
 * accessible keyboard fallback (ArrowUp/ArrowDown on the drag handle).
 *
 * @module     mod_satisfactionsurvey/sortable
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    'use strict';

    /**
     * Make the children of a container sortable.
     *
     * @param {HTMLElement} container The list container.
     * @param {Object} options Options.
     * @param {String} options.itemSelector Selector of sortable items.
     * @param {String} options.handleSelector Selector of the drag handle.
     * @param {Function} options.onReorder Called with the container after a move.
     */
    const init = (container, options) => {
        let dragged = null;

        container.addEventListener('dragstart', (event) => {
            const item = event.target.closest(options.itemSelector);
            if (!item) {
                return;
            }
            dragged = item;
            item.classList.add('satisfactionsurvey-dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', '');
        });

        container.addEventListener('dragend', () => {
            if (dragged) {
                dragged.classList.remove('satisfactionsurvey-dragging');
                dragged = null;
            }
        });

        container.addEventListener('dragover', (event) => {
            if (!dragged) {
                return;
            }
            event.preventDefault();
            const target = event.target.closest(options.itemSelector);
            if (!target || target === dragged) {
                return;
            }
            const rect = target.getBoundingClientRect();
            const before = (event.clientY - rect.top) < rect.height / 2;
            target.parentNode.insertBefore(dragged,
                before ? target : target.nextSibling);
        });

        container.addEventListener('drop', (event) => {
            if (!dragged) {
                return;
            }
            event.preventDefault();
            options.onReorder(container);
        });

        // Keyboard support on the handle.
        container.addEventListener('keydown', (event) => {
            const handle = event.target.closest(options.handleSelector);
            if (!handle || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) {
                return;
            }
            event.preventDefault();
            const item = handle.closest(options.itemSelector);
            const sibling = event.key === 'ArrowUp'
                ? item.previousElementSibling : item.nextElementSibling;
            if (!sibling || !sibling.matches(options.itemSelector)) {
                return;
            }
            if (event.key === 'ArrowUp') {
                item.parentNode.insertBefore(item, sibling);
            } else {
                item.parentNode.insertBefore(sibling, item);
            }
            handle.focus();
            options.onReorder(container);
        });
    };

    return {init};
});
