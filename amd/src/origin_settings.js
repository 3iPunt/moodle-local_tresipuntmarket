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
 * Provider › Settings (Prov-Ajustes): the live preview of the identity (name, description and colour, with its AA
 * contrast on white) and the warning when the shared category changes with active clients.
 *
 * The fields are the ones of the admin settings page, by their ids (data-fields). The warning asks the web service
 * of the contract, SERVICE_IMPACT, only when data-impact says enabled: until it exists, nothing is asked. Its answer
 * is expected with offered (courses that would stop being offered), clients (active clients), courses (courses of
 * the new category) and published (how many of them are published).
 *
 * @module     local_tresipuntmarket/origin_settings
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getString} from 'core/str';

/** Web service that says what changing the shared category would do (contract of phase 9, 9b). */
export const SERVICE_IMPACT = 'local_tresipuntmarket_origin_category_impact';

const COMPONENT = 'local_tresipuntmarket';

/** Contrast that WCAG AA asks for normal text. */
const AA = 4.5;

const HEX = /^#[0-9a-fA-F]{6}$/;

const SELECTORS = {
    PREVIEW: '[data-region="tpm-preview-body"]',
    PREVIEW_NAME: '[data-region="tpm-preview-name"]',
    PREVIEW_DESCRIPTION: '[data-region="tpm-preview-description"]',
    CONTRAST: '[data-region="tpm-contrast"]',
    WRAP: '[data-region="tpm-color-preview-wrap"]',
    IMPACT: '[data-region="tpm-origin-impact"]',
    IMPACT_TEXT: '[data-region="tpm-origin-impact-text"]',
};

/**
 * Reads a JSON data attribute.
 *
 * @param {HTMLElement} node Node
 * @param {string} name Name in dataset
 * @returns {Object}
 */
const readJson = (node, name) => {
    try {
        const value = JSON.parse(node.dataset[name] || '{}');
        return value && typeof value === 'object' ? value : {};
    } catch (e) {
        return {};
    }
};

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
 * WCAG contrast of a colour on white.
 *
 * @param {string} hex Colour as #rrggbb
 * @returns {number}
 */
const onWhite = (hex) => 1.05 / (luminance(hex) + 0.05);

/**
 * A ratio with one decimal, in the language of the page.
 *
 * @param {number} value Ratio
 * @returns {string}
 */
const ratio = (value) => value.toLocaleString(document.documentElement.lang || undefined,
    {minimumFractionDigits: 1, maximumFractionDigits: 1});

/**
 * Paints the colour in the preview and says its contrast.
 *
 * @param {HTMLElement} root Region of the page
 * @param {string} value Colour typed
 */
const paintColour = async(root, value) => {
    const preview = root.querySelector(SELECTORS.PREVIEW);
    const notice = root.querySelector(SELECTORS.CONTRAST);
    const colour = (value || '').trim();
    if (!HEX.test(colour)) {
        return;
    }
    const contrast = onWhite(colour);
    if (preview) {
        preview.style.setProperty('--tpm-preview-primary', colour);
        preview.style.setProperty('--tpm-preview-on-primary', contrast >= AA ? '#ffffff' : '#000000');
    }
    if (!notice) {
        return;
    }
    const ok = contrast >= AA;
    notice.textContent = await getString(ok ? 'origin_settings_contrast_ok' : 'origin_settings_contrast_low', COMPONENT,
        ratio(contrast));
    notice.classList.remove('d-none', 'tpm-panel-result-ok', 'tpm-panel-result-warning');
    notice.classList.add(ok ? 'tpm-panel-result-ok' : 'tpm-panel-result-warning');
};

/**
 * Keeps the name and the description of the preview as they are typed.
 *
 * @param {HTMLElement} root Region of the page
 * @param {Object} fields Ids of the fields
 */
const followText = (root, fields) => {
    [['name', SELECTORS.PREVIEW_NAME], ['description', SELECTORS.PREVIEW_DESCRIPTION]].forEach(([key, target]) => {
        const field = document.getElementById(fields[key] || '');
        const node = root.querySelector(target);
        if (field && node) {
            field.addEventListener('input', () => {
                node.textContent = field.value;
            });
        }
    });
};

/**
 * Says what changing the shared category would do, under the category.
 *
 * @param {HTMLElement} root Region of the page
 * @param {HTMLSelectElement} select Category
 * @param {Object} impact Category saved and active clients
 */
const checkImpact = async(root, select, impact) => {
    const alert = root.querySelector(SELECTORS.IMPACT);
    if (!alert) {
        return;
    }
    const chosen = Number(select.value);
    if (!impact.enabled || !impact.activeclients || !chosen || chosen === Number(impact.categoryid)) {
        alert.hidden = true;
        return;
    }
    const answer = await Ajax.call([{methodname: SERVICE_IMPACT, args: {categoryid: chosen}}])[0];
    const option = select.options[select.selectedIndex];
    alert.querySelector(SELECTORS.IMPACT_TEXT).textContent = await getString('origin_settings_impact', COMPONENT, {
        old: impact.categoryname,
        offered: answer.offered,
        clients: answer.clients,
        newname: option ? option.textContent.trim() : '',
        courses: answer.courses,
        published: answer.published,
    });
    alert.hidden = false;
};

/**
 * Starts the page.
 *
 * @param {string} selector Selector of the region (origin_settings)
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root || root.dataset.tpmReady) {
        return;
    }
    root.dataset.tpmReady = '1';
    const fields = readJson(root, 'fields');
    const impact = readJson(root, 'impact');

    followText(root, fields);

    const colour = document.getElementById(fields.color || '');
    const wrap = root.querySelector(SELECTORS.WRAP);
    const saved = wrap ? wrap.dataset.color : '';
    const paint = () => paintColour(root, colour ? colour.value : saved).catch(Notification.exception);
    if (colour) {
        colour.addEventListener('input', paint);
        colour.addEventListener('change', paint);
    }
    paint();

    const select = document.getElementById(fields.category || '');
    const alert = root.querySelector(SELECTORS.IMPACT);
    if (select && alert) {
        // The warning goes right under the category.
        const row = select.closest('.form-item, .fitem, .form-group') || select.parentElement;
        row.after(alert);
        select.addEventListener('change', () => checkImpact(root, select, impact).catch(Notification.exception));
    }
};
