// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Error log tab of the panel: the technical details of an error open in a row of their own, under the error and
 * across the whole table, instead of lengthening its row (Panel-Errores).
 *
 * The details are a <details> element in their cell, which works without JavaScript; here only their list moves to
 * the new row while they are open, and goes back when they close. The listener sits on the document, in the capture
 * phase because "toggle" does not bubble: Report builder replaces the table when it sorts, filters or changes page.
 *
 * @module     local_tresipuntmarket/panel_errors
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTORS = {
    DETAILS: '.tpm-panel-errors .tpm-panel-report details.tpm-panel-details',
    LIST: '.tpm-panel-details-list',
};

const CLASSES = {
    ROW: 'tpm-panel-detail-row',
    MOVED: 'tpm-panel-details-moved',
};

/** @type {WeakMap<HTMLDetailsElement, HTMLTableRowElement>} Row opened for each details element. */
const openRows = new WeakMap();

let initialised = false;

/**
 * Moves the list of an opened details element to a new row under its own.
 *
 * @param {HTMLDetailsElement} details Details of an error
 */
const openRow = (details) => {
    const row = details.closest('tr');
    const list = details.querySelector(SELECTORS.LIST);
    if (!row || !list || openRows.has(details)) {
        return;
    }
    const detailRow = document.createElement('tr');
    detailRow.className = CLASSES.ROW;
    const cell = document.createElement('td');
    cell.colSpan = row.cells.length;
    cell.appendChild(list);
    detailRow.appendChild(cell);
    row.after(detailRow);
    details.classList.add(CLASSES.MOVED);
    openRows.set(details, detailRow);
};

/**
 * Takes the list back to its details element and removes the row.
 *
 * @param {HTMLDetailsElement} details Details of an error
 */
const closeRow = (details) => {
    const detailRow = openRows.get(details);
    if (!detailRow) {
        return;
    }
    const list = detailRow.querySelector(SELECTORS.LIST);
    if (list) {
        details.appendChild(list);
    }
    detailRow.remove();
    details.classList.remove(CLASSES.MOVED);
    openRows.delete(details);
};

/**
 * Initialise the tab.
 */
export const init = () => {
    if (initialised) {
        return;
    }
    initialised = true;
    document.addEventListener('toggle', (e) => {
        const details = e.target;
        if (!(details instanceof HTMLDetailsElement) || !details.matches(SELECTORS.DETAILS)) {
            return;
        }
        if (details.open) {
            openRow(details);
        } else {
            closeRow(details);
        }
    }, true);
};
