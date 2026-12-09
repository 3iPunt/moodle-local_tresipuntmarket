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
 * "Copy" and "Copy everything" of the kit for the client (Prov-Copiable, Prov-Kit-bloque) and of the LTI connection
 * of a client.
 *
 * core/copy_to_clipboard copies (data-action="copytoclipboard") and announces it with a toast, also to screen
 * readers; this module only turns the button that was used into "Copied", as in the canvas, and the others back.
 *
 * @module     local_tresipuntmarket/origin_kit
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import 'core/copy_to_clipboard';

const SELECTORS = {
    COPY: '.tpm-origin-copy',
};

/** Class of the button that was used last. */
const COPIED = 'tpm-origin-copied';

/**
 * Starts the buttons of a kit or of a copyable field.
 *
 * @param {string} selector Selector of the region
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root || root.dataset.tpmKit) {
        return;
    }
    root.dataset.tpmKit = '1';
    root.addEventListener('click', (e) => {
        const button = e.target.closest(SELECTORS.COPY);
        if (!button || !root.contains(button)) {
            return;
        }
        root.querySelectorAll(SELECTORS.COPY + '.' + COPIED).forEach((other) => other.classList.remove(COPIED));
        button.classList.add(COPIED);
    });
};
