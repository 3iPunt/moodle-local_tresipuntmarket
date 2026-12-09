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
 * Confirmations of the catalogue provider (Prov-Confirmar-revocar, Prov-Confirmar-renovar): revoke and renew in a
 * core/modal, and the short ones (suspend, withdraw a course) with core/notification.
 *
 * - A button or link with data-action="tpm-origin-confirm" carries the context of origin_confirm_revoke or
 *   origin_confirm_renew in data-confirm (output/origin/confirm::get_json()). The form in the modal posts like it does
 *   without JavaScript, so the new kit of "Renew" is drawn in the response of that POST, never after a redirection.
 * - Revoke: the button turns on only when the typed name is the name of the client. The server checks it again.
 * - A submit button with data-action="tpm-origin-ask" asks first, with data-ask-title, data-ask-question and
 *   data-ask-label, and then submits its form with its own name and value.
 * - Titles and questions are plain text (names of clients and courses): core/modal puts them as HTML, so they are
 *   escaped first (escapeHtml()).
 *
 * @module     local_tresipuntmarket/origin_confirm
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import Templates from 'core/templates';

const SELECTORS = {
    OPEN: '[data-action="tpm-origin-confirm"]',
    ASK: '[data-action="tpm-origin-ask"]',
    NAME: '[data-region="tpm-origin-confirm-name"]',
    SUBMIT: '[data-region="tpm-origin-confirm-submit"]',
    REVOKE: '[data-region="tpm-origin-confirm-revoke"]',
    RENEW: '[data-region="tpm-origin-confirm-renew"]',
    GRACE_DAYS: '[data-region="tpm-origin-grace-days"]',
};

/** Roots already listening. */
const ready = new WeakSet();

/**
 * Text as it is compared: without the spaces at the ends.
 *
 * @param {string} text Text
 * @returns {string}
 */
const clean = (text) => (text || '').trim();

/**
 * Plain text escaped for a place that takes HTML (the title and the body of core/modal).
 *
 * @param {string} text Plain text
 * @returns {string} The same text, with <, > and & as entities
 */
export const escapeHtml = (text) => {
    const node = document.createElement('div');
    node.textContent = text || '';
    return node.innerHTML;
};

/**
 * Revoke: the button turns on only when the name matches, and Enter does nothing until then.
 *
 * @param {HTMLFormElement} form Form of origin_confirm_revoke
 */
export const setupRevoke = (form) => {
    const input = form.querySelector(SELECTORS.NAME);
    const submit = form.querySelector(SELECTORS.SUBMIT);
    if (!input || !submit || form.dataset.tpmReady) {
        return;
    }
    form.dataset.tpmReady = '1';
    const expected = clean(form.dataset.name);
    const update = () => {
        submit.disabled = clean(input.value) !== expected;
    };
    input.addEventListener('input', update);
    form.addEventListener('submit', (e) => {
        if (submit.disabled) {
            e.preventDefault();
        }
    });
    update();
};

/**
 * Renew: the days only count while "Within" is chosen.
 *
 * @param {HTMLFormElement} form Form of origin_confirm_renew
 */
export const setupRenew = (form) => {
    const select = form.querySelector(SELECTORS.GRACE_DAYS);
    if (!select || form.dataset.tpmReady) {
        return;
    }
    form.dataset.tpmReady = '1';
    const update = () => {
        const mode = form.querySelector('input[name="gracemode"]:checked');
        select.disabled = !!mode && mode.value === 'now';
    };
    form.addEventListener('change', (e) => {
        if (e.target.name === 'gracemode') {
            update();
        }
    });
    update();
};

/**
 * Opens a confirmation in a modal, from the context of its button.
 *
 * @param {HTMLElement} trigger Button or link with data-confirm
 * @returns {Promise<boolean>} Whether it opened
 */
const open = async(trigger) => {
    let context = null;
    try {
        context = JSON.parse(trigger.dataset.confirm || 'null');
    } catch (e) {
        context = null;
    }
    if (!context || (context.type !== 'revoke' && context.type !== 'renew')) {
        return false;
    }
    const {html, js} = await Templates.renderForPromise('local_tresipuntmarket/origin_confirm_' + context.type, context);
    const modal = await Modal.create({
        title: escapeHtml(context.title),
        body: html,
        removeOnClose: true,
        returnElement: trigger,
    });
    const root = modal.getRoot();
    root.on(ModalEvents.shown, () => {
        const form = root[0].querySelector('form');
        if (!form) {
            return;
        }
        if (context.type === 'revoke') {
            setupRevoke(form);
            const input = form.querySelector(SELECTORS.NAME);
            if (input) {
                input.focus();
            }
        } else {
            setupRenew(form);
        }
    });
    modal.show();
    Templates.runTemplateJS(js);
    return true;
};

/**
 * Asks before a short action (suspend, withdraw) and then submits the form of the button with its name and value.
 *
 * @param {HTMLButtonElement} button Submit button with data-ask-*
 */
const ask = async(button) => {
    try {
        // The label is set as text by core/modal; the title and the question, as HTML.
        await Notification.saveCancelPromise(
            escapeHtml(button.dataset.askTitle || button.textContent.trim()),
            escapeHtml(button.dataset.askQuestion || ''),
            button.dataset.askLabel || button.textContent.trim(),
            {triggerElement: button}
        );
    } catch (e) {
        // Cancelled.
        return;
    }
    const form = button.form;
    if (!form) {
        return;
    }
    if (typeof form.requestSubmit === 'function') {
        form.requestSubmit(button);
        return;
    }
    const field = document.createElement('input');
    field.type = 'hidden';
    field.name = button.name;
    field.value = button.value;
    form.appendChild(field);
    form.submit();
};

/**
 * Listens for the confirmations inside a region of the page, including the forms drawn as the page itself.
 *
 * @param {string} selector Selector of the region
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root || ready.has(root)) {
        return;
    }
    ready.add(root);

    root.addEventListener('click', (e) => {
        const trigger = e.target.closest(SELECTORS.OPEN);
        if (trigger && root.contains(trigger)) {
            e.preventDefault();
            open(trigger).then((opened) => {
                // Without a context the link takes to the page of the confirmation.
                if (!opened && trigger.href) {
                    window.location.href = trigger.href;
                }
                return opened;
            }).catch(Notification.exception);
            return;
        }
        const button = e.target.closest(SELECTORS.ASK);
        if (button && root.contains(button)) {
            e.preventDefault();
            ask(button);
        }
    });

    // The confirmation as a page of its own (without the modal).
    root.querySelectorAll(SELECTORS.REVOKE).forEach(setupRevoke);
    root.querySelectorAll(SELECTORS.RENEW).forEach(setupRenew);
};
