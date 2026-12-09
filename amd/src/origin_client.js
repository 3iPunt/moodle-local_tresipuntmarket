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
 * Record of a client (Prov-Cliente-acceso, -lti): the confirmations of Renew, Suspend, Revoke and "Create another"
 * registration URL (origin_confirm), and "Copy" of the registration URL (origin_kit).
 *
 * "What it can see" starts its own module (origin_client_scope) from its template.
 *
 * @module     local_tresipuntmarket/origin_client
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Confirm from 'local_tresipuntmarket/origin_confirm';
import * as Kit from 'local_tresipuntmarket/origin_kit';

/**
 * Starts the record.
 *
 * @param {string} selector Selector of the region (origin_client)
 */
export const init = (selector) => {
    if (!document.querySelector(selector)) {
        return;
    }
    Confirm.init(selector);
    Kit.init(selector);
};
