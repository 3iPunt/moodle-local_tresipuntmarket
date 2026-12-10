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
 * Steps of the wizard "New client" (Prov-Cliente-nuevo-1, -2).
 *
 * Steps 1 and 2 are one moodleform with a fieldset per step (their ids in data-steps). This module shows one at a
 * time: step 1 with "Next" and "Cancel", step 2 with the buttons of the form and "Back". "Next" checks the required
 * fields of step 1 first. When the server sends the form back with an error, the step with the first error opens.
 * Without JavaScript both steps show and the form works the same.
 *
 * It also writes under the expiry the date it would expire (data-expiry, by months).
 *
 * @module     local_tresipuntmarket/origin_client_wizard
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTORS = {
    FORM: '[data-region="tpm-origin-wizard-form"] form',
    NAV: '[data-region="tpm-origin-wizard-nav"]',
    NEXT_GROUP: '[data-region="tpm-origin-wizard-next"]',
    NEXT: '[data-action="tpm-origin-wizard-next"]',
    BACK: '[data-action="tpm-origin-wizard-back"]',
    STEP_ITEM: '.tpm-origin-stepper-item',
    STEP_SR: '[data-region="tpm-origin-stepper-sr"]',
    PROGRESS: '[data-region="tpm-origin-wizard-progress"]',
    EXPIRY: 'select[name="expirymonths"]',
    EXPIRY_HELP: '[data-region="tpm-origin-expiryhelp"]',
    INVALID: '.is-invalid',
    FIELDS: 'input:not([type="hidden"]), select, textarea',
};

/** Class that hides a step. */
const HIDDEN = 'd-none';

/**
 * Reads a JSON data attribute.
 *
 * @param {HTMLElement} node Node
 * @param {string} name Name in dataset
 * @param {*} fallback Value when it is missing or wrong
 * @returns {*}
 */
const readJson = (node, name, fallback) => {
    try {
        const value = JSON.parse(node.dataset[name] || 'null');
        return value === null ? fallback : value;
    } catch (e) {
        return fallback;
    }
};

/**
 * The container of the buttons of the moodleform (submit and cancel).
 *
 * @param {HTMLFormElement} form Form
 * @returns {HTMLElement|null}
 */
const formButtons = (form) => {
    const submit = form.querySelector('[type="submit"][name="submitbutton"]') || form.querySelector('[type="submit"]');
    if (!submit) {
        return null;
    }
    // The whole row of add_action_buttons() (submit and cancel). Inside that group each button has a field of its own,
    // so closest() alone stops at the one of the submit and leaves the "Cancel" of the form showing in step 1.
    return form.querySelector('#fitem_id_buttonar') || submit.closest('[data-groupname], .fitem, .form-group') ||
        submit.parentElement;
};

/**
 * Empty required fields of a step, the first one focused and marked.
 *
 * @param {HTMLElement} fieldset Step
 * @returns {boolean} Whether all of them have a value
 */
const checkRequired = (fieldset) => {
    let first = null;
    fieldset.querySelectorAll(SELECTORS.FIELDS).forEach((field) => {
        const required = field.required || field.getAttribute('aria-required') === 'true';
        if (!required || field.disabled || field.offsetParent === null) {
            return;
        }
        const empty = field.type === 'checkbox' || field.type === 'radio' ? !field.checked : field.value.trim() === '';
        field.classList.toggle('is-invalid', empty);
        if (empty) {
            field.setAttribute('aria-invalid', 'true');
            first = first || field;
        } else {
            field.removeAttribute('aria-invalid');
        }
    });
    if (first) {
        first.focus();
        return false;
    }
    return true;
};

/**
 * Starts the wizard.
 *
 * @param {string} selector Selector of the region (origin_client_wizard)
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    const form = root ? root.querySelector(SELECTORS.FORM) : null;
    if (!form || root.dataset.tpmReady) {
        return;
    }
    root.dataset.tpmReady = '1';

    const ids = readJson(root, 'steps', []);
    const steps = ids.map((id) => document.getElementById(id)).filter((node) => node && form.contains(node));
    const progress = readJson(root, 'progress', []);
    const nav = root.querySelector(SELECTORS.NAV);
    const buttons = formButtons(form);

    // Expiry: the date under the select, for the months chosen.
    const expiry = readJson(root, 'expiry', {});
    const select = form.querySelector(SELECTORS.EXPIRY);
    const help = form.querySelector(SELECTORS.EXPIRY_HELP);
    if (select && help) {
        const write = () => {
            if (Object.prototype.hasOwnProperty.call(expiry, select.value)) {
                help.textContent = expiry[select.value];
            }
        };
        select.addEventListener('change', write);
        write();
    }

    if (steps.length !== 2 || !nav || !buttons) {
        return;
    }
    const nextGroup = nav.querySelector(SELECTORS.NEXT_GROUP);
    const back = nav.querySelector(SELECTORS.BACK);
    steps[0].after(nextGroup);
    // "Back" first, in the same line as the buttons of the form (the flex row of their group, when there is one).
    (buttons.querySelector('.d-flex') || buttons).prepend(back);

    /**
     * Shows a step.
     *
     * @param {number} n 1 or 2
     * @param {boolean} focus Whether to move the focus to its first field
     */
    const show = (n, focus) => {
        steps[0].classList.toggle(HIDDEN, n !== 1);
        nextGroup.classList.toggle(HIDDEN, n !== 1);
        steps[1].classList.toggle(HIDDEN, n !== 2);
        buttons.classList.toggle(HIDDEN, n !== 2);
        root.dataset.step = String(n);

        root.querySelectorAll(SELECTORS.STEP_ITEM).forEach((item) => {
            const step = Number(item.dataset.step);
            item.classList.toggle('tpm-origin-is-current', step === n);
            item.classList.toggle('tpm-origin-is-done', step < n);
            if (step === n) {
                item.setAttribute('aria-current', 'step');
            } else {
                item.removeAttribute('aria-current');
            }
            const sr = item.querySelector(SELECTORS.STEP_SR);
            if (sr) {
                let said = '';
                if (step < n) {
                    said = root.dataset.srdone;
                } else if (step === n) {
                    said = root.dataset.srcurrent;
                }
                sr.textContent = said;
            }
        });
        const text = root.querySelector(SELECTORS.PROGRESS);
        if (text && progress[n - 1]) {
            text.textContent = progress[n - 1];
        }
        if (focus) {
            const field = steps[n - 1].querySelector(SELECTORS.FIELDS);
            if (field) {
                field.focus();
            }
        }
    };

    root.addEventListener('click', (e) => {
        if (e.target.closest(SELECTORS.NEXT)) {
            e.preventDefault();
            if (checkRequired(steps[0])) {
                show(2, true);
            }
        } else if (e.target.closest(SELECTORS.BACK)) {
            e.preventDefault();
            show(1, true);
        }
    });

    // Enter in a field of step 1 goes to the next step instead of creating the access.
    steps[0].addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target.matches('input:not([type="submit"]):not([type="button"])')) {
            e.preventDefault();
            if (checkRequired(steps[0])) {
                show(2, true);
            }
        }
    });

    nav.remove();
    const error = form.querySelector(SELECTORS.INVALID);
    show(error && steps[1].contains(error) ? 2 : 1, false);
};
