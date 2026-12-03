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
 * Catalogues tab of the panel: filters, "Test connection" of each row, the confirmation to delete and the guide
 * "How does it work?" in a modal.
 *
 * @module     local_tresipuntmarket/panel_catalogs
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Config from 'core/config';
import Modal from 'core/modal';
import Notification from 'core/notification';
import {getString, getStrings} from 'core/str';
import {add as addToast} from 'core/toast';

const SELECTORS = {
    ROOT: '[data-region="tpm-panel-catalogs"]',
    ROW: '[data-region="tpm-catalog-row"]',
    SEARCH: '[data-action="tpm-filter-search"]',
    CHIP: '[data-action="tpm-filter-status"]',
    EMPTY: '[data-region="tpm-filter-empty"]',
    TEST: '[data-action="tpm-test-connection"]',
    LASTTEST: '[data-region="tpm-lasttest"]',
    DELETE: '[data-action="tpm-delete"]',
    GUIDE: '[data-action="tpm-guide-open"]',
    GUIDE_TEMPLATE: '[data-region="tpm-guide-template"]',
};

/**
 * Text ready to compare: lower case and without accents.
 *
 * @param {string} text Text
 * @returns {string}
 */
const normalise = (text) => (text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();

/**
 * Shows the rows that match the search and the chosen state.
 *
 * @param {HTMLElement} root Root of the tab
 */
const applyFilters = (root) => {
    const search = root.querySelector(SELECTORS.SEARCH);
    const query = normalise(search ? search.value : '');
    const chip = root.querySelector(`${SELECTORS.CHIP}[aria-pressed="true"]`);
    const status = chip ? chip.dataset.status : 'all';
    let visible = 0;
    root.querySelectorAll(SELECTORS.ROW).forEach((row) => {
        const matches = (status === 'all' || row.dataset.status === status)
            && (query === '' || normalise(row.dataset.search).includes(query));
        row.hidden = !matches;
        visible += matches ? 1 : 0;
    });
    const empty = root.querySelector(SELECTORS.EMPTY);
    if (empty) {
        empty.classList.toggle('d-none', visible > 0);
    }
};

/**
 * Tests the connection of a catalogue and writes the result in its row.
 *
 * @param {HTMLButtonElement} button Button of the row
 */
const testConnection = async(button) => {
    const row = button.closest(SELECTORS.ROW);
    const cell = row ? row.querySelector(SELECTORS.LASTTEST) : null;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
        const result = await Ajax.call([{
            methodname: 'local_tresipuntmarket_catalog_test_connection',
            args: {catalogid: parseInt(button.dataset.catalogid, 10)},
        }])[0];
        const [okShort, failedShort] = await getStrings([
            {key: 'panel_test_ok_short', component: 'local_tresipuntmarket'},
            {key: 'panel_test_failed_short', component: 'local_tresipuntmarket'},
        ]);
        if (cell) {
            const state = document.createElement('div');
            state.className = 'tpm-panel-test-result ' + (result.ok ? 'tpm-panel-state-ok' : 'tpm-panel-state-error');
            state.textContent = result.ok ? okShort : failedShort;
            cell.replaceChildren(document.createTextNode(result.timetestedtext), state);
        }
        const message = await getString(result.ok ? 'panel_test_toast_ok' : 'panel_test_toast_failed',
            'local_tresipuntmarket', {name: row ? row.dataset.name : '', message: result.message});
        await addToast(message, {type: result.ok ? 'success' : 'danger'});
    } catch (error) {
        Notification.exception(error);
    } finally {
        button.disabled = false;
        button.removeAttribute('aria-busy');
    }
};

/**
 * Asks before deleting a catalogue, saying how many courses were imported from it, and deletes it.
 *
 * @param {HTMLAnchorElement} link Delete link of the row
 */
const confirmDelete = async(link) => {
    const name = link.dataset.name;
    const imports = parseInt(link.dataset.imports, 10) || 0;
    const [title, warning, what, disable, label] = await getStrings([
        {key: 'panel_delete_title', component: 'local_tresipuntmarket', param: name},
        {key: 'panel_delete_imports', component: 'local_tresipuntmarket', param: imports},
        {key: 'panel_delete_what', component: 'local_tresipuntmarket'},
        {key: 'panel_delete_disable', component: 'local_tresipuntmarket'},
        {key: 'panel_delete_confirm', component: 'local_tresipuntmarket'},
    ]);
    const keep = await getString('panel_delete_imports_keep', 'local_tresipuntmarket');
    const escape = (text) => {
        const span = document.createElement('span');
        span.textContent = text;
        return span.innerHTML;
    };
    let body = '';
    if (imports > 0) {
        body += `<div class="alert alert-warning"><strong>${escape(warning)}</strong> ${escape(keep)}</div>`;
    }
    body += `<p>${escape(what)}</p><p class="tpm-panel-muted mb-0">${escape(disable)}</p>`;
    try {
        await Notification.deleteCancelPromise(title, body, label);
    } catch (error) {
        // Cancelled.
        return;
    }
    const url = new URL(link.href);
    url.searchParams.set('confirm', '1');
    url.searchParams.set('sesskey', Config.sesskey);
    const form = document.createElement('form');
    form.method = 'post';
    form.action = url.toString();
    document.body.appendChild(form);
    form.submit();
};

/**
 * Opens the guide in a Moodle modal, which keeps the focus inside, closes with Escape and gives the focus back to
 * the button. The guide comes rendered with the page, in a template element.
 *
 * @param {HTMLButtonElement} button Button that opens it
 * @param {HTMLElement} root Root of the tab
 */
const openGuide = async(button, root) => {
    const template = root.querySelector(SELECTORS.GUIDE_TEMPLATE);
    if (!template) {
        return;
    }
    try {
        const modal = await Modal.create({
            title: await getString('panel_guide_title', 'local_tresipuntmarket'),
            body: template.innerHTML,
            large: true,
            removeOnClose: true,
            returnElement: button,
        });
        modal.getRoot()[0].classList.add('tpm-guide-modal');
        modal.getModal()[0].classList.add('modal-xl');
        modal.show();
    } catch (error) {
        Notification.exception(error);
    }
};

/**
 * Initialise the tab.
 */
export const init = () => {
    const root = document.querySelector(SELECTORS.ROOT);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';

    const search = root.querySelector(SELECTORS.SEARCH);
    if (search) {
        search.addEventListener('input', () => applyFilters(root));
    }

    root.addEventListener('click', (e) => {
        const chip = e.target.closest(SELECTORS.CHIP);
        if (chip) {
            root.querySelectorAll(SELECTORS.CHIP).forEach((other) => {
                other.setAttribute('aria-pressed', other === chip ? 'true' : 'false');
            });
            applyFilters(root);
            return;
        }
        const test = e.target.closest(SELECTORS.TEST);
        if (test) {
            e.preventDefault();
            testConnection(test);
            return;
        }
        const remove = e.target.closest(SELECTORS.DELETE);
        if (remove) {
            e.preventDefault();
            confirmDelete(remove);
            return;
        }
        const guide = e.target.closest(SELECTORS.GUIDE);
        if (guide) {
            e.preventDefault();
            openGuide(guide, root);
        }
    });
};
