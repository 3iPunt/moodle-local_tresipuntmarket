<?php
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

namespace local_tresipuntmarket;

use core\hook\after_config;
use local_tresipuntmarket\local\origin\lti_gate;

/**
 * Hook callbacks of local_tresipuntmarket (db/hooks.php).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Catalogue provider: stop the LTI launches of the client sites that are suspended, expired or revoked, and those
     * of the courses a client does not see.
     *
     * It runs on every request, so it leaves at once unless the request is the OIDC login or a launch of enrol_lti;
     * only there it reads the database (lti_gate).
     *
     * @param after_config $hook The hook
     * @return void
     */
    public static function after_config(after_config $hook): void {
        if (during_initial_install()) {
            return;
        }
        lti_gate::check_request();
    }
}
