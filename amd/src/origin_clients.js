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
 * Provider › Clients (Prov-Clientes): the confirmations of each row (origin_confirm) and the search box, which shows
 * the whole list again when it is emptied.
 *
 * The filters are links and the search a GET form: the list comes from the server, page by page.
 *
 * @module     local_tresipuntmarket/origin_clients
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Confirm from 'local_tresipuntmarket/origin_confirm';

/**
 * Starts the list.
 *
 * @param {string} selector Selector of the region (origin_clients)
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root) {
        return;
    }
    Confirm.init(selector);

    const search = root.querySelector('input[type="search"][name="q"]');
    if (search && search.form) {
        const initial = search.value;
        // The cross of a search box empties it without submitting: the whole list comes back.
        search.addEventListener('search', () => {
            if (search.value !== '' || initial === '') {
                return;
            }
            if (typeof search.form.requestSubmit === 'function') {
                search.form.requestSubmit();
            } else {
                search.form.submit();
            }
        });
    }
};
