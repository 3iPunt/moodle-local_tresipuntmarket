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
 * Provider › Offered courses (Prov-Cursos) and the page of a course (Prov-Curso-ofrecer).
 *
 * - The traffic light of each row unfolds its detail under the row.
 * - The boxes of the rows select courses: the bar of the selection shows how many, with Prepare, Offer, Withdraw and
 *   "Clear the selection". Offer and Withdraw post the form of the page with courseids[].
 * - Withdraw (one or several) asks first (origin_confirm).
 * - "Prepare" opens origin_course_prepare in a modal, built from data-prepare of each row: one course, or the ones
 *   selected that need it. The form in the modal posts like the page without JavaScript.
 *
 * @module     local_tresipuntmarket/origin_courses
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {add as addToast} from 'core/toast';
import * as Confirm from 'local_tresipuntmarket/origin_confirm';

const COMPONENT = 'local_tresipuntmarket';

const SELECTORS = {
    ROW: '[data-region="tpm-origin-course-row"]',
    SELECT: '[data-region="tpm-origin-course-select"]',
    SELECT_ALL: '[data-action="tpm-origin-select-all"]',
    BATCH: '[data-region="tpm-origin-batch"]',
    BATCH_COUNT: '[data-region="tpm-origin-batch-count"]',
    BATCH_PREPARE: '[data-action="tpm-origin-batch-prepare"]',
    BATCH_CLEAR: '[data-action="tpm-origin-batch-clear"]',
    READY_TOGGLE: '[data-action="tpm-origin-ready-toggle"]',
    PREPARE: '[data-action="tpm-origin-prepare"]',
};

/** Class of a selected row. */
const SELECTED = 'tpm-origin-row-selected';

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
 * Updates the bar of the selection, the selected rows and the box "Select all".
 *
 * @param {HTMLElement} root Region of the page
 */
const updateSelection = async(root) => {
    const boxes = Array.from(root.querySelectorAll(SELECTORS.SELECT));
    const chosen = boxes.filter((box) => box.checked);
    boxes.forEach((box) => {
        const row = box.closest(SELECTORS.ROW);
        if (row) {
            row.classList.toggle(SELECTED, box.checked);
        }
    });
    const all = root.querySelector(SELECTORS.SELECT_ALL);
    if (all) {
        all.checked = boxes.length > 0 && chosen.length === boxes.length;
        all.indeterminate = chosen.length > 0 && chosen.length < boxes.length;
    }
    const bar = root.querySelector(SELECTORS.BATCH);
    if (!bar) {
        return;
    }
    bar.hidden = chosen.length === 0;
    if (chosen.length) {
        bar.querySelector(SELECTORS.BATCH_COUNT).textContent = await getString('origin_courses_selected', COMPONENT,
            chosen.length);
    }
};

/**
 * Opens "Prepare" in a modal for some courses.
 *
 * @param {HTMLElement} root Region of the page
 * @param {Array} items What each course needs (data-prepare)
 * @param {HTMLElement} trigger Element that gets the focus back
 */
const openPrepare = async(root, items, trigger) => {
    if (!items.length) {
        addToast(await getString('origin_courses_nothingtoprepare', COMPONENT), {type: 'info'});
        return;
    }
    const langs = readJson(root, 'langs', []);
    const single = items.length === 1;
    const courses = items.map((item) => Object.assign({}, item, {
        langs: langs.map((lang) => Object.assign({}, lang, {selected: lang.value === (item.lang || '')})),
    }));
    const [title, submitlabel] = await Promise.all([
        single ? getString('origin_courseprep_title_one', COMPONENT, courses[0].name)
            : getString('origin_courseprep_title_many', COMPONENT, courses.length),
        single ? getString('origin_courseprep_submit', COMPONENT)
            : getString('origin_courseprep_submit_many', COMPONENT, courses.length),
    ]);
    const context = {
        single: single,
        many: !single,
        title: title,
        submitlabel: submitlabel,
        courses: courses,
        course: single ? courses[0] : null,
        count: courses.length,
        actionurl: root.dataset.actionurl,
        sesskey: root.dataset.sesskey,
    };
    const {html, js} = await Templates.renderForPromise('local_tresipuntmarket/origin_course_prepare', context);
    const modal = await Modal.create({
        // The name of the course is plain text, and core/modal sets the title as HTML.
        title: Confirm.escapeHtml(title),
        body: html,
        large: !single,
        removeOnClose: true,
        returnElement: trigger,
    });
    modal.show();
    Templates.runTemplateJS(js);
};

/**
 * What a row needs to be prepared, or null when it is ready.
 *
 * @param {HTMLElement} row Row
 * @returns {Object|null}
 */
const itemOf = (row) => {
    const item = readJson(row, 'prepare', null);
    return item && item.id ? item : null;
};

/**
 * Starts the page.
 *
 * @param {string} selector Selector of the region (origin_courses or origin_course_page)
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root || root.dataset.tpmReady) {
        return;
    }
    root.dataset.tpmReady = '1';
    Confirm.init(selector);

    root.addEventListener('change', (e) => {
        if (e.target.matches(SELECTORS.SELECT_ALL)) {
            root.querySelectorAll(SELECTORS.SELECT).forEach((box) => {
                box.checked = e.target.checked;
            });
        }
        if (e.target.matches(SELECTORS.SELECT_ALL) || e.target.matches(SELECTORS.SELECT)) {
            updateSelection(root).catch(Notification.exception);
        }
    });

    root.addEventListener('click', (e) => {
        const toggle = e.target.closest(SELECTORS.READY_TOGGLE);
        if (toggle) {
            const open = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            const detail = document.getElementById(toggle.getAttribute('aria-controls'));
            if (detail) {
                detail.hidden = !open;
            }
            return;
        }
        if (e.target.closest(SELECTORS.BATCH_CLEAR)) {
            root.querySelectorAll(SELECTORS.SELECT + ', ' + SELECTORS.SELECT_ALL).forEach((box) => {
                box.checked = false;
            });
            updateSelection(root).catch(Notification.exception);
            return;
        }
        const batch = e.target.closest(SELECTORS.BATCH_PREPARE);
        if (batch) {
            const rows = Array.from(root.querySelectorAll(SELECTORS.SELECT + ':checked'))
                .map((box) => box.closest(SELECTORS.ROW)).filter((row) => !!row);
            openPrepare(root, rows.map(itemOf).filter((item) => !!item), batch).catch(Notification.exception);
            return;
        }
        const prepare = e.target.closest(SELECTORS.PREPARE);
        if (prepare) {
            // The row of the link, or its detail just under it, or the page of one course.
            let row = prepare.closest(SELECTORS.ROW);
            if (!row) {
                const detail = prepare.closest('tr');
                row = detail ? detail.previousElementSibling : root.querySelector(SELECTORS.ROW);
            }
            const item = row ? itemOf(row) : null;
            if (item) {
                e.preventDefault();
                openPrepare(root, [item], prepare).catch(Notification.exception);
            }
        }
    });

    updateSelection(root).catch(Notification.exception);
};
