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
 * "What it can see" in the record of a client (Prov-Cliente-alcance): the tree of the shared category, the loose
 * courses and the exclusions.
 *
 * Each box says whether the client sees it. Ticking or unticking a category does the same to everything inside it;
 * unticking something inside a ticked category makes an exclusion; a course ticked outside a ticked category is a
 * loose course. A category that is not ticked but has courses seen is half ticked. The summary ("Sees 11 of 24
 * courses"), the loose courses and the exclusions follow the boxes, and the form posts the boxes as they are.
 *
 * Loose courses are searched among the courses of the offer: first in the browser (data-courses), at once, and then
 * on the server (SERVICE_SCOPE_COURSES), which also finds them by their short name or summary. Without the service
 * (before the upgrade that installs it) the search of the browser is enough.
 *
 * @module     local_tresipuntmarket/origin_client_scope
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {getStrings} from 'core/str';

/** Web service that searches the courses of the offer (contract of phase 9, 9b). */
export const SERVICE_SCOPE_COURSES = 'local_tresipuntmarket_origin_scope_courses';

/** Options shown by the search of loose courses. */
const MAX_OPTIONS = 8;

/** Milliseconds without typing before the server is asked. */
const SEARCH_DELAY = 300;

const COMPONENT = 'local_tresipuntmarket';

const SELECTORS = {
    PANEL: '[data-region="tpm-origin-scope-panel"]',
    SCOPE: 'input[name="scope"]',
    ITEM: '.tpm-origin-tree-item',
    CATEGORY: '.tpm-origin-tree-cat',
    BOX: '[data-region="tpm-origin-tree-box"]',
    NOTE: '[data-region="tpm-origin-tree-note"]',
    LABEL: '.tpm-origin-tree-label',
    TOGGLE: '[data-action="tpm-origin-tree-toggle"]',
    SUMMARY: '[data-region="tpm-origin-scope-summary"]',
    DETAIL: '[data-region="tpm-origin-scope-detail"]',
    METER: '[data-region="tpm-origin-scope-meter"]',
    EMPTY: '[data-region="tpm-origin-scope-empty"]',
    LOOSE: '[data-region="tpm-origin-scope-loose"]',
    EXCLUSIONS: '[data-region="tpm-origin-scope-exclusions"]',
    UNCHECK: '[data-action="tpm-origin-scope-uncheck"]',
    CHECK: '[data-action="tpm-origin-scope-check"]',
    SEARCH: '[role="combobox"]',
    OPTIONS: '[role="listbox"]',
};

/**
 * Text ready to compare: lower case and without accents.
 *
 * @param {string} text Text
 * @returns {string}
 */
const normalise = (text) => (text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();

/**
 * The box of an item of the tree.
 *
 * @param {HTMLElement} item Item
 * @returns {HTMLInputElement}
 */
const boxOf = (item) => item.querySelector(':scope > .tpm-origin-tree-row > ' + SELECTORS.BOX);

/**
 * The category that holds an item, or null at the top of the tree.
 *
 * @param {HTMLElement} item Item
 * @returns {HTMLElement|null}
 */
const parentOf = (item) => item.parentElement.closest(SELECTORS.CATEGORY);

/**
 * Whether the category that holds an item is seen whole.
 *
 * @param {HTMLElement} item Item
 * @returns {boolean}
 */
const parentChecked = (item) => {
    const parent = parentOf(item);
    return !!parent && boxOf(parent).checked;
};

/**
 * The name of an item and of its category, as the canvas writes them.
 *
 * @param {HTMLElement} item Item
 * @returns {{name: string, parent: string}}
 */
const namesOf = (item) => {
    const parent = parentOf(item);
    const label = item.querySelector(':scope > .tpm-origin-tree-row > ' + SELECTORS.LABEL);
    const parentLabel = parent ? parent.querySelector(':scope > .tpm-origin-tree-row > ' + SELECTORS.LABEL) : null;
    return {name: label ? label.textContent.trim() : '', parent: parentLabel ? parentLabel.textContent.trim() : ''};
};

/**
 * Fills a template string: {$a->key} or {$a}.
 *
 * @param {string} text String
 * @param {Object|string|number} a Values
 * @returns {string}
 */
const fill = (text, a) => {
    if (typeof a !== 'object') {
        return text.replace('{$a}', String(a));
    }
    return Object.keys(a).reduce((result, key) => result.split('{$a->' + key + '}').join(String(a[key])), text);
};

/**
 * Creates the element of a loose course or of an exclusion.
 *
 * @param {Object} entry Name, parent, type and id
 * @param {Object} strings Strings
 * @param {boolean} loose Whether it is a loose course (chip) or an exclusion
 * @returns {HTMLElement}
 */
const entryNode = (entry, strings, loose) => {
    const li = document.createElement('li');
    li.dataset.id = entry.id;
    li.dataset.type = entry.type;
    const text = document.createElement('span');
    text.textContent = loose ? entry.name : '«' + entry.name + '»';
    if (entry.parent) {
        const parent = document.createElement('span');
        parent.className = 'tpm-panel-muted';
        parent.textContent = ' · ' + entry.parent;
        text.appendChild(parent);
    }
    li.appendChild(text);
    const button = document.createElement('button');
    button.type = 'button';
    button.dataset.id = entry.id;
    button.dataset.type = entry.type;
    if (loose) {
        li.className = 'tpm-origin-chipitem';
        button.className = 'tpm-origin-chip-remove';
        button.dataset.action = 'tpm-origin-scope-uncheck';
        button.setAttribute('aria-label', fill(strings.remove, entry.name));
        button.textContent = '×';
    } else {
        button.className = 'btn btn-link btn-sm';
        button.dataset.action = 'tpm-origin-scope-check';
        button.textContent = strings.unexclude;
    }
    li.appendChild(button);
    return li;
};

/**
 * Works out the notes, the half ticked categories, the summary, the loose courses and the exclusions.
 *
 * @param {HTMLElement} root Form
 * @param {Object} strings Strings
 */
const refresh = (root, strings) => {
    const items = Array.from(root.querySelectorAll(SELECTORS.ITEM));
    const counts = {categories: 0, courses: 0, exclusions: 0};
    const loose = [];
    const exclusions = [];

    // Deepest first, so each category counts the courses of its subcategories.
    items.slice().reverse().forEach((item) => {
        const box = boxOf(item);
        const inparent = parentChecked(item);
        const excluded = inparent && !box.checked;
        const label = item.querySelector(':scope > .tpm-origin-tree-row > ' + SELECTORS.LABEL);
        const note = item.querySelector(':scope > .tpm-origin-tree-row > ' + SELECTORS.NOTE);
        label.classList.toggle('tpm-origin-tree-excluded', excluded);
        note.classList.toggle('tpm-origin-tree-note-excluded', excluded);
        if (excluded) {
            exclusions.unshift(Object.assign({type: item.dataset.type, id: item.dataset.id}, namesOf(item)));
        }
        if (item.dataset.type !== 'category') {
            note.textContent = excluded ? strings.excluded : '';
            if (box.checked && !inparent) {
                loose.unshift(Object.assign({type: 'course', id: item.dataset.id}, namesOf(item)));
            }
            return;
        }
        const courses = item.querySelectorAll('.tpm-origin-tree-course ' + SELECTORS.BOX);
        const seen = Array.from(courses).filter((course) => course.checked).length;
        box.indeterminate = !box.checked && seen > 0;
        item.querySelector(':scope > .tpm-origin-tree-row').classList.toggle('tpm-origin-tree-on', box.checked);
        if (box.checked && !inparent) {
            counts.categories++;
        }
        if (excluded) {
            note.textContent = strings.excluded;
        } else if (box.checked || seen > 0) {
            note.textContent = fill(strings.count, {visible: seen, total: courses.length});
        } else {
            note.textContent = '';
        }
    });
    counts.courses = loose.length;
    counts.exclusions = exclusions.length;

    const all = root.querySelectorAll('.tpm-origin-tree-course ' + SELECTORS.BOX);
    const visible = Array.from(all).filter((box) => box.checked).length;
    root.querySelector(SELECTORS.SUMMARY).textContent = fill(strings.summary, {visible: visible, total: all.length});
    root.querySelector(SELECTORS.DETAIL).textContent = fill(strings.detail, counts);
    const meter = root.querySelector(SELECTORS.METER);
    if (meter) {
        meter.style.width = (all.length ? Math.round(visible * 100 / all.length) : 0) + '%';
    }
    const empty = root.querySelector(SELECTORS.EMPTY);
    if (empty) {
        empty.hidden = visible > 0;
    }
    root.querySelector(SELECTORS.LOOSE).replaceChildren(...loose.map((entry) => entryNode(entry, strings, true)));
    root.querySelector(SELECTORS.EXCLUSIONS).replaceChildren(...exclusions.map((entry) => entryNode(entry, strings, false)));
};

/**
 * Ticks or unticks an item and, for a category, everything inside it.
 *
 * @param {HTMLElement} item Item
 * @param {boolean} checked Ticked
 */
const setItem = (item, checked) => {
    boxOf(item).checked = checked;
    item.querySelectorAll(SELECTORS.BOX).forEach((box) => {
        box.checked = checked;
        box.indeterminate = false;
    });
};

/**
 * The search of loose courses: a combobox over the courses of the offer that the client does not see yet.
 *
 * @param {HTMLElement} root Form
 * @param {Object} strings Strings
 * @param {Function} onPick Called with the id of the course chosen
 */
const initSearch = (root, strings, onPick) => {
    const input = root.querySelector(SELECTORS.SEARCH);
    const list = root.querySelector(SELECTORS.OPTIONS);
    if (!input || !list) {
        return;
    }
    let courses = [];
    try {
        courses = JSON.parse(root.dataset.courses || '[]');
    } catch (e) {
        courses = [];
    }
    let active = -1;
    let timer = null;
    let asked = 0;

    const close = () => {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };
    const mark = (index) => {
        const options = list.querySelectorAll('[role="option"]');
        active = options.length ? (index + options.length) % options.length : -1;
        options.forEach((option, i) => option.setAttribute('aria-selected', i === active ? 'true' : 'false'));
        if (active >= 0) {
            input.setAttribute('aria-activedescendant', options[active].id);
            options[active].scrollIntoView({block: 'nearest'});
        }
    };
    // A course without a box is not in the offer drawn: it cannot be chosen here.
    const seen = (id) => {
        const box = root.querySelector('#tpm-origin-scope-course-' + id);
        return !box || box.checked;
    };
    const render = (found) => {
        list.replaceChildren(...found.map((course) => {
            const option = document.createElement('li');
            option.id = 'tpm-origin-scope-option-' + course.id;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.dataset.id = course.id;
            option.textContent = course.name + (course.parent ? ' · ' + course.parent : '');
            return option;
        }));
        if (!found.length) {
            const none = document.createElement('li');
            none.className = 'tpm-origin-combo-empty';
            none.textContent = strings.nomatch;
            list.appendChild(none);
        }
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        active = -1;
    };
    const ask = (query, text, ticket) => Ajax.call([{
        methodname: SERVICE_SCOPE_COURSES,
        args: {query: text, limit: MAX_OPTIONS * 3},
    }])[0].then((answer) => {
        // Only the answer to what is still typed: an older one may arrive later.
        if (ticket !== asked || normalise(input.value) !== query) {
            return null;
        }
        const found = (answer.courses || [])
            .map((course) => ({id: String(course.courseid), name: course.name, parent: course.categoryname}))
            .filter((course) => !seen(course.id))
            .slice(0, MAX_OPTIONS);
        if (found.length) {
            render(found);
        }
        return found;
    });
    const show = () => {
        const query = normalise(input.value);
        clearTimeout(timer);
        asked++;
        if (!query) {
            close();
            return;
        }
        render(courses.filter((course) => !seen(course.id) && normalise(course.name).includes(query))
            .slice(0, MAX_OPTIONS));
        const ticket = asked;
        const text = input.value.trim();
        timer = setTimeout(() => {
            // Without the service the search of the browser stays.
            ask(query, text, ticket).catch(() => null);
        }, SEARCH_DELAY);
    };
    const pick = (option) => {
        if (!option || !option.dataset.id) {
            return;
        }
        onPick(option.dataset.id);
        input.value = '';
        close();
        input.focus();
    };

    input.addEventListener('input', show);
    input.addEventListener('blur', () => setTimeout(close, 150));
    input.addEventListener('keydown', (e) => {
        const options = list.querySelectorAll('[role="option"]');
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (list.hidden) {
                show();
            }
            mark(active + (e.key === 'ArrowDown' ? 1 : -1));
        } else if (e.key === 'Enter') {
            // Enter chooses a course and never posts the form from here.
            e.preventDefault();
            pick(options[active]);
        } else if (e.key === 'Escape' && !list.hidden) {
            e.preventDefault();
            close();
        }
    });
    list.addEventListener('mousedown', (e) => {
        e.preventDefault();
        pick(e.target.closest('[role="option"]'));
    });
};

/**
 * Starts "What it can see".
 *
 * @param {string} selector Selector of the form (origin_client_scope)
 */
export const init = async(selector) => {
    const root = document.querySelector(selector);
    if (!root || root.dataset.tpmReady) {
        return;
    }
    root.dataset.tpmReady = '1';

    const keys = ['origin_scope_summary', 'origin_scope_summary_detail', 'origin_scope_note_count',
        'origin_scope_note_excluded', 'origin_scope_remove', 'origin_scope_unexclude', 'origin_scope_nomatch'];
    const values = await getStrings(keys.map((key) => ({key: key, component: COMPONENT})));
    const strings = {
        summary: values[0], detail: values[1], count: values[2], excluded: values[3], remove: values[4],
        unexclude: values[5], nomatch: values[6],
    };

    // Whole offer or a selection: the tree only for a selection.
    const panel = root.querySelector(SELECTORS.PANEL);
    root.addEventListener('change', (e) => {
        if (e.target.matches(SELECTORS.SCOPE)) {
            panel.hidden = e.target.value !== 'selection';
            return;
        }
        if (e.target.matches(SELECTORS.BOX)) {
            const item = e.target.closest(SELECTORS.ITEM);
            if (item.dataset.type === 'category') {
                setItem(item, e.target.checked);
            }
            refresh(root, strings);
        }
    });

    root.addEventListener('click', (e) => {
        const toggle = e.target.closest(SELECTORS.TOGGLE);
        if (toggle) {
            const open = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            document.getElementById(toggle.getAttribute('aria-controls')).hidden = !open;
            return;
        }
        const uncheck = e.target.closest(SELECTORS.UNCHECK);
        const check = e.target.closest(SELECTORS.CHECK);
        const button = uncheck || check;
        if (!button) {
            return;
        }
        const item = root.querySelector(SELECTORS.ITEM + '[data-type="' + (button.dataset.type || 'course') + '"]'
            + '[data-id="' + button.dataset.id + '"]');
        if (item) {
            setItem(item, !!check);
            refresh(root, strings);
            boxOf(item).focus();
        }
    });

    initSearch(root, strings, (id) => {
        const item = root.querySelector(SELECTORS.ITEM + '[data-type="course"][data-id="' + id + '"]');
        if (item) {
            setItem(item, true);
            refresh(root, strings);
        }
    });

    // Folded the categories without anything chosen inside; the half ticked ones, marked.
    root.querySelectorAll(SELECTORS.TOGGLE + '[data-collapsed="1"]').forEach((toggle) => {
        toggle.setAttribute('aria-expanded', 'false');
        document.getElementById(toggle.getAttribute('aria-controls')).hidden = true;
    });
    refresh(root, strings);
};
