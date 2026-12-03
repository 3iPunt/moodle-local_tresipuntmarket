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
 * Health tab of the panel: "Check now" tests the active catalogues from the browser.
 *
 * One request per catalogue to the service that tests a connection, two at a time: each request ends when its
 * catalogue answers or times out, so several broken catalogues cannot add up to a timeout of the whole page. A status
 * region says how far it has got. When every catalogue has answered, the page "checked" gives the notice with the
 * results saved and shows the tab again. Without JavaScript the form posts and the server tests them all.
 *
 * @module     local_tresipuntmarket/panel_health
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getString} from 'core/str';

const COMPONENT = 'local_tresipuntmarket';

const SELECTORS = {
    ROOT: '[data-region="tpm-panel-health"]',
    FORM: '[data-region="tpm-health-checknow"]',
    STATUS: '[data-region="tpm-health-checknow-status"]',
};

/** @type {number} Catalogues tested at the same time. */
const CONCURRENCY = 2;

/**
 * Runs a task for each item, with at most `limit` of them running at the same time.
 *
 * @param {Array} items Items
 * @param {number} limit Tasks running at the same time
 * @param {Function} task Async function that takes an item
 * @returns {Promise} Resolved when every task has ended
 */
const runLimited = (items, limit, task) => {
    let next = 0;
    const worker = async() => {
        while (next < items.length) {
            const item = items[next];
            next++;
            await task(item);
        }
    };
    return Promise.all(Array.from({length: Math.min(limit, items.length)}, worker));
};

/**
 * Tests every active catalogue and, when all have answered, opens the page that gives the notice.
 *
 * @param {HTMLFormElement} form Form of "Check now"
 * @param {number[]} ids Ids of the active catalogues
 */
const checkAll = async(form, ids) => {
    const root = form.closest(SELECTORS.ROOT) || document;
    const status = root.querySelector(SELECTORS.STATUS);
    const button = form.querySelector('[type="submit"]');
    const errors = [];
    let done = 0;
    let shown = 0;

    // The strings arrive asynchronously: only the newest progress is written, so a slow one never overwrites it.
    const progress = async() => {
        const current = ++shown;
        const text = await getString('panel_health_checking', COMPONENT,
            {current: Math.min(done + 1, ids.length), total: ids.length});
        if (status && current === shown) {
            status.textContent = text;
        }
    };

    form.dataset.running = '1';
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
        await progress();
        await runLimited(ids, CONCURRENCY, async(catalogid) => {
            try {
                // The service saves the result in the catalogue, as the Health tab reads it.
                await Ajax.call([{
                    methodname: 'local_tresipuntmarket_catalog_test_connection',
                    args: {catalogid},
                }])[0];
            } catch (error) {
                errors.push(error);
            }
            done++;
            await progress();
        });
        if (!errors.length) {
            window.location.assign(form.dataset.checkedurl);
            return;
        }
        // Something did not answer (session expired, server down...): say so and let the administrator see why.
        const text = await getString('panel_health_checkerrors', COMPONENT, {errors: errors.length, total: ids.length});
        shown++;
        if (status) {
            status.textContent = text;
        }
        Notification.exception(errors[0]);
    } catch (error) {
        Notification.exception(error);
    }
    delete form.dataset.running;
    button.disabled = false;
    button.removeAttribute('aria-busy');
};

/**
 * Initialise the tab.
 */
export const init = () => {
    const form = document.querySelector(SELECTORS.FORM);
    if (!form || form.dataset.initialised) {
        return;
    }
    form.dataset.initialised = '1';
    form.addEventListener('submit', (e) => {
        const ids = (form.dataset.catalogids || '').split(',').map((id) => parseInt(id, 10)).filter((id) => id > 0);
        if (!ids.length || !form.dataset.checkedurl) {
            // Nothing to test from here: the form posts as it does without JavaScript.
            return;
        }
        e.preventDefault();
        if (!form.dataset.running) {
            checkAll(form, ids);
        }
    });
};
