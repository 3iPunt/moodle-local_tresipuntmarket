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
 * Usage tab of the panel: the period applies as soon as it is chosen, as Moodle's single selects do.
 *
 * Without JavaScript the form shows its own button instead. The listener sits on the document: the theme may
 * replace the select after the page loads, and a listener on the select itself would be lost with it.
 *
 * @module     local_tresipuntmarket/panel_usage
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTOR = '.tpm-panel-usage [data-action="tpm-autosubmit"]';

let initialised = false;

/**
 * Initialise the tab.
 */
export const init = () => {
    if (initialised) {
        return;
    }
    initialised = true;
    document.addEventListener('change', (e) => {
        const select = e.target.closest(SELECTOR);
        if (select && select.form) {
            select.form.submit();
        }
    });
};
