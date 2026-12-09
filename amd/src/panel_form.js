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
 * Catalogue form of the panel: live preview of the colour with its AA contrast, and "Test connection", which fills the
 * empty name, description and colour with the identity the remote site gives (Moodle connector).
 *
 * @module     local_tresipuntmarket/panel_form
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getString, getStrings} from 'core/str';

const COMPONENT = 'local_tresipuntmarket';

/** Contrast that WCAG AA asks for normal text. */
const AA = 4.5;

const SELECTORS = {
    ROOT: '[data-region="tpm-panel-catalog-form"]',
    COLOR: '[data-region="tpm-panel-color-input"]',
    PREVIEW: '[data-region="tpm-preview-body"]',
    PREVIEW_NAME: '[data-region="tpm-preview-name"]',
    CONTRAST: '[data-region="tpm-contrast"]',
    TEST: '[data-region="tpm-form-test"]',
    TEST_BUTTON: '[data-action="tpm-form-test"]',
    TEST_RESULT: '[data-region="tpm-form-test-result"]',
    TEST_HINT: '[data-region="tpm-form-test-hint"]',
    CONFIG: '[data-tpm-config]',
};

const HEX = /^#[0-9a-fA-F]{6}$/;

/**
 * WCAG relative luminance of a colour.
 *
 * @param {string} hex Colour as #rrggbb
 * @returns {number}
 */
const luminance = (hex) => {
    const channels = [1, 3, 5].map((i) => parseInt(hex.substr(i, 2), 16) / 255)
        .map((c) => (c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4)));
    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
};

/**
 * WCAG contrast ratio of two colours.
 *
 * @param {string} a Colour as #rrggbb
 * @param {string} b Colour as #rrggbb
 * @returns {number}
 */
const contrast = (a, b) => {
    const x = luminance(a);
    const y = luminance(b);
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
};

/**
 * The closest darker tone that reaches AA on white.
 *
 * @param {string} hex Colour as #rrggbb
 * @returns {string}
 */
const darkenToAA = (hex) => {
    let candidate = hex;
    for (let step = 1; step <= 40 && contrast(candidate, '#ffffff') < AA; step++) {
        const factor = 1 - step * 0.025;
        candidate = '#' + [1, 3, 5].map((i) => {
            const value = Math.round(parseInt(hex.substr(i, 2), 16) * factor);
            return value.toString(16).padStart(2, '0');
        }).join('').toUpperCase();
    }
    return candidate;
};

/**
 * Colour of the buttons and links of a catalogue without one of its own: the orange of Tresipunt (styles.css,
 * --tpm-action), not the colour of the theme.
 */
const DEFAULT_COLOUR = '#f84015';

/**
 * A ratio with one decimal, in the language of the page.
 *
 * @param {number} value Ratio
 * @returns {string}
 */
const ratio = (value) => value.toLocaleString(document.documentElement.lang || undefined,
    {minimumFractionDigits: 1, maximumFractionDigits: 1});

/**
 * Paints the preview and the contrast check for the colour in the field.
 *
 * @param {HTMLElement} root Form region
 * @param {HTMLInputElement} input Colour field
 * @param {HTMLInputElement} picker Colour picker
 */
const updateColour = async(root, input, picker) => {
    const preview = root.querySelector(SELECTORS.PREVIEW);
    const notice = root.querySelector(SELECTORS.CONTRAST);
    const value = input.value.trim();
    const usetheme = value === '';
    if (!usetheme && !HEX.test(value)) {
        return;
    }
    const colour = usetheme ? DEFAULT_COLOUR : value;
    picker.value = colour.toLowerCase();

    const onwhite = contrast(colour, '#ffffff');
    const onblack = contrast(colour, '#000000');
    const textcolour = onwhite >= onblack ? '#ffffff' : '#000000';
    if (preview) {
        preview.style.setProperty('--tpm-preview-primary', colour);
        preview.style.setProperty('--tpm-preview-on-primary', textcolour);
    }
    if (!notice) {
        return;
    }
    // The same colour again (the change event when the field loses the focus): the notice stays as it is, or a
    // click on its button would land on a button that is no longer there.
    const shown = usetheme ? 'theme' : colour.toUpperCase();
    if (notice.dataset.colour === shown) {
        return;
    }
    notice.dataset.colour = shown;

    const [white, black] = await getStrings([
        {key: 'panel_form_color_white', component: COMPONENT},
        {key: 'panel_form_color_black', component: COMPONENT},
    ]);
    const a = {
        text: textcolour === '#ffffff' ? white : black,
        button: ratio(Math.max(onwhite, onblack)),
        background: ratio(onwhite),
    };
    notice.classList.remove('d-none', 'tpm-panel-result-ok', 'tpm-panel-result-warning');
    if (usetheme) {
        notice.classList.add('tpm-panel-result-ok');
        notice.textContent = await getString('panel_form_color_theme', COMPONENT);
        return;
    }
    if (onwhite >= AA) {
        notice.classList.add('tpm-panel-result-ok');
        notice.textContent = await getString('panel_form_contrast_ok', COMPONENT, a);
        return;
    }
    const suggested = darkenToAA(colour);
    notice.classList.add('tpm-panel-result-warning');
    const [message, uselabel] = await getStrings([
        {key: 'panel_form_contrast_low', component: COMPONENT, param: a},
        {key: 'panel_form_contrast_use', component: COMPONENT, param: suggested},
    ]);
    const text = document.createElement('span');
    text.textContent = message;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-outline-secondary btn-sm tpm-panel-suggest';
    const swatch = document.createElement('span');
    swatch.className = 'tpm-panel-swatch';
    swatch.style.backgroundColor = suggested;
    swatch.setAttribute('aria-hidden', 'true');
    button.append(swatch, document.createTextNode(uselabel));
    button.addEventListener('click', () => {
        input.value = suggested;
        input.dispatchEvent(new Event('change', {bubbles: true}));
    });
    notice.replaceChildren(text, button);
};

/**
 * Adds the colour picker and the reset button next to the colour field, and keeps the preview live.
 *
 * @param {HTMLElement} root Form region
 */
const initColour = async(root) => {
    const input = root.querySelector(SELECTORS.COLOR);
    if (!input) {
        return;
    }
    const [pickerlabel, resetlabel] = await getStrings([
        {key: 'panel_form_color_picker', component: COMPONENT},
        {key: 'panel_form_color_reset', component: COMPONENT},
    ]);
    const picker = document.createElement('input');
    picker.type = 'color';
    picker.className = 'tpm-panel-color-picker';
    picker.setAttribute('aria-label', pickerlabel);
    const reset = document.createElement('button');
    reset.type = 'button';
    reset.className = 'btn btn-link';
    reset.textContent = resetlabel;
    input.before(picker);
    input.after(reset);

    picker.addEventListener('input', () => {
        input.value = picker.value.toUpperCase();
        updateColour(root, input, picker);
    });
    input.addEventListener('input', () => updateColour(root, input, picker));
    input.addEventListener('change', () => updateColour(root, input, picker));
    reset.addEventListener('click', () => {
        input.value = '';
        updateColour(root, input, picker);
    });
    updateColour(root, input, picker);
};

/**
 * Keeps the name of the preview in step with the form: its text, and whether the header shows it at all. The
 * description is HTML from the editor: the preview shows the saved one.
 *
 * @param {HTMLElement} root Form region
 */
const initTexts = (root) => {
    const pairs = [
        [root.querySelector('input[name="name"]'), root.querySelector(SELECTORS.PREVIEW_NAME)],
    ];
    pairs.forEach(([field, target]) => {
        if (field && target) {
            const update = () => {
                target.textContent = field.value;
            };
            field.addEventListener('input', update);
            update();
        }
    });
    // The advcheckbox also prints a hidden field with the same name, so only the checkbox tells its state. Read on
    // load too: a catalogue saved without the name, or a form sent back by validation, opens with it unchecked.
    const showname = root.querySelector('input[type="checkbox"][name="showname"]');
    const name = root.querySelector(SELECTORS.PREVIEW_NAME);
    if (showname && name) {
        const toggle = () => name.classList.toggle('d-none', !showname.checked);
        showname.addEventListener('change', toggle);
        toggle();
    }
};

/**
 * Puts a description in the description editor, whichever editor the user has: TinyMCE, Atto or a plain textarea.
 *
 * @param {HTMLTextAreaElement} textarea Textarea of the editor
 * @param {string} text Description, plain text
 * @returns {boolean} Whether it was empty and is filled now
 */
const fillDescription = (textarea, text) => {
    const html = '<p>' + text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</p>';
    const tiny = window.tinyMCE && window.tinyMCE.get ? window.tinyMCE.get(textarea.id) : null;
    if (tiny) {
        if (tiny.getContent({format: 'text'}).trim() !== '') {
            return false;
        }
        tiny.setContent(html);
        tiny.save();
        return true;
    }
    const atto = document.getElementById(textarea.id + 'editable');
    if (atto) {
        if (atto.textContent.trim() !== '') {
            return false;
        }
        atto.innerHTML = html;
        textarea.value = html;
        return true;
    }
    if (textarea.value.trim() !== '') {
        return false;
    }
    textarea.value = text;
    return true;
};

/**
 * Fills the empty fields of the identity with what the remote site said about itself in the connection test (details
 * identityname, identitydescription and identitycolor of a Tresipunt Market origin). Fields with a value are kept.
 *
 * @param {HTMLElement} root Form region
 * @param {Array} details Details of the test: name and value
 */
const fillIdentity = (root, details) => {
    const values = {};
    (details || []).forEach((detail) => {
        values[detail.name] = detail.value;
    });
    const name = root.querySelector('input[name="name"]');
    if (name && name.value.trim() === '' && values.identityname) {
        name.value = values.identityname;
        name.dispatchEvent(new Event('input', {bubbles: true}));
    }
    const description = root.querySelector('textarea[name="description_editor[text]"]');
    if (description && values.identitydescription) {
        fillDescription(description, values.identitydescription);
    }
    const colour = root.querySelector(SELECTORS.COLOR);
    if (colour && colour.value.trim() === '' && HEX.test(values.identitycolor || '')) {
        colour.value = values.identitycolor.toUpperCase();
        colour.dispatchEvent(new Event('change', {bubbles: true}));
    }
};

/**
 * Tests the connection with the values of the form, saved or not.
 *
 * @param {HTMLElement} root Form region
 * @param {HTMLElement} region Test region
 */
const testConnection = async(root, region) => {
    const button = region.querySelector(SELECTORS.TEST_BUTTON);
    const result = region.querySelector(SELECTORS.TEST_RESULT);
    const hint = region.querySelector(SELECTORS.TEST_HINT);
    const config = {};
    root.querySelectorAll(SELECTORS.CONFIG).forEach((field) => {
        config[field.dataset.tpmConfig] = field.value;
    });
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    result.textContent = await getString('panel_test_running', COMPONENT);
    try {
        const response = await Ajax.call([{
            methodname: 'local_tresipuntmarket_catalog_test_connection',
            args: {
                catalogid: parseInt(region.dataset.catalogid, 10) || 0,
                provider: region.dataset.provider,
                config: JSON.stringify(config),
            },
        }])[0];
        const context = {
            ok: response.ok,
            message: response.message,
            elapsed: ratio(response.elapsedms / 1000) + ' s',
            time: response.timetestedtext,
            details: response.details,
            hasdetails: response.details.length > 0,
        };
        const {html, js} = await Templates.renderForPromise('local_tresipuntmarket/panel_test_result', context);
        Templates.replaceNodeContents(result, html, js);
        if (hint) {
            hint.classList.add('d-none');
        }
        fillIdentity(root, response.details);
    } catch (error) {
        result.textContent = '';
        Notification.exception(error);
    } finally {
        button.disabled = false;
        button.removeAttribute('aria-busy');
    }
};

/**
 * Initialise the form.
 */
export const init = () => {
    const root = document.querySelector(SELECTORS.ROOT);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    initColour(root);
    initTexts(root);
    const region = root.querySelector(SELECTORS.TEST);
    if (region) {
        region.querySelector(SELECTORS.TEST_BUTTON).addEventListener('click', (e) => {
            e.preventDefault();
            testConnection(root, region);
        });
    }
};
